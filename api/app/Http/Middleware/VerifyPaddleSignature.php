<?php

namespace App\Http\Middleware;

use App\Support\PlatformEvents;
use Closure;
use Illuminate\Http\Request;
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
            PlatformEvents::fire('webhook.signature_failed', [
                'ip' => $request->ip(),
                'summary' => 'A Paddle webhook from '.$request->ip().' failed its signature check.',
            ]);
            throw $e;
        }
    }
}
