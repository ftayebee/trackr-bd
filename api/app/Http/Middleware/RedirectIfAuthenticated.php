<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated as BaseRedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's sign-in, sign-up and password-reset routes are for signed-out visitors. Laravel redirects a signed-in
 * one to the home page; the web app's fetch followed that redirect, got the page as a 200 and showed success
 * while nothing had changed (a reset link opened in a signed-in browser said "Password changed"). JSON callers
 * get a plain 409 instead, so the app can sign out and retry.
 */
class RedirectIfAuthenticated extends BaseRedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if (! $request->expectsJson()) {
            return parent::handle($request, $next, ...$guards);
        }

        foreach ($guards ?: [null] as $guard) {
            if (Auth::guard($guard)->check()) {
                return response()->json(['message' => "You're already signed in.", 'signed_in' => true], 409);
            }
        }

        return $next($request);
    }
}
