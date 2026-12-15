<?php

use App\Infrastructure\Development\DevelopmentController;
use App\Infrastructure\Development\EnsureDevelopmentAccount;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->prefix('api/v1/development')->group(function () {
    Route::post('login', [DevelopmentController::class, 'login']);
    Route::middleware(EnsureDevelopmentAccount::class)->group(function () {
        Route::get('me', [DevelopmentController::class, 'me']);
        Route::get('status', [DevelopmentController::class, 'status']);
        Route::delete('session', [DevelopmentController::class, 'logout']);
    });
});
