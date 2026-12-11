<?php

namespace App\Support;

class Phone
{
    /** Normalise un numéro camerounais vers 237XXXXXXXXX (sans +). */
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $cc = config('mywallet.country_code');
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 9) {
            $digits = $cc.$digits;
        }

        return $digits;
    }

    public static function isValid(string $normalized): bool
    {
        // Cameroun : 237 + 9 chiffres commençant par 6 (mobile). Le sandbox MoMo accepte aussi des numéros de test.
        return (bool) preg_match('/^\d{11,15}$/', $normalized);
    }

    /**
     * MyWallet only works with MTN Mobile Money for now: a Cameroon number (237 + 9 digits)
     * whose local part starts with one of the MTN prefixes (config mywallet.phone.mtn_prefixes,
     * env MTN_PREFIXES). MTN_ONLY=false turns the check off (e.g. MoMo sandbox test numbers).
     */
    public static function isMtn(string $normalized): bool
    {
        if (! config('mywallet.phone.mtn_only', true)) {
            return true;
        }
        $cc = config('mywallet.country_code');
        if (! preg_match('/^'.$cc.'(\d{9})$/', $normalized, $m)) {
            return false;
        }
        foreach (config('mywallet.phone.mtn_prefixes', []) as $prefix) {
            if ($prefix !== '' && str_starts_with($m[1], $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Throws OPERATOR_NOT_SUPPORTED (422) when the number is not an MTN number. */
    public static function assertMtn(string $normalized, string $field = 'phone'): void
    {
        if (! self::isMtn($normalized)) {
            throw new \App\Exceptions\ApiException('OPERATOR_NOT_SUPPORTED', [], null, ['field' => $field, 'operator' => 'mtn']);
        }
    }

    public static function mask(string $phone): string
    {
        return substr($phone, 0, 5).str_repeat('•', max(0, strlen($phone) - 7)).substr($phone, -2);
    }
}
