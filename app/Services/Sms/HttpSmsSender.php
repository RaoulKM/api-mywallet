<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Real SMS through an HTTP gateway (SMS_ENABLED=true).
 * Sends POST {SMS_API_URL} with "Authorization: Bearer {SMS_API_TOKEN}" and JSON
 * {"to": "+2376XXXXXXXX", "from": SMS_SENDER_ID, "message": "..."}.
 * If your provider expects another format, only this class needs to change.
 */
class HttpSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $cfg = config('mywallet.sms.http');
        if (empty($cfg['url']) || empty($cfg['token'])) {
            throw new RuntimeException('SMS gateway not configured (SMS_API_URL / SMS_API_TOKEN).');
        }

        $response = Http::timeout($cfg['timeout'])
            ->withToken($cfg['token'])
            ->acceptJson()
            ->post($cfg['url'], [
                'to' => '+'.ltrim($phone, '+'),
                'from' => $cfg['sender'],
                'message' => $message,
            ]);

        if ($response->failed()) {
            // Never log the message itself: it contains the code.
            Log::warning('[SMS] gateway error', ['status' => $response->status(), 'to' => substr($phone, 0, 6).'****']);
            throw new RuntimeException('SMS gateway returned HTTP '.$response->status());
        }
    }
}
