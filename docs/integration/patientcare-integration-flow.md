# PatientCare Integration Flow — HIMS side

**HIMS modules covered:** EMRS · BDMS · HICS · HADS · SAS
**Parties:** HIMS (Team 7, this repo) ↔ **PatientCare / Patient Access** (Team 5, `kairveb/patientcare`)
**Partner codes:** `emrs`, `bdms`, `hics`, `hads`, `sas`
**Status:** the EMRS leg is implemented on HIMS side (outbound webhook behind a
feature flag). The other four legs are documented contracts that still need
HIMS-side implementation.
**Privacy boundary:** metadata only. No names, contact details, MRNs,
addresses, free-text clinical narratives, or full records cross either way.
No remote files are fetched.

---

## 1. Our five modules (HIMS)

| Module | Our system | Purpose | Key artifacts |
|---|---|---|---|
| **EMRS** | Electronic Medical Records System | longitudinal patient record | `patients` + clinical satellites, `admissions`, `vital_signs`, `patient_notes`, `laboratory_requests/results`, `prescriptions` · routes `/emr/*` |
| **BDMS** | Billing and Discharge Management System | revenue cycle + medical clearance | `invoices`, `invoice_items`, `payments`, `discharge_clearances`, `financials` · routes `/billing/*` |
| **HICS** | HMO and Insurance Claims System | claims lifecycle vs PhilHealth/HMO | `claims`, `claim_documents`, `insurance_providers`, `insurance_packages` · routes `/claims/*` |
| **HADS** | Healthcare Analytics and Dashboard System | analytics, KPIs, reports | `reports`, `scheduled_reports`, aggregate queries over all modules · routes `/analytics/*` |
| **SAS** | Security and Administration System | RBAC, audit, backup, settings | `users`, `activity_logs`, `settings`, `backup_history/schedules`, `departments`, `user_account_requests` · routes `/admin/*` |

PatientCare is the Patient Access & Care Coordination system. Its modules are
**SPRS** (registration), **ASS** (appointments), **TOCS** (telehealth /
outpatient), **EERTS** (ER / triage) and **IBMS** (inpatient / bed management).

---

## 2. Integration status at a glance

Direction convention (from PatientCare's guide): **"outbound" = PatientCare
calls the partner**; **"inbound" = the partner calls PatientCare**. All paths
are relative to `/api/v1`.

| HIMS module | PatientCare → HIMS (we receive) | HIMS → PatientCare (we send) | HIMS-side status |
|---|---|---|---|
| **EMRS** | `POST /encounters` · `POST /discharge-summaries` | `POST /integrations/emrs/webhooks/clinical-document` | ✅ **Implemented** (send is feature-flagged off) |
| **BDMS** | `POST /billing-statements` | `POST /integrations/bdms/webhooks/payment-status` | 📄 Contract documented · 🧩 module exists · ❌ not built |
| **HICS** | `POST /loa-requests` | `POST /integrations/hics/webhooks/loa-status` | 📄 Contract documented · 🧩 module exists · ❌ not built |
| **HADS** | `POST /exports` | `POST /integrations/hads/webhooks/export-status` | 📄 Contract documented · 🧩 module exists · ❌ not built |
| **SAS** | `POST /audit-events` | `POST /integrations/sas/webhooks/account-status` · `PUT /integrations/sas/users/{externalId}` | 📄 Contract documented · 🧩 module exists · ❌ not built |

Legend: ✅ implemented on HIMS side · 📄 contract exists in PatientCare's guide
· 🧩 our module/app exists · ❌ integration not implemented yet.

PatientCare's own repository implements all ten partner legs in **mock mode**
by default. HIMS has implemented only the EMRS leg so far.

---

## 3. Context diagram

```mermaid
flowchart LR
    subgraph PA["PatientCare / Patient Access (Team 5)"]
        SPRS[SPRS]
        ASS[ASS]
        TOCS[TOCS]
        EERTS[EERTS]
        IBMS[IBMS]
        WAPI["Partner-facing API<br/>/api/v1/integrations/*"]
    end

    subgraph HIMS["HIMS (Team 7, this repo)"]
        EMRS["EMRS<br/>patients · encounters · records"]
        BDMS["BDMS<br/>billing · discharge"]
        HICS["HICS<br/>claims · LOA"]
        HADS["HADS<br/>analytics · reports"]
        SAS["SAS<br/>users · roles · audit"]
        SHARED[("Shared integration layer<br/>events · reference maps<br/>webhook outbox")]
    end

    SPRS & TOCS & EERTS & IBMS ==>|"encounters / discharges<br/>✅ implemented"| EMRS
    EMRS ==>|"clinical-document<br/>✅ implemented (flag off)"| WAPI
    WAPI -.->|"billing-statements"| BDMS
    BDMS -.->|"payment-status"| WAPI
    WAPI -.->|"loa-requests"| HICS
    HICS -.->|"loa-status"| WAPI
    WAPI -.->|"aggregate exports"| HADS
    HADS -.->|"export-status"| WAPI
    WAPI -.->|"audit-events"| SAS
    SAS -.->|"account-status / role map"| WAPI
    EMRS & BDMS & HICS & HADS & SAS --- SHARED
```

Solid arrows are implemented; dashed arrows are documented contracts not yet
built on HIMS side.

---

## 4. Shared contract (applies to every module)

These pieces are common to all five legs and are already partly built in HIMS
for EMRS:

**Authentication**
- PatientCare → HIMS calls: `Authorization: Bearer <outbound_token>`,
  `Idempotency-Key`, `X-Request-ID`, `Accept`/`Content-Type: application/json`.
- HIMS → PatientCare webhooks: `X-Partner-Code`, `X-Integration-Key`,
  `X-Webhook-Timestamp`, `X-Webhook-Signature`, `X-Event-Id`.
  **No `Authorization` header.**
- Human sessions and Sanctum user tokens are rejected on partner routes.

**Signing**
`X-Webhook-Signature = lowercase_hex(HMAC-SHA256(webhook_secret, timestamp + "." + exact_raw_body))`
with a replay window of `INTEGRATION_WEBHOOK_TOLERANCE_SECONDS` (300 s).
Never re-serialize JSON between signing and sending.

**Idempotency**
`(partner, event_id)` for webhooks (header `X-Event-Id` wins over body
`event_id`) and `Idempotency-Key` for calls into HIMS. The first response is
stored and replayed; a replay may carry a new `request_id`.

**Error envelope**
```json
{"success":false,"code":"...","message":"...","request_id":"..."}
```
Typical: 401 auth/signature/replay · 403 partner lacks ability · 404 unknown
opaque reference · 409 state/version/conflict · 422 validation · 429 rate limit
· 500 unexpected.

**Privacy**
Patient-level payloads require `DATA_PRIVACY` consent plus the module's sharing
consent (`EMRS_SHARING`, `BDMS_SHARING`, `HICS_SHARING`, …). HADS exports are
aggregate-only with no patient subject. SAS exchanges opaque account references
only. Opaque partner-scoped references are used everywhere; internal IDs never
leave HIMS.

**Rate limit:** 60 requests/minute (VRDS is 30/minute).

---

## 5. EMRS — implemented

### 5.1 PatientCare → HIMS (receive)

```
POST /api/v1/integrations/emrs/encounters
POST /api/v1/integrations/emrs/discharge-summaries
```
Middleware `integration.partner:emrs` + `throttle:60,1`.

Encounter payload:
```json
{"patient_ref":"opaque-patient-ref","encounter_ref":"opaque-encounter-ref",
 "encounter_type":"OUTPATIENT","started_at":"2026-11-18T09:00:00+08:00",
 "ended_at":"2026-11-18T09:30:00+08:00","diagnosis_code":"Z00.0"}
```

Discharge payload:
```json
{"patient_ref":"opaque-patient-ref","encounter_ref":"opaque-encounter-ref",
 "discharge_ref":"opaque-discharge-ref","discharged_at":"2026-11-18T10:00:00+08:00"}
```

Processing:
```mermaid
sequenceDiagram
    participant PC as PatientCare
    participant MW as VerifyPartnerOutboundToken
    participant IC as EmrsIntegrationController
    participant IE as IntegrationEventService
    participant DB as HIMS database
    PC->>MW: POST + Bearer + Idempotency-Key + X-Request-ID
    alt invalid token
        MW-->>PC: 401 unauthorized
    else human session
        MW-->>PC: 403 forbidden
    end
    MW->>IC: authorized
    IC->>IE: find('emrs', Idempotency-Key)
    alt already processed
        IC-->>PC: replay saved response (fresh request_id)
    end
    IC->>IC: validate fields
    IC->>DB: resolve patient_ref
    alt unknown patient_ref
        IC-->>PC: 404 unknown_patient_ref (remembered)
    else ref conflicts
        IC-->>PC: 409 *_conflict (remembered)
    else ok
        IC->>DB: create row / acknowledge duplicate + audit
        IC-->>PC: 200 success envelope
    end
```

Success (200):
```json
{"success":true,"external_id":"12","status":"RECEIVED",
 "data":{"encounter_ref":"opaque","status":"RECEIVED","duplicate":false},
 "request_id":"request-id"}
```

Errors: `unauthorized` 401 · `forbidden` 403 · `unknown_patient_ref` /
`unknown_encounter_ref` 404 · `encounter_ref_conflict` / `discharge_ref_conflict`
/ `patient_ref_conflict` 409 · `idempotency_key_required` / validation 422 ·
429 rate limit.

Mapping prerequisite — PatientCare exports their opaque references with
`integrations:export-patient-refs <input.csv> <output.csv> --partner=emrs`
(input: `patient_id,patient_no`; output: `patient_ref,patient_no,partner`).
**Crosswalk requirement:** the `patient_no` in their input must be our HIMS
`P-…` number (their `patient_id` → our `patient_no` pairing comes from the
hospital master patient index); the export contains no names/MRNs. Then import
the output here:
```bash
php artisan integrations:import-patient-refs patientrefs-emrs.csv --partner=emrs --dry-run
php artisan integrations:import-patient-refs patientrefs-emrs.csv --partner=emrs
```
CSV `patient_ref,patient_no[,partner]`. Unknown refs are rejected; patients are
never auto-created.

### 5.2 HIMS → PatientCare (signed webhook)

```
POST https://patientaccess.djnrmhs.com/api/v1/integrations/emrs/webhooks/clinical-document
```
Headers: `X-Partner-Code: emrs`, `X-Integration-Key`, `X-Webhook-Timestamp`,
`X-Webhook-Signature`, `X-Event-Id`; **no `Authorization`**.

Body (exactly):
```json
{"event_id":"emrs-doc-…","encounter_ref":"opaque","document_ref":"opaque","status":"AVAILABLE"}
```
`status` is `AVAILABLE`, `RECEIVED` or `REJECTED` on first record; no transition
graph; duplicate `document_ref` on the same encounter returns its stored status;
reuse on another encounter is 409. `encounter_ref` ≤64 chars and
`document_ref` ≤191, both `^[A-Za-z0-9._:-]+$`.

Outbox lifecycle: `PENDING` → `SENT` (2xx; terminal) · `FAILED` (retry with
exponential backoff, max 8 attempts) · `DEAD` (terminal 4xx or exhausted).
Retries resend the same raw body/`event_id` with a fresh timestamp.

```bash
php artisan integrations:notify-clinical-document <encounter_ref> [document_ref] \
    --status=AVAILABLE --source=lab_result
php artisan integrations:push-webhooks     # scheduled every minute
```

### 5.3 UI surfaces

| Page | Shows |
|---|---|
| Patient List (`emr.patient-registry`) | `EMRS` source filter + `EMRS (n)` badge |
| Patient Records (`emr.patient-records`) | External Records: patient ref, encounters, discharges, clinical documents |
| Medical History (`emr.medical-history`) | External Records card: encounters + clinical documents |

Existing PII masking and module permissions are unchanged.

---

## 6. BDMS — Billing & Discharge Management (contract documented, not built)

**Our module:** invoices (`INV-`), payments/receipts (`RCPT-`), discharge
clearances (billing/insurance/pharmacy/lab checklist), ledger/SOA. Existing
integrations: FIN-CORE GL posting (outbox) and planned IBMS bed-release.

**PatientCare contract**
- PatientCare → HIMS: `POST /billing-statements` (used for both a statement
  and a billing-clearance request)
  ```json
  {"patient_ref":"opaque","statement_ref":"opaque","encounter_ref":null,
   "admission_ref":"opaque","total":"1250.00","currency":"PHP"}
  ```
  Expected response: `{"success":true,"external_id":"bdms-statement-123","status":"RECEIVED"}`
- HIMS → PatientCare: `POST /api/v1/integrations/bdms/webhooks/payment-status`
  ```json
  {"event_id":"bdms-payment-event-1","external_id":"bdms-statement-123",
   "status":"PAID","payment_ref":"bdms-payment-123"}
  ```
- Statuses: bills unset → `REQUESTED`/`RECEIVED`/`UNPAID`; `REQUESTED` →
  `RECEIVED`/`UNPAID`/`REJECTED`; `RECEIVED` → `UNPAID`/`PAID`/`REJECTED`;
  `UNPAID` → `PAID`/`REJECTED`; `PAID` → `CLEARED`. Clearance requests may go
  from `REQUESTED`/`RECEIVED`/`UNPAID`/`PAID` to `CLEARED`/`REJECTED`.
  Same-state accepted; `PAID`/`CLEARED` require `payment_ref`.
- Privacy: opaque patient/statement/encounter/admission refs, total + currency
  only. No line items, identity, or clinical detail. Patient consent applies.

**HIMS-side plan**
1. Receive route `POST /api/v1/integrations/bdms/billing-statements`
   (`integration.partner:bdms`, `Idempotency-Key`, shared event store).
2. Reference maps: `statement_ref → invoices/clearances`, `admission_ref →
   admissions`, `encounter_ref → admissions/encounters`, `patient_ref →
   patients` (generalize the mapping table).
3. Tracking tables `integration_billing_statements` (+ link to
   `discharge_clearances`), conflict rules mirroring EMRS.
4. Reuse the webhook outbox for payment/clearance status changes; stable
   `event_id` per `(statement_ref, status, payment_ref)`.
5. Consent gate (`DATA_PRIVACY` + BDMS sharing) before patient-level sends.
6. Tests mirroring the EMRS suite; UI status on billing ledger/clearance pages.
7. Gate: PatientCare must approve statement totals and matching rules first.

---

## 7. HICS — HMO / Insurance Claims (contract documented, not built)

**Our module:** claims lifecycle vs PhilHealth/HMO, insurer/package master
data, claim documents.

**PatientCare contract**
- PatientCare → HIMS: `POST /loa-requests`
  ```json
  {"patient_ref":"opaque","admission_ref":"opaque","request_ref":null,
   "coverage_code":"PLAN-CODE","requested_amount":"5000.00"}
  ```
- HIMS → PatientCare: `POST /api/v1/integrations/hics/webhooks/loa-status`
  ```json
  {"event_id":"hics-loa-event-1","external_id":"hics-loa-123",
   "status":"APPROVED","approved_amount":"4500.00","payer_reference":"opaque"}
  ```
- Statuses: `PENDING` → `APPROVED`/`DENIED`/`EXPIRED`/`CANCELLED`; same-state
  accepted; final states are terminal. `APPROVED` requires a non-negative
  `approved_amount`.
- Privacy: opaque patient/admission/care-request refs, coverage code, amounts,
  optional opaque payer ref. No policy-holder names or full insurance records.

**HIMS-side plan**
1. Receive route `POST /api/v1/integrations/hics/loa-requests` resolving to an
   `Admission` or `CareRequest`.
2. Table `integration_loa_requests` (external ref, local link, status,
   approved amount, payer ref) + reference maps.
3. Send signed `loa-status` on local claim/LOA decisions; dedupe by event id.
4. Consent gate (`HICS` sharing); audit every decision.
5. UI on admission/claims screens for authorized roles only; tests.

---

## 8. HADS — Analytics (contract documented, not built)

**Our module:** executive/financial/operational dashboards, reports and
scheduled reports.

**PatientCare contract**
- PatientCare → HIMS: `POST /exports`
  ```json
  {"export_id":"opaque","dataset":"triage_levels","from":"2026-11-01",
   "to":"2026-11-14","format":"csv","row_count":5,
   "content_encoding":"base64","content":"YQ=="}
  ```
  Datasets: `appointments`, `encounters`, `triage_levels`, `er_visits`,
  `bed_occupancy`, `billing_totals`.
- HIMS → PatientCare: `POST /api/v1/integrations/hads/webhooks/export-status`
  ```json
  {"event_id":"hads-event-1","export_id":"opaque","status":"PROCESSING"}
  ```
- Statuses: `QUEUED` → `PROCESSING`/`READY`/`FAILED`/`EXPIRED`;
  `PROCESSING` → `READY`/`FAILED`/`EXPIRED`; `READY` → `EXPIRED`. Same-state
  accepted; `FAILED`/`EXPIRED` terminal.
- Privacy: aggregate rows/date range only. No patient subject, identifiers,
  names, contact details or free text.

**HIMS-side plan**
1. Receive route `POST /api/v1/integrations/hads/exports` with strict dataset
   allowlist, size limit and base64 validation.
2. Store snapshots in `integration_analytics_exports` with retention
   (`INTEGRATION_EXPORT_RETENTION_DAYS`); never execute content.
3. Send `export-status` transitions; no patient consent gate, but record a
   disclosure with a null patient subject.
4. Surface received exports on the Reports/Analytics page for authorized roles.
5. Tests: dataset allowlist, status graph, invalid transitions 409.

---

## 9. SAS — Security & Administration (contract documented, not built)

**Our module:** RBAC, audit trail, backups, settings, account requests.

**PatientCare contract**
- PatientCare → HIMS: `POST /audit-events`
  ```json
  {"event_type":"LOGIN_FAILURE","actor_ref":"opaque-user-ref",
   "timestamp":"2026-11-18T10:00:00+08:00","outcome":"FAILURE"}
  ```
- HIMS → PatientCare: `POST /api/v1/integrations/sas/webhooks/account-status`
  ```json
  {"event_id":"sas-account-event-1","external_id":"opaque-user-ref","status":"SUSPENDED"}
  ```
  and `PUT /api/v1/integrations/sas/users/{externalId}`
  ```json
  {"event_id":"sas-role-event-1","external_id":"opaque-user-ref","role":"nurse"}
  ```
- Account statuses: `ACTIVE`, `SUSPENDED`, `DISABLED`; `DISABLED` is terminal.
  SAS may reactivate only a SAS-suspended account and may not disable local
  admin/super-admin accounts. Role allowlist: `doctor`, `nurse`,
  `registration`; arbitrary roles, user creation, `admin`, `super-admin`
  rejected.
- Privacy: opaque actor/account refs, event type, timestamp, outcome, status,
  allowlisted role only. No names, credentials, patient data or full accounts.

**HIMS-side plan**
1. Receive route `POST /api/v1/integrations/sas/audit-events`; validate and
   append to our audit trail (dedupe by event id; never authenticate on it).
2. Opaque user-reference map (`integration_user_refs`) for account/role events.
3. Send account-status and role changes only for allowlisted roles, never for
   `admin`/`super-admin`, with protection rules mirrored and tested.
4. Reuse the webhook outbox; no patient data in payloads.
5. Tests: privileged-account protection, terminal `DISABLED`, role allowlist.

---

## 10. Reusable building blocks

Already built for EMRS and reusable for the other four legs:

| Piece | Where | Reuse |
|---|---|---|
| Partner token middleware | `app/Http/Middleware/VerifyPartnerOutboundToken.php` | per-partner config |
| Inbound idempotency store | `IntegrationEventService` + `integration_events` | all partners |
| HMAC signer | `app/Services/WebhookSigner.php` | all webhooks |
| Webhook delivery | `IntegrationWebhookService` + `integration_webhook_outbox` + `DeliverIntegrationWebhook` | generalize per partner |
| Outbox dispatch | `integrations:push-webhooks` | already scheduled every minute |
| Opaque mapping import | `integrations:import-patient-refs` | generalize for statement/admission/user refs |

Proposed generalization: an `integration_reference_maps` table
(`partner`, `resource_type`, `external_ref`, `resource_id`) replacing
partner-specific mapping tables, while keeping `integration_patient_refs` for
compatibility.

---

## 11. Configuration (current + planned)

### Implemented (HIMS)

| Variable | Purpose |
|---|---|
| `INTEGRATION_EMRS_PARTNER_CODE` | `emrs` |
| `INTEGRATION_EMRS_OUTBOUND_TOKEN` | Bearer PatientCare sends us — **Secret** |
| `INTEGRATION_WEBHOOK_TOLERANCE_SECONDS` | replay window (300) |
| `INTEGRATION_EMRS_WEBHOOK_ENABLED` | outbound webhook (default `false`) |
| `INTEGRATION_EMRS_WEBHOOK_URL` | PatientCare clinical-document URL |
| `INTEGRATION_EMRS_INTEGRATION_KEY` | sent as `X-Integration-Key` — **Secret** |
| `INTEGRATION_EMRS_WEBHOOK_SECRET` | HMAC secret — **Secret** |
| `INTEGRATION_WEBHOOK_MAX_ATTEMPTS` | attempts before `DEAD` (8) |

### Planned (per partner `bdms`, `hics`, `hads`, `sas`)

`INTEGRATION_{PARTNER}_PARTNER_CODE`, `INTEGRATION_{PARTNER}_OUTBOUND_TOKEN`
(they call us), `INTEGRATION_{PARTNER}_INTEGRATION_KEY` + `INTEGRATION_{PARTNER}_WEBHOOK_SECRET`
(we call them), `INTEGRATION_{PARTNER}_WEBHOOK_URL`, and the matching
`{MODULE}_SHARING_CONSENT_VERSION`. Secrets only in HostForge.

### PatientCare (their side)

`INTEGRATION_EMRS_BASE_URL=https://<hims-host>/api/v1/integrations/emrs` (their
base includes the prefix), the same outbound token, their API key, our webhook
secret, and `INTEGRATION_MODE` (they stay `mock` until approval).

---

## 12. Activation checklist

1. Agree base/webhook URLs and credential ownership per module with
   PatientCare.
2. Exchange secrets through the approved vault (never in the repo).
3. Provide/import opaque reference mappings per module.
4. HIMS: run migrations, set env values, `php artisan config:clear`.
5. HIMS: enable only the approved leg; keep the rest off.
6. Functional tests (`php artisan test --filter=...`), then signed smoke calls.
7. PatientCare flips its partner + global mode to `live` (their documented
   sequence); confirm an end-to-end event per module.
8. Roll back by disabling the leg and returning PatientCare to `mock`.

---

## 13. Scope boundaries and open items

**Implemented on HIMS side today**
- EMRS encounter/discharge receive + clinical-document send (flagged)
- opaque patient mapping import and EMR page display
- FIN-CORE GL posting from BDMS (different partner, not PatientCare)

**Documented but not built on HIMS side**
- BDMS, HICS, HADS, SAS legs with PatientCare

**Explicitly not supported**
- patient auto-creation from any integration
- names/MRNs/contact/addresses/free text/full records
- remote clinical-document file fetching
- a general "everything about EMRS" data API

**Open items**
- consent/disclosure implementation on HIMS side for patient-level payloads
- what local entity maps to a "clinical document"
- automatic (vs command-driven) clinical-document trigger
- whether SPRS → EMRS registration and IBMS → BDMS admission sync (separate
  contracts, post-defense) are pursued
- per-module privacy approval and partner contract sign-off
