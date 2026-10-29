<?php

use App\Http\Controllers\Portal\PortalAuthController;
use App\Http\Controllers\Portal\PortalController;
use Illuminate\Support\Facades\Route;

/*
 * Patient Portal — separate access area on the same domain.
 *
 * Everything here authenticates against the `patient` guard
 * (PatientAccount rows) and never touches staff sessions: a portal login
 * cannot satisfy a staff `auth`/`module:*` gate and vice versa. Record
 * pages additionally require a verified, Active, staff-linked account
 * (portal.linked) plus per-row ownership checks in the controllers.
 */

// Guest portal auth (throttled like staff auth-flood: loose per-IP).
Route::middleware('portal.guest')->group(function () {
    Route::get('/portal/register', [PortalAuthController::class, 'showRegister'])->name('portal.register');
    Route::post('/portal/register', [PortalAuthController::class, 'register'])->middleware('throttle:auth-flood');
    Route::get('/portal/login', [PortalAuthController::class, 'showLogin'])->name('portal.login');
    Route::post('/portal/login', [PortalAuthController::class, 'login'])->middleware('throttle:auth-flood');
    Route::get('/portal/forgot-password', [PortalAuthController::class, 'showForgotPassword'])->name('portal.password.request');
    Route::post('/portal/forgot-password', [PortalAuthController::class, 'sendResetLink'])->middleware('throttle:auth-flood')->name('portal.password.email');
    Route::get('/portal/reset-password/{token}', [PortalAuthController::class, 'showResetPassword'])->name('portal.password.reset');
    Route::post('/portal/reset-password', [PortalAuthController::class, 'resetPassword'])->middleware('throttle:auth-flood')->name('portal.password.store');
});

// Signed email verification (patient guard).
Route::get('/portal/verify-email/{id}/{hash}', [PortalAuthController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->name('portal.verification.verify');

// Authenticated portal area.
Route::middleware(['portal.auth:patient', 'portal.active', 'portal.timeout'])->group(function () {
    Route::post('/portal/logout', [PortalAuthController::class, 'logout'])->name('portal.logout');

    // Waiting room: reachable while Pending/unlinked so no one is locked
    // out of an explanation of their own status.
    Route::get('/portal/pending', [PortalController::class, 'pending'])->name('portal.pending');

    Route::get('/portal/verify-email', [PortalAuthController::class, 'verificationNotice'])->name('portal.verification.notice');
    Route::post('/portal/verify-email/resend', [PortalAuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')->name('portal.verification.send');

    // Record area: verified email + Active + staff-linked account.
    Route::middleware(['portal.verified', 'portal.linked'])->group(function () {
        Route::get('/portal', [PortalController::class, 'dashboard'])->name('portal.dashboard');
        Route::get('/portal/records', [PortalController::class, 'records'])->name('portal.records');
        Route::get('/portal/records/{admission}', [PortalController::class, 'showAdmission'])->name('portal.records.show');
        Route::get('/portal/labs', [PortalController::class, 'labs'])->name('portal.labs');
        Route::get('/portal/labs/{lab}', [PortalController::class, 'showLab'])->name('portal.labs.show');
        Route::get('/portal/prescriptions', [PortalController::class, 'prescriptions'])->name('portal.prescriptions');
        Route::get('/portal/prescriptions/{prescription}', [PortalController::class, 'showPrescription'])->name('portal.prescriptions.show');
        Route::get('/portal/billing', [PortalController::class, 'billing'])->name('portal.billing');
        Route::get('/portal/billing/{invoice}', [PortalController::class, 'showInvoice'])->name('portal.billing.show');
        Route::get('/portal/notifications', [PortalController::class, 'notifications'])->name('portal.notifications');
        Route::get('/portal/requests', [PortalController::class, 'requests'])->name('portal.requests');
        Route::post('/portal/requests', [PortalController::class, 'storeRequest'])->middleware('idempotency')->name('portal.requests.store');
        Route::get('/portal/requests/{dsr}', [PortalController::class, 'showRequest'])->name('portal.requests.show');
        Route::post('/portal/requests/{dsr}/withdraw', [PortalController::class, 'withdrawRequest'])->middleware('idempotency')->name('portal.requests.withdraw');
        Route::get('/portal/security', [PortalController::class, 'security'])->name('portal.security');
        Route::post('/portal/security/password', [PortalController::class, 'updatePassword'])->name('portal.security.password');
        Route::get('/portal/access-history', [PortalController::class, 'accessHistory'])->name('portal.access-history');
    });
});
