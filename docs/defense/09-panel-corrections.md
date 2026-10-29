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

## 5. Documentation-only clarifications

The following are deployment/operations clarifications rather than application
features:

- Platform: web-based responsive application; no native mobile app.
- Development DB: SQLite. Production DB: MySQL/MariaDB.
- Hosting: PHP 8.3+ behind Nginx/Apache over HTTPS; see `docs/deploy/`.
- Laboratory release/archiving and requesting-physician display are covered by
  the existing lab workflow and the summary page above.

## 6. Security time limits (Done — Phase 3)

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

## 7. Remaining follow-ups

- Keep the readmission model rule-based and auditable; document that ML is
  future work once enough labeled 30-day outcomes exist.
- Continue mapping any further panel corrections into this file as they are
  implemented.
