<?php

/*
|--------------------------------------------------------------------------
| Core HR outbound sync (HIMS -> Core HR)
|--------------------------------------------------------------------------
|
| When a staff account is created in HIMS (any path: Users & Roles Add
| User, Review & Create from a partner request, or POST /api/admin/users),
| HIMS pushes the creation details to Core HR so Core HR can register the
| employee account on its side.
|
| Nothing here is committed to the repository: every value comes from the
| environment (HostForge env editor in production). See
| docs/integration/corehr-account-sync.md for the wire contract.
*/

return [

    // Master switch — false disables the push entirely (accounts are
    // created as usual; a single audit line records the skip).
    'enabled' => env('COREHR_PUSH_ENABLED', true),

    // Base URL of the Core HR API, e.g. https://corehr.example.test
    // (no trailing slash required).
    'base_url' => env('COREHR_BASE_URL', ''),

    // Path the account payload is POSTed to, relative to base_url.
    // The Core HR team owns this path; override via env without a deploy.
    'push_path' => env('COREHR_PUSH_PATH', '/api/accounts'),

    // Sent as `Authorization: Bearer <key>`. Issued by the Core HR team.
    'api_key' => env('COREHR_API_KEY', ''),

    // Per-request timeout in seconds — an unreachable Core HR must fail
    // fast, never hang the admin console.
    'timeout' => (int) env('COREHR_TIMEOUT', 10),

    // Inbound leg (HR1 → HIMS): `php artisan corehr:sync-accounts` reads
    // HR1's database read-only and imports new accounts as pending
    // requests. HIMS never writes to the HR1 database. There is also an
    // HTTP push: HR1 calls POST /api/employees/sync with a shared
    // integration key (see EmployeeSyncController) — same import effect,
    // same pending-request pipeline, no DB credentials needed.
    'sync' => [
        // HR1_SYNC_ENABLED=false turns the command and the web "Sync HR1"
        // button into a no-op (the page keeps working as usual).
        'enabled' => env('HR1_SYNC_ENABLED', true),
        // Named connection from config/database.php.
        'connection' => env('HR1_DB_CONNECTION', 'hr1'),
        // Shared key HR1 sends as both `x-api-key` and
        // `Authorization: Bearer` when pushing employees to
        // /api/employees/sync. Empty = the endpoint answers 503.
        'inbound_key' => env('HR1_INTEGRATION_API_KEY', ''),
        // HR1 roles imported into HIMS as pending accounts. SUPER_ADMIN and
        // PATIENT are deliberately absent — HIMS administration is HIMS'
        // own concern, and hospital patients don't belong in the admin queue.
        'roles' => ['HR1', 'HR2', 'HR3', 'HR4', 'ADMIN', 'EMPLOYEE', 'TRAINEE', 'HR_OFFICER', 'HR_STAFF'],
    ],
];
