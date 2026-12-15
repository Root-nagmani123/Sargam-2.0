<?php

use App\Http\Controllers\Admin\GyanActivationReportController;
use App\Http\Controllers\Gyan\GyanActivationController;
use Illuminate\Support\Facades\Route;

// ─────────────────────────────────────────────────────────────────────────────
// "Activate your Gyan account" — public, 404 unless GYAN_ACTIVATION_ENABLED=true.
// Per-username+IP lockout lives in GyanActivationService; this throttle caps
// raw request volume per IP.
// ─────────────────────────────────────────────────────────────────────────────

Route::get('gyan/activate', [GyanActivationController::class, 'show'])->name('gyan.activate');
Route::post('gyan/activate', [GyanActivationController::class, 'activate'])
    ->middleware('throttle:20,1')
    ->name('gyan.activate.submit');

// Super Admin report.
Route::middleware(['auth'])->get('admin/gyan-activations', [GyanActivationReportController::class, 'index'])
    ->name('admin.gyan.activations');
