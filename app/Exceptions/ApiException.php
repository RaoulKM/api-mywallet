<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Business error with a stable code from config/errors.php.
 * The message is translated (en / fr) according to the request locale.
 */
class ApiException extends Exception
{
    public function __construct(public string $errorCode, public array $params = [], ?int $status = null, public array $details = [])
    {
        $this->status = $status ?? (int) config("errors.$errorCode.status", 400);
        parent::__construct(self::message($errorCode, $params));
    }

    public int $status;

    public static function message(string $code, array $params = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $entry = config("errors.$code") ?? config('errors.SERVER_ERROR');
        $text = $entry[$locale] ?? $entry[config('app.fallback_locale', 'en')] ?? $code;

        foreach ($params as $key => $value) {
            $text = str_replace(':'.$key, (string) $value, $text);
        }

        return $text;
    }

    public static function payload(string $code, string $message, int $status, array $details = []): array
    {
        return array_filter([
            'success' => false,
            'error' => array_filter([
                'code' => $code,
                'message' => $message,
                'status' => $status,
                'details' => $details ?: null,
            ], fn ($v) => $v !== null),
        ], fn ($v) => $v !== null);
    }

    public function render(): JsonResponse
    {
        return response()->json(self::payload($this->errorCode, $this->getMessage(), $this->status, $this->details), $this->status);
    }
}
