<?php

namespace App\Support;

/** Turns a stored MoMo failure reason ("PAYER_NOT_FOUND", "MoMo: X | Y"…) into a translated sentence. */
class MoMoReason
{
    public static function message(?string $reason): ?string
    {
        if (! $reason) {
            return null;
        }
        // keep the last code of composite reasons such as "attempt 3 | MoMo: NOT_ENOUGH_FUNDS"
        preg_match_all('/[A-Z][A-Z_]{3,}/', $reason, $m);
        foreach (array_reverse($m[0]) as $code) {
            if (trans()->has("momo_reasons.$code")) {
                return __("momo_reasons.$code");
            }
        }

        return __('momo_reasons.default');
    }
}
