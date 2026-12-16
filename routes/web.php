<?php

use App\Infrastructure\SyntheticM1\LocalRoleAccounts;
use Illuminate\Support\Facades\Route;

// M0: safe, synthetic-only foundation endpoints. NO authentication, student, documents,
// certificates or other business endpoints are enabled by this overlay.
Route::get('/m0/health', fn () => response()->json([
    'status' => 'ok',
    'phase' => 'M0',
    'mode' => 'synthetic-only',
]))->name('m0.health');

Route::get('/', fn () => view(config('development.enabled') === true ? 'development-app' : (LocalRoleAccounts::enabled() ? 'studentity-m1' : (config('synthetic_demo.enabled') === true ? 'student-demo' : 'studentity-m0'))));
Route::view('/preview', 'studentity-m0');

// M1: synthetic auth & identity console (IAM-01â€¦IAM-05). Only mounts when the synthetic
// M1 routes are registered; otherwise the console renders an inert "runtime unavailable" block.
Route::view('/synthetic/m1', 'studentity-m1');

// Working local student demonstration, preserving both existing previews.
Route::redirect('/demo', '/');
Route::redirect('/demo/start', '/');
