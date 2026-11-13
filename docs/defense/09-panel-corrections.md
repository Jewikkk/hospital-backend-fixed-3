# Panel Corrections — Traceability

This file maps the post-defense correction list to the implementation and the
evidence the panel can check. It is intentionally a living document: items are
only marked **Done** when code, tests and documentation all agree.

## 1. User types (Done)

The panel asked for five user types. The system already had ten fine-grained
RBAC roles, so we kept those roles and added a grouping layer instead of
deleting permissions or breaking the permission matrix.

| User type (`users.user_type`) | Existing role(s) | Notes |
|---|---|---|
| `super_admin` | System Administrator | Full platform, security console, backup/restore |
| `admin` | Hospital Administrator | Hospital operations and finance, no security console |
| `staff` | Medical Records, Billing, Cashier/Finance, Claims, Department Head, Nurse, Data Analyst | Departmental operational access |
| `doctor` | Physician | Clinical records and orders; read-only finance/claims |
| `patient` | Patient portal account (`patient_accounts`) | Own records only, isolated portal guard |

Implementation:

- Migration: `database/migrations/2026_10_29_000001_add_user_type_to_users_table.php`
  adds and backfills `user_type`.
- Model: `app/Models/User.php` defines `USER_TYPES`, `ROLE_USER_TYPES`,
  `userTypeForRole()` and keeps `user_type` in step with `role` on save.
- Admin UI: `resources/views/pages/admin/partials/users-table.blade.php` shows
  the user type next to the detailed role.
- Server-side filter: `AdminController::usersRoles()` and
  `usersRolesData()` accept `user_type`.
- Tests: the existing `PermissionMatrixTest` still passes because the ten-role
  permission matrix is unchanged.

## 2. Department filtering (Done)

- `EmrController::patientRegistry()` accepts `?department=...` and matches
  patients through `admissions.department`, so the filter reflects actual
  clinical history rather than a guessed home department.
- `EmrController::admissionHistory()` accepts `?department=...` and filters the
  admission table directly.
- Both pages populate the dropdown from the `departments` table plus any
  department values already present on admissions.
- Test: `PatientSummarySyncTest::test_patient_registry_filters_by_department`.

## 3. Centralized patient summary (Done)

- Route: `GET /emr/patients/{patient}/summary` (name:
  `emr.patients.summary`).
- The same route returns JSON for the existing AJAX registry panel and HTML for
  a full page when the request is not JSON.
- Service: `app/Services/PatientSummaryService.php` aggregates demographics,
  admissions, latest vitals, conditions, allergies, medications, laboratory
  requests (including `requested_by` / requesting physician), prescriptions,
  notes, invoices/balance and insurance claims.
- Permission-aware: billing fields require `billing` module access and claims
  require `claims` module access, so the summary is not a side door around
  RBAC.
- View: `resources/views/pages/emr/patient-summary.blade.php`.
- Entry points: `Patient Summary` button on Patient Records and
  `Centralized Patient Summary` in the patient-list row menu.
- Tests: `PatientSummarySyncTest` covers the JSON contract, the HTML page and
  the department filter.

## 4. Already implemented before this correction round

These were checked in the existing codebase and do not need new features:

- Running bill / patient ledger / statement of account.
- Archive center and retention settings.
- Privacy consent, data-subject requests and DPA-oriented controls
  (`docs/privacy.md`).
- CSV and PDF report exports behind a password gate.
- MFA/OTP and login/verification flows.
- Analytics graphs and live readmission metrics.
- Billing categories and invoice/payment integrity checks.

## 5. Documentation-only clarifications (Done - Phase 4)

The following are deployment, platform and workflow clarifications rather than
new application features. Each item names the code or document the panel can
check.

- **Platform:** web-based responsive application (desktop, tablet and kiosk)
  built with Blade + Tailwind CSS + Vite. There is no native mobile app;
  responsive layouts are the supported access path. See README section 4 and
  `resources/views/layouts/`.
- **Development database:** SQLite (`database/database.sqlite`) for local
  development and CI. **Production database:** MySQL/MariaDB. The same
  migrations run on both; SQLite is only the dev default. See README sections
  4 and 6 and `config/database.php`.
- **Hosting:** PHP 8.3+ behind Nginx or Apache over HTTPS, with MySQL on
  localhost or a private network. TLS, HSTS, cookie and proxy settings are
  documented in `docs/deploy/tls.md`. Production boot fails closed when
  `APP_ENV=production` and the database user is `root`.
- **Laboratory release:** `LaboratoryRequest` moves through `Pending` ->
  `Processing` -> `Released` or `Cancelled`; `Released` and `Cancelled` are
  terminal and cannot be reopened. Results are recorded per parameter, and the
  requesting physician is stored on `laboratory_requests.requested_by` and
  shown in the centralized patient summary. See
  `EmrController::updateLabRequestStatus()` and `PatientSummaryService`.
- **Archiving:** archiving is soft-delete plus an append-only audit trail, not
  data destruction. Patients, invoices, claims, scheduled reports and users
  carry archive metadata (`archived_by`, `archive_reason`, `restored_at`,
  `restored_by`, `restore_reason`); `claims` gained soft deletes in the
  archive-center migration. `ArchiveEligibility` blocks archiving of active
  clinical or financial state (active admission, open clearance, outstanding
  balance, live claim, sole draft), with a restricted administrator override
  for patients only and a mandatory reason. Every archive/restore/discard is
  recorded in `archive_events` and `activity_logs`. See
  `app/Services/ArchiveEligibility.php`, `app/Services/ArchiveEvents.php`,
  `EmrController::archivePatient()` / `restorePatient()`, and the Archive
  Center routes.
- **Requesting-physician display:** the centralized patient summary aggregates
  laboratory requests with `requested_by`, so the requesting physician is visible
  alongside the result. See `app/Services/PatientSummaryService.php` and
  `resources/views/pages/emr/patient-summary.blade.php`.

## 6. Security time limits (Done - Phase 3)

- Idle session timeout now defaults to **3 minutes** for staff and the patient
  portal. Two minutes remains available as a stricter option.
- The General-tab "Session Timeout" and Security-tab "Idle Session Timeout"
  values are mirrored, so the number on screen is the number the middleware
  enforces.
- Email OTP expiry now defaults to **5 minutes**
  (`mfa_email_code_ttl`).
- Email-verification links now default to **2 minutes**
  (`email_verification_expire`) and are built with the current System Settings
  value at notification time.
- Defaults are centralized in `app/Services/SecuritySettings.php` so a fresh
  database, a pre-migration deploy, or an unreadable setting still fails closed
  to the short window.
- Data migration:
  `2026_10_29_000002_align_security_timeouts_with_panel.php` updates only the
  old defaults (2→3, 30→3, 10→5) and leaves custom values untouched.

- These windows, together with the encryption/audit/minimization controls, are
  now mapped to the **DPA (RA 10173) and HIPAA** frameworks in
  `docs/privacy.md` ("Compliance mapping" section) for the panel's
  benchmark question.

## 7. AI / readmission model clarification (Done - Phase 4)

- **No machine learning is used in the current system.** The readmission
  feature is `RI-Model v2.4.0-rule-based`: a transparent 0-100 weighted score
  built only from live rows in `patients`, `admissions`, `patients_conditions`
  and `patients_medications`. Every point is traceable to an input, and bands
  are `>=70 High`, `30-69 Medium`, `<30 Low`.
- **Outputs:** per-patient score, band, top factors, predicted date and
  recommended action; cohort feature importance; live precision/recall/F1/
  accuracy/specificity versus 30-day-gap ground truth. Metrics are recomputed
  from the database and are never placeholder percentages.
- **Auditability:** `ReadmissionRiskService::score()`, `featureImportance()`
  and `evaluate()` contain no trained weights or black-box inference. The
  model version is shown in the UI footer as `RI-Model v2.4.0-rule-based`.
- **Future work:** ML (for example logistic regression) is explicitly deferred
  until at least ~500 labeled 30-day outcomes exist, with follow-up and
  intervention tracking to measure prevented readmissions. See
  `docs/defense/06-model-card-readmission.md`, section 5.
- **Panel answer:** "ML ba yan?" -> No. The score is rule-based and fully
  auditable; ML is future work once enough labeled outcomes exist.

## 8. Billing / HMO / insurance expansion (Done)

The billing panel questions were: which insurer is paying, under which plan,
what does the plan cover, which primary-care programme is the patient in, and
why are some charges forced into the wrong category. The implementation keeps
every historical column intact and adds structured payer master data beside it.

**Data model**

- `database/migrations/2026_11_11_000001_create_insurance_providers_and_packages.php`
  creates `insurance_providers` (code, name, type `HMO` / `PhilHealth` /
  `Private` / `Government` / `Corporate`, contact details, active flag) and
  `insurance_packages` (provider, code, coverage type `Inpatient` /
  `Outpatient` / `Both`, coverage percentage, annual limit, room & board limit,
  deductible, copay percentage, primary-care gate). The same migration adds
  `patients.insurance_provider_id`, `patients.insurance_package_id`,
  `patients.policy_no` (encrypted at rest) and `patients.primary_care_program`.
- `database/migrations/2026_11_11_000002_link_claims_to_insurance_coverage.php`
  adds `claims.insurance_provider_id`, `claims.insurance_package_id`,
  `claims.policy_no` (encrypted) and a `claims.primary_care_program` snapshot.
  The snapshot is deliberate: moving a patient to a new programme next year
  must not rewrite what a claim said when it was adjudicated.

**Models and coverage rules**

- `app/Models/InsuranceProvider.php` and `app/Models/InsurancePackage.php`
  define the master data, scopes and relationships. The package quote is
  deterministic and explainable: deductible first, then the insurer's
  percentage, then the copay share, then the remaining annual limit. Every
  intermediate figure is returned, so a claims officer can show why a peso was
  or was not covered.
- `app/Services/InsuranceCoverageService.php` answers annual-limit usage from
  `amount_approved` on approved claims for the current calendar year and can
  quote a package for a patient, a claim or an outstanding bill.

**Admin UI**

- `Admin > Insurance & HMO` (`app/Http/Controllers/Admin/InsuranceController.php`,
  `resources/views/pages/admin/insurance.blade.php`) is the controlled write
  path for providers and packages, with create/edit/toggle and audit logging.

**Patient and claim linkage**

- The patient form tags primary-care programme (suggested list in
  `Patient::PRIMARY_CARE_PROGRAMS`, free text allowed for "Other") and links
  provider/package/policy. The registry can filter by programme and the
  patient summary shows provider/programme.
- The claim form (`resources/views/pages/claims/pending.blade.php`) selects a
  provider and package, pre-fills from the patient's current coverage, and the
  claimable endpoint returns a coverage suggestion capped by the outstanding
  bill. Claim detail shows provider/package/policy/programme and a coverage
  quote. The historical `claims.insurance_provider` string is still written so
  old rows, reports and API consumers do not break.
- `app/Http/Resources/ClaimResource.php` exposes structured provider/package
  and programme fields (the policy number is deliberately not exposed to the
  generic API).

**Expanded service categories**

- `ServiceCatalog::CATEGORIES` now includes `Consultation`, `Imaging`,
  `Procedure`, `Operating Room`, `Anesthesia`, `Dialysis` and `Others` alongside
  room & board, professional fee, laboratory, pharmacy and supplies. New units
  are `visit`, `session` and `study`. The seeder prices demo items in each
  expanded category.

**Tests and seed data**

- `tests/Feature/InsuranceCoverageTest.php`: admin CRUD/permissions, patient
  tagging and encrypted policy, programme filter, quote arithmetic, annual-limit
  usage, structured claim filing, provider/package mismatch refusal, patient
  coverage fallback and the claim-form coverage suggestion.
- `tests/Feature/ServiceCatalogTest.php` adds a priceable imaging row and
  asserts the expanded categories.
- `DatabaseSeeder::seedInsurance()` seeds PhilHealth and three HMOs with demo
  packages; seeded patients are tagged (every fifth patient stays self-pay) and
  seeded claims link to the structured rows.

## 9. Remaining follow-ups

- No open items remain from this correction round. Post-defense domain-API
  integration (issues #44-#49) is tracked separately and is not required for
  defense.
- Any further panel correction should be appended to this file with its phase,
  implementation and evidence.

## 10. Back-button session privacy after logout (Done - post-defense fix)

- **Finding:** after logging out, pressing the browser Back button could still
  re-render the last viewed panel from the browser's disk cache /
  back-forward cache (bfcache) - the browser serves the stored page without
  any request reaching the server, so the server-side login redirect never
  fires. Server-side logout (session invalidate + token regeneration) was
  already correct; the gap was purely in browser-side caching.
- **Fix, three independent layers:**
  1. `SecurityHeaders` middleware now marks **every web and API response**
     `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`
     (plus `Pragma: no-cache`) unless the endpoint set its own no-store
     policy (streaming downloads keep theirs). No authenticated page is
     stored by the browser anymore, so Back/Forward triggers a real request
     that the auth middleware can gate.
  2. Both logouts (staff `AuthenticatedSessionController::destroy` and
     portal `PortalAuthController::logout`) send
     `Clear-Site-Data: "cache"`, which wipes the origin's cached content in
     Chrome/Edge/Firefox the moment the logout response lands.
  3. New `public/assets/js/session-guard.js`, loaded by both the staff
     (`layouts/app.blade.php`) and patient-portal (`layouts/portal.blade.php`)
     layouts, reloads any page the back/forward cache restores
     (`pageshow` + `event.persisted` / `back_forward` navigation type).
     Chrome 117+ may still bfcache even `no-store` pages within a session,
     and Safari ignores `Clear-Site-Data` - the reload forces a real request,
     and a logged-out session lands on the login page.
- **Trade-off:** authenticated HTML/JSON is no longer cached by the browser
  (one extra request on Back/Forward). Static CSS/JS/images are served
  directly by Nginx with `vasset()` cache-busters and are unaffected.
- **Evidence:** `tests/Feature/CachePolicyTest.php` (6 tests) - no-store on
  the login page, an authenticated staff page and an authenticated API
  response; `Clear-Site-Data: "cache"` on both logouts; session-guard script
  present in both layouts. `BackupDownloadTest` confirms streaming downloads
  keep their own policy.
