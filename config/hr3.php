<?php

/*
|--------------------------------------------------------------------------
| HR3 (Performance & Development) account sync
|--------------------------------------------------------------------------
|
| HIMS initiates every call: GET /users pulls HR3 accounts into the pending
| account-request queue, and POST/PATCH /users pushes HIMS account changes
| back. HR3 gives us the base URL and a dedicated X-API-Key; they never call
| HIMS and we never send a password. See docs/integration/hr3-account-sync.md
| for the wire contract.
|
| Phase 1 scope: ONLY the HR3 System Administrator account is synced.
| HR3_SYNC_ONLY_EMAIL narrows the pull to that one account, and the role
| maps below contain only the administrator mapping. Staff sync later is a
| config change here (remove the whitelist, extend the maps), not new code.
|
| Nothing here is committed to the repository: every credential comes from
| the environment (HostForge env editor in production).
*/

return [

    // Master switch — false disables both legs (accounts still work in HIMS;
    // a single audit line records each skipped sync).
    'enabled' => env('HR3_SYNC_ENABLED', true),

    // Base URL including the version/integration prefix, e.g.
    // https://hr3.djnrmhs.com/api/v1/integrations/admin (no trailing slash).
    'base_url' => env('HR3_BASE_URL', ''),

    // Dedicated machine key issued by the HR3 team, sent as
    // `X-API-Key: <key>` on every call. On the HR3 server the same value
    // lives in their env as HIMS_SAS_API_KEY. Never a Sanctum user token.
    'api_key' => env('HR3_API_KEY', ''),

    // Per-request timeout in seconds — an unreachable partner must fail fast.
    'timeout' => (int) env('HR3_TIMEOUT', 10),

    // Their POST/PATCH contract calls our unique staff id `sas_user_id`.
    // Prefixing keeps it unique across the partner systems we integrate with.
    'sas_id_prefix' => env('HR3_SAS_ID_PREFIX', 'HIMS-'),

    // HR3 sends its own activation / password-setup email. HIMS never
    // transmits a password; this flag is always true for a created account.
    'send_activation_email' => filter_var(env('HR3_SEND_ACTIVATION_EMAIL', true), FILTER_VALIDATE_BOOL),

    // Phase 1 pull scope: when set, only this HR3 account (matched on
    // lowercased email) is imported into the pending queue; every other
    // HR3 account is skipped and counted. Empty = import every account
    // whose role is in the inbound map (the staff phase).
    'sync_only_email' => env('HR3_SYNC_ONLY_EMAIL', ''),

    // The HR3 roles synced in phase 1, verbatim as HR3 serializes them.
    // HR3's API accepts `administrator` on inbound POST/PATCH.
    'hr3_roles' => [
        'administrator',
    ],

    // Only HIMS roles in this map are synced to HR3. Every other HIMS role
    // is deliberately absent: a clinician must never gain HR3 access by
    // having a HIMS account. Edit this map (no code change) to widen the
    // sync when the staff phase starts.
    'role_map' => [
        'System Administrator' => 'administrator',
    ],

    // Advisory mapping for pulled HR3 accounts. The real HIMS role is
    // always chosen by a System Administrator in Review & Create.
    'inbound_role_map' => [
        'administrator' => 'System Administrator',
    ],
];
