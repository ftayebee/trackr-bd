<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ContainerController;
use App\Http\Controllers\Api\DomainController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('regions', [CatalogController::class, 'regions']);
    Route::get('plans', [CatalogController::class, 'plans']);
    Route::get('invitations/{token}', [InvitationController::class, 'preview'])->middleware('throttle:20,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', MeController::class);

        Route::apiResource('workspaces', WorkspaceController::class);
        Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch']);
        Route::get('workspaces/{workspace}/audit-logs', [WorkspaceController::class, 'auditLogs']);

        Route::get('workspaces/{workspace}/members', [MemberController::class, 'index']);
        Route::patch('workspaces/{workspace}/members/{user}', [MemberController::class, 'update']);
        Route::delete('workspaces/{workspace}/members/{user}', [MemberController::class, 'destroy']);

        Route::get('workspaces/{workspace}/invitations', [InvitationController::class, 'index']);
        Route::post('workspaces/{workspace}/invitations', [InvitationController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid('invitation');
        Route::post('invitations/{token}/accept', [InvitationController::class, 'accept']);

        Route::get('workspaces/{workspace}/containers', [ContainerController::class, 'index']);
        Route::post('workspaces/{workspace}/containers', [ContainerController::class, 'store']);
        Route::get('containers/{container}', [ContainerController::class, 'show']);
        Route::patch('containers/{container}', [ContainerController::class, 'update']);
        Route::delete('containers/{container}', [ContainerController::class, 'destroy']);
        Route::put('containers/{container}/config', [ContainerController::class, 'updateConfig']);
        Route::post('containers/{container}/api-key', [ContainerController::class, 'rotateApiKey']);

        Route::get('containers/{container}/domains', [DomainController::class, 'index']);
        Route::post('containers/{container}/domains', [DomainController::class, 'store']);
        Route::get('domains/{domain}', [DomainController::class, 'show']);
        Route::delete('domains/{domain}', [DomainController::class, 'destroy']);
        Route::get('domains/{domain}/records', [DomainController::class, 'records']);
        Route::get('domains/{domain}/checks', [DomainController::class, 'checks']);
        Route::post('domains/{domain}/verify', [DomainController::class, 'verify'])->middleware('throttle:10,1');
        Route::post('domains/{domain}/simulate-dns', [DomainController::class, 'simulateDns'])->middleware('throttle:30,1');
    });
});
