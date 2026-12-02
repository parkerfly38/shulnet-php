<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request when the user can use ANY of the given feature areas.
 * Usage: ->middleware('permission:cemetery') or 'permission:members,finance'.
 * With no arguments it only requires a staff role (any admin-panel role).
 */
class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $required = array_map(fn ($permission) => Permission::tryFrom($permission)
            // A typo in a route's `permission:` list is a programming error: name it instead of a bare ValueError
            ?? throw new InvalidArgumentException(sprintf(
                'Unknown permission "%s" on route %s. Valid permissions: %s.',
                $permission,
                $request->route()?->getName() ?? $request->path(),
                implode(', ', Permission::values()),
            )), $permissions);

        $allowed = $required === [] ? $user->isStaff() : $user->hasAnyPermission($required);

        if (! $allowed) {
            $message = 'Insufficient permissions.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
