<?php

use App\Http\Controllers\Api\Admin\AccountRequestController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Analytics\SummaryController;
use App\Http\Controllers\Api\Auth\TokenController;
use App\Http\Controllers\Api\Billing\InvoiceController;
use App\Http\Controllers\Api\Claims\ClaimController;
use App\Http\Controllers\Api\EMR\LabResultController;
use App\Http\Controllers\Api\EMR\PatientController;
use App\Http\Controllers\Api\Integration\EmployeeSyncController;
use App\Http\Controllers\Api\V1\EmrsIntegrationController;
use App\Http\Controllers\Api\V1\FinanceIntegrationController;
use App\Models\UserAccountRequest;
use Illuminate\Support\Facades\Route;

// Token issue/revoke — throttled separately from the general API limiter
// since login endpoints are the highest-value brute-force target.
Route::post('/token', [TokenController::class, 'store'])->middleware('throttle:10,1');

// Pre-auth email-code issuance for MFA-enrolled email-method API users
// (same credentials check; include the emailed code as mfa_code in /token).
Route::post('/mfa/send-code', [TokenController::class, 'sendCode'])->middleware('throttle:5,1');

// HR1 → HIMS employee sync — machine-to-machine push. Not a Sanctum route:
// the shared integration key (x-api-key / Bearer) is checked inside the
// controller before anything else. Creates pending account requests only.
Route::post('/employees/sync', [EmployeeSyncController::class, 'store'])
    ->middleware('throttle:30,1');

// PatientCare → HIMS (EMRS). Partner outbound Bearer token + Idempotency-Key,
// NOT a Sanctum user token. Opaque references only — no patient identity.
Route::prefix('v1/integrations/emrs')
    ->middleware(['integration.partner:emrs', 'throttle:60,1'])
    ->group(function () {
        Route::post('/encounters', [EmrsIntegrationController::class, 'encounter']);
        Route::post('/discharge-summaries', [EmrsIntegrationController::class, 'dischargeSummary']);
    });

// FIN-CORE → HIMS (reconciliation pull). Machine Bearer token verified inside
// the finance controller, no Sanctum user token and no browser session.
// Read-only; posting is the other direction and uses the outbox + job.
Route::prefix('v1/integrations/finance')
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('/billing-report', [FinanceIntegrationController::class, 'billingReport']);
    });

Route::middleware(['auth:sanctum', 'active'])->group(function () {

    Route::delete('/token', [TokenController::class, 'destroy']);

    // Partner account-creation requests (SPRS / IBMS / Core HR). Deliberately OUTSIDE
    // the module:admin group: a machine token needs only the
    // `account-requests:ingest` Sanctum ability, so a least-privilege
    // integration account can push requests but can never create, update
    // or lock user accounts — those stay System Administrator only. The
    // request becomes an account when an admin reviews it on Users & Roles.
    Route::post('/account-requests', [AccountRequestController::class, 'store'])
        ->middleware(['throttle:30,1', 'abilities:'.UserAccountRequest::ABILITY_INGEST]);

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

    // Users & Roles over the API — same Role Permission Matrix as the web
    // console. `module:admin` lets through only roles with admin access
    // (today that is System Administrator alone); the write endpoints
    // additionally enforce Full access inside the controllers, mirroring
    // AdminController exactly (FormRequests, forceFill guards, audit log).
    Route::prefix('admin')->middleware('module:admin')->group(function () {
        Route::get('/roles', [RoleController::class, 'index']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/toggle-lock', [UserController::class, 'toggleLock']);
    });
});
