<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API and the Fortify auth endpoints only ever speak JSON. Forcing the Accept
 * header means a missing or rewritten header (proxies, curl) can never turn a
 * success into a redirect or an auth failure into a redirect to a login page.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*', 'auth/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
