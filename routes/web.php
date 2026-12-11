<?php

use App\Http\Controllers\Admin\AccountRequestController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CoreHrSyncController;
use App\Http\Controllers\Admin\FinanceOutboxController;
use App\Http\Controllers\Admin\FleetSyncController;
use App\Http\Controllers\Admin\Hr3SyncController;
use App\Http\Controllers\Admin\InsuranceController;
use App\Http\Controllers\Admin\PrivacyController;
use App\Http\Controllers\Admin\SupplyChainSyncController;
use App\Http\Controllers\Analytics\AnalyticsController;
use App\Http\Controllers\Archive\ArchiveCenterController;
use App\Http\Controllers\Auth\MfaSetupController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Billing\ServiceCatalogController;
use App\Http\Controllers\Claims\ClaimsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EMR\EmrController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // Public landing page for guests; signed-in users go straight to
    // their workspace (staff dashboard / patient portal) as before.
    if (auth('patient')->check()) {
        return redirect()->route('portal.dashboard');
    }

    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return view('landing');
});

// Issue #50 Secure Design — CSP violation report endpoint (report-uri for
// the report-only policy in ContentSecurityPolicy middleware).
Route::post('/csp-report', function (Request $request) {
    Log::warning('CSP violation report', ['report' => $request->getContent()]);

    return response()->noContent();
})->middleware('throttle:30,1')->name('csp.report');

// 'active' rejects Pending/Locked accounts even though they can log in;
// applied to every authenticated route below, before module-level RBAC.
// 'session.timeout' enforces User & Security > Idle Session Timeout.
// 'mfa.enrolled' enforces mandatory MFA: Admin registers user -> first
// login -> MFA setup (Profile Security tab) -> MFA verification
// (challenge) -> role permission check -> dashboard.
Route::middleware(['auth', 'verified', 'active', 'session.timeout', 'mfa.enrolled'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Archive Center — administered under Security & Administration
    // (sidebar + module gate), even though it reads records from every
    // module. Each module's own restore route stays the write path, so
    // eligibility is re-checked and a reason is required per record.
    Route::get('/archive-center', [ArchiveCenterController::class, 'index'])
        ->middleware('module:admin')->name('archive.center');

    // Live notification bell (polled JSON — same source as server-rendered bell).
    Route::get('/notifications/live', [NotificationController::class, 'live'])->name('notifications.live');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/appearance', [ProfileController::class, 'updateAppearance'])->name('profile.appearance.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // MFA enrollment lives in My Account > Security tab
    // (profile.partials.mfa-form) and is mandatory — unenrolled users are
    // pinned there by mfa.enrolled until they enable TOTP or email codes.
    Route::get('/mfa/setup', fn () => redirect()->route('profile.edit', ['tab' => 'security']))->name('mfa.setup');
    Route::post('/profile/mfa/totp', [MfaSetupController::class, 'setupTotp'])->middleware('throttle:10,1')->name('mfa.setup.totp');
    Route::post('/profile/mfa/totp/confirm', [MfaSetupController::class, 'confirmTotp'])->middleware('throttle:5,1')->name('mfa.setup.totp.confirm');
    Route::post('/profile/mfa/email/send', [MfaSetupController::class, 'sendEmailCode'])->middleware('throttle:5,1')->name('mfa.setup.email.send');
    Route::post('/profile/mfa/email/confirm', [MfaSetupController::class, 'confirmEmail'])->middleware('throttle:5,1')->name('mfa.setup.email.confirm');
    Route::post('/profile/mfa/recovery-codes/regenerate', [MfaSetupController::class, 'regenerateCodes'])->middleware('throttle:5,1')->name('mfa.recovery-codes.regenerate');
    Route::post('/profile/mfa/disable', [MfaSetupController::class, 'disable'])->middleware('throttle:5,1')->name('mfa.disable');

    // Electronic Medical Records — Physicians, Nurses, Admins
    Route::prefix('emr')->name('emr.')->middleware('module:emr')->group(function () {
        Route::get('patient-registry', [EmrController::class, 'patientRegistry'])->name('patient-registry');
        Route::get('patients/{patient}/summary', [EmrController::class, 'patientSummary'])->name('patients.summary');
        Route::post('patients', [EmrController::class, 'storePatient'])->name('patients.store');
        Route::put('patients/{patient}', [EmrController::class, 'updatePatient'])->name('patients.update');
        // Archive workflow — patients are NEVER hard-deleted (medical
        // retention): no force-delete route exists for this entity.
        Route::post('patients/{patient}/archive', [EmrController::class, 'archivePatient'])->name('patients.archive');
        Route::post('archive/patients/{patient}/restore', [EmrController::class, 'restorePatient'])->withTrashed()->name('patients.restore');
        Route::get('archive', [EmrController::class, 'archivedPatients'])->name('archive');
        Route::post('patients/import', [EmrController::class, 'importPatients'])->name('patients.import');
        Route::get('patient-records', [EmrController::class, 'patientRecords'])->name('patient-records');
        Route::post('patient-records/notes', [EmrController::class, 'storeNote'])->name('patient-records.notes.store');

        // Height and weight, from which BMI is derived rather than stored.
        Route::post('patients/{patient}/anthropometrics', [EmrController::class, 'updateAnthropometrics'])->name('patients.anthropometrics.update');
        Route::get('admission-history', [EmrController::class, 'admissionHistory'])->name('admission-history');
        Route::get('admission-history/export', [EmrController::class, 'exportAdmissionHistory'])->name('admission-history.export');
        Route::post('admissions', [EmrController::class, 'storeAdmission'])->name('admissions.store');
        Route::get('medical-history', [EmrController::class, 'medicalHistory'])->name('medical-history');
        Route::post('medical-history/conditions', [EmrController::class, 'storeCondition'])->name('medical-history.conditions.store');
        Route::post('medical-history/surgeries', [EmrController::class, 'storeSurgery'])->name('medical-history.surgeries.store');
        Route::post('medical-history/allergies', [EmrController::class, 'storeAllergy'])->name('medical-history.allergies.store');
        Route::post('medical-history/medications', [EmrController::class, 'storeMedication'])->name('medical-history.medications.store');
        Route::post('medical-history/immunizations', [EmrController::class, 'storeImmunization'])->name('medical-history.immunizations.store');
        Route::post('medical-history/family-history', [EmrController::class, 'storeFamilyHistory'])->name('medical-history.family-history.store');
        Route::post('medical-history/social-history', [EmrController::class, 'storeSocialHistory'])->name('medical-history.social-history.store');
        Route::post('medical-history/lifestyle', [EmrController::class, 'storeLifestyle'])->name('medical-history.lifestyle.store');
        Route::post('medical-history/notes', [EmrController::class, 'storeMedicalHistoryNote'])->name('medical-history.notes.store');
        Route::get('laboratory-results', [EmrController::class, 'laboratoryResults'])->name('laboratory-results');
        Route::get('laboratory-results/{labRequest}', [EmrController::class, 'showLabRequest'])->name('laboratory-results.show');
        Route::post('laboratory-results', [EmrController::class, 'storeLabRequest'])->name('laboratory-results.store');
        Route::post('laboratory-results/{labRequest}/results', [EmrController::class, 'storeLabResult'])->name('laboratory-results.results.store');
        Route::patch('laboratory-results/{labRequest}/status', [EmrController::class, 'updateLabRequestStatus'])->name('laboratory-results.status.update');
        Route::get('prescriptions', [EmrController::class, 'prescriptions'])->name('prescriptions');
        Route::get('prescriptions/{prescription}', [EmrController::class, 'showPrescription'])->name('prescriptions.show');
        Route::post('prescriptions', [EmrController::class, 'storePrescription'])->name('prescriptions.store');
        Route::patch('prescriptions/{prescription}/status', [EmrController::class, 'updatePrescriptionStatus'])->name('prescriptions.status.update');
        Route::get('appointments', [EmrController::class, 'appointments'])->name('appointments');
        Route::get('appointments/data', [EmrController::class, 'appointmentsData'])->name('appointments.data');
        Route::post('appointments', [EmrController::class, 'storeAppointment'])->name('appointments.store');
    });

    // Billing & Discharge — Billing Staff, Admins
    Route::prefix('billing')->name('billing.')->middleware('module:billing')->group(function () {
        Route::get('/', [BillingController::class, 'billing'])->name('billing');
        Route::get('/invoices/export', [BillingController::class, 'exportInvoices'])->name('invoices.export');
        Route::post('/invoices', [BillingController::class, 'storeInvoice'])->middleware('idempotency')->name('invoices.store');
        // Generate a bill from the chart. The same endpoint serves the Billing
        // page and the Discharge Clearance panel: BillGenerator::ensureDraft()
        // returns the stay's existing draft rather than making a second one, and
        // a unique index on invoices.open_draft_key is what enforces it.
        Route::post('/invoices/generate', [BillingController::class, 'generateBill'])->middleware('idempotency')->name('invoices.generate');
        Route::post('/invoices/{invoice}/regenerate', [BillingController::class, 'regenerateBill'])->middleware('idempotency')->name('invoices.regenerate');
        Route::put('/invoices/{invoice}', [BillingController::class, 'updateInvoice'])->middleware('idempotency')->name('invoices.update');
        // Finalize a reviewed draft: promotes it to a receivable. Requires
        // billing authority plus step-up MFA on the operator's own account.
        Route::post('/invoices/{invoice}/finalize', [BillingController::class, 'finalizeInvoice'])
            ->middleware(['throttle:15,1', 'idempotency'])->name('invoices.finalize');
        Route::get('/invoices/{invoice}', [BillingController::class, 'showInvoice'])->name('invoices.show');
        // Discard a superseded draft into the archive. Finalized invoices
        // leave through a controlled void; the stay's sole current draft
        // can never be discarded (ArchiveEligibility enforces both).
        Route::post('/invoices/{invoice}/discard', [BillingController::class, 'discardDraft'])->middleware('idempotency')->name('invoices.discard');
        // Running bill slip: read-only per-stay estimate for still-admitted
        // patients. Prices the chart through today; creates nothing.
        Route::get('/running-bill/{admission}/slip', [BillingController::class, 'runningBillSlip'])->name('running-bill.slip');
        // Issue #50 Secure Design — void requires supervisor PIN (throttled like login).
        // withDrafts so a void attempt on a draft reaches the controller and
        // gets an explanation, rather than 404ing on the draft scope.
        Route::post('/invoices/{invoice}/void', [BillingController::class, 'voidInvoice'])->middleware(['throttle:5,1', 'idempotency'])->name('invoices.void');
        // Archive workflow — invoices are archive-only (financial retention):
        // voided invoices are listed on the archive page; un-void requires
        // the same supervisor PIN + reason as voiding. No force-delete route.
        Route::get('/archive', [BillingController::class, 'archivedInvoices'])->name('archive');
        Route::post('/archive/invoices/{invoice}/restore', [BillingController::class, 'restoreInvoice'])->withTrashed()->middleware(['throttle:5,1', 'idempotency'])->name('invoices.restore');
        Route::get('/payments', [BillingController::class, 'payments'])->name('payments');
        Route::post('/payments', [BillingController::class, 'storePayment'])->middleware('idempotency')->name('payments.store');
        Route::post('/payments/{payment}/complete', [BillingController::class, 'completePayment'])->middleware('idempotency')->name('payments.complete');
        Route::post('/payments/{payment}/refund', [BillingController::class, 'refundPayment'])->middleware('idempotency')->name('payments.refund');
        Route::get('/payments/export', [BillingController::class, 'exportPayments'])->name('payments.export');
        // Insurance settlement: record an insurer's remittance against a
        // credit raised when the claim was approved.
        Route::post('/insurance-credits/{credit}/settle', [BillingController::class, 'recordInsurancePayment'])->middleware('idempotency')->name('insurance.settle');
        Route::get('/discharge-clearance', [BillingController::class, 'dischargeClearance'])->name('discharge-clearance');
        Route::post('/discharge-clearance', [BillingController::class, 'storeClearance'])->middleware('idempotency')->name('discharge-clearance.store');
        Route::post('/discharge-clearance/{clearance}/finalize', [BillingController::class, 'finalizeDischarge'])->middleware('idempotency')->name('discharge-clearance.finalize');
        Route::post('/discharge-clearance/{clearance}/notify', [BillingController::class, 'notifyClearancePatient'])->name('discharge-clearance.notify');
        // Issue #50 Secure Design — tracked checklist clear/reopen (idempotent: double-click safe).
        Route::post('/discharge-clearance/items/{item}/clear', [BillingController::class, 'clearChecklistItem'])->middleware('idempotency')->name('discharge-clearance.items.clear');
        Route::post('/discharge-clearance/items/{item}/reopen', [BillingController::class, 'reopenChecklistItem'])->middleware('idempotency')->name('discharge-clearance.items.reopen');
        Route::get('/receipts', [BillingController::class, 'receipts'])->name('receipts');
        Route::get('/receipts/export', [BillingController::class, 'exportReceipts'])->name('receipts.export');
        Route::get('/receipts/{payment}', [BillingController::class, 'showReceipt'])->name('receipts.show');
        Route::get('/billing-reports', [BillingController::class, 'billingReports'])->name('billing-reports');
        Route::get('/patient-ledger/{patient}', [BillingController::class, 'patientLedger'])->name('patient-ledger');
        Route::get('/statement-of-account/{patient}', [BillingController::class, 'statementOfAccount'])->name('statement-of-account');
        // Price list. Lives in the billing module, not System Settings, because
        // the officer who sees "this charge needs a price" is the one who has to
        // be able to price it.
        Route::get('/service-catalog', [ServiceCatalogController::class, 'index'])->name('service-catalog.index');
        Route::post('/service-catalog', [ServiceCatalogController::class, 'store'])->middleware('idempotency')->name('service-catalog.store');
        Route::put('/service-catalog/{catalogItem}', [ServiceCatalogController::class, 'update'])->middleware('idempotency')->name('service-catalog.update');
        Route::post('/service-catalog/{catalogItem}/toggle', [ServiceCatalogController::class, 'toggle'])->middleware('idempotency')->name('service-catalog.toggle');
    });

    // Insurance Claims — Claims Officers, Admins
    Route::prefix('claims')->name('claims.')->middleware('module:claims')->group(function () {
        Route::get('/', [ClaimsController::class, 'dashboard'])->name('dashboard');
        Route::get('/pending', [ClaimsController::class, 'pending'])->name('pending');
        Route::get('/approved', [ClaimsController::class, 'approved'])->name('approved');
        Route::get('/rejected', [ClaimsController::class, 'rejected'])->name('rejected');
        Route::get('/documents', [ClaimsController::class, 'documents'])->name('documents');
        Route::get('/documents/data', [ClaimsController::class, 'documentsData'])->name('documents.data');
        Route::get('/documents/{document}/download', [ClaimsController::class, 'downloadClaimDocument'])->name('documents.download');
        Route::post('/', [ClaimsController::class, 'storeClaim'])->name('store');
        // What this patient/admission has actually been billed, so the claim
        // form can suggest an amount instead of asking someone to invent one.
        Route::get('/claimable', [ClaimsController::class, 'claimable'])->name('claimable');
        Route::get('/export', [ClaimsController::class, 'exportClaims'])->name('export');
        Route::post('/documents', [ClaimsController::class, 'storeClaimDocument'])->name('documents.store');
        Route::get('/documents/export', [ClaimsController::class, 'exportDocuments'])->name('documents.export');
        Route::post('/documents/{document}/verify', [ClaimsController::class, 'verifyClaimDocument'])->name('documents.verify');
        Route::post('/{claim}/approve', [ClaimsController::class, 'approve'])->name('approve');
        Route::post('/{claim}/reject', [ClaimsController::class, 'reject'])->name('reject');
        Route::post('/{claim}/return', [ClaimsController::class, 'returnForRequirements'])->name('return');
        // Archive a duplicate or administratively-closed claim. Live claims
        // are never eligible; archiving an approved claim voids its credits.
        Route::post('/{claim}/archive', [ClaimsController::class, 'archiveClaim'])->name('archive');
        Route::post('/archive/{claim}/restore', [ClaimsController::class, 'restoreClaim'])->withTrashed()->name('restore');
        Route::get('/{claim}', [ClaimsController::class, 'show'])->name('show');
    });

    // Healthcare Analytics — Physicians, Billing Staff, Claims Officers, Admins
    Route::prefix('analytics')->name('analytics.')->middleware('module:analytics')->group(function () {
        Route::get('/executive', [AnalyticsController::class, 'executive'])->name('executive');
        Route::get('/patient', [AnalyticsController::class, 'patient'])->name('patient');
        Route::get('/financial', [AnalyticsController::class, 'financial'])->name('financial');
        Route::get('/operational', [AnalyticsController::class, 'operational'])->name('operational');
        Route::get('/data-quality', [AnalyticsController::class, 'dataQuality'])->name('data-quality');
        Route::get('/readmission', [AnalyticsController::class, 'readmission'])->name('readmission');
        Route::get('/reports', [AnalyticsController::class, 'reports'])->name('reports');
        // Both actions carry the operator's own login password: generating
        // extracts hospital data into a portable file and downloading takes
        // it out, so each needs re-authentication. Guessing is blunted by a
        // failure-counted lockout in the controller (correct passwords never
        // lock anyone out); the route throttle below is only a flood backstop.
        Route::post('/reports/generate', [AnalyticsController::class, 'generateReport'])->middleware('throttle:30,1')->name('reports.generate');
        Route::post('/reports/{report}/download', [AnalyticsController::class, 'downloadReport'])->middleware('throttle:30,1')->name('reports.download');
        Route::post('/reports/schedule', [AnalyticsController::class, 'storeSchedule'])->name('reports.schedule.store');
        Route::put('/reports/schedule/{schedule}', [AnalyticsController::class, 'updateSchedule'])->name('reports.schedule.update');
        // Archive workflow — soft delete + restore; force-delete is
        // System Administrator only (password + reason step-up, throttled).
        Route::post('/reports/schedule/{schedule}/archive', [AnalyticsController::class, 'archiveSchedule'])->name('reports.schedule.archive');
        Route::post('/archive/reports/schedule/{schedule}/restore', [AnalyticsController::class, 'restoreSchedule'])->withTrashed()->name('reports.schedule.restore');
        Route::delete('/archive/reports/schedule/{schedule}', [AnalyticsController::class, 'forceDeleteSchedule'])->withTrashed()->middleware('throttle:5,1')->name('reports.schedule.force-delete');
        Route::get('/archive', [AnalyticsController::class, 'archivedSchedules'])->name('archive');
        Route::patch('/reports/schedule/{schedule}/toggle', [AnalyticsController::class, 'toggleScheduleStatus'])->name('reports.schedule.toggle');
    });

    // Security & Administration — System/Hospital Administrators only
    Route::prefix('admin')->name('admin.')->middleware('module:admin')->group(function () {
        // Privacy & Data Protection: notices, consents, data-subject
        // requests, staff-only incident register, retention rules, and
        // portal account verification. Nothing here claims legal
        // compliance; periods and procedures require DPO validation.
        Route::get('/privacy', [PrivacyController::class, 'index'])->name('privacy.index');
        Route::get('/privacy/notices', [PrivacyController::class, 'notices'])->name('privacy.notices');
        Route::post('/privacy/notices', [PrivacyController::class, 'storeNotice'])->middleware('idempotency')->name('privacy.notices.store');
        Route::post('/privacy/notices/{notice}/toggle', [PrivacyController::class, 'toggleNotice'])->middleware('idempotency')->name('privacy.notices.toggle');
        Route::get('/privacy/consents', [PrivacyController::class, 'consents'])->name('privacy.consents');
        Route::post('/privacy/consents', [PrivacyController::class, 'storeConsent'])->middleware('idempotency')->name('privacy.consents.store');
        Route::get('/privacy/requests', [PrivacyController::class, 'dsr'])->name('privacy.requests');
        Route::get('/privacy/requests/{dsr}', [PrivacyController::class, 'showDsr'])->name('privacy.requests.show');
        Route::post('/privacy/requests/{dsr}', [PrivacyController::class, 'updateDsr'])->middleware('idempotency')->name('privacy.requests.update');
        Route::get('/privacy/incidents', [PrivacyController::class, 'incidents'])->name('privacy.incidents');
        Route::post('/privacy/incidents', [PrivacyController::class, 'storeIncident'])->middleware('idempotency')->name('privacy.incidents.store');
        Route::get('/privacy/incidents/{incident}', [PrivacyController::class, 'showIncident'])->name('privacy.incidents.show');
        Route::post('/privacy/incidents/{incident}', [PrivacyController::class, 'updateIncident'])->middleware('idempotency')->name('privacy.incidents.update');
        Route::post('/privacy/incidents/{incident}/notify', [PrivacyController::class, 'approveNotification'])->middleware('idempotency')->name('privacy.incidents.notify');
        Route::post('/privacy/notifications/{notification}/withdraw', [PrivacyController::class, 'withdrawNotification'])->middleware('idempotency')->name('privacy.notifications.withdraw');
        Route::get('/privacy/retention', [PrivacyController::class, 'retention'])->name('privacy.retention');
        Route::post('/privacy/retention', [PrivacyController::class, 'storeRetention'])->middleware('idempotency')->name('privacy.retention.store');
        Route::post('/privacy/retention/{policy}/sign', [PrivacyController::class, 'signRetention'])->middleware('idempotency')->name('privacy.retention.sign');
        Route::get('/privacy/accounts', [PrivacyController::class, 'accounts'])->name('privacy.accounts');
        Route::get('/privacy/patients/search', [PrivacyController::class, 'searchPatients'])->name('privacy.patients.search');
        Route::post('/privacy/accounts/{account}/link', [PrivacyController::class, 'linkAccount'])->middleware('idempotency')->name('privacy.accounts.link');
        Route::post('/privacy/accounts/{account}/lock', [PrivacyController::class, 'lockAccount'])->middleware('idempotency')->name('privacy.accounts.lock');
        Route::post('/privacy/accounts/{account}/unlock', [PrivacyController::class, 'unlockAccount'])->middleware('idempotency')->name('privacy.accounts.unlock');
        // FIN-CORE GL outbox: delivery status and audited manual re-queue.
        Route::get('/finance-outbox', [FinanceOutboxController::class, 'index'])->name('finance-outbox');
        Route::post('/finance-outbox/{outbox}/retry', [FinanceOutboxController::class, 'retry'])
            ->middleware('idempotency')
            ->name('finance-outbox.retry');
        Route::get('/data-quality', [AnalyticsController::class, 'dataQuality'])->name('data-quality');
        // HMO / insurer and coverage-package master data.
        Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index');
        Route::post('/insurance/providers', [InsuranceController::class, 'storeProvider'])->middleware('idempotency')->name('insurance.providers.store');
        Route::put('/insurance/providers/{provider}', [InsuranceController::class, 'updateProvider'])->middleware('idempotency')->name('insurance.providers.update');
        Route::post('/insurance/providers/{provider}/toggle', [InsuranceController::class, 'toggleProvider'])->middleware('idempotency')->name('insurance.providers.toggle');
        Route::post('/insurance/packages', [InsuranceController::class, 'storePackage'])->middleware('idempotency')->name('insurance.packages.store');
        Route::put('/insurance/packages/{package}', [InsuranceController::class, 'updatePackage'])->middleware('idempotency')->name('insurance.packages.update');
        Route::post('/insurance/packages/{package}/toggle', [InsuranceController::class, 'togglePackage'])->middleware('idempotency')->name('insurance.packages.toggle');
        Route::get('/users-roles', [AdminController::class, 'usersRoles'])->name('users-roles');
        // Partner account-creation requests (SPRS/IBMS/CoreHR) surface on the
        // Users & Roles sidebar; creation itself goes through users.store
        // (which marks the request Converted) — this only closes a request.
        Route::post('/account-requests/{accountRequest}/dismiss', [AccountRequestController::class, 'dismiss'])->name('account-requests.dismiss');
        // "Sync HR1" — pull new accounts from the HR1 (Core HR) database into
        // the pending-requests queue. Same service as `php artisan corehr:sync-accounts`.
        Route::post('/corehr/sync', [CoreHrSyncController::class, 'sync'])->name('corehr.sync');
        // "Sync LOG1" — pull new staff from Supply Chain into the same queue.
        Route::post('/supplychain/sync', [SupplyChainSyncController::class, 'sync'])->name('supplychain.sync');
        // "Sync HR3" — pull HR3 accounts into the same queue (also scheduled
        // every 5 minutes via `hr3:sync-users`, see routes/console.php).
        Route::post('/hr3/sync', [Hr3SyncController::class, 'sync'])->name('hr3.sync');
        // "Sync LOG2" — pull pending account requests from Fleet Management
        // into the same queue (same service as `fleet:sync-requests`).
        Route::post('/fleet/sync', [FleetSyncController::class, 'sync'])->name('fleet.sync');
        Route::get('/users-roles/data', [AdminController::class, 'usersRolesData'])->name('users-roles.data');
        Route::get('/users/check-availability', [AdminController::class, 'checkAvailability'])->name('users.check-availability');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
        Route::patch('/users/{user}/toggle-lock', [AdminController::class, 'toggleLock'])->name('users.toggle-lock');
        Route::delete('/users/{user}/mfa', [AdminController::class, 'resetMfa'])->name('users.mfa.reset');
        // Archive workflow — soft delete + restore; force-delete is
        // System Administrator only (password + reason step-up, throttled).
        Route::post('/users/{user}/archive', [AdminController::class, 'archiveUser'])->name('users.archive');
        Route::post('/archive/users/{user}/restore', [AdminController::class, 'restoreUser'])->withTrashed()->name('users.restore');
        Route::delete('/archive/users/{user}', [AdminController::class, 'forceDeleteUser'])->withTrashed()->middleware('throttle:5,1')->name('users.force-delete');
        Route::get('/archive', [AdminController::class, 'archivedUsers'])->name('archive');
        Route::get('/activity-logs', [AdminController::class, 'activityLogs'])->name('activity-logs');
        Route::get('/activity-logs/data', [AdminController::class, 'activityLogsData'])->name('activity-logs.data');
        Route::get('/system-settings', [AdminController::class, 'systemSettings'])->name('system-settings');
        Route::post('/system-settings', [AdminController::class, 'storeSystemSettings'])->name('system-settings.store');
        Route::get('/backup-restore', [AdminController::class, 'backupRestore'])->name('backup-restore');
        Route::post('/backup-restore/run', [AdminController::class, 'runBackup'])->name('backup-restore.run');
        Route::post('/backup-restore/{backup}/restore', [AdminController::class, 'restoreBackup'])->name('backup-restore.restore');
        Route::get('/backup-restore/{backup}/download', [AdminController::class, 'downloadBackup'])->name('backup-restore.download');

        // A decrypted copy of the dump. POST, not GET, and behind its own
        // step-up verification: this releases every patient record in plaintext,
        // which is a different order of act from handing over a ciphertext
        // nobody can read without the vaulted key.
        Route::post('/backup-restore/{backup}/export-readable', [AdminController::class, 'exportReadableBackup'])
            ->name('backup-restore.export-readable');
    });
});

require __DIR__.'/auth.php';
require __DIR__.'/portal.php';
