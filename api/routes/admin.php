<?php

use App\Http\Controllers\Admin\AuditLogAdminController;
use App\Http\Controllers\Admin\ContainerAdminController;
use App\Http\Controllers\Admin\CouponAdminController;
use App\Http\Controllers\Admin\CustomerAdminController;
use App\Http\Controllers\Admin\CustomerInviteAdminController;
use App\Http\Controllers\Admin\DomainAdminController;
use App\Http\Controllers\Admin\FollowUpTextAdminController;
use App\Http\Controllers\Admin\GatewayBillingAdminController;
use App\Http\Controllers\Admin\InvoiceAdminController;
use App\Http\Controllers\Admin\NotificationAdminController;
use App\Http\Controllers\Admin\OverviewAdminController;
use App\Http\Controllers\Admin\PaymentGatewayAdminController;
use App\Http\Controllers\Admin\PlanAdminController;
use App\Http\Controllers\Admin\PlanRequestAdminController;
use App\Http\Controllers\Admin\RegionAdminController;
use App\Http\Controllers\Admin\SettingsAdminController;
use App\Http\Controllers\Admin\SubscriptionAdminController;
use App\Http\Controllers\Admin\UserAdminController;
use Illuminate\Support\Facades\Route;

// Mounted at /api/v1/admin behind auth:sanctum, admin, throttle:120,1 (bootstrap/app.php).

Route::get('ping', fn () => ['ok' => true]);
Route::get('overview', OverviewAdminController::class);
Route::get('audit', AuditLogAdminController::class);
Route::get('regions', RegionAdminController::class);

Route::controller(UserAdminController::class)->prefix('users')->group(function () {
    Route::get('/', 'index');
    Route::get('{user}', 'show');
    Route::patch('{user}', 'update');
    Route::post('{user}/admin', 'setAdmin');
    Route::post('{user}/reset-2fa', 'resetTwoFactor');
    Route::post('{user}/disable', 'disable');
    Route::post('{user}/enable', 'enable');
    Route::post('{user}/password-reset', 'sendPasswordReset')->middleware('throttle:6,1,admin-email');
    Route::post('{user}/verification-email', 'resendVerification')->middleware('throttle:6,1,admin-email');
    Route::post('{user}/verify', 'verify');
});

Route::controller(CustomerAdminController::class)->prefix('customers')->group(function () {
    Route::post('{workspace}/comp', 'comp');
    Route::delete('{workspace}/comp', 'removeComp');
    Route::put('{workspace}/limits', 'limits');
    Route::get('/', 'index');
    Route::get('{workspace}', 'show');
    Route::patch('{workspace}', 'update');
    Route::post('{workspace}/suspend', 'suspend');
    Route::post('{workspace}/unsuspend', 'unsuspend');
    Route::delete('{workspace}', 'destroy');
    Route::get('{workspace}/activity', 'activity');
});

Route::controller(ContainerAdminController::class)->prefix('containers')->group(function () {
    Route::get('/', 'index');
    Route::get('{container}', 'show');
    Route::post('{container}/pause', 'pause');
    Route::post('{container}/resume', 'resume');
    Route::post('{container}/disable', 'disable');
    Route::delete('{container}', 'destroy');
    Route::put('{container}/limits', 'limits');
});

Route::controller(DomainAdminController::class)->prefix('domains')->group(function () {
    Route::get('/', 'index');
    Route::post('{domain}/check', 'check');
});

Route::get('settings', [SettingsAdminController::class, 'index']);
Route::patch('settings', [SettingsAdminController::class, 'update']);
Route::post('settings/paddle/sync', [SettingsAdminController::class, 'paddleSync'])->middleware('throttle:6,1');
Route::post('settings/test-email', [SettingsAdminController::class, 'testEmail'])->middleware('throttle:10,1');

Route::controller(FollowUpTextAdminController::class)->prefix('followup-texts')->group(function () {
    Route::get('/', 'index');
    Route::put('{key}/{locale}', 'update');
    Route::delete('{key}/{locale}', 'destroy');
    Route::post('{key}/{locale}/preview', 'preview')->middleware('throttle:60,1');
});

Route::controller(NotificationAdminController::class)->prefix('notifications')->group(function () {
    Route::get('/', 'index');
    Route::post('channels', 'store');
    Route::patch('channels/{channel}', 'update');
    Route::delete('channels/{channel}', 'destroy');
    Route::post('channels/{channel}/test', 'test')->middleware('throttle:10,1');
    Route::put('routes', 'routes');
    Route::get('deliveries', 'deliveries');
    Route::post('deliveries/{delivery}/resend', 'resend');
});

Route::controller(PaymentGatewayAdminController::class)->prefix('payment-gateways')->group(function () {
    Route::get('/', 'index');
    Route::patch('{key}', 'update');
    Route::put('{key}/credentials', 'credentials')->middleware('throttle:30,1');
    Route::delete('{key}', 'destroy');
    Route::post('{key}/test', 'test')->middleware('throttle:6,1');
});
Route::get('gateway-subscriptions', [GatewayBillingAdminController::class, 'subscriptions']);
Route::get('gateway-invoices', [GatewayBillingAdminController::class, 'invoices']);
Route::get('gateway-invoices/{invoice}/html', [GatewayBillingAdminController::class, 'invoiceHtml'])->whereNumber('invoice');
Route::get('gateway-invoices/{invoice}/pdf', [GatewayBillingAdminController::class, 'invoicePdf'])->whereNumber('invoice')->middleware('throttle:30,1,admin-pdf');

Route::controller(PlanAdminController::class)->prefix('plans')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::post('sync', 'syncAll');
    Route::get('{plan}', 'show');
    Route::patch('{plan}', 'update');
    Route::delete('{plan}', 'destroy');
    Route::put('{plan}/prices/{interval}', 'setPrice');
    Route::post('{plan}/retire', 'retire');
    Route::post('{plan}/unretire', 'unretire');
    Route::post('{plan}/sync', 'sync');
    Route::post('{plan}/offers', 'offer');
    Route::delete('{plan}/offers/{workspace}', 'withdraw');
});

Route::controller(CustomerInviteAdminController::class)->prefix('customer-invites')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:20,1,admin-email');
    Route::post('{customerInvite}/resend', 'resend')->whereUuid('customerInvite')->middleware('throttle:6,1,admin-email');
});

Route::controller(PlanRequestAdminController::class)->prefix('plan-requests')->group(function () {
    Route::get('/', 'index');
    Route::patch('{planRequest}', 'update');
    Route::delete('{planRequest}', 'destroy');
});

Route::controller(CouponAdminController::class)->prefix('coupons')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('{coupon}', 'show');
    Route::put('{coupon}', 'update');
    Route::delete('{coupon}', 'destroy');
});

Route::controller(SubscriptionAdminController::class)->prefix('subscriptions')->group(function () {
    Route::get('/', 'index');
    Route::post('{subscription}/change-plan', 'changePlan');
    Route::post('{subscription}/cancel', 'cancel');
    Route::post('{subscription}/pause', 'pause');
    Route::post('{subscription}/resume', 'resume');
});

Route::controller(InvoiceAdminController::class)->prefix('invoices')->group(function () {
    Route::get('/', 'index');
    Route::post('manual', 'manual')->middleware('throttle:20,1');
    Route::get('{transaction}', 'show')->whereNumber('transaction');
    Route::get('{transaction}/pdf', 'pdf')->whereNumber('transaction');
    Route::post('{transaction}/refund', 'refund')->whereNumber('transaction')->middleware('throttle:20,1');
});
