# BDMS → FIN-CORE GL integration (issue #47)

Billing events are posted to the Financial Core's General Ledger as journal
entries. FIN-CORE pulls a billing report back for reconciliation. This is a
**domain-API contract with no cross-database foreign keys**: the only shared
identifiers are opaque document numbers (`INV-`, `RCPT-`, `CLM-`) and the
patient/admission references already used across teams.

> Status: implemented behind a feature flag. `FINANCE_CORE_ENABLED=false` by
> default — nothing leaves HIMS until the FIN-CORE team supplies its endpoint,
> key, and chart of accounts.

## Data flow

```
Billing mutation (same DB transaction)
   └── gl_journal_outbox row (idempotent event_key)
         └── after commit → PostGlEntryJob → POST {FIN-CORE}/api/gl/journal-entries
                                                  └── ack → outbox POSTED

FIN-CORE ──GET /api/v1/integrations/finance/billing-report──▶ HIMS (reconciliation)
```

## Events posted

| Event | Hook | Debit | Credit | Idempotency key |
|---|---|---|---|---|
| `invoice.finalized` | `InvoiceFinalizer::finalize()` | AR (gross) | Revenue (net) + Output VAT | `INV-…:finalized` |
| `payment.completed` | `storePayment`, `storePaymentAcrossInvoices`, `completePayment`, `recordInsurancePayment` | Cash/Bank/Clearing | AR | `RCPT-…:completed` |
| `payment.refunded` | `refundPayment`, void reversal | AR | Cash/Bank | `RCPT-…:refunded` |
| `invoice.voided` | `voidInvoice` | Revenue + VAT | AR | `INV-…:voided` |
| `invoice.restored` | `restoreInvoice` | AR | Revenue + VAT | `INV-…:restored` |
| `payment.restored` | `restoreInvoice` (void cash leg) | Cash | AR | `RCPT-…:restored` (void receipt) |

Draft invoices are never posted. Pending payments are not posted until
`completePayment()`; zero-value void reversals are skipped.

**Claim payout is not a separate entry.** `recordInsurancePayment()` creates a
`RCPT-` receipt and marks the claim paid. The `claim_no` is carried as a link
on that one entry. Posting a second `CLM-` entry would recognise the same
reimbursement twice. The entry debits the remittance cash/bank account
(`FINANCE_INSURANCE_CASH_ACCOUNT`) and credits Patient AR directly: BDMS posts
no approval-time reclassification to Insurance Receivable, so crediting Patient
AR at settlement keeps the GL in agreement with the BDMS balance in every
path. `FINANCE_INSURANCE_AR_ACCOUNT` is reserved if the accountant later wants
the approval-time reclass posted as well.

**Restore reinstates both legs.** Voiding a paid bill posts the invoice
reversal *and* a cash refund entry. Restoring now posts the invoice re-posting
*plus* `payment.restored`, which reinstates the cash leg voiding reversed —
keyed by the void receipt number, so repeat void/restore cycles stay
idempotent.

**Balance guard.** Every entry is validated before dispatch (and again at
delivery): lines present, valid non-negative amounts, no line carrying both
sides, integer-cent debits equal credits equal declared totals. An invalid
entry is stored `REJECTED` with the reason, audited as Critical, and never
sent — but it never throws into the billing transaction either, so a data or
mapping defect can never roll back a real payment over an integration problem.

A void produces two entries: the invoice reversal (revenue/VAT → AR) and, when
money had been collected, the receipt reversal (AR → cash). Together they net
to a cash refund with zero residual AR.

## Wire format

`POST https://<finance-domain>/api/gl/journal-entries`

Headers: `Authorization: Bearer <FINANCE_CORE_API_KEY>` (or `X-API-Key` when
`FINANCE_CORE_AUTH_HEADER=x-api-key`), `Content-Type: application/json`,
`Idempotency-Key: <event key>`, `X-Request-ID: <uuid>`.

```json
{
  "request_id": "9e2f…-uuid",
  "idempotency_key": "INV-2026-0905-0001:finalized",
  "source": "BDMS",
  "event": "invoice.finalized",
  "occurred_at": "2026-09-05T14:32:10+08:00",
  "document": {
    "type": "INV",
    "no": "INV-2026-0905-0001",
    "patient_ref": "P-2026-000123",
    "admission_ref": "ADM-2026-0123",
    "department": "Internal Medicine",
    "currency": "PHP"
  },
  "lines": [
    { "account_code": "1100-AR", "debit": "1180.00", "credit": "0.00", "memo": "Patient receivable" },
    { "account_code": "4000-REV", "debit": "0.00", "credit": "1000.00", "memo": "Service revenue" },
    { "account_code": "2100-OUTVAT", "debit": "0.00", "credit": "180.00", "memo": "Output VAT" }
  ],
  "total_debit": "1180.00",
  "total_credit": "1180.00",
  "links": { "invoice_no": "INV-2026-0905-0001" },
  "meta": { "business_date": "2026-09-05", "due_date": "2026-10-05", "tax_rate": "18.00" }
}
```

All amounts are fixed-point **strings** with exactly two decimals. Debits equal
credits on every entry.

Expected acknowledgement (2xx):

```json
{ "status": "POSTED", "gl_entry_id": "GL-2026-00421", "posted_at": "…", "request_id": "…" }
```

An explicit `status` of `REJECTED`/`FAILED`/`ERROR` on a 2xx is treated as a
terminal rejection; any other 2xx is accepted. HTTP 4xx is terminal, HTTP 5xx
and transport errors are retried 3 times (10s, 60s, 300s).

## Pull report (FIN-CORE → HIMS)

```
GET /api/v1/integrations/finance/billing-report
    ?date_from=2026-09-01&date_to=2026-09-30&department=Internal%20Medicine
```

Headers: `Authorization: Bearer <FINANCE_CORE_INBOUND_TOKEN>`,
`X-Request-ID: <uuid>`, `Accept: application/json`. The token is verified in
the finance controller itself (self-contained contract); human sessions and
Sanctum user tokens are rejected with 403. Rate limit 60/minute.

Response contains `kpis` (billed, collected, outstanding, collection rate,
cash collected, refunded), per-invoice rows (`patient_ref`, `admission_ref`,
`tax_amount`, `due_date`, `finalized_at`), department and payment-method
breakdowns, AR aging buckets and `truncated`. No patient names, addresses or
clinical data are exposed.

Two money lenses are intentional: `collected` uses `invoices.paid_amount`
(the authoritative receivable figure), `cash_collected` sums Completed
payments only. Refunded receipts are reported separately.

## Operations

| Command | Purpose |
|---|---|
| `php artisan finance:push-gl` | Dispatch due PENDING rows (scheduled every minute) |
| `php artisan finance:repush INV-…:finalized` | Re-queue one entry after a correction |
| `php artisan finance:repush --all` | Re-queue every FAILED/REJECTED row |
| `php artisan finance:status` | Health check; exits non-zero on FAILED/REJECTED rows or stale PENDING (wire to cron/monitoring) |

Monitor `gl_journal_outbox` (`status`, `attempts`, `last_error`, `response_body`)
on **Security & Administration → FIN-CORE Outbox** (`admin.finance-outbox`), or
from the command line. The page filters by status/document and offers an audited
Re-queue button for non-POSTED rows. A terminal 4xx sets `REJECTED`; exhausted
retries set `FAILED`. Every delivery outcome is written to `activity_logs`
under module `Integrations`.

**Production prerequisite:** `queue:work` and `schedule:run` must actually be
running (see `docs/architecture/network-topology.mmd`). Without a worker the
scheduler can dispatch jobs but nothing delivers them.

## Configuration

| Env key | Purpose |
|---|---|
| `FINANCE_CORE_ENABLED` | Master switch (default `false`) |
| `FINANCE_CORE_BASE_URL` | FIN-CORE's HTTPS domain |
| `FINANCE_CORE_GL_PATH` | Posting path (default `/api/gl/journal-entries`) |
| `FINANCE_CORE_API_KEY` | Secret HIMS sends outbound |
| `FINANCE_CORE_AUTH_HEADER` | `bearer` or `x-api-key` |
| `FINANCE_CORE_INBOUND_TOKEN` | Secret FIN-CORE sends when pulling the report |
| `FINANCE_CORE_REPORT_ROW_LIMIT` | Max rows in the pull report (default 500) |
| `FINANCE_AR_ACCOUNT`, `FINANCE_REVENUE_ACCOUNT`, `FINANCE_OUTPUT_VAT_ACCOUNT`, `FINANCE_INSURANCE_AR_ACCOUNT`, `FINANCE_CASH_ACCOUNT`, `FINANCE_CARD_ACCOUNT`, `FINANCE_BANK_ACCOUNT`, `FINANCE_EWALLET_ACCOUNT`, `FINANCE_INSURANCE_CASH_ACCOUNT` | Chart-of-accounts codes from FIN-CORE |

Department-specific revenue accounts can be added to
`config/finance.php → accounts.revenue_by_department` keyed by the exact
`invoices.department` value.

## Open items to settle with FIN-CORE before enabling

1. Endpoint, auth style, IP allow-list and TLS certificate.
2. Chart-of-accounts codes and effective date; VAT treatment (gross vs net).
3. Whether line-level detail is required or document totals suffice.
4. Reversal convention (this implementation uses debit/credit swap, not negative amounts).
5. Historical backfill scope — recommended: open balances only, not full history.
6. Ack schema and whether a separate webhook callback is required in addition to the POST response.
7. Accountant sign-off on two treatments: (a) insurance remittance credits Patient AR directly (no approval-time Insurance AR reclass is posted); (b) restore reinstates the voided cash leg as a new entry rather than deleting the void entries (history is preserved, never rewritten).
