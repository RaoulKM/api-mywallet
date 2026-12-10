<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Converts every exception raised on /api/* into the standard error format. */
class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }
        if (! $request->route()) {
            // no route matched: the locale middleware did not run
            app()->setLocale(\App\Http\Middleware\SetLocale::detect($request));
        }
        if ($e instanceof ApiException) {
            return $e->render();
        }

        [$code, $status, $details] = match (true) {
            $e instanceof ValidationException => ['VALIDATION_ERROR', 422, ['fields' => $e->errors()]],
            $e instanceof AuthenticationException => ['UNAUTHENTICATED', 401, []],
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException,
            $e instanceof MissingAbilityException => ['FORBIDDEN', 403, []],
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => ['NOT_FOUND', 404, []],
            $e instanceof MethodNotAllowedHttpException => ['METHOD_NOT_ALLOWED', 405, []],
            $e instanceof ThrottleRequestsException => ['TOO_MANY_REQUESTS', 429, []],
            $e instanceof HttpExceptionInterface => [$this->codeForStatus($e->getStatusCode()), $e->getStatusCode(), []],
            default => ['SERVER_ERROR', 500, []],
        };

        if ($status >= 500 && config('app.debug')) {
            $details['exception'] = get_class($e);
            $details['debug_message'] = $e->getMessage();
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return response()->json(ApiException::payload($code, ApiException::message($code), $status, $details), $status, $headers);
    }

    private function codeForStatus(int $status): string
    {
        return match ($status) {
            401 => 'UNAUTHENTICATED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            429 => 'TOO_MANY_REQUESTS',
            503 => 'SERVICE_UNAVAILABLE',
            default => $status >= 500 ? 'SERVER_ERROR' : 'HTTP_ERROR',
        };
    }
}
