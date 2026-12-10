<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;

/** Limits a back-office route to some roles, e.g. admin.role:admin,super_admin (Support stays read-only). */
class EnsureAdminRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $admin = $request->user();
        if (! $admin instanceof Admin || ! $admin->hasRole(...$roles)) {
            throw new ApiException('FORBIDDEN');
        }

        return $next($request);
    }
}
