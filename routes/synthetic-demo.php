<?php

use App\Infrastructure\SyntheticDemo\DemoController;
use App\Infrastructure\SyntheticDemo\RequireStudentDemo;
use App\Infrastructure\SyntheticM1\RequireSyntheticRuntime;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/demo')->middleware([RequireSyntheticRuntime::class, RequireStudentDemo::class])->group(function (): void {
    Route::get('/bootstrap', [DemoController::class, 'bootstrap']);
    Route::post('/registrations', [DemoController::class, 'register']);
    Route::get('/verification-code', [DemoController::class, 'code']);
    Route::post('/verify', [DemoController::class, 'verify']);
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/workspace', [DemoController::class, 'workspace']);
        Route::put('/draft', [DemoController::class, 'save']);
    });
});
