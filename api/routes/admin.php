<?php

use Illuminate\Support\Facades\Route;

// Mounted at /api/v1/admin behind auth:sanctum, admin, throttle:120,1 (bootstrap/app.php).

Route::get('ping', fn () => ['ok' => true]);
