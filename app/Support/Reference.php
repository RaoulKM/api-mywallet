<?php

namespace App\Support;

use Illuminate\Support\Str;

class Reference
{
    /** Ex. MW-TRF-20261210-8F3K2Q */
    public static function make(string $prefix): string
    {
        return 'MW-'.$prefix.'-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
    }
}
