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
];
