<?php

/*
|--------------------------------------------------------------------------
| Partner integrations
|--------------------------------------------------------------------------
|
| Credentials shared with the other capstone systems. Values come from the
| environment (HostForge env editor in production) — never from the repo.
|
| The EMRS leg is two-way. PatientCare → HIMS: encounter/discharge callbacks
| using PatientCare's OUTBOUND contract (Bearer token, Idempotency-Key,
| X-Request-ID; NOT Sanctum tokens, NOT human sessions). HIMS → PatientCare:
| signed clinical-document webhooks (X-Partner-Code, X-Integration-Key,
| X-Webhook-Timestamp, X-Webhook-Signature, X-Event-Id; no Authorization).
| Metadata-only; see docs/integration/emrs-integration.md.
*/

return [

    // Accepted replay window for signed webhooks.
    'webhook_tolerance_seconds' => (int) env('INTEGRATION_WEBHOOK_TOLERANCE_SECONDS', 300),

    // Maximum automatic outbound webhook delivery attempts before DEAD.
    'webhook_max_attempts' => (int) env('INTEGRATION_WEBHOOK_MAX_ATTEMPTS', 8),

    'partners' => [

        'emrs' => [
            'code' => env('INTEGRATION_EMRS_PARTNER_CODE', 'emrs'),
            // PatientCare calls HIMS with this Bearer token (we verify it).
            'outbound_token' => env('INTEGRATION_EMRS_OUTBOUND_TOKEN', ''),

            // HIMS calls PatientCare's clinical-document webhook. Off by
            // default; nothing is sent until enabled AND fully configured.
            'webhook_enabled' => (bool) env('INTEGRATION_EMRS_WEBHOOK_ENABLED', false),
            // PatientCare receiver URL; all paths there are under /api/v1.
            'webhook_url' => env('INTEGRATION_EMRS_WEBHOOK_URL'),
            // Partner-issued, sent as X-Integration-Key (plaintext here; the
            // partner stores only a hash). Secret in HostForge.
            'integration_key' => env('INTEGRATION_EMRS_INTEGRATION_KEY'),
            // Shared HMAC secret used to sign X-Webhook-Signature. Secret.
            'webhook_secret' => env('INTEGRATION_EMRS_WEBHOOK_SECRET'),
        ],

        // FIN-CORE pulls the reconciliation report from HIMS. The token is
        // issued by us and handed to them over a secure channel; human
        // sessions and Sanctum user tokens are rejected on the route.
        'finance_core' => [
            'code' => env('INTEGRATION_FINANCE_CORE_PARTNER_CODE', 'finance_core'),
            'outbound_token' => env('FINANCE_CORE_INBOUND_TOKEN', ''),
        ],
    ],
];
