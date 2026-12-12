<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin endpoints: a platform admin whose two-factor sign-in is confirmed. */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->is_admin) {
            return response()->json(['error' => 'not_admin', 'message' => 'This area is for platform admins.'], 403);
        }
        if (! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'error' => 'two_factor_required',
                'message' => 'Turn on two-factor sign-in to use the admin area.',
            ], 403);
        }

        return $next($request);
    }
}
