<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ValidateSignature;

/**
 * Fortify's verify route uses the "signed" middleware. Our links are signed on path and query only
 * (absolute: false): behind Traefik, Laravel sees http:// while the link was made for https://,
 * so an absolute signature would never match.
 */
class ValidateRelativeSignature extends ValidateSignature
{
    public function handle($request, Closure $next, ...$args)
    {
        return parent::handle($request, $next, 'relative', ...$args);
    }
}
