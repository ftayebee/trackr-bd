<?php

use App\Http\Controllers\Billing\PaddleWebhookController;
use App\Http\Controllers\Billing\PaymentReturnController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\ResendWebhookController;
use App\Http\Middleware\ContainerApiKey;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureWorkspaceNotSuspended;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\TrackLastSeen;
use App\Http\Middleware\ValidateRelativeSignature;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Paddle Billing webhooks (signature-checked in the controller; no session, no CSRF).
            Route::post('paddle/webhook', PaddleWebhookController::class)->name('cashier.webhook');
            // Customers coming back from bKash, SSLCommerz and EPS, and SSLCommerz's IPN. Checked with the gateway.
            Route::middleware('throttle:60,1')->group(function () {
                Route::match(['get', 'post'], 'payments/return/{tranId}', [PaymentReturnController::class, 'back'])->name('payments.return');
                Route::post('payments/ipn/{gateway}', [PaymentReturnController::class, 'ipn'])->name('payments.ipn');
            });
            Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
            // Resend reporting bounced addresses and spam complaints (signature-checked in the controller).
            Route::post('resend/webhook', ResendWebhookController::class)->middleware('throttle:120,1')->name('resend.webhook');
            Route::middleware(['api', 'auth:sanctum', 'admin', 'throttle:120,1'])
                ->prefix('api/v1/admin')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ForceJsonResponse::class);
        $middleware->statefulApi();
        // The API is only ever reached through a proxy (the Nuxt app's api-proxy, and in
        // production the edge Caddy), never straight from the internet, so trust its
        // X-Forwarded-* headers: HTTPS URLs, secure cookies and the client's IP depend on them.
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'admin' => EnsurePlatformAdmin::class,
            'not_suspended' => EnsureWorkspaceNotSuspended::class,
            'signed' => ValidateRelativeSignature::class,
            'container_key' => ContainerApiKey::class,
            'guest' => RedirectIfAuthenticated::class,
            'seen' => TrackLastSeen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('auth/*') || $request->expectsJson(),
        );
    })->create();
