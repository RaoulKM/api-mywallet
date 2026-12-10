<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Connexion back-office : e-mail + mot de passe, puis code TOTP (Google Authenticator, Authy…). */
class AuthController extends Controller
{
    public function __construct(private Google2FA $g2fa) {}

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $admin = Admin::where('email', $data['email'])->first();

        if (! $admin || ! $admin->password || ! Hash::check($data['password'], $admin->password)) {
            throw new ApiException('ADMIN_INVALID_CREDENTIALS');
        }
        if ($admin->status !== 'active') {
            throw new ApiException('ADMIN_DISABLED');
        }

        $challenge = Str::random(48);
        Cache::put("admin2fa:$challenge", ['id' => $admin->id, 'tries' => 0], now()->addMinutes(5));

        if (! $admin->two_factor_confirmed_at) {
            // Première connexion : enrôlement 2FA
            $secret = $this->g2fa->generateSecretKey(32);
            $admin->forceFill(['two_factor_secret' => $secret])->save();

            return response()->json([
                'two_factor_setup_required' => true,
                'challenge' => $challenge,
                'secret' => $secret,
                'otpauth_url' => $this->g2fa->getQRCodeUrl(config('app.name').' Admin', $admin->email, $secret),
            ]);
        }

        return response()->json(['two_factor_required' => true, 'challenge' => $challenge]);
    }

    public function twoFactor(Request $request)
    {
        $data = $request->validate(['challenge' => 'required|string', 'code' => 'required|digits:6']);
        $key = "admin2fa:{$data['challenge']}";
        $state = Cache::get($key);
        if (! $state || $state['tries'] >= 5) {
            Cache::forget($key);
            throw new ApiException('CHALLENGE_EXPIRED');
        }

        $admin = Admin::findOrFail($state['id']);
        if (! $this->g2fa->verifyKey($admin->two_factor_secret, $data['code'], 1)) {
            Cache::put($key, ['id' => $admin->id, 'tries' => $state['tries'] + 1], now()->addMinutes(5));
            throw new ApiException('INVALID_2FA_CODE');
        }

        Cache::forget($key);
        $admin->forceFill([
            'two_factor_confirmed_at' => $admin->two_factor_confirmed_at ?? now(),
            'last_login_at' => now(),
        ])->save();
        AdminAuditLog::record($admin, 'admin.login');

        return response()->json([
            'token' => $admin->createToken('backoffice', ['admin', "role:{$admin->role}"], now()->addHours(12))->plainTextToken,
            'admin' => $admin->only(['id', 'name', 'email', 'role']),
        ]);
    }

    public function acceptInvitation(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'name' => 'required|string|max:100',
            'password' => 'required|string|min:10|confirmed',
        ]);
        $admin = Admin::where('invitation_token', $data['token'])->where('status', 'invited')->first();
        if (! $admin || $admin->created_at->lt(now()->subDays(7))) {
            throw new ApiException('INVITATION_INVALID');
        }
        $admin->forceFill([
            'name' => $data['name'],
            'password' => $data['password'],
            'status' => 'active',
            'invitation_token' => null,
        ])->save();

        return response()->json(['message' => __('messages.invitation_accepted')]);
    }

    public function me(Request $request)
    {
        return $request->user()->only(['id', 'name', 'email', 'role', 'last_login_at']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('messages.logged_out')]);
    }
}
