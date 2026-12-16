<?php

use App\Http\Middleware\EnforceCurrentAuthorization;
use App\Infrastructure\SyntheticM1\LocalFirstPasswordController;
use App\Infrastructure\SyntheticM1\LocalRoleAccounts;
use App\Infrastructure\SyntheticM1\RequireLocalRoleAccounts;
use App\Infrastructure\SyntheticM1\RequireSyntheticRuntime;
use App\Infrastructure\SyntheticM1\ResolveSelf;
use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeController;
use App\Infrastructure\SyntheticM1\SyntheticIdentityController;
use App\Infrastructure\SyntheticM1\SyntheticNoticeController;
use App\Infrastructure\SyntheticM1\SyntheticPrivilegedRecoveryController;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryController;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryReconciliationController;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationController;
use App\Infrastructure\SyntheticM1\SyntheticSessionController;
use App\Infrastructure\SyntheticM1\SyntheticStaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(RequireSyntheticRuntime::class)->group(function (): void {
    Route::get('/local-test/config', function () {
        return response()->json(['scope' => 'local-test-only', 'roles' => array_map(fn ($role) => ['role' => $role, 'alias' => LocalRoleAccounts::alias($role)], array_keys(LocalRoleAccounts::ROLES))])->header('Cache-Control', 'no-store');
    })->middleware(RequireLocalRoleAccounts::class);
    Route::post('/local-test/first-password', LocalFirstPasswordController::class)
        ->middleware(RequireLocalRoleAccounts::class);
    Route::post('/auth/lost-email-recovery-reconciliations', [SyntheticRecoveryReconciliationController::class, 'lostEmail']);
    Route::post('/auth/privileged-recovery-reconciliations', [SyntheticRecoveryReconciliationController::class, 'privileged']);
    Route::post('/identity/recovery-cases/{caseId}/email-challenges', [SyntheticRecoveryController::class, 'startEmail'])->middleware('auth:sanctum');
    Route::post('/identity/recovery-cases/{caseId}/email-verifications', [SyntheticRecoveryController::class, 'confirmEmail'])->middleware('auth:sanctum');
    Route::post('/auth/lost-email-recovery-completions', [SyntheticRecoveryController::class, 'complete']);
    Route::post('/admin/recovery-cases/{caseId}/custodian-approvals', [SyntheticPrivilegedRecoveryController::class, 'approve']);
    Route::post('/auth/privileged-recovery-enrollments', [SyntheticPrivilegedRecoveryController::class, 'begin']);
    Route::post('/auth/privileged-recovery-completions', [SyntheticPrivilegedRecoveryController::class, 'complete']);
    Route::post('/identity/recovery-cases', [SyntheticRecoveryController::class, 'request'])->middleware('auth:sanctum');
    Route::post('/admin/recovery-cases/{caseId}/decisions', [SyntheticRecoveryController::class, 'decide'])->middleware('auth:sanctum');
    Route::post('/auth/coordinator-invitation-acceptances', [SyntheticStaffController::class, 'accept']);
    Route::get('/admin/duplicate-cases', [SyntheticIdentityController::class, 'cases'])->middleware('auth:sanctum');
    Route::post('/admin/duplicate-cases/{caseId}/preview', [SyntheticIdentityController::class, 'preview'])->middleware('auth:sanctum');
    Route::post('/admin/duplicate-cases/{caseId}/decisions', [SyntheticIdentityController::class, 'decide'])->middleware('auth:sanctum');
    Route::get('/students/{studentId}', [SyntheticIdentityController::class, 'read'])->middleware('auth:sanctum');
    Route::post('/students/{studentId}/identity-verifications', [SyntheticIdentityController::class, 'verify'])->middleware('auth:sanctum');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/me/mfa-enrollments', [SyntheticStaffController::class, 'startEnrollment']);
        Route::post('/me/mfa-enrollments/{enrollmentId}/confirm', [SyntheticStaffController::class, 'confirmEnrollment']);
        Route::post('/auth/sessions/mfa-verifications', [SyntheticStaffController::class, 'verify']);
        Route::post('/admin/coordinator-invitations', [SyntheticStaffController::class, 'invite']);
        Route::post('/admin/role-grants/{grantId}/revoke', [SyntheticStaffController::class, 'revoke']);
    });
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
