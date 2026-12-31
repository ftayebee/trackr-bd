<?php

use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ContainerController;
use App\Http\Controllers\Api\ContainerLifecycleController;
use App\Http\Controllers\Api\CustomerInviteController;
use App\Http\Controllers\Api\DomainController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PhoneController;
use App\Http\Controllers\Api\PlanRequestController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\PluginController;
use App\Http\Controllers\Api\PreferencesController;
use App\Http\Controllers\Api\RequestLogController;
use App\Http\Controllers\Api\UnsubscribeController;
use App\Http\Controllers\Api\UsageController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('regions', [CatalogController::class, 'regions']);
    Route::get('plans', [CatalogController::class, 'plans']);
    Route::get('platform', PlatformController::class);
    Route::post('plan-requests', [PlanRequestController::class, 'store'])->middleware('throttle:5,10');
    Route::get('invitations/{token}', [InvitationController::class, 'preview'])->middleware('throttle:20,1');
    Route::get('customer-invites/{token}', [CustomerInviteController::class, 'show'])->middleware('throttle:20,1');
    Route::post('customer-invites/{token}/accept', [CustomerInviteController::class, 'accept'])->middleware('throttle:10,1');

    // The unsubscribe link in follow-up emails: a signed token, no sign-in.
    Route::get('unsubscribe', [UnsubscribeController::class, 'show'])->middleware('throttle:30,1');
    Route::post('unsubscribe', [UnsubscribeController::class, 'store'])->middleware('throttle:30,1');

    // The Trackr BD WordPress plugin: authenticated by a container API key, not a session.
    Route::get('plugin/container', [PluginController::class, 'container'])->middleware(['throttle:60,1', 'container_key']);
    Route::get('plugin/update', [PluginController::class, 'update'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'seen'])->group(function () {
        Route::get('me', MeController::class);
        Route::patch('me/preferences', [PreferencesController::class, 'update'])->middleware('throttle:30,1');
        // The mobile number for urgent SMS; PhoneVerifier limits how many codes can be requested.
        Route::post('me/phone', [PhoneController::class, 'store'])->middleware('throttle:20,1');
        Route::post('me/phone/confirm', [PhoneController::class, 'confirm'])->middleware('throttle:20,1');
        Route::delete('me/phone', [PhoneController::class, 'destroy']);
        Route::delete('me/intended-plan', [MeController::class, 'forgetIntendedPlan']);

        Route::apiResource('workspaces', WorkspaceController::class);
        Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch']);
        Route::get('workspaces/{workspace}/audit-logs', [WorkspaceController::class, 'auditLogs']);
        Route::get('workspaces/{workspace}/usage', UsageController::class)->middleware('throttle:60,1,usage');

        Route::controller(InvoiceController::class)->group(function () {
            Route::get('workspaces/{workspace}/transactions', 'index');
            Route::get('workspaces/{workspace}/billing', 'account');
            Route::get('workspaces/{workspace}/gateway-invoices', 'gatewayInvoices');
            Route::post('gateway-invoices/{invoice}/pay', 'payGatewayInvoice')->whereNumber('invoice')->middleware('throttle:10,1');
            Route::get('gateway-invoices/{invoice}/html', 'gatewayInvoiceHtml')->whereNumber('invoice')->middleware('throttle:30,1,invoice-doc');
            Route::get('gateway-invoices/{invoice}/pdf', 'gatewayInvoicePdf')->whereNumber('invoice')->middleware('throttle:30,1,invoice-doc');
            Route::patch('workspaces/{workspace}/billing-email', 'updateEmail')->middleware('throttle:10,1');
            Route::get('transactions/{transaction}/invoice', 'pdf')->whereNumber('transaction')->middleware('throttle:30,1');
        });

        Route::get('workspaces/{workspace}/members', [MemberController::class, 'index']);
        Route::patch('workspaces/{workspace}/members/{user}', [MemberController::class, 'update'])->middleware('not_suspended');
        Route::delete('workspaces/{workspace}/members/{user}', [MemberController::class, 'destroy'])->middleware('not_suspended');

        Route::get('workspaces/{workspace}/invitations', [InvitationController::class, 'index']);
        Route::post('workspaces/{workspace}/invitations', [InvitationController::class, 'store'])->middleware(['throttle:20,1', 'not_suspended']);
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid('invitation')->middleware('not_suspended');
        Route::post('invitations/{token}/accept', [InvitationController::class, 'accept']);

        Route::get('workspaces/{workspace}/containers', [ContainerController::class, 'index']);
        Route::post('workspaces/{workspace}/containers', [ContainerController::class, 'store'])->middleware('not_suspended');
        Route::get('containers/{container}', [ContainerController::class, 'show']);
        Route::patch('containers/{container}', [ContainerController::class, 'update'])->middleware('not_suspended');
        Route::delete('containers/{container}', [ContainerController::class, 'destroy'])->middleware('not_suspended');
        Route::put('containers/{container}/config', [ContainerController::class, 'updateConfig'])->middleware('not_suspended');
        Route::put('containers/{container}/web-gtm', [ContainerController::class, 'updateWebGtm'])->middleware('not_suspended');
        Route::put('containers/{container}/geo-headers', [ContainerController::class, 'updateGeoHeaders'])->middleware('not_suspended');
        Route::post('containers/{container}/pause', [ContainerLifecycleController::class, 'pause'])->middleware('not_suspended');
        Route::post('containers/{container}/resume', [ContainerLifecycleController::class, 'resume'])->middleware('not_suspended');
        Route::get('containers/{container}/region-options', [ContainerLifecycleController::class, 'regionOptions']);
        Route::post('containers/{container}/region', [ContainerLifecycleController::class, 'changeRegion'])->middleware(['throttle:6,1,region', 'not_suspended']);
        Route::patch('containers/{container}/setup', [ContainerController::class, 'setup']);
        Route::post('containers/{container}/api-key', [ContainerController::class, 'rotateApiKey'])->middleware('not_suspended');
        Route::get('containers/{container}/requests', [RequestLogController::class, 'index'])->middleware('throttle:60,1');

        // The account's plan: one subscription covers every container in the workspace.
        Route::controller(BillingController::class)->prefix('workspaces/{workspace}/plan')->group(function () {
            Route::get('/', 'show');
            Route::post('checkout', 'checkout')->middleware('throttle:20,1');
            Route::post('coupon', 'coupon')->middleware('throttle:10,1');
            Route::post('change', 'changePlan')->middleware('throttle:10,1');
            Route::post('cancel', 'cancel')->middleware('throttle:10,1');
            Route::post('resume', 'resume')->middleware('throttle:10,1');
            Route::get('payment-method-url', 'paymentMethodUrl')->middleware('throttle:20,1');
        });

        Route::get('containers/{container}/domains', [DomainController::class, 'index']);
        Route::post('containers/{container}/domains', [DomainController::class, 'store'])->middleware('not_suspended');
        Route::get('domains/{domain}', [DomainController::class, 'show']);
        Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->middleware('not_suspended');
        Route::get('domains/{domain}/records', [DomainController::class, 'records']);
        Route::get('domains/{domain}/checks', [DomainController::class, 'checks']);
        Route::post('domains/{domain}/verify', [DomainController::class, 'verify'])->middleware(['throttle:10,1', 'not_suspended']);
        Route::post('domains/{domain}/simulate-dns', [DomainController::class, 'simulateDns'])->middleware(['throttle:30,1', 'not_suspended']);
    });
});
