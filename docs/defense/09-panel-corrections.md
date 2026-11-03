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

## 8. Remaining follow-ups

- No open items remain from this correction round. Post-defense domain-API
  integration (issues #44-#49) is tracked separately and is not required for
  defense.
- Any further panel correction should be appended to this file with its phase,
  implementation and evidence.
