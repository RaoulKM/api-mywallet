<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a sensitive operation (transfer, withdrawal) with the PIN,
 * or with the fingerprint: device_id + biometric_secret of an enrolled phone.
 */
class Confirm
{
    public static function rules(): array
    {
        return [
            'pin' => 'required_without:biometric_secret|nullable|digits_between:4,6',
            'device_id' => 'required_with:biometric_secret|nullable|string|max:100',
            'biometric_secret' => 'nullable|string|size:64',
        ];
    }

    public static function assert(User $user, array $data): void
    {
        if (! empty($data['pin'])) {
            if (! $user->checkPin($data['pin'])) {
                throw new ApiException('INVALID_PIN');
            }

            return;
        }
        if (! empty($data['biometric_secret'])) {
            $device = $user->biometricDevices()->where('device_id', $data['device_id'] ?? '')->first();
            if (! $device || ! $device->matches($data['biometric_secret'])) {
                throw new ApiException('BIOMETRIC_INVALID');
            }
            $device->forceFill(['last_used_at' => now()])->save();

            return;
        }
        throw ValidationException::withMessages(['pin' => __('validation.required', ['attribute' => 'pin'])]);
    }

    public static function fromRequest(Request $request, array $rules): array
    {
        $data = $request->validate([...$rules, ...self::rules()]);
        self::assert($request->user(), $data);

        return $data;
    }
}
