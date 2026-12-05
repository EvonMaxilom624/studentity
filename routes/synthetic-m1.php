<?php

use App\Http\Middleware\EnforceCurrentAuthorization;
use App\Infrastructure\SyntheticM1\RequireSyntheticRuntime;
use App\Infrastructure\SyntheticM1\ResolveSelf;
use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeController;
use App\Infrastructure\SyntheticM1\SyntheticNoticeController;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationController;
use App\Infrastructure\SyntheticM1\SyntheticSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(RequireSyntheticRuntime::class)->group(function (): void {
    Route::post('/auth/sessions/otp-challenges', [SyntheticAuthChallengeController::class, 'startLogin']);
    Route::post('/auth/sessions/otp-verifications', [SyntheticAuthChallengeController::class, 'login']);
    Route::post('/auth/password-reset-requests', [SyntheticAuthChallengeController::class, 'startReset']);
    Route::post('/auth/password-reset-completions', [SyntheticAuthChallengeController::class, 'reset']);
    Route::post('/auth/registrations', [SyntheticRegistrationController::class, 'start']);
    Route::post('/auth/email-verifications', [SyntheticRegistrationController::class, 'verify']);
    Route::post('/auth/sessions/password', [SyntheticSessionController::class, 'login'])->name('synthetic.m1.login');
    Route::delete('/auth/sessions/current', [SyntheticSessionController::class, 'logout'])->middleware('auth:sanctum')->name('synthetic.m1.logout');
    Route::middleware(['auth:sanctum', ResolveSelf::class, EnforceCurrentAuthorization::class.':account.read'])->group(function (): void {
        Route::post('/me/notice-acknowledgments', SyntheticNoticeController::class)->name('synthetic.m1.notices');
        Route::get('/me', [SyntheticSessionController::class, 'me'])->name('synthetic.m1.me');

    });
});
