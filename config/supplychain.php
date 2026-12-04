<?php

/*
|--------------------------------------------------------------------------
| Supply Chain (LOG1) account sync
|--------------------------------------------------------------------------
|
| HIMS initiates every call: GET /users pulls their staff into the pending
| account-request queue, and POST/PATCH /users pushes HIMS account changes
| back. Supply Chain gives us the base URL and an X-API-Key; they never call
| HIMS and we never send a password. See
| docs/integration/supplychain-account-sync.md for the wire contract.
|
| Nothing here is committed to the repository: every credential comes from
| the environment (HostForge env editor in production).
*/

return [

    // Master switch — false disables both legs (accounts still work in HIMS;
    // a single audit line records each skipped sync).
    'enabled' => env('SUPPLYCHAIN_SYNC_ENABLED', true),

    // Base URL including the version/integration prefix, e.g.
    // https://supply.djnrmhs.com/api/v1/integrations/admin (no trailing slash).
    'base_url' => env('SUPPLYCHAIN_BASE_URL', ''),

    // Dedicated machine key issued by the Supply Chain team, sent as
    // `X-API-Key: <key>` on every call. Never a Sanctum user token.
    'api_key' => env('SUPPLYCHAIN_API_KEY', ''),

    // Per-request timeout in seconds — an unreachable partner must fail fast.
    'timeout' => (int) env('SUPPLYCHAIN_TIMEOUT', 10),

    // Their POST/PATCH contract calls our unique staff id `sas_user_id`.
    // Prefixing keeps it unique across the partner systems we integrate with.
    'sas_id_prefix' => env('SUPPLYCHAIN_SAS_ID_PREFIX', 'HIMS-'),

    // LOG1 sends its own activation / password-setup email. HIMS never
    // transmits a password; this flag is always true for a created account.
    'send_activation_email' => filter_var(env('SUPPLYCHAIN_SEND_ACTIVATION_EMAIL', true), FILTER_VALIDATE_BOOL),

    // The seven LOG1 roles, verbatim as Supply Chain defines them.
    'log1_roles' => [
        'administrator', 'inventory_manager', 'warehouse_staff',
        'pharmacy_staff', 'finance_reviewer', 'auditor', 'viewer',
    ],

    // Only HIMS roles in this map are synced to LOG1. Hospital-only roles
    // (Physician, Nurse, Claims Officer, Unassigned) are deliberately absent:
    // a clinician must never gain supply-chain access by having a HIMS
    // account. Edit this map (no code change) if the teams agree a new one.
    'role_map' => [
        'System Administrator' => 'administrator',
        'Hospital Administrator' => 'administrator',
        'Department Head' => 'inventory_manager',
        'Billing Officer' => 'finance_reviewer',
        'Cashier / Finance Officer' => 'finance_reviewer',
        'Medical Records Officer' => 'auditor',
        'Data Analyst' => 'viewer',
    ],

    // Advisory mapping for pulled LOG1 staff. The real HIMS role is always
    // chosen by a System Administrator in Review & Create. LOG1 roles with
    // no safe HIMS equivalent stay null (admin decides on review).
    'inbound_role_map' => [
        'administrator' => 'Hospital Administrator',
        'inventory_manager' => 'Department Head',
        'finance_reviewer' => 'Cashier / Finance Officer',
        'auditor' => 'Medical Records Officer',
        'viewer' => 'Data Analyst',
    ],
];
