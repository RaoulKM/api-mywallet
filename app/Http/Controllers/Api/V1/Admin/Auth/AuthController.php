<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Back-office sign-in: e-mail + password, then a 6-digit code sent by e-mail (skipped on a device trusted for 30 days). Password reset by e-mail. */
class AuthController extends Controller
{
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

        // A device trusted after a previous e-mail verification skips the code for 30 days.
        if ($this->deviceTrusted($admin, $request->header('X-Admin-Device') ?? $request->input('device_token'))) {
            return response()->json($this->issueToken($admin));
        }

        $challenge = Str::random(48);
        $code = $this->newCode($admin);
        Cache::put("adminverify:$challenge", ['id' => $admin->id, 'tries' => 0, 'code' => Hash::make($code)], now()->addMinutes(10));

        $payload = ['verification_required' => true, 'challenge' => $challenge, 'email_hint' => $this->maskEmail($admin->email), 'expires_in' => 600];
        if (config('mywallet.otp.expose_in_response')) {
            $payload['dev_code'] = $code; // dev only
        }

        return response()->json($payload);
    }

    /** Verification page: the 6-digit code received by e-mail. Optionally trusts this device for 30 days. */
    public function verify(Request $request)
    {
        $data = $request->validate(['challenge' => 'required|string', 'code' => 'required|digits:6', 'trust_device' => 'nullable|boolean']);
        $key = "adminverify:{$data['challenge']}";
        $state = Cache::get($key);
        if (! $state || $state['tries'] >= 5) {
            Cache::forget($key);
            throw new ApiException('CHALLENGE_EXPIRED');
        }
        if (! Hash::check($data['code'], $state['code'])) {
            Cache::put($key, [...$state, 'tries' => $state['tries'] + 1], now()->addMinutes(10));
            throw new ApiException('INVALID_2FA_CODE');
        }
        Cache::forget($key);
        $admin = Admin::findOrFail($state['id']);
        $payload = $this->issueToken($admin);

        if ($data['trust_device'] ?? false) {
            $device = Str::random(64);
            Cache::put('admindevice:'.hash('sha256', $device), $admin->id, now()->addDays(30));
            $payload['device_token'] = $device; // kept by the admin app, sent back as X-Admin-Device
        }

        return response()->json($payload);
    }

    /** "Resend the code" link on the verification page. */
    public function resendCode(Request $request)
    {
        $data = $request->validate(['challenge' => 'required|string']);
        $key = "adminverify:{$data['challenge']}";
        $state = Cache::get($key);
        if (! $state) {
            throw new ApiException('CHALLENGE_EXPIRED');
        }
        $code = $this->newCode(Admin::findOrFail($state['id']));
        Cache::put($key, [...$state, 'tries' => 0, 'code' => Hash::make($code)], now()->addMinutes(10));

        $payload = ['message' => __('messages.admin_code_resent'), 'expires_in' => 600];
        if (config('mywallet.otp.expose_in_response')) {
            $payload['dev_code'] = $code;
        }

        return response()->json($payload);
    }

    private function newCode(Admin $admin): string
    {
        $code = (string) random_int(100000, 999999);
        Mail::raw(__('messages.admin_code_mail', ['name' => $admin->name, 'code' => $code]),
            fn ($m) => $m->to($admin->email)->subject(__('messages.admin_code_subject')));

        return $code;
    }

    private function deviceTrusted(Admin $admin, ?string $device): bool
    {
        return $device && Cache::get('admindevice:'.hash('sha256', $device)) === $admin->id;
    }

    private function maskEmail(string $email): string
    {
        [$u, $d] = explode('@', $email, 2);

        return mb_substr($u, 0, 2).str_repeat('•', max(1, mb_strlen($u) - 2)).'@'.$d;
    }

    private function issueToken(Admin $admin): array
    {
        $admin->forceFill(['last_login_at' => now()])->save();
        AdminAuditLog::record($admin, 'admin.login');

        return [
            'token' => $admin->createToken('backoffice', ['admin', "role:{$admin->role}"], now()->addHours(12))->plainTextToken,
            'admin' => $this->profile($admin),
        ];
    }

    private function profile(Admin $admin): array
    {
        return $admin->only(['id', 'name', 'email', 'role', 'last_login_at']);
    }

    // ---------- Password ----------

    /** Sends a reset link by e-mail. Always answers 200 so e-mails cannot be guessed. */
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);
        $admin = Admin::where('email', $data['email'])->where('status', 'active')->first();
        $payload = ['message' => __('messages.admin_reset_link_sent')];

        if ($admin) {
            $token = self::createResetToken($admin);
            if (config('mywallet.otp.expose_in_response')) {
                $payload['dev_token'] = $token; // dev only (OTP_EXPOSE_IN_RESPONSE=true)
                $payload['dev_url'] = self::resetUrl($admin, $token);
            }
        }

        return response()->json($payload);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:10|confirmed',
        ]);
        $row = DB::table('password_reset_tokens')->where('email', 'admin:'.$data['email'])->first();
        $admin = Admin::where('email', $data['email'])->first();
        if (! $row || ! $admin || ! Hash::check($data['token'], $row->token) || now()->parse($row->created_at)->lt(now()->subMinutes(60))) {
            throw new ApiException('RESET_TOKEN_INVALID');
        }

        $admin->forceFill(['password' => $data['password']])->save();
        $admin->tokens()->delete(); // signs out every device
        DB::table('password_reset_tokens')->where('email', 'admin:'.$data['email'])->delete();
        AdminAuditLog::record($admin, 'admin.password.reset', $admin);

        return response()->json(['message' => __('messages.admin_password_reset')]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:10|confirmed|different:current_password',
        ]);
        $admin = $request->user();
        if (! Hash::check($data['current_password'], $admin->password)) {
            throw new ApiException('ADMIN_INVALID_PASSWORD');
        }
        $admin->forceFill(['password' => $data['password']])->save();
        $admin->tokens()->where('id', '!=', $admin->currentAccessToken()->id)->delete();
        AdminAuditLog::record($admin, 'admin.password.change', $admin);

        return response()->json(['message' => __('messages.admin_password_changed')]);
    }

    /** Creates a single-use reset token (stored hashed, valid 60 min) and e-mails the link. */
    public static function createResetToken(Admin $admin): string
    {
        $token = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'admin:'.$admin->email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );
        $url = self::resetUrl($admin, $token);
        Mail::raw(__('messages.admin_reset_mail', ['name' => $admin->name, 'url' => $url]), function ($m) use ($admin) {
            $m->to($admin->email)->subject(__('messages.admin_reset_subject'));
        });

        return $token;
    }

    private static function resetUrl(Admin $admin, string $token): string
    {
        return rtrim(config('mywallet.admin_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $admin->email]);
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
        return $this->profile($request->user());
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('messages.logged_out')]);
    }
}
