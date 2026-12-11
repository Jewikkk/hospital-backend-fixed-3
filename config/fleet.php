<?php

/*
|--------------------------------------------------------------------------
| Fleet Management (LOG2) account sync
|--------------------------------------------------------------------------
|
| HIMS initiates every call: GET /users pulls their staff into the pending
| account-request queue, and POST/PATCH /users pushes HIMS account changes
| back. Fleet Management gives us the base URL and an X-API-Key; they never call
| HIMS and we never send a password. See
| docs/integration/fleet-account-sync.md for the wire contract.
|
| Nothing here is committed to the repository: every credential comes from
| the environment (HostForge env editor in production).
*/

return [

    // Master switch — false disables both legs (accounts still work in HIMS;
    // a single audit line records each skipped sync).
    'enabled' => env('FLEET_SYNC_ENABLED', true),

    // Base URL including the version/integration prefix, e.g.
    // https://fleet.djnrmhs.com/api/v1/integrations/admin (no trailing slash).
    // Proposed pattern (mirrors supply./hr3. subdomains) until LOG2 confirms.
    'base_url' => env('FLEET_BASE_URL', ''),

    // Dedicated machine key issued by the Fleet Management team, sent as
    // `X-API-Key: <key>` on every call. Never a Sanctum user token.
    'api_key' => env('FLEET_API_KEY', ''),

    // Per-request timeout in seconds — an unreachable partner must fail fast.
    'timeout' => (int) env('FLEET_TIMEOUT', 10),

    // Their POST/PATCH contract calls our unique staff id `sas_user_id`.
    // Prefixing keeps it unique across the partner systems we integrate with.
    'sas_id_prefix' => env('FLEET_SAS_ID_PREFIX', 'HIMS-'),

    // LOG2 sends its own activation / password-setup email. HIMS never
    // transmits a password; this flag is always true for a created account.
    'send_activation_email' => filter_var(env('FLEET_SEND_ACTIVATION_EMAIL', true), FILTER_VALIDATE_BOOL),

    // The six LOG2 roles, verbatim as Fleet Management defines them:
    // IT Admin (Super Admin), Fleet Manager (Admin), Dispatcher, Driver,
    // Department Head, Maintenance.
    'fleet_roles' => [
        'it_admin', 'fleet_manager', 'dispatcher',
        'driver', 'department_head', 'maintenance',
    ],

    // LOG2-confirmed: initially only these roles are enabled for automatic
    // provisioning of NEW fleet accounts, and provisioning additionally
    // requires a Fleet-origin account request. Privileged roles (it_admin,
    // fleet_manager), driver and department_head stay restricted pending
    // LOG2's additional local requirements. Profile PATCHes of already
    // linked accounts are not affected by this list.
    'provisioning_roles' => ['dispatcher', 'maintenance'],

    // Only HIMS roles in this map are synced to LOG2 when the account was
    // created manually in HIMS. All other HIMS roles are deliberately absent:
    // a clinician must never gain fleet access by having a HIMS account.
    // Fleet-origin accounts are exempt — see requested_role below. Edit this
    // map (no code change) if the teams agree a new one.
    'role_map' => [
        'System Administrator' => 'it_admin',
        'Hospital Administrator' => 'fleet_manager',
        'Department Head' => 'department_head',
    ],

    // Advisory mapping for pulled LOG2 staff. The real HIMS role is always
    // chosen by a System Administrator in Review & Create. LOG2 roles with
    // no safe HIMS equivalent (dispatcher, driver, maintenance) stay null
    // (admin decides on review).
    'inbound_role_map' => [
        'it_admin' => 'System Administrator',
        'fleet_manager' => 'Hospital Administrator',
        'department_head' => 'Department Head',
    ],
];
