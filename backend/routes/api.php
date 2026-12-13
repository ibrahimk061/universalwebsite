<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

// All routes here are prefixed with /api/v1 (bootstrap/app.php).

Route::get('/health', HealthController::class)
    ->middleware('throttle:60,1')
    ->name('api.v1.health');
