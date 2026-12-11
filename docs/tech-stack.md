# Tech Stack — Verification & Usage Documentation

**System:** HIMS (Hospital Information Management System) — *Administration, Finance & Healthcare Intelligence* domain (this repo: `hospital-backend-fixed-3`, Laravel + Blade + MySQL).

**Scope of this document:** every item in your supplied `TECH-STACK` list, checked against the actual code in this repository, with (a) whether it is **really implemented**, (b) **where** it lives, and (c) **its purpose / how it is used** in the system.

---

## 1. How this was verified (method)

Nothing below is taken on faith from the list or the README. Each claim was checked by direct inspection of this repo:

- `composer.json` + `composer.lock` — PHP framework & package dependencies actually required (Laravel **13.25.0** installed, constraint `^13.8`; **laravel/breeze 2.4.2**; **laravel/sanctum 4.3.3**; **barryvdh/laravel-dompdf 3.1.2**; PHP `^8.4`).
- `package.json` + `package-lock.json` — frontend build deps actually declared (Tailwind, Alpine.js, Vite; **Bootstrap is not an npm package here**).
- `config/*.php`, `bootstrap/app.php`, `.env`, `.env.example`, `.env.production.example` — drivers, guards, third-party credentials (only key **names** checked; no secret values read or copied).
- `routes/*.php` (`web.php`, `api.php`, `portal.php`, `auth.php`, `console.php`) and `app/Http/{Controllers,Middleware,Requests}` — real route registration and middleware.
- `resources/views/**`, `resources/css`, `resources/js`, `public/**` — real HTML/Blade, CSS, JS actually loaded by layouts.
- `app/Services/*`, `app/Console/Commands/*`, `app/Jobs/*` — outbound/inbound integrations and business logic.
- `docs/**`, `README.md`, `.github/workflows/ci.yml`, `.git` remote — deployment, integration contracts, CI.
- **Keyword sweep** (case-insensitive, excluding `vendor/`, `.git`, `node_modules`) for: `zapier`, `gemini`, `generativelanguage`, `GoogleGenerativeAI`, `google maps`, `maps.googleapis`, `zoom.us`, `zoom api`, `vercel`, `laragon`, `bootstrap`, `postman`, `google`, `sanctum`, `passport`, `socialite`. The **app itself** was booted: `php artisan route:list` → **250 routes** (PHP 8.5.7 CLI present).

### Verdict legend

- ✅ **Implemented** — code/config/dependency present **and wired up**; purpose documented.
- ✅ (scaffold) — installed + generated code committed; it is a *development tool* whose output ships in the repo.
- ⚠️ **Tool / process, not app code** — cannot be "implemented inside" the system; verified what is verifiable in-repo.
- ❌ **Not implemented** — no code, config, key, dependency, route, or doc reference found anywhere in this repo.
- ➕ **Present but not in your list** — see §6.

### One honest caveat

I can only verify what exists **in this repository**. Things that live *outside* code — whether you personally click "commit" with **GitHub Desktop**, whether a **Postman** collection sits on your machine, whether a server actually has **Laragon**/**HostForge**/**Vercel** configured, or any secrets in your real `.env` — cannot be proven from the repo. Those are marked accordingly. I did **not** read or reproduce any secret values from `.env`.

---

## 2. Verdict summary (every item in your list)

| # | Listed technology | Verdict | Where / evidence | Purpose in this system |
|---|---|---|---|---|
| **Frontend** | | | | |
| F1 | **HTML** | ✅ | Server-rendered **Laravel Blade** `.blade.php` in `resources/views/**`; outputs HTML5 | All screens (auth, staff app, patient portal, printables). Blade adds templating + `@csrf`; markup carries Bootstrap + custom classes; `<meta name="csrf-token">`. |
| F2 | **CSS** | ✅ | Custom CSS `public/assets/css/**` (+`resources/css/app.css`); `vasset()` cache-busting; `@vite` | Visual design of the app; **Bootstrap** + custom `app.css`/`auth.css`/`variables.css`/`typography.css`/`print.css`; per-page `pages/`, `components/`, `layout/`; per-user/theme CSS vars (`ApplyDisplaySettings`, `AppearanceSettings`); print styles; **Tailwind** also compiled. |
| F3 | **Bootstrap** | ✅ | **Bootstrap 5.3.7** via CDN (jsDelivr) in `resources/views/layouts/{app,guest,portal}.blade.php`; **not** an npm dep; `tom-select.bootstrap5` theme | UI framework: `modal`, `data-bs-toggle`/`data-bs-dismiss`, `btn*`, `form-control`, `alert`, `table`, `card`, `badge`, `dropdown`, `window.bootstrap.Modal/Tab`; `bootstrap.bundle.min.js`; **Tom Select** uses `bootstrap5` theme. |
| F4 | **JavaScript** | ✅ | Vanilla JS `public/assets/js/**` (~34 files) + inline `<script>` in Blade + `resources/js/app.js` (Vite) | Client behavior: modals, dropdowns (**Tom Select**), printing, session-guard, skeleton loading, dashboards/charts data, forms; `window.HIMS_*` config; **Alpine.js**; **Bootstrap JS**; `@csrf` AJAX tokens. |
| **Backend** | | | | |
| B1 | **Laravel (PHP)** | ✅ | `laravel/framework` **^13.8** (installed **v13.25.0**); `composer.json`; `app/`, `routes/`, `config/`, `bootstrap/app.php` | The whole backend framework: routing, middleware, **Eloquent ORM**, Blade, validation, auth, queue, cache, mail, artisan; ~250 routes; 5 modules (EMRS, BDMS, HICS, HADS, SAS) + patient portal + partner integrations. |
| B2 | **MySQL** | ✅ | `DB_CONNECTION=mysql` (`.env`, `.env.production.example`); `config/database.php`; **PDO MySQL**; prod **managed MySQL**; **Laragon MySQL 8**; **HostForge**; extra read-only **`hr1`** connection; `mysqldump`/`mysql` for backups | Primary datastore for all ~16+ tables + `sessions` + `cache` + `jobs` + `personal_access_tokens`; `utf8mb4`; migrations; **CI runs tests on in-memory SQLite**, **dev** may use SQLite — see §7. |
| B3 | **Programming language: PHP** | ✅ | **PHP `^8.4`** (`composer.json`); local **PHP 8.5.7**; CI **PHP 8.4**; app code `app/**`, `routes/**`, `database/**`, `app/helpers.php` | Everything server-side; PHP 8.4+ features (readonly, enums, attributes `#[Fillable]/#[Hidden]`, fibers-free sync queue); **`composer`** autoload PSR-4 `App\`; **Pint** style; **PHPUnit 12**. |
| B4 | **LARAVEL** | ✅ | duplicate of B1 | (same as B1) |
| **Authentication** | | | | |
| A1 | **Laravel Breeze** | ✅ (scaffold) | **`laravel/breeze` ^2.4.2** (`require-dev`, installed **2.4.2**); generated `app/Http/Controllers/Auth/*`, `routes/auth.php`, `resources/views/auth/*`, `resources/views/components/*`, `resources/views/profile/*`, `app/Http/Requests/Auth/LoginRequest.php`, `ProfileController` | Scaffolds session auth + verified email + password reset + profile; then **extended** (MFA, RBAC hooks, patient portal, security). Breeze itself only *generates* code; it isn't a runtime dependency. |
| A2 | **Session-Based Authentication** | ✅ | `web` + `patient` **`driver => session`** guards (`config/auth.php`); **database sessions** (`SESSION_DRIVER=database`, `sessions` table); `@csrf`/`ValidateCsrfToken`; `$middleware->statefulApi()`; `EnsureSessionTimeout`; `remember_token` | Login/logout; session regeneration on login; **idle timeout (3 min default)** + logout; **max concurrent sessions**; optional **IP allowlist**; **session encryption** (`SESSION_ENCRYPT`); separate **patient portal** session; `notifications.live` excluded from idle reset. |
| **API** | | | | |
| P1 | **RESTful API** | ✅ | `routes/api.php` (`/api`, **Sanctum**, throttled); `routes/portal.php`; `app/Http/Controllers/Api/**`, `app/Http/Controllers/Portal/**`; `app/Http/Controllers/Api/V1/**`; JSON; proper verbs; `route:list`=**250** | Programmatic access for **partners & integrations** + first-party; reads/writes for EMR/Billing/Claims/Analytics/Admin; **token issuance**; machine-to-machine webhooks; **OpenAPI-lite docs** in `docs/integration/*`. |
| P2 | **Postman (for API testing)** | ⚠️ | **No collection committed**; only references: `README.md` (Postman `hims.local` env + contract tests = **open issue #49**); `docs/integration/users-roles-api.md` ("local testing `http://localhost:8000/api`", Bearer token) | **Tool**, not app code. API is Postman-testable: `POST /api/token`, `Authorization: Bearer`, JSON; `php artisan partner:token`. Collection is **planned (#49)**. Cannot verify a `.postman_collection.json` on your machine. |
| P3 | **ZAPIER** | ❌ | **No** `zapier`, no Zapier webhook route, no config key, no dependency, no doc | **Not implemented.** No-code automation platform is not wired in. Closest real capability: **outbound HTTP + inbound webhook APIs** (see §6 "Integrations") that Zapier *could* call externally, but Zapier itself isn't used. |
| P4 | **GOOGLE MAPS API** | ❌ | **No** `GOOGLE_MAPS*` key, no `maps.googleapis.com`, no `google.maps`/`GoogleMaps` JS, no Geolocation | **Not implemented.** No maps, geocoding, distance, or location features anywhere. (Only **Google Fonts** `fonts.googleapis.com`, **Google/Microsoft Authenticator** compatibility for **TOTP MFA**, and **Gmail SMTP** appear — none is Google Maps.) |
| P5 | **GOOGLE GEMINI** | ❌ | **No** `gemini`, `generativelanguage.googleapis.com`, `GoogleGenerativeAI`, no LLM/AI API, no `laravel/ai`, no `GOOGLE_*AI*` key | **Not implemented.** "Healthcare Intelligence" is **not** an LLM. See **rule-based** `ReadmissionRiskService` (`RI-Model v2.4.0-rule-based`), `ClaimInsights`, `DataQualityService`, `ReportBuilder`, `PatientSummaryService`, `docs/defense/06-model-card-readmission.md`; README states **ML is deferred**. A dashboard `fa-robot` "AI" badge labels a rule-based panel, not Gemini. |
| P6 | **Zoom API** | ❌ | **No** `zoom.us`, `Zoom`, Zoom SDK, `ZOOM_*` key. (CSS `zoom` property matches are unrelated UI scaling.) | **Not implemented.** No video meetings / telehealth / calendar-scheduling integration. "Appointments" are internal DB rows (`appointments` table), not Zoom meetings. |
| **Version Control** | | | | |
| V1 | **Git** | ✅ | `.git/`; `.gitignore`; `git remote origin`; committed `docs/`, `composer.lock`, `package-lock.json`; `.github/` | Source control; `composer release` = config/view cache + `migrate --force`; CI on push/PR; `APP_BUILD_SHA`. |
| V2 | **GitHub** | ✅ | Remote `https://github.com/Jewikkk/hospital-backend-fixed-3.git`; **GitHub Actions** `.github/workflows/ci.yml`; PRs; **milestones/issue tracker** (`/milestone/1`, Epic **#43**, issues #44–#50); `actions/checkout`; badge; **HostForge auto-deploys from GitHub `main`** | Hosting the repo; **CI** (PHP tests + Vite build + Pint); collaboration/issues; **auto-deploy** pipeline trigger. |
| V3 | **GitHub Desktop** | ⚠️ | Standard Git repo; nothing Desktop-specific in code. Not verifiable which Git client you use. | **Tool**, not app code. A GUI for V1/V2; any Git client works. |
| **DevOps** | | | | |
| D1 | **HostForge** ➕ | ✅ | **Production hosting + domain.** `docs/deploy/hostforge.md`; `.env.production.example`; `docs/deploy/nginx-hims.conf`; `docs/deploy/tls.md`; `docs/architecture/network-topology.mmd`; **GitHub auto-deploy**; `composer release`; CI "never deploys"; **not** in your original list — added per request | **Domain = `administration.djnrmhs.com`**; **production app hosting** on managed PHP; **Nginx** TLS terminator + reverse proxy; **managed MySQL** (+**Redis**); env editor + secrets; `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_BUILD_SHA`, `TRUSTED_PROXIES`, `SANCTUM_STATEFUL_DOMAINS`, `DB_*`, `CACHE_STORE`, `QUEUE_CONNECTION`, mail, backups; auto-deploy from `github.com/Jewikkk/hospital-backend-fixed-3` `main`. (`vasset()` notes **Cloudflare** edge caching in front.) |
| D2 | **Vercel** | ❌ | **No** `vercel.json`, no `.vercel/`, no `VERCEL_*`, no `@vercel/*`, no Vercel hooks; CI says **"CI never deploys"**; prod template targets **HostForge** | **Not used.** Production hosting is **HostForge** (D1), not Vercel. CI (GitHub Actions) doesn't deploy; HostForge auto-deploys independently. |
| D3 | **Laragon (Deployment)** | ✅ (local dev; **not prod**) | `docs/deploy/laragon-setup.md`; Windows + **Laragon Apache + MySQL 8.x + PHP 8.4+**; `.env` `DB_*`, `MYSQLDUMP_PATH`/`MYSQL_PATH` → `C:\laragon\...`; `SESSION_DRIVER=database` | **Local development environment**, not production. Provides Apache/Nginx + **MySQL** + PHP; `mysqldump`/`mysql` for **Backup & Restore**; production instead = **HostForge** (D1) + **Nginx**. Listing it under "Deployment" is partly inaccurate. |

---

## 3. Frontend in detail

### 3.1 HTML + Blade
- Server-rendered **HTML5**; templating engine **Laravel Blade** (`resources/views/**`, `@extends`, `@yield`, `@section`, `@stack`, components `<x-*>`, `@include`, `@auth`, `@can`, `@json`, `@js`).
- Layouts: `layouts/app.blade.php` (staff app + sidebar/topbar), `layouts/guest.blade.php` (auth), `layouts/portal.blade.php` (patient portal), stock `welcome.blade.php`.
- CSRF `<meta name="csrf-token">` + `@csrf`; `@method` spoofing; `csrf_token()`.
- Security output escaping (`{{ }}`); **CSP** + security headers (`ContentSecurityPolicy`, `SecurityHeaders`); PII masking (`PiiMasker`); printable PDFs via **DomPDF** (`barryvdh/laravel-dompdf`).

### 3.2 CSS
- **Custom stylesheets** in `public/assets/css/`: `app.css`, `auth.css`, `print.css`, `reset.css`, `typography.css`, `variables.css`, `utilities.css`, `mobile-responsive.css`, `components/`, `layout/`, `pages/`, served with `vasset()` **cache-busting** (`app/helpers.php`, `?v=filemtime`, works behind **Cloudflare**).
- **`public/assets/css/variables.css` + per-user `AppearanceSettings`/`UserAppearanceSettings`** inject CSS variables (theme Dark/Light, UI scale, font scale, density); `ApplyDisplaySettings` middleware; `html{zoom}` scaling.
- **Bootstrap CSS** (CDN) + **Tailwind** (compiled, `public/build`).
- Third-party CSS via CDN: **Font Awesome 6.7.2**, **Tom Select 2.6.2**, **Poppins** (Google Fonts).

### 3.3 JavaScript
- **Vanilla JS**: `public/assets/js/**` (e.g. `app.js`, `print.js`, `page-loader.js`, `session-guard.js`, `dropdown-enhance.js`, per-page modules `dashboard.js`, `patient-registry.js`, `billing.js`, `claims-*`, `readmission-intelligence.js`, `system-settings.js`, `users-roles.js`, `backup-restore.js`, `executive-dashboard.js`, `patient-analytics.js`, `operational-analytics.js`, `financial-analytics.js`, `billing-reports.js`, `receipts.js`, `payments.js`, `prescriptions.js`, `laboratory-results.js`, `admission-history.js`, `appointments.js`, `claim-documents.js`, `approved-claims.js`, `pending-claims.js`, `rejected-claims.js`, `claims-dashboard.js`, `service-catalog.js`, `activity-logs.js`, `discharge-clearance.js`, `patient-records.js`, `reports.js`, `archive`, etc.) + **inline page scripts**.
- **Bootstrap 5.3.7 bundle** (`bootstrap.bundle.min.js`, CDN) → modals/tabs/dropdowns/alerts.
- **Tom Select 2.6.2** → searchable scroll-capped dropdowns + **Tom-Select→Bootstrap5** theme.
- **Alpine.js 3** (`resources/js/app.js`, Vite) → lightweight reactivity on stock scaffolding.
- **Vite 8 + laravel-vite-plugin** builds `resources/css/app.css` + `resources/js/app.js` → `public/build` (`@vite`, currently wired to stock `welcome`); **npm** scripts `dev`/`build`.
- AJAX to Laravel `/api` + web routes with CSRF; `@vite` asset pipeline + `vasset()`.
- *Note:* `page-loader`, `session-guard`, `dropdown-enhance`, `print`, combo-selects are app-specific JS.

### 3.4 Bootstrap — precise scope
- **Version 5.3.7**, **loaded from CDN jsDelivr**, in `app`, `guest`, `portal` layouts. **Not** in `package.json`. `node_modules/bootstrap` absent.
- Used for **component behavior + classes**, heavily customized by custom CSS. (`README` §4 says "Blade + Tailwind"; in practice **Bootstrap 5 + custom CSS** drive the app; **Tailwind** is compiled but primarily serves stock scaffolding/welcome — see §7.)

---

## 4. Backend in detail

### 4.1 Laravel + PHP
- **Laravel 13** app; PHP **8.4+**; Composer; PSR-4; `app/Providers/AppServiceProvider`; `bootstrap/app.php`; `routes/`; Eloquent models `app/Models/**`; migrations `database/migrations/**` (16+); seeders/factories; **FormRequests**; **policies** (`InvoicePolicy`); **middleware aliases**; **queue jobs** (`app/Jobs`, `PostGlEntryJob`, …); **artisan commands** `app/Console/Commands/**`; **notifications/mail** (`app/Notifications`, `app/Mail`); **DomPDF**; **Sanctum**; **Pail/Pint/PHPUnit/Faker/Mockery** (dev); **Laravel Tinker**; `composer release`; `php artisan serve`.
- **Architecture:** `routes/web.php` + `api.php` + `portal.php` + Breeze `auth.php` + `console.php`; controllers `EMR`, `Billing`, `Claims`, `Analytics`, `Admin`, `Archive`, `Portal`, `Auth`, `Api`, `Api\V1`, `Api\Integration`; services `app/Services/**`; 5 modules + portal + partner API; **RBAC** `User::PERMISSIONS`; `EnsureUserCanAccessModule`, `EnsureUserIsActive`, `EnsureSessionTimeout`, `EnsureIdempotency`, `VerifyPartnerOutboundToken`, `CSP`, `SecurityHeaders`, …
- **"Healthcare Intelligence"** = **rule-based analytics**, not an external AI API (see P5).

### 4.2 MySQL
- **`mysql` connection** (PDO MySQL; `Pdo\Mysql`; SSL CA option; persistent `DB_PERSISTENT`); `utf8mb4`; `DB_URL`/`DATABASE_URL`; **production managed MySQL** (HostForge) + `DB_PORT=3306`; **Laragon MySQL 8.4** locally; database `hospital_hims`; `log_bin_trust_function_creators=1` for trigger migration; `MYSQL_ATTR_SSL_CA`.
- **Sessions** (`database` driver → `sessions`), **cache** (`database`), **queue** (`sync`/`database`) can share MySQL. **Redis** in prod template (cache + sessions).
- **Backups**: `BackupService` + `DatabaseDumpService` use **`mysqldump`/`mysql`** (`MYSQLDUMP_PATH`, `MYSQL_PATH`); encrypted backups (`BACKUP_ENCRYPTION_KEY`); `backup_history/schedules`.
- **Second connection `hr1`** → read-only Core HR `hr3_system` MySQL (`HR1_DB_*`), used only by `Hr1AccountImportService`.
- **CI** runs tests on **in-memory SQLite**; **dev default SQLite** `database/database.sqlite` (`config/database.php` `DB_CONNECTION` default `sqlite`; README); **this machine's `.env` uses `mysql`.** Production **MySQL/MariaDB**. Migrations are cross-driver.

---

## 5. Authentication in detail

### 5.1 Laravel Breeze (2.4.2)
- `composer require laravel/breeze --dev` + `php artisan breeze:install` → **scaffolding committed**; Breeze not needed at runtime.
- Generated & kept: `app/Http/Controllers/Auth/{AuthenticatedSessionController, ConfirmablePasswordController, EmailVerificationNotificationController, EmailVerificationPromptController, NewPasswordController, PasswordController, PasswordResetLinkController, RegisteredUserController, VerifyEmailController, …}`, `app/Http/Requests/Auth/LoginRequest`, `routes/auth.php`, `resources/views/auth/*`, `resources/views/components/*` (Breeze set), `resources/views/profile/*`, `ProfileController`, `resources/css/app.css`, `resources/js/app.js`, Tailwind+Vite wiring.
- **Login / register / forgot / reset / verify-email / confirm-password / logout**; **`MustVerifyEmail`**; **throttling** (`throttle:auth-flood`, `LoginRequest` max attempts, `throttle:6,1`); **password policy** (`App\Services\PasswordPolicy`); **`@csrf`**.
- **Extended beyond stock Breeze:** **MFA** (`MfaService`, `TotpService`, `EmailOtpService`, `MfaChallengeController`, `MfaSetupController`, `EnsureMfaEnrolled`, `mfa.enrolled`, `StepUp`, `two_factor_secret`, **Google/Microsoft Authenticator `otpauth://`** + **email OTP**); **RBAC**; **Patient Portal** separate guard; account locking; self-registration → `Unassigned/Pending`.
- Breeze scaffolding emits **Tailwind** markup; this app's own auth pages use **custom** `auth-*` classes + Bootstrap CDN + `<x-guest-layout>`. (See §7.)

### 5.2 Session-Based Authentication
- `config/auth.php`: guard `web` `driver=session`, guard `patient` `driver=session`; **Eloquent** providers; **`statefulApi()`** for first-party API via cookie + CSRF.
- **Driver `database`** sessions table (`SESSION_DRIVER=database`); `SESSION_LIFETIME=120` + stricter **idle 3-min** app timeout; `SESSION_EXPIRE_ON_CLOSE`; `SESSION_ENCRYPT`; `SESSION_SECURE_COOKIE`; `SESSION_HTTP_ONLY`; `SESSION_SAME_SITE`; `SESSION_DOMAIN`; `SESSION_PATH`; `remember_token`; `Auth::logout()` + `session()->invalidate()` + `regenerateToken()`; `session()->regenerate()`.
- `EnsureSessionTimeout` (`session.timeout`): idle logout, `last_activity`, `notifications.live` skipped, **IP allowlist + CIDR** (fail-closed), **max concurrent sessions**; `SecuritySettings` (`DEFAULT_IDLE_SESSION_TIMEOUT_MINUTES=3`, `DEFAULT_EMAIL_CODE_TTL_MINUTES=5`, `DEFAULT_EMAIL_VERIFICATION_EXPIRY_MINUTES=2`).
- `session-guard.js` back/forward-cache logout guard; per-request `last_activity`.
- **Sanctum token auth is layered on top** for `/api` (`auth:sanctum`); web session still works for first-party (`statefulApi`).

---

## 6. API & integrations in detail

### 6.1 RESTful API
- `routes/api.php` under `/api`; **`/api/token`, `/api/mfa/send-code`, `DELETE /api/token`**; **`auth:sanctum` + `active` + `module:*` + `abilities:*` + `throttle` + `idempotency`**; JSON; proper **GET/POST/PUT/PATCH/DELETE**; `api/*` renders JSON errors; `health /up`; `Sanctum` `statefulApi`; `SANCTUM_STATEFUL_DOMAINS`.
- **Sanctum abilities** (`account-requests:ingest`, `CheckAbilities`, `CheckForAnyAbility`); **`php artisan partner:token`**; `App\Http\Controllers\Api\Auth\TokenController`.
- **Modules:** `/api/emr`, `/api/billing`, `/api/claims`, `/api/analytics`, `/api/admin`; **patient portal** `/api` `portal` (`routes/portal.php`, `patient` guard); **partner** `/api/v1/integrations/emrs/*`, `/api/account-requests`, `/api/employees/sync`.
- **Docs:** `docs/integration/{users-roles-api,account-requests-flow,corehr-account-sync,supplychain-account-sync,emrs-integration}.md`; **Postman** testing referenced; **OpenAPI-lite + contract tests = open issue #49**.
- **250 routes total.**

### 6.2 Postman (testing tool)
- Not a runtime dependency; **no collection committed**. Intended usage documented (Bearer token, base URL, JSON). **Planned** Postman `hims.local` env + contract tests (**#49**). Cannot verify local Postman usage. (Cannot confirm anything outside this repo.)

### 6.3 Integrations that ARE implemented (often mistaken for "Zapier")
Outbound (`Http::`, queued, retry, audited) + inbound webhooks/APIs; all **optional/feature-flagged**, **no Zapier**:
- **Core HR** outbound `CoreHrAccountPushService` (`COREHR_*`, `POST {COREHR_BASE_URL}{COREHR_PUSH_PATH}`, `X-API-Key`, `PartnerAccountSyncJob`, `corehr:repush`) + `config/corehr.php`.
- **HR1 / Core HR** inbound: `Hr1AccountImportService`, `POST /api/employees/sync` (`HR1_INTEGRATION_API_KEY`, `x-api-key`/Bearer), read-only **`hr1`** DB sync `corehr:sync-accounts` (`HR1_*`), `docs/integration/corehr-account-sync.md`.
- **Supply Chain (LOG1)** `SupplyChainApiService` (+`SupplyChainSyncDispatcher`, `SupplyChainRoleMapper`, `SupplyChainUserImportService`), `POST/PATCH /users`, `GET`, `X-API-Key`, `SUPPLYCHAIN_*`, `config/supplychain.php`, `docs/integration/supplychain-account-sync.md`.
- **HR3 (Performance & Development)** `Hr3ApiService` (+`Hr3SyncDispatcher`, `Hr3RoleMapper`, `Hr3UserImportService`, `PushUserToHr3`), `POST/PATCH /users`, `GET /users?role=administrator`, `X-API-Key`, `HR3_*`, `config/hr3.php`, scheduled pull `hr3:sync-users` every 5 min + Sync HR3 button, `docs/integration/hr3-account-sync.md`. Phase 1 scoped to the HR3 System Administrator (`HR3_SYNC_ONLY_EMAIL`); pulled accounts convert monitor-only in HIMS — no HIMS login (random password + middleware holdout), but HIMS Lock/Archive PATCH only status to control the HR3 login).
- **Partner "PatientCare" EMRS** inbound `POST /api/v1/integrations/emrs/encounters` + `/discharge-summaries`, `integration.partner:emrs`, **`INTEGRATION_EMRS_PARTNER_CODE`/`OUTBOUND_TOKEN`**, `Idempotency-Key`, `X-Request-ID`, `VerifyPartnerOutboundToken`, `IntegrationEventService`, `docs/integration/emrs-integration.md`.
- **SPRS → EMRS / IBMS → BDMS / Finance-Core GL** — **designed but NOT implemented yet**: contracts in `docs/integration/*` + `docs/defense`, tracked **Post-Defense Phase 2** (GitHub issues **#44–#50**); `PostGlEntryJob`/outbox **prepared**, not live. **No Zapier.**
- **Notification mail** via **SMTP (Gmail app-password optional)**; **Slack** keys in `config/services` are Laravel defaults, not used by app code; **SMS/WhatsApp not implemented**.
- **Google** in code = **Google Fonts**, **Google/Microsoft Authenticator (TOTP)**, **Gmail SMTP** only. **No Gemini / Maps / Zoom / Zapier.**

---

## 7. Version control & DevOps in detail

### 7.1 Git
`.git`; `.gitignore` (`.env` excluded); lockfiles committed; conventional commits; `git remote origin`; `APP_BUILD_SHA` build comment; `git push` triggers CI + auto-deploy.

### 7.2 GitHub
Remote **`Jewikkk/hospital-backend-fixed-3`**; **GitHub Actions `.github/workflows/ci.yml`**: PHP **8.4** + PHPUnit (`composer test`, in-memory SQLite), **Node 22 + `npm run build` (Vite)**, **Pint `--test`**, advisory `composer audit`, cancel-in-progress, `paths-ignore`; **CI never deploys**; **issues/milestones** (#43 Epic, #44–#50); **README badges**; `actions/checkout@v4`, `setup-php`, `setup-node`. **HostForge auto-deploy from GitHub `main`.**

### 7.3 GitHub Desktop
⚠️ **Tool.** Any Git GUI works; nothing in-repo references it. (V1/V2 verified; your client choice is outside code.)

### 7.4 HostForge ➕ (production **domain + hosting**; not in your original list)
✅ **Production app hosting + domain** for HIMS. *(Added per request; fully documented in `docs/deploy/hostforge.md`, `.env.production.example`, `docs/deploy/nginx-hims.conf`, `docs/deploy/tls.md`.)*

- **Domain:** **`administration.djnrmhs.com`**; `APP_URL=https://administration.djnrmhs.com`; **HTTPS**; `APP_TIMEZONE=Asia/Manila`; `APP_NAME=HIMS`; `SANCTUM_STATEFUL_DOMAINS=administration.djnrmhs.com`; production template `.env.production.example` ("merge into the **HostForge env editor**"). Front page title/build comment; `<!-- build: <APP_BUILD_SHA> -->`.
- **Hosting:** managed **PHP 8.4+** app hosting; **Nginx** as **sole TLS terminator + reverse proxy** (`nginx-hims.conf`, `tls.md`, "Nginx is the sole TLS terminator"; `TRUSTED_PROXIES=*`; `SESSION_SECURE_COOKIE=true`; `APP_DEBUG=false`); Laravel front controller `public/index.php`, `DocumentRoot=public/`; `APP_ENV=production`; `APP_KEY` (keep domain's, never overwrite with local); `BCRYPT_ROUNDS=12`; `APP_BUILD_SHA`. (Also note **Cloudflare** edge caching in front per `vasset()`.)
- **Database (hosted):** **managed MySQL** `DB_CONNECTION=mysql`, `DB_PORT=3306`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DATABASE_URL`/`DB_URL`, `DB_PERSISTENT=true`; provisioned in **HostForge > Databases**; `php artisan migrate --force`. (**not** Laragon/SQLite in prod.)
- **Cache / queue / sessions:** `CACHE_STORE=database|redis`; **Redis** provisioned (`REDIS_*`, `REDIS_CLIENT`); `SESSION_DRIVER=redis`; `QUEUE_CONNECTION=sync` (or worker); `routes/console.php` scheduler; `SettingsCache` 60s shared cache. `CACHE_DRIVER` is a **dead key** — delete it.
- **Deploy pipeline:** `git push` → **HostForge auto-deploy from `github.com/Jewikkk/hospital-backend-fixed-3` `main`**; webhook + **Redeploy**; `composer release` = `config:cache` + `view:cache` + `migrate --force`; `php artisan config:clear`; `php artisan about`; `php artisan migrate:status`; **CI (GitHub Actions) never deploys**; **`public/assets/` tracked**, **`public/build/` gitignored**; `APP_BUILD_SHA` set per release; `composer install`.
- **Secrets:** real `APP_KEY` / `DB_*` / Redis / `MAIL_PASSWORD` / `COREHR_API_KEY` / `HR1_*` / `SUPPLYCHAIN_*` / `INTEGRATION_*` / `BACKUP_ENCRYPTION_KEY` live **only in HostForge env editor**, never committed; `.env` gitignored; `.env.production.example` has `[KEEP]/[FIX]/[NEW]/[DECISION]/[VERIFY]` markers.
- **Mail:** **SMTP** `smtp.gmail.com:587` (Gmail app-password; **rotate leaked**); `MAIL_FROM_ADDRESS`.
- **Backups on HostForge:** container ships **no `mysqldump`/`mysql`** binaries; `DatabaseDumpService` `MYSQLDUMP_PATH`→`mysqldump`→`mariadb-dump`→**pure-PHP** schema+inserts; restore `MYSQL_PATH`→`mysql`→`mariadb`→**PDO replay**; `backup:run`; leave `MYSQLDUMP_PATH/MYSQL_PATH` empty; `BACKUP_ENCRYPTION_KEY`; `BACKUP_RETENTION_DAYS`.
- **Partner integrations (env)**: `COREHR_*`, `HR1_*`, `SUPPLYCHAIN_*`, `INTEGRATION_EMRS_*`, `INTEGRATION_WEBHOOK_TOLERANCE_SECONDS`, `HR1_INTEGRATION_API_KEY`.
- **Docs/runbook:** `docs/deploy/hostforge.md` (why old version, caches, env table, keys, backups, CI), `docs/deploy/nginx-hims.conf`, `docs/deploy/tls.md`, `docs/architecture/network-topology.mmd`, `.env.production.example`.

### 7.5 Vercel
❌ **Not used.** No `vercel.json`, `.vercel`, `VERCEL_*`, `@vercel/*`, preview-deploy config; CI doesn't deploy; prod template `.env.production.example` targets **HostForge** `administration.djnrmhs.com`. **Correction:** your deployment list should name **HostForge** (§7.4; D1; + **Nginx/Cloudflare**), not Vercel.

### 7.6 Laragon
✅ **Local Windows dev environment**, **not production deployment.** `docs/deploy/laragon-setup.md`; **Apache + MySQL 8.4 + PHP 8.4+**; `DB_*`; `MYSQLDUMP_PATH/MYSQL_PATH` (`C:\laragon\...\mysqldump.exe`, `mysql.exe`); `log_bin_trust_function_creators=1`; `composer dev` + `npm run dev`. **Production** = **HostForge** (§7.4) + **Nginx**; `composer release`, `migrate --force`, `TRUSTED_PROXIES`, `.env.production.example`. **Correction:** Laragon is **dev-only**, not a "Deployment" target.

### 7.7 Precision notes / corrections to your list
1. **MySQL** ✅ production; **SQLite** is **dev/CI** convenience (`DB_CONNECTION=sqlite`, in-memory tests); **this repo's local `.env` here uses `mysql`.** List MySQL; note SQLite fallback.
2. **Bootstrap 5.3.7 ✅**, but it's **CDN, not npm**; app markup uses **custom CSS** heavily.
3. **Tailwind CSS + Alpine.js + Vite + Blade are also implemented** though **not in your list**. Your list says Bootstrap; the codebase uses **both**. README says "Tailwind"; reality = **Bootstrap 5 + custom CSS + Tailwind(compiled) + Alpine**. Tailwind is fully installed/configured/built, but on the **staff app** the loaded CSS is **Bootstrap + custom**; Tailwind output is wired to **stock welcome** + Breeze scaffolding. (Accuracy matters for your defense.)
4. **PHP 8.4+** (`^8.4`, local **8.5**, CI **8.4**); **Laravel 13** (installed **13.25.0**; constraint `^13.8`; README badge 13.8).
5. **Laravel Breeze** is **`require-dev` scaffold**; generated auth ships; not a runtime dep. (Plus **Sanctum** for API tokens, which you didn't list.)
6. **Postman / GitHub Desktop / Git / GitHub / Laragon / Vercel** are **tools/platforms**, not app code; verdicts reflect what is verifiable in-repo + documented.
7. **Deployment correction:** **add HostForge** as production **hosting + domain** (`administration.djnrmhs.com`, **Nginx + PHP 8.4 + managed MySQL (+Redis)**, **GitHub auto-deploy**, `composer release`, `.env.production.example`, `docs/deploy/hostforge.md`); **Laragon = local dev only**; **Vercel is not used**; **CI never deploys**. (HostForge isn't in your original list; added per request.)

---

## 8. What is implemented but **NOT** in your list (➕)

| Technology | Evidence | Purpose |
|---|---|---|
| **Laravel Sanctum 4.3.3** | `laravel/sanctum`; `HasApiTokens`; `personal_access_tokens`; `auth:sanctum`; `statefulApi`; `abilities`; `partner:token` | **Token API auth** (session + Bearer) for `/api` + partners + MFA-enabled token issuance. |
| **Tailwind CSS** (v3/v4 pkgs; v3 pipeline) | `package.json`, `tailwind.config.js`, `postcss.config.js`, `@tailwindcss/vite`, `@tailwindcss/forms`, `resources/css/app.css`, `public/build` | Utility CSS for scaffolding/welcome + (compiled) app; coexists with Bootstrap + custom CSS. |
| **Alpine.js 3** | `package.json`, `resources/js/app.js` (`Alpine.start()`) | Lightweight client reactivity. |
| **Vite 8 + laravel-vite-plugin** | `vite.config.js`, `npm run build`, `public/build`, `@vite`, `.npmrc`, CI Node 22 | Frontend asset bundling + HMR; `vasset()` separate cache-busting for `public/assets`. |
| **Blade** | `resources/views/**` | HTML templating (your "HTML" is served via Blade). |
| **Laravel DomPDF (barryvdh/laravel-dompdf 3.1.2)** | `composer.json`, `config/dompdf.php`, PDF reports | Generate **PDF** invoices/reports/receipts; print. |
| **Cloudflare + CDNs** | `vasset()` note, `docs/architecture/network-topology.mmd`, CSP; jsDelivr/cdnjs/**Google Fonts** | Edge cache, 4-hour CSS/JS TTL → cache-busting; CDN for Bootstrap/FA/Tom Select/fonts. |
| **Google Fonts (Poppins)** | layouts; CSP `fonts.googleapis.com`/`fonts.gstatic.com` | Typography. **Not Google Maps.** |
| **Google / Microsoft Authenticator (TOTP)** + **email OTP** | `TotpService`, `MfaService`, `otpauth://`, `mfa` | **MFA**. **Not a Google API.** |
| **Gmail SMTP** | `.env.example`, `mail`, app-password note | Optional **mail** transport. |
| **Redis** | `.env.production.example`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `REDIS_*` | Prod **cache + sessions**. |
| **Queue + artisan scheduling** | `QUEUE_CONNECTION`, `app/Jobs`, `app/Console/Commands`, `routes/console.php`, `queue:listen`, `Laravel Pail` | Async jobs (`PartnerAccountSyncJob`, `PostGlEntryJob`, …); scheduled `corehr:*`, `corehr:repush`, backups. |
| **Core HR / HR1, Supply Chain LOG1, Partner EMRS (PatientCare), Post-defense SPRS/IBMS/FIN-CORE** | `app/Services`, `config/{corehr,supplychain,integrations}.php`, `docs/integration/*` | **Partner integrations** (this is what replaces "Zapier"). |
| **GitHub Actions CI**, **Pint**, **PHPUnit 12**, **Faker**, **Mockery**, **Tinker**, **Pail** | `.github/workflows/ci.yml`, `composer.json` | CI, style, tests, dev tooling. |
| **PHP 8.5 local** | `php -v` **8.5.7** | Local runtime above required floor. |
| **`hr1` read-only MySQL connection** | `config/database.php`, `HR1_*` | Core HR sync. |

---

## 9. What is listed but **NOT implemented** (❌ / ⚠️)

- **ZAPIER** — nothing. No webhook preset for Zapier; no Zapier app; no docs. (Real inbound/outbound APIs exist that *could* be connected externally, but Zapier isn't.)
- **GOOGLE MAPS API** — nothing. No key, no JS SDK, no geocoding/distance/location. 
- **GOOGLE GEMINI** — nothing. No LLM/AI API; **rule-based** intelligence only; **ML deferred**. 
- **Zoom API** — nothing. No meeting/telehealth integration; `appointments` are internal. 
- **Vercel** — nothing. Production = **HostForge** + GitHub auto-deploy + **Nginx** (+Cloudflare); CI doesn't deploy. 
- **Postman** — no committed collection; tool-only + planned (#49). 
- **GitHub Desktop** — tool-only; not verifiable in code. 
- **Laragon as *production* deployment** — it's **local dev only**; prod is **HostForge/Nginx/MySQL/PHP/Redis**. 
- **Google Maps / Gemini / Zoom / Zapier are not hidden behind env keys either** — `.env*` contain **no** `GOOGLE_MAPS*`, `GEMINI*`, `ZOOM*`, `ZAPIER*`, `VERCEL*`. 

---

## 10. "Purpose / how it is used" — quick reference per listed item

| Item | How it is used in HIMS (one-liner) |
|---|---|
| **HTML** | All UI output; Blade-rendered HTML5 across staff app, portal, auth, print/PDF. |
| **CSS** | App design; custom `public/assets/css` + `resources/css`; `@vite`; `vasset`; theme/scale vars. |
| **Bootstrap** | **5.3.7 CDN**: modals/forms/buttons/tables/alerts + JS; custom classes layered on top. |
| **JavaScript** | Vanilla per-page JS + inline + **Bootstrap bundle** + **Tom Select** + **Alpine** + Vite bundle; AJAX w/ CSRF. |
| **Laravel (PHP)** | Entire backend: routing, Eloquent, Blade, validation, auth, middleware, queue, mail, artisan, tests. |
| **MySQL** | Primary RDBMS for all data + sessions/cache/queue; migrations; backups via `mysqldump`; prod + Laragon. |
| **PHP** | Server language, **8.4+** (8.5 local); Composer; PSR-4. |
| **Laravel Breeze** | Scaffolds session auth + verified email + reset + profile (then extended w/ MFA/RBAC/portal). |
| **Session-Based Auth** | `web`+`patient` session guards; DB sessions; CSRF; idle 3-min timeout; concurrency/IP; encryption. |
| **RESTful API** | `/api` + `/api/v1` + portal + partner endpoints; JSON; verbs; Sanctum; RBAC; throttle; idempotency. |
| **Postman** | Manual/local **API testing** w/ Bearer; collection **planned**; docs show payloads. |
| **ZAPIER** | **Not used.** (Real webhook/API integrations exist instead.) |
| **GOOGLE MAPS API** | **Not used.** (No location features; only Google Fonts + TOTP + Gmail.) |
| **GOOGLE GEMINI** | **Not used.** (Rule-based analytics/readmission; ML deferred.) |
| **Zoom API** | **Not used.** (Internal `appointments` only.) |
| **Git** | Version control; lockfiles; `.gitignore`. |
| **GitHub** | Repo host; **Actions CI**; issues/milestones; **auto-deploy**; badges. |
| **GitHub Desktop** | Optional Git GUI (tool; not in code). |
| **HostForge** ➕ | **Production hosting + domain `administration.djnrmhs.com`**: managed **PHP 8.4** + **Nginx TLS** + **managed MySQL** (+Redis); **GitHub auto-deploy `main`**; `composer release`; `.env.production.example`; `docs/deploy/hostforge.md`. |
| **Vercel** | **Not used.** (HostForge + Nginx + GitHub.) |
| **Laragon** | **Local Windows dev only** (not production): Apache + **MySQL 8** + PHP + `mysqldump`; `docs/deploy/laragon-setup.md`. |

---

## 11. Evidence index (files)

- `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `.npmrc`
- `.env`, `.env.example`, `.env.production.example`, `.gitignore`
- `config/{app,auth,session,database,sanctum,services,mail,cache,queue,backup,corehr,integrations,supplychain,dompdf,filesystems,logging}.php`
- `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, `app/helpers.php`
- `routes/{web,api,portal,auth,console}.php`
- `app/Http/Controllers/**` (`Auth`,`Api`,`Api\V1`,`Api\Integration`,`Portal`,`EMR`,`Billing`,`Claims`,`Analytics`,`Admin`,`Archive`…), `app/Http/Middleware/**`, `app/Http/Requests/**`, `app/Models/**` (`User::PERMISSIONS`, `PatientAccount`, `UserAccountRequest`…), `app/Services/**`, `app/Jobs/**`, `app/Console/Commands/**`, `app/Notifications/**`
- `resources/views/**` (layouts/app|guest|portal, auth, components, profile, pages, portal, emr, reports…), `resources/css/app.css`, `resources/js/app.js`
- `public/assets/{css,js,img}/**`, `public/build/**`, `vite.config.js`, `tailwind.config.js`, `postcss.config.js`
- `resources/views/layouts/app.blade.php` (Bootstrap CDN, custom CSS/JS, `vasset`, `@vite`…), `app/Http/Middleware/ContentSecurityPolicy.php`
- `.github/workflows/ci.yml`, `.git/` remote, `README.md`, `docs/deploy/{laragon-setup,hostforge,nginx-hims.conf,tls}.md`, `docs/integration/*`, `docs/defense/*`, `docs/architecture/*`
- `app/Services/{ReadmissionRiskService,ClaimInsights,CoreHrAccountPushService,Hr1AccountImportService,SupplyChainApiService,IntegrationEventService,BackupService,DatabaseDumpService,MfaService,TotpService,EmailOtpService}.php`

*Verification note:* `php artisan route:list` → **250 routes**; PHP **8.5.7** CLI; Composer-locked **Laravel 13.25.0**, **Sanctum 4.3.3**, **Breeze 2.4.2**, **DomPDF 3.1.2**. Keyword sweeps for `zapier`, `gemini`, `google maps`, `maps.googleapis`, `zoom.us`, `vercel`, `GoogleGenerativeAI`, `generativelanguage`, `passport`, `socialite`, `postman`, `laragon`, `bootstrap`, `google` returned **no code evidence** for the ❌ items. Secrets in `.env` were **not** read or reproduced.

---

*Document generated by inspecting `hospital-backend-fixed-3`. Corrections welcome — where your intent differs from what's in code (e.g. you actually deploy Vercel, or use a Zapier/Postman artifact kept outside this repo), treat this as "not verifiable from the codebase," not as proof it never happens.*
