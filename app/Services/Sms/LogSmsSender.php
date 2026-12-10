<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Mode développement : aucun SMS réel, le message est écrit dans storage/logs/laravel.log. */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info("[SMS DEV] à {$phone} : {$message}");
    }
}
