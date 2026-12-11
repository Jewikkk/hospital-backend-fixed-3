<?php

/*
|--------------------------------------------------------------------------
| FIN-CORE GL integration (BDMS -> Financial Core)
|--------------------------------------------------------------------------
|
| BDMS posts a journal entry for every money-moving billing event. Nothing
| leaves this server until FINANCE_CORE_ENABLED is true and a base URL/key
| have been supplied by the FIN-CORE team. The account codes below are
| placeholders: replace them with the chart of accounts FIN-CORE publishes.
|
| Values come from the environment (HostForge env editor in production),
| never from the repository.
*/

return [

    // Master switch. Off by default: preparing the contract must never send
    // live financial data to a partner that has not published its endpoint.
    'enabled' => env('FINANCE_CORE_ENABLED', false),

    // Outbound posting (HIMS -> FIN-CORE).
    'base_url' => rtrim((string) env('FINANCE_CORE_BASE_URL', ''), '/'),
    'gl_path' => env('FINANCE_CORE_GL_PATH', '/api/gl/journal-entries'),
    'api_key' => env('FINANCE_CORE_API_KEY', ''),
    // bearer|X-API-Key — how FIN-CORE expects the shared secret.
    'auth_header' => env('FINANCE_CORE_AUTH_HEADER', 'bearer'),
    'source' => env('FINANCE_CORE_SOURCE', 'BDMS'),
    'currency' => env('FINANCE_CORE_CURRENCY', 'PHP'),
    'timeout' => (int) env('FINANCE_CORE_TIMEOUT', 20),
    'verify_ssl' => env('FINANCE_CORE_VERIFY_SSL', true),

    // Inbound pull authentication: FIN-CORE calls our billing-report endpoint
    // with this Bearer token. Checked in the finance controller itself so the
    // contract does not depend on any other partner's middleware.
    'inbound_token' => env('FINANCE_CORE_INBOUND_TOKEN', ''),
    'report_row_limit' => (int) env('FINANCE_CORE_REPORT_ROW_LIMIT', 500),

    // Chart of accounts. Override every code from FIN-CORE's published COA.
    // insurance_receivable is RESERVED for a future approval-time reclassification
    // (DR Insurance AR / CR Patient AR when a claim is approved). It is NOT used
    // today: BDMS posts no entry at approval, so the settlement receipt credits
    // Patient AR directly (see FinanceGlPayloadBuilder::paymentCompleted).
    'accounts' => [
        'accounts_receivable' => env('FINANCE_AR_ACCOUNT', '1100-AR'),
        'revenue' => env('FINANCE_REVENUE_ACCOUNT', '4000-REV'),
        'output_vat' => env('FINANCE_OUTPUT_VAT_ACCOUNT', '2100-OUTVAT'),
        'insurance_receivable' => env('FINANCE_INSURANCE_AR_ACCOUNT', '1105-INS-AR'),
        'cash_by_method' => [
            'cash' => env('FINANCE_CASH_ACCOUNT', '1000-CASH'),
            'card' => env('FINANCE_CARD_ACCOUNT', '1010-CARD'),
            'bank transfer' => env('FINANCE_BANK_ACCOUNT', '1020-BANK'),
            'e-wallet' => env('FINANCE_EWALLET_ACCOUNT', '1030-EWALLET'),
            // Account DEBITED when an insurer remittance arrives. Point this at
            // the bank/clearing account FIN-CORE designates for remittances.
            'insurance' => env('FINANCE_INSURANCE_CASH_ACCOUNT', '1000-CASH'),
        ],
        // Optional per-department revenue account overrides, keyed exactly as
        // invoices.department is stored. Empty means the default revenue code.
        'revenue_by_department' => [],
    ],
];
