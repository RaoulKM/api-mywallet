<?php

namespace App\Support;

/** Fonctions d'affichage partagées par les modèles PDF. */
class DocHelpers
{
    public static function fns(): array
    {
        $badge = fn ($s) => [
            match ($s) {
                'successful' => 'ok', 'failed', 'refund_failed' => 'ko', 'refunded', 'refund_pending' => 'blue',
                'pending', 'collected', 'disbursing' => 'wait', default => 'grey',
            },
            __("statuses.transfer.$s"),
        ];
        $money = fn ($v, $c) => number_format((float) $v, $c === 'XAF' ? 0 : 2, ',', ' ').' '.($c === 'XAF' ? 'FCFA' : $c);

        return [$badge, $money];
    }
}
