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

    public static function mask(string $phone): string
    {
        return substr($phone, 0, 5).str_repeat('•', max(0, strlen($phone) - 7)).substr($phone, -2);
    }
}
