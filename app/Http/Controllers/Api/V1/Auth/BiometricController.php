<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Models\BiometricDevice;
use App\Models\User;
use App\Services\Notifier;
use App\Support\Phone;
use Illuminate\Http\Request;

/**
 * Fingerprint / Face ID.
 * 1. Signed in, the app calls POST me/biometric with the PIN: the API returns a device secret (once).
 * 2. The app stores it in secure storage behind the phone's biometric check.
 * 3. Next time, after the fingerprint, POST auth/biometric/login with phone + device_id + secret.
 *    The secret is rotated on every sign-in (the new one is returned).
 */
class BiometricController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    public function index(Request $request)
    {
        return response()->json([
            'data' => $request->user()->biometricDevices()->latest()->get(['device_id', 'device_name', 'last_used_at', 'created_at']),
        ]);
    }

    public function enable(Request $request)
    {
        $data = $request->validate([
            'pin' => 'required|digits_between:4,6',
            'device_id' => 'required|string|max:100',
            'device_name' => 'nullable|string|max:100',
        ]);
        $user = $request->user();
        if (! $user->attemptPin($data['pin'])) {
            throw new ApiException('INVALID_PIN');
        }

        $device = $user->biometricDevices()->firstOrNew(['device_id' => $data['device_id']]);
        $device->device_name = $data['device_name'] ?? $device->device_name ?? 'Mobile';
        $device->secret_hash = '';
        $secret = $device->rotate();
        $this->notifier->send($user, 'biometric_enabled', ['device' => $device->device_name]);

        return response()->json([
            'device_id' => $device->device_id,
            'secret' => $secret,
            'message' => __('messages.biometric_enabled'),
        ], 201);
    }

    public function disable(Request $request, string $deviceId)
    {
        $request->user()->biometricDevices()->where('device_id', $deviceId)->delete();

        return response()->json(['message' => __('messages.biometric_disabled')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string',
            'device_id' => 'required|string|max:100',
            'secret' => 'required|string|size:64',
            'device_name' => 'nullable|string|max:100',
        ]);
        $user = User::where('phone', Phone::normalize($data['phone']))->first();
        $device = $user?->biometricDevices()->where('device_id', $data['device_id'])->first();
        if (! $device || ! $device->matches($data['secret'])) {
            throw new ApiException('BIOMETRIC_INVALID');
        }
        if ($user->pin_locked_until?->isFuture()) {
            throw new ApiException('PIN_LOCKED', ['time' => $user->pin_locked_until->format('H:i')]);
        }
        if ($user->status === 'suspended') {
            throw new ApiException('ACCOUNT_SUSPENDED');
        }

        $secret = $device->rotate();
        $device->forceFill(['last_used_at' => now()])->save();
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? $device->device_name ?? 'mobile', ['user'])->plainTextToken,
            'user' => new UserResource($user),
            'secret' => $secret,
        ]);
    }
}
