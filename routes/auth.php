<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Every POST below is protected by `throttle:auth-flood` - a deliberately
    // loose, per-IP guard defined in AppServiceProvider, sized so a shift change
    // where the whole ward signs in at once cannot lock itself out.
    //
    // It used to be throttle:5,1, which counted successful logins as well as
    // failed ones, keyed on the shared hospital IP, and answered the sixth
    // login of the minute with a bare "429 Too Many Requests" page.
    //
    // Guessing protection lives with the account it is guessing, not with the
    // IP: see App\Http\Requests\Auth\LoginRequest (email + IP,
    // max_login_attempts, trans('auth.throttle')) and
    // MfaChallengeController::verify (pending user + IP, seconds remaining).
    // Do not tighten auth-flood without reading those first.

    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth-flood');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-flood');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:auth-flood')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-flood')
        ->name('password.store');

    // MFA challenge (second login step for enrolled users). Session holds
    // only mfa:pending_user_id — the user is logged out until they verify.
    Route::get('mfa/challenge', [MfaChallengeController::class, 'show'])
        ->name('mfa.challenge');

    Route::post('mfa/challenge', [MfaChallengeController::class, 'verify'])
        ->middleware('throttle:auth-flood')
        ->name('mfa.challenge.verify');

    Route::post('mfa/challenge/send-code', [MfaChallengeController::class, 'sendCode'])
        ->middleware('throttle:auth-flood')
        ->name('mfa.challenge.send-code');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
