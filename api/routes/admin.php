<?php

use App\Http\Controllers\Admin\CustomerAdminController;
use App\Http\Controllers\Admin\UserAdminController;
use Illuminate\Support\Facades\Route;

// Mounted at /api/v1/admin behind auth:sanctum, admin, throttle:120,1 (bootstrap/app.php).

Route::get('ping', fn () => ['ok' => true]);

Route::controller(UserAdminController::class)->prefix('users')->group(function () {
    Route::get('/', 'index');
    Route::get('{user}', 'show');
    Route::patch('{user}', 'update');
    Route::post('{user}/admin', 'setAdmin');
    Route::post('{user}/reset-2fa', 'resetTwoFactor');
    Route::post('{user}/disable', 'disable');
    Route::post('{user}/enable', 'enable');
    Route::post('{user}/password-reset', 'sendPasswordReset');
});

Route::controller(CustomerAdminController::class)->prefix('customers')->group(function () {
    Route::get('/', 'index');
    Route::get('{workspace}', 'show');
    Route::patch('{workspace}', 'update');
    Route::post('{workspace}/suspend', 'suspend');
    Route::post('{workspace}/unsuspend', 'unsuspend');
    Route::delete('{workspace}', 'destroy');
    Route::get('{workspace}/activity', 'activity');
});
