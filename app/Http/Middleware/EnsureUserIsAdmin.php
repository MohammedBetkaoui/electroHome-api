<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || $request->user()->role_id !== 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Accès refusé. Privilèges administrateur requis.',
            ], 403);
        }

        return $next($request);
    }
}
