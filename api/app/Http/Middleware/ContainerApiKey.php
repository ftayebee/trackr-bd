<?php

namespace App\Http\Middleware;

use App\Models\Container;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the WordPress plugin with a container's API key (`Authorization: Bearer ctk_…`).
 * Keys are stored only as sha256, so the lookup is by hash; soft-deleted containers are excluded
 * by the model scope. Every failure gets the same 401 body, so a probe learns nothing.
 */
class ContainerApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $container = str_starts_with($token, 'ctk_') && strlen($token) <= 100
            ? Container::query()->where('api_key_hash', hash('sha256', $token))->first()
            : null;

        if (! $container) {
            return response()->json(['error' => 'invalid_api_key', 'message' => 'This API key is not valid. Copy it again from the container page in Trackr BD.'], 401);
        }

        $request->attributes->set('container', $container);

        return $next($request);
    }
}
