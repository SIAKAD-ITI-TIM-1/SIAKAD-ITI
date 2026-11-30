<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level role gate: `->middleware('role:ADMIN_ACADEMIC')`.
 *
 * The names are the seven contract roles (SRS 3.2). A route that lists a name
 * nobody holds simply allows nobody, so the endpoint tests assert both the
 * allowed and the refused role instead of trusting the route file.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error('UNAUTHORIZED_TOKEN', 401, 'Token tidak ada, kedaluwarsa, atau sudah dicabut');
        }

        $held = $user->roles()->pluck('role_name')->all();

        if (array_intersect($roles, $held) === []) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        return $next($request);
    }
}
