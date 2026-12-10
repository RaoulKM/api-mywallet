<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the response language (English by default):
 * 1. ?lang=fr query parameter or X-Locale header
 * 2. the signed-in user's saved language
 * 3. the Accept-Language header
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'fr'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::detect($request, withUser: true);
        app()->setLocale($locale);
        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    public static function detect(Request $request, bool $withUser = false): string
    {
        return self::pick($request->query('lang'))
            ?? self::pick($request->header('X-Locale'))
            ?? ($withUser ? self::pick($request->user('sanctum')?->locale ?? null) : null)
            ?? self::pick($request->getPreferredLanguage(self::SUPPORTED))
            ?? config('app.fallback_locale', 'en');
    }

    private static function pick(?string $value): ?string
    {
        $value = $value ? strtolower(substr($value, 0, 2)) : null;

        return in_array($value, self::SUPPORTED, true) ? $value : null;
    }
}
