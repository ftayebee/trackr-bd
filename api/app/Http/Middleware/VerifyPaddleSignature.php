<?php

namespace App\Http\Middleware;

use App\Support\PlatformEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Paddle\Http\Middleware\VerifyWebhookSignature;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Cashier's signature check, plus a platform event when it fails (a wrong secret or a forged call). */
class VerifyPaddleSignature extends VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next)
    {
        if (! config('cashier.webhook_secret')) {
            abort(503, 'Paddle webhook secret is not configured.');
        }

        try {
            return parent::handle($request, $next);
        } catch (AccessDeniedHttpException $e) {
            // Anyone can post here: alert once per 10 minutes, not once per request.
            if (Cache::add('paddle:signature_failed:alerted', true, now()->addMinutes(10))) {
                PlatformEvents::fire('webhook.signature_failed', [
                    'ip' => $request->ip(),
                    'summary' => 'A Paddle webhook from '.$request->ip().' failed its signature check. Further failures in the next 10 minutes are not alerted.',
                ]);
            }
            throw $e;
        }
    }
}
