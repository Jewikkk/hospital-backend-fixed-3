# HIMS — Administration, Finance & Healthcare Intelligence

> **Capstone Project — Hospital Information Management System (IHIMS) — Domain 7 of 8**
> Individual system for defense; domain-API cross-team integration deferred to **Post-Defense** via real domains (not localhost) — see [Milestone 1: Post-Defense - Integration Phase 2](https://github.com/Jewikkk/hospital-backend-fixed-3/milestone/1)

<p>
  <a href="https://laravel.com"><img src="https://img.shields.io/badge/Laravel-13.8-FF2D20?logo=laravel" alt="Laravel 13.8"></a>
  <a href="https://php.net"><img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php" alt="PHP 8.4"></a>
  <a href="https://github.com/Jewikkk/hospital-backend-fixed-3/actions/workflows/ci.yml"><img src="https://github.com/Jewikkk/hospital-backend-fixed-3/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://github.com/Jewikkk/hospital-backend-fixed-3"><img src="https://img.shields.io/badge/Repo-hospital--backend--fixed--3-0AA66A?logo=github" alt="Repo"></a>
  <a href="https://github.com/Jewikkk/hospital-backend-fixed-3/milestone/1"><img src="https://img.shields.io/badge/Milestone-Post--Defense--Phase--2-2563EB" alt="Milestone"></a>
  <a href="https://opensource.org/licenses/MIT"><img src="https://img.shields.io/badge/License-MIT-94A3B8" alt="MIT"></a>
</p>

## 1. About the System

This repository implements **ADMINISTRATION, FINANCE & HEALTHCARE INTELLIGENCE** — the administration and revenue-intelligence hub of the **Hospital Information Management System (IHIMS)**. It is **one of 8 domains** in the whole IHIMS map assigned across capstone teams.

As the hub, it **consumes** clinical and access events (patient registration, admissions, lab/pharmacy) and **produces** financial and governance artifacts (billed invoices, cleared discharges, adjudicated claims, executive analytics, audited access) — then posts to the enterprise Transaction Core (General Ledger) when integration is enabled.

Per prof advice (2026-09-02), **each team defends an individual system**; cross-team integration via **domain API** (e.g. `https://admin.hims.local/api/...` ↔ `https://sprs.hims.local/api/...`) is tracked for after defense.

## 2. Whole IHIMS Context — Where This Repo Fits

The IHIMS comprises 8 top-level domains (from the capstone map in Image 1). Teams own complementary domains; we own the last one.

| # | Domain (black header in map) | Sub-systems | Owner |
|---|---|---|---|
| 1 | **Human Resource Management System (HRMS / HCM)** | Recruitment & Onboarding (Applicant, Recruitment, Onboarding) · Core HR (HCM, ESS, Employee Records) · Workforce Management (Time & Attendance, Shift/Schedule, Timesheet, Leave, Workforce Analytics) · Performance & Development (Performance, Competency, Learning, Training, Succession, Social Recognition) · Payroll & Benefits | Other team |
| 2 | **Financial Management System (TRANSACTION CORE)** | General Ledger, AP, AR, Disbursement, Collection, Budget, Cash Management, Financial Reporting & Analytics, Tax Management | Team 2 (we **POST** journal entries to their GL) |
| 3 | **Supply Chain & Inventory Management** | SWS, Inventory Management, Procurement & Sourcing (PSM), Supplier/Vendor, Purchase Order, DTRS | Other team |
| 4 | **Fleet & Transportation Management** | FVM, VRDS, Driver/Trip Monitoring, Fuel, TCAO, Route Planning, Mobile Fleet Command App | Other team |
| 5 | **Patient Access & Care Coordination** | SPRS, ASS, TOCS, EERTS, **IBMS** | Team 5 — **SPRS → our EMRS**, **IBMS → our BDMS** |
| 6 | **Diagnostics, Treatment & Clinical Services** | LIS, RIS, **PMS**, SORS, DNMS | Team 6 — **LIS→EMRS**, **PMS→EMRS+BDMS** |
| 7 | **ADMINISTRATION, FINANCE & HEALTHCARE INTELLIGENCE** | **EMRS, BDMS, HICS, HADS, SAS** | **This repo (you)** |
| 8 | — | — | — |

## 3. What We Build — 5 Modules

| Module | Acronym | Purpose | Key Routes | Key Tables | Status |
|---|---|---|---|---|---|
| **Electronic Medical Records System** | **EMRS** | Master longitudinal patient record | `GET/POST /emr/*` 18 routes `routes/web.php:28` · `GET /api/emr/patients` `routes/api.php:18` | `patients`, `patients_conditions/allergies/surgeries/family_history/immunizations/medications`, `vital_signs`, `admissions`, `patient_notes` `database/migrations/2026_08_09_000002_create_patients_tables.php:11` · `laboratory_requests/results`, `prescriptions` `2026_08_09_000005_create_labs_prescriptions_tables.php:11` | ✅ Done |
| **Billing and Discharge Management System** | **BDMS** | Revenue cycle + discharge | ` /billing/*` 16 routes `routes/web.php:60` · `GET /api/billing/invoices` `routes/api.php:23` | `invoices`, `invoice_items`, `payments`, `discharge_clearances`, `financials` `2026_08_09_000003_create_admissions_billing_tables.php:11` | ✅ Done |
| **HMO and Insurance Claims System** | **HICS** | Claims lifecycle vs PhilHealth/HMO, insurer/package master data | ` /claims/*` 13 routes `routes/web.php:80` · `GET /api/claims/claims` `routes/api.php:28` | `claims`, `claim_documents`, `insurance_providers`, `insurance_packages` `2026_08_09_000004_create_claims_tables.php:11` | ✅ Done |
| **Healthcare Analytics and Dashboard System** | **HADS** | Executive / Financial / Operational / Readmission + reports | ` /analytics/*` 9 routes `routes/web.php:96` · `GET /api/analytics/executive` `routes/api.php:33` | `reports`, `scheduled_reports`, aggregates over above `2026_08_09_000006_create_administration_tables.php:46` | ✅ Done |
| **Security and Administration System** | **SAS** | RBAC, audit, backup, settings | ` /admin/*` 8 routes `routes/web.php:112` · `GET /api/admin/roles` · `GET/POST /api/admin/users` · `GET/PUT/PATCH /api/admin/users/{user}` · `PATCH /api/admin/users/{user}/toggle-lock` · `POST /api/account-requests` (SPRS/IBMS/CoreHR ingest, `partner:token`) · account-create → Core HR outbound sync (`queue job + corehr:repush`) · HR1 DB → pending-requests sync (`corehr:sync-accounts` + Sync HR1 page button) · HR3 both-ways account sync (`hr3:sync-users` scheduler every 5 min + Sync HR3 page button, queue push + `hr3:repush`, phase-1 scoped to HR3 System Administrator, pulled accounts monitor-only in HIMS) `routes/api.php:49` | `users`, `activity_logs`, `settings`, `backup_history/schedules`, `departments`, `user_account_requests` `2026_08_09_000006_create_administration_tables.php:11` | ✅ Done |

Views: `resources/views/pages/{emr,billing,claims,analytics,admin}` + `resources/views/pages/dashboard/index.blade.php`.

Detailed controller map: `app/Http/Controllers/EMR/EmrController.php:30` · `Billing/BillingController.php:19` · `Claims/ClaimsController.php` · `Analytics/AnalyticsController.php:21` · `Admin/AdminController.php:24` · `Api/EMR/PatientController.php` · `Api/Billing/InvoiceController.php` · `Api/Claims/ClaimController.php` · `Api/Analytics/SummaryController.php` · `Api/Admin/UserController.php` · `Api/Admin/RoleController.php`.

Users & Roles token-API integration guide (local testing): `docs/integration/users-roles-api.md`.

## 4. Tech Stack

| Layer | Choice | Source |
|---|---|---|
| Framework | **Laravel 13.8** | `composer.json:10` `laravel/framework` |
| Language | **PHP 8.4** (lock requires ≥8.4.1 via symfony 8.1; local dev runs 8.5) | `composer.json:9` |
| Auth | **Laravel Sanctum 4** `HasApiTokens` + Breeze 2.4 (session + token) | `composer.json:11` `laravel/sanctum`, `app/Models/User.php:26` |
| DB (dev) | **SQLite** `database/database.sqlite` · (prod: MySQL) | `composer.json:64`, `config/database.php` |
| Frontend | **Blade + Tailwind CSS + Vite** | `package.json`, `tailwind.config.js`, `vite.config.js` |
| Platform | **Web-based** responsive application (desktop, tablet, kiosk); no native mobile app | Blade layout + CSS |
| Deployment | Dev: local SQLite; production: MySQL/MariaDB + PHP 8.4+ + Nginx/Apache over HTTPS | `docs/deploy/` |
| Tooling | Pint, Pail, PaO, PHPUnit 12, Faker, Mockery | `composer.json:14` |

## 5. Architecture

```
Browser / kiosk ──HTTPS──>  Laravel (Blade + Vite)
                              ├─ routes/web.php:19  auth, verified, active, session.timeout
                              ├─ routes/api.php:14  auth:sanctum, active, module:emr|billing|claims|analytics|admin
                              ├─ Middleware: EnsureUserIsActive, EnsureUserCanAccessModule, EnsureSessionTimeout
                              ├─ Controllers: EMR / Billing / Claims / Analytics / Admin / Api/*
                              ├─ Services: PasswordPolicy, (Post-Defense: SprsPatientSyncService, IbmsAdmissionSyncService, GlPostingService)
                              └─ Models → 16 migrations → SQLite/MySQL

Peer domain (Post-Defense):
  SPRS https://sprs.hims.local/api  ──POST /api/emr/patients/sync──> admin.hims.local (this repo, server)
  IBMS https://ibms.hims.local/api  ──POST /api/billing/admissions/sync──> admin (server) ──POST /api/beds/release──> IBMS (client)
  admin ──POST https://finance.hims.local/api/gl/journal-entries──> FIN-CORE GL (client)
```

**RBAC Matrix** — 10 roles × 5 modules (`app/Models/User.php:46` `PERMISSIONS`):

| Role | emr | billing | claims | analytics | admin |
|---|---|---|---|---|---|
| System Administrator | FULL | FULL | FULL | FULL | FULL |
| Hospital Administrator | FULL | FULL | FULL | FULL | NONE |
| Medical Records Officer | FULL | READ | READ | READ | NONE |
| Billing Officer | READ | FULL | READ | READ | NONE |
| Cashier / Finance Officer | READ | FULL | READ | READ | NONE |
| Claims Officer | READ | READ | FULL | READ | NONE |
| Department Head | READ | READ | NONE | FULL | NONE |
| Physician | FULL | NONE | READ | READ | NONE |
| Nurse | FULL | READ | NONE | NONE | NONE |
| Data Analyst | READ | READ | NONE | FULL | NONE |
| Unassigned (self-reg) | NONE | NONE | NONE | NONE | NONE |

Checked via `User::moduleAccess()` `app/Models/User.php:122` → `canAccessModule()` `User.php:131` → `middleware('module:...')`.

**Panel-requested user types** — the ten permission roles above roll up into five hospital-facing user types (`users.user_type`):

| User type | Maps from | Purpose |
|---|---|---|
| **Super Admin** | System Administrator | Full platform, security console, backup/restore |
| **Admin** | Hospital Administrator | Hospital operations and finance, no security console |
| **Staff** | Medical Records, Billing, Cashier, Claims, Department Head, Nurse, Data Analyst | Departmental operational access |
| **Doctor** | Physician | Clinical records, orders, read-only finance/claims |
| **Patient** | Patient portal account (`patient_accounts`) | Own records only, isolated portal guard |

`user_type` is a grouping layer, not a replacement for the detailed RBAC matrix; `User::userTypeForRole()` keeps it in step with `role` on every save.

## 6. Database — 16+ Migrations

| Migration | Tables |
|---|---|
| `0001_01_01_000000_create_users_table.php` | `users`, `sessions` |
| `0001_01_01_000001_create_cache_table.php` | `cache` |
| `0001_01_01_000002_create_jobs_table.php` | `jobs` |
| `2026_08_09_000001_add_profile_fields_to_users_table.php` | `users.emp_id`, `department`, `role`, `status`, `mfa`, `last_login_at` |\n| `2026_10_29_000001_add_user_type_to_users_table.php` | `users.user_type` (Super Admin / Admin / Staff / Doctor / Patient) |
| `2026_10_29_000002_align_security_timeouts_with_panel.php` | settings defaults: 3-minute idle session, 5-minute OTP, 2-minute verification link |
| `2026_11_11_000001_create_insurance_providers_and_packages.php` | `insurance_providers`, `insurance_packages`, patient provider/package/policy/primary-care-programme linkage |
| `2026_11_11_000002_link_claims_to_insurance_coverage.php` | `claims` provider/package IDs, policy and primary-care snapshot |
| `2026_08_09_000002_create_patients_tables.php:11` | `patients`, `patients_conditions`, `patients_allergies`, `patients_surgeries`, `patients_family_history`, `patients_immunizations`, `patients_medications`, `vital_signs` |
| `2026_08_09_000003_create_admissions_billing_tables.php:11` | `admissions`, `financials`, `invoices`, `invoice_items`, `payments`, `discharge_clearances` |
| `2026_08_09_000004_create_claims_tables.php:11` | `claims`, `claim_documents` |
| `2026_08_09_000005_create_labs_prescriptions_tables.php:11` | `laboratory_requests`, `laboratory_results`, `prescriptions`, `prescription_items` |
| `2026_08_09_000006_create_administration_tables.php:11` | `activity_logs`, `backup_schedules`, `backup_history`, `reports`, `scheduled_reports`, `settings` |
| `2026_08_10_000000_rename_method_to_payment_method_in_payments_table.php` | `payments.method → payment_method` |
| `2026_08_12_000000_create_personal_access_tokens_table.php` | `personal_access_tokens` |
| `2026_08_12_000001_fix_unsafe_user_role_status_defaults.php` | guard `role`/`status` defaults |
| `2026_08_19_000000_create_appointments_table.php` | `appointments` |
| `2026_08_19_000001_create_patients_notes_table.php` | `patient_notes` |
| `2026_08_26_000001_add_file_path_to_claim_documents_table.php` | `claim_documents.file_path` |
| `2026_08_31_000001_create_patient_social_histories_and_lifestyles_tables.php` | `patient_social_histories`, `patient_lifestyles` |

Cross-team FKs remain local lookups by `patient_no` / `admission_no` while integration is deferred; no direct cross-DB FKs.

## 7. Progress — Where We Are (Live)

### ✅ Done (defense-ready, individual system)

- Full CRUD + search/filter/pagination for Patient List, Medical History, Lab Requests, Prescriptions, Admissions, Invoices/Payments/Receipts, Discharge Clearances, Claims (pending/approved/rejected + documents), Analytics (executive/patient/financial/operational/readmission + report scheduling), Admin (Users & Roles, Activity Logs, System Settings, Backup/Restore)
- **Department-based filtering** on Patient List and Admission History (patients are matched through their actual admissions, so the filter reflects clinical history rather than a guessed home department)
- **Centralized Patient Summary** (`GET /emr/patients/{patient}/summary`) aggregating demographics, admissions, vitals, conditions, allergies, medications, labs (including requesting physician), prescriptions, notes, invoices/balance and claims; module-sensitive so billing/claims data only appears for users with those permissions
- **Insurance / HMO master data and coverage packages**: Admin > Insurance & HMO manages insurers, packages, coverage %, deductible, copay and annual limits; patients are tagged with provider/package/policy/primary-care programme; claims link to the selected provider and package (the historical free-text provider column is retained) and the claim form suggests what the package would cover. Price-list categories now include consultation, imaging, procedures, operating room, anesthesia, dialysis and others.
- RBAC + `active` + `session.timeout` guards `routes/web.php:19` + `app/Http/Middleware/` + `PasswordPolicy` `app/Services/PasswordPolicy.php`
- Panel security windows: 3-minute idle session default (2-minute strict option), 5-minute email OTP default, 2-minute email-verification links; all configurable in Admin > System Settings and centralized in `app/Services/SecuritySettings.php`
- Audit trail `activity_logs` on every mutation (`logPatientActivity` `EmrController.php:165`, `logBillingActivity` `BillingController.php:911`)
- Financial ledger `patientLedger()` `BillingController.php:21` + `statementOfAccount()` `BillingController.php:76` + `avgCollectionDays` proxy `BillingController.php:212`
- Chart data wired to real aggregates (not hardcoded) — `AnalyticsController.php:89,180,238,320,389` + `BillingController.php:233,248` etc.
- ~71 routes, 16 tables, 30+ Blade pages (`resources/views/pages/`)
- **Panel clarifications documented:** platform is a web-based responsive
  application with no native mobile app; development uses SQLite and
  production uses MySQL/MariaDB; hosting is PHP 8.4+ behind Nginx/Apache over
  HTTPS (`docs/deploy/tls.md`); laboratory requests move through
  `Pending -> Processing -> Released/Cancelled`, with `Released` and
  `Cancelled` terminal; archiving is soft-delete plus an append-only audit
  trail, not data destruction; the readmission model is rule-based and
  auditable, with ML explicitly deferred

### ⏳ Deferred to Post-Defense (domain-API integration, tracked)

> Per prof: cross-team integration uses **real domains, not localhost** — prepared but not required for defense. All contracts spec'd, issues opened, milestone created.

**Milestone:** [Post-Defense - Integration Phase 2](https://github.com/Jewikkk/hospital-backend-fixed-3/milestone/1) — **Epic [#43](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/43)**

| Issue | Contract | Status |
|---|---|---|
| [#44](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/44) | Domain config & HTTPS — `APP_URL`, Sanctum, CORS, TrustProxies | 🔲 OPEN |
| [#45](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/45) | `SPRS → EMRS` `POST https://admin.hims.local/api/emr/patients/sync` (idempotent `source_patient_no`) | 🔲 OPEN |
| [#46](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/46) | `IBMS → BDMS` `POST https://admin.hims.local/api/billing/admissions/sync` + `POST https://ibms.hims.local/api/beds/release` callback | 🔲 OPEN |
| [#47](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/47) | `BDMS → FIN-CORE GL` `POST https://finance.hims.local/api/gl/journal-entries` (outbox + `PostGlEntryJob` retry) | 🔧 Implemented, flag off — see [contract](docs/integration/finance-core-gl.md); awaiting partner domain/COA |
| [#48](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/48) | Cross-cutting: idempotency, machine auth (`personal_access_tokens`), audit, retry, health | 🔲 OPEN |
| [#49](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/49) | Docs: OpenAPI-lite + Postman `hims.local` env + contract tests | 🔲 OPEN |

Replace `hims.local` placeholders with real FQDNs (e.g. `*.onrender.com` / tunnel) when teams publish domains. See Epic #43 bodies for full request/response payloads and file change inventories.

Recent merges: `739fcca` summary active sync, `bd0001f` lab graphs DOM fix, `7fbcc09` persist active across leave/return.

## 8. Quick Start

```bash
# 1. Clone & install
git clone https://github.com/Jewikkk/hospital-backend-fixed-3.git
cd hospital-backend-fixed-3
composer install
npm install

# 2. Env & key
copy .env.example .env   # or: php -r "file_exists('.env') || copy('.env.example','.env');"
php artisan key:generate

# 3. DB & build (SQLite dev)
php artisan migrate --force   # creates database/database.sqlite if missing
npm run build

# 3a. Optional: demo dataset (12 dummy users, 15 patients, 47 admissions,
#     10 invoices, 47 payments, 13 claims). All 12 dummy accounts share
#     the password "password". MFA enforcement is OFF in the seed so every
#     login reaches the app directly - see DatabaseSeeder for why.
#     The seeder is not idempotent; always use migrate:fresh.
# php artisan migrate:fresh --seed

# 4. Run (dev — four panes: server + queue + pail + vite)
composer dev
# -> php artisan serve        (http://127.0.0.1:8000)
# -> php artisan queue:listen --tries=1
# -> php artisan pail
# -> npm run dev

# or manual
php artisan serve
php artisan queue:listen

# 5. Tests
composer test   # php artisan test
php artisan config:clear

# 6. Seeded logins (only after running the seeder in 3a)
#
#   Real account (yours) - a real mailbox, MFA pre-enrolled via email codes.
#   Address and password come from REAL_ADMIN_EMAIL / REAL_ADMIN_PASSWORD
#   in .env; the seeder skips this account entirely if the email is blank.
#
#   Demo accounts - fictional, on the undeliverable hospital.com domain,
#   all sharing the password "password":
#     admin@hospital.com      System Administrator
#     jane.smith@hospital.com Billing Officer
#     ana.lopez@hospital.com  Claims Officer
#
#   Michael Tan is seeded 'Locked' on purpose to demonstrate account state —
#   use Grace Villanueva (analyst.demo@hospital.com) for the Data Analyst role.
#
# The real admin is enrolled but NOT gated, so you can always get in even if
# the mailer is misconfigured. To require an email code for admins, set
# mfa_required_admins = 1 in System Settings > Security.
```

`.env` essentials for defense (single-DB mode): `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=sqlite`, `SESSION_DRIVER=database`. For post-defense domain phase, add `SPRS_API_URL`, `IBMS_API_URL`, `GL_API_URL`, `SANCTUM_STATEFUL_DOMAINS` — see [#44](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/44).

## 9. Roles & Access — Quick Reference

Unassigned users land as `role=Unassigned, status=Pending` via `RegisteredUserController` and cannot access any module until a System Administrator promotes them in `Admin → Users & Roles` `AdminController.php:57`. Last System Administrator guard `AdminController.php:342,378,403` prevents lockout.

Middleware stack order matters: `auth` → `verified` → `active` (`EnsureUserIsActive`) → `session.timeout` → `module:...` (`EnsureUserCanAccessModule`).

## 10. Roadmap

- [x] **Pre-defense:** 5 modules, 71 routes, RBAC, audit, ledger, analytics — done.
- [x] **Issue #50 Secure Design:** checklist blocks finalize, void+PIN (throttle+idempotency, soft-delete, reversal), idempotency on billing mutates + checklist clear/reopen, atomic sequences (`billing_sequences` + `P-/INV-/RCPT-/CLM-`), dept + care-team scoping (`InvoicePolicy::scopeViewable`, READ = own dept OR `admission.attending_physician`), CSP Report-Only (per policy), PII encrypted/hidden/masked + export audit, IP fail-closed + CIDR + API coverage via `module` middleware, `TRUSTED_PROXIES` pinned. Checklist overwrite + audit log is the approved tradeoff (no history table).
- [x] **Panel correction round:** user types, department filtering, centralized summary, security windows, rule-based readmission clarity, archiving/lab-release/platform documentation, and billing/HMO/insurance expansion (`docs/defense/09-panel-corrections.md`).
- [ ] **Post-defense Phase 1:** Domain config ([#44](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/44)) + `SPRS → EMRS` ([#45](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/45)).
- [ ] **Phase 2:** `IBMS → BDMS` admission + bed-release ([#46](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/46)) + `BDMS → GL` ([#47](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/47)).
- [ ] **Phase 3:** Cross-cutting + docs ([#48](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/48), [#49](https://github.com/Jewikkk/hospital-backend-fixed-3/issues/49)) + swap `hims.local` for real domains.

## 11. Links

- Repo: `https://github.com/Jewikkk/hospital-backend-fixed-3`
- Milestone (integration tracker): `https://github.com/Jewikkk/hospital-backend-fixed-3/milestone/1`
- Epic: `https://github.com/Jewikkk/hospital-backend-fixed-3/issues/43`
- Laravel docs: `https://laravel.com/docs` · Laracasts: `https://laracasts.com` · Laravel Boost: `https://laravel.com/docs/ai`

## 12. License

MIT — see `https://opensource.org/licenses/MIT`. Upstream Laravel framework is © Taylor Otwell and contributors.
