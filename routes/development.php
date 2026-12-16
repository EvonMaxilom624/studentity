<?php

use App\Infrastructure\Development\DevelopmentController;
use App\Infrastructure\Development\EnsureDevelopmentAccount;
use App\Infrastructure\Development\LocalProfileController;
use App\Infrastructure\Development\RequireLocalProfile;
use App\Infrastructure\Development\ReviewerDraftController;
use App\Infrastructure\Development\StudentFormPreview;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->prefix('api/v1/development')->group(function () {
    Route::middleware([RequireLocalProfile::class, EnsureDevelopmentAccount::class])->group(function () {
        Route::get('local-profile', [LocalProfileController::class, 'load']);
        Route::put('local-profile', [LocalProfileController::class, 'save']);
        Route::get('local-profile/history', [LocalProfileController::class, 'history']);
        Route::get('local-profile/revisions/{revision}', [LocalProfileController::class, 'revision']);
    });
    Route::post('login', [DevelopmentController::class, 'login']);
    Route::middleware(EnsureDevelopmentAccount::class)->group(function () {
        Route::get('me', [DevelopmentController::class, 'me']);
        Route::get('form-preview', StudentFormPreview::class);
        Route::get('identity', [DevelopmentController::class, 'identity']);
        Route::get('workspace', [ReviewerDraftController::class, 'load']);
        Route::put('workspace', [ReviewerDraftController::class, 'save']);
        Route::get('workspace/history', [ReviewerDraftController::class, 'history']);
        Route::get('workspace/revisions/{revision}', [ReviewerDraftController::class, 'revision']);
        Route::get('status', [DevelopmentController::class, 'status']);
        Route::delete('session', [DevelopmentController::class, 'logout']);
    });
});
