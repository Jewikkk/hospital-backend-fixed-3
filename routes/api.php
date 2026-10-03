<?php

use App\Http\Controllers\Api\Analytics\SummaryController;
use App\Http\Controllers\Api\Auth\TokenController;
use App\Http\Controllers\Api\Billing\InvoiceController;
use App\Http\Controllers\Api\Claims\ClaimController;
use App\Http\Controllers\Api\EMR\LabResultController;
use App\Http\Controllers\Api\EMR\PatientController;
use Illuminate\Support\Facades\Route;

// Token issue/revoke — throttled separately from the general API limiter
// since login endpoints are the highest-value brute-force target.
Route::post('/token', [TokenController::class, 'store'])->middleware('throttle:10,1');

// Pre-auth email-code issuance for MFA-enrolled email-method API users
// (same credentials check; include the emailed code as mfa_code in /token).
Route::post('/mfa/send-code', [TokenController::class, 'sendCode'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'active'])->group(function () {

    Route::delete('/token', [TokenController::class, 'destroy']);

    Route::prefix('emr')->middleware('module:emr')->group(function () {
        Route::get('/patients', [PatientController::class, 'index']);
        Route::get('/patients/{patient}', [PatientController::class, 'show']);

        // Laboratory results arrive from the laboratory system, so this is the
        // write path. There is deliberately no form on the request screen: a
        // result is either reported by the lab or it is not there.
        Route::get('/lab-requests/{labRequest}/results', [LabResultController::class, 'index']);
        Route::post('/lab-requests/{labRequest}/results', [LabResultController::class, 'store']);
    });

    Route::prefix('billing')->middleware('module:billing')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
    });

    Route::prefix('claims')->middleware('module:claims')->group(function () {
        Route::get('/claims', [ClaimController::class, 'index']);
        Route::get('/claims/{claim}', [ClaimController::class, 'show']);
    });

    Route::prefix('analytics')->middleware('module:analytics')->group(function () {
        Route::get('/executive', [SummaryController::class, 'executive']);
    });
});
