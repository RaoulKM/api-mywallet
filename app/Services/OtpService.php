<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\OtpCode;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OtpService
{
    public function __construct(private SmsSender $sms) {}

    /** Envoie un code. Retourne le code en clair (utile uniquement en dev). */
    public function send(string $phone, string $purpose): string
    {
        $cfg = config('mywallet.otp');
        $last = OtpCode::where('phone', $phone)->where('purpose', $purpose)->latest('id')->first();
        if ($last && $last->created_at->diffInSeconds(now()) < $cfg['resend_cooldown_seconds'] && ! $last->verified_at) {
            throw new ApiException('OTP_COOLDOWN');
        }

        $code = $this->newCode($cfg['length']);
        $otp = OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($cfg['ttl_minutes']),
            'ip_address' => request()?->ip(),
        ]);

        try {
            $this->sms->send($phone, __('messages.otp_sms', ['code' => $code, 'minutes' => $cfg['ttl_minutes']]));
        } catch (\Throwable $e) {
            report($e);
            $otp->delete(); // no cooldown for a code that never left
            throw new ApiException('SMS_SEND_FAILED');
        }

        return $code;
    }

    /**
     * SMS service off (SMS_ENABLED=false): fixed code SMS_DEFAULT_CODE, so tests and demos need no phone.
     * SMS service on: random code, sent for real.
     */
    private function newCode(int $length): string
    {
        if (! config('mywallet.sms.enabled')) {
            $default = preg_replace('/\D/', '', config('mywallet.sms.default_code'));

            return str_pad(substr($default, 0, $length), $length, '0', STR_PAD_LEFT);
        }

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /** Vérifie le code et retourne un jeton à usage unique pour l'étape suivante. */
    public function verify(string $phone, string $purpose, string $code): string
    {
        $otp = OtpCode::where('phone', $phone)->where('purpose', $purpose)
            ->whereNull('verified_at')->latest('id')->first();

        if (! $otp || $otp->expires_at->isPast()) {
            throw new ApiException('OTP_EXPIRED');
        }
        if ($otp->attempts >= config('mywallet.otp.max_attempts')) {
            throw new ApiException('OTP_TOO_MANY_ATTEMPTS');
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw new ApiException('OTP_INVALID');
        }

        $otp->update(['verified_at' => now(), 'verification_token' => Str::random(64)]);

        return $otp->verification_token;
    }

    /** Consomme le jeton de vérification (valable 15 min). */
    public function consumeToken(string $token, string $purpose): string
    {
        $otp = OtpCode::where('verification_token', $token)->where('purpose', $purpose)->first();
        if (! $otp || $otp->verified_at->lt(now()->subMinutes(15))) {
            throw new ApiException('VERIFICATION_EXPIRED');
        }
        $otp->update(['verification_token' => null]);

        return $otp->phone;
    }

    /** Lit le numéro lié au jeton sans le consommer. */
    public function peekToken(string $token, string $purpose): string
    {
        $otp = OtpCode::where('verification_token', $token)->where('purpose', $purpose)->first();
        if (! $otp || $otp->verified_at->lt(now()->subMinutes(15))) {
            throw new ApiException('VERIFICATION_EXPIRED');
        }

        return $otp->phone;
    }
}
