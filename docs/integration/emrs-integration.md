# EMRS ↔ PatientCare integration

HIMS (this repo, Team 7) is the **EMRS**. The other group, **PatientCare /
Patient Access** (`kairveb/patientcare`, `POST /api/v1/...` on their side,
partner code `emrs`), exchanges **metadata only** with it.

Contract source: PatientCare's *Partner integration guide* +
`docs/INTEGRATION_ARCHITECTURE.md`. That guide states it is **not a
partner-approved production contract** — confirm every field, status,
identifier mapping, privacy purpose and endpoint with the partner group before
live traffic, and keep PatientCare in **mock mode** until then.

A shareable, diagrammed version of **our** side of this flow (for PatientCare's
review) is in [`patientcare-integration-flow.md`](./patientcare-integration-flow.md).

## Privacy (hard boundary)

Only **opaque references** + minimal metadata cross. **No patient names,
contact details, MRNs, addresses, free-text clinical narratives, or full
records** are ever sent or stored on this side. No remote file is fetched;
`document_ref` is metadata only. Patient-level outbound payloads on PatientCare
require `DATA_PRIVACY` + `EMRS_SHARING` consent; our payloads carry no patient
subject. (See `docs/privacy.md`.)

## Direction 1 — PatientCare → HIMS (receive)

PatientCare **outbound** calls use `Authorization: Bearer <outbound_token>`,
`Idempotency-Key`, `X-Request-ID`, `Accept: application/json`,
`Content-Type: application/json`. Human sessions and Sanctum user tokens are
rejected by the `integration.partner` middleware. Rate limit 60/minute.

Our base must be set on PatientCare as
`INTEGRATION_EMRS_BASE_URL=https://<our-host>/api/v1/integrations/emrs`
(they append `/encounters` / `/discharge-summaries`).

```
POST /api/v1/integrations/emrs/encounters
POST /api/v1/integrations/emrs/discharge-summaries
```

Encounter payload (only opaque refs + metadata):

```json
{"patient_ref":"opaque","encounter_ref":"opaque","encounter_type":"OUTPATIENT",
 "started_at":"2026-11-18T09:00:00+08:00","ended_at":"2026-11-18T09:30:00+08:00","diagnosis_code":"Z00.0"}
```

Discharge payload: `{"patient_ref"?, "encounter_ref","discharge_ref","discharged_at"}`.

Success (200):

```json
{"success":true,"external_id":"12","status":"RECEIVED",
 "data":{"encounter_ref":"opaque","status":"RECEIVED","duplicate":false},"request_id":"..."}
```

Errors `{success:false,code,message,request_id}`:
401 `unauthorized` · 403 `forbidden` · 404 `unknown_patient_ref`/`unknown_encounter_ref`
· 409 `*_conflict` · 422 `idempotency_key_required`/validation · 429 rate limit.

## Direction 2 — HIMS → PatientCare (outbound webhook, clinical document)

We notify PatientCare when an opaque clinical document is available. **Off by
default** (`INTEGRATION_EMRS_WEBHOOK_ENABLED=false`); nothing is sent until
enabled AND fully configured.

```
POST {INTEGRATION_EMRS_WEBHOOK_URL}
     https://patientaccess.djnrmhs.com/api/v1/integrations/emrs/webhooks/clinical-document
```

Headers (and **no `Authorization`** — the receiver rejects it):

| Header | Value |
|---|---|
| `X-Partner-Code` | `emrs` |
| `X-Integration-Key` | `INTEGRATION_EMRS_INTEGRATION_KEY` (partner-issued; partner stores only a hash) |
| `X-Webhook-Timestamp` | decimal Unix seconds; within `INTEGRATION_WEBHOOK_TOLERANCE_SECONDS` (300) |
| `X-Webhook-Signature` | `lowercase_hex(HMAC-SHA256(secret, timestamp + "." + exact_raw_body))` |
| `X-Event-Id` | stable event id; sent identical to body `event_id` |
| `Content-Type` | `application/json` |

Body — exactly, nothing more:

```json
{"event_id":"emrs-doc-…","encounter_ref":"opaque","document_ref":"opaque","status":"AVAILABLE"}
```

- `encounter_ref` must resolve to an encounter we already sent on this partner;
  regex `^[A-Za-z0-9._:-]+$`; `encounter_ref` ≤64, `document_ref` ≤191.
- `status`: `AVAILABLE`, `RECEIVED`, or `REJECTED`. No transition graph; a
  repeated `document_ref` for the same encounter returns stored status; reuse
  against another encounter → **409**. `event_id` dedupe `(partner,event_id)`.
- Success: `{"success":true,"data":{"status":"AVAILABLE"},"request_id":"…"}`;
  any 2xx accepted.
- **Signing:** sign the exact bytes sent; never re-serialize JSON between
  signing and sending. Contract synthetic check: timestamp `1700000000`, body
  `{"event_id":"evt-123","status":"READY"}`, secret `illustrative-only-not-a-secret`
  → `1822abb509c904d6b3dc34f1e52cbbeaf297f619ad2179b19942990d0aef8ac6`.
  (Historical timestamp; a real receiver rejects replay.)
- We **do not send `Authorization`.** We persist our own record of the document
  for the UI + audit; no narrative/file is stored or transmitted.
- Signature secret and API key are **separate** credentials from the
  PatientCare→HIMS `INTEGRATION_EMRS_OUTBOUND_TOKEN`.

### Outbox / retries

Each webhook is an `integration_webhook_outbox` row (`PENDING` → `SENT` |
`FAILED` + `next_attempt_at` | `DEAD`; `429`/`5xx`/transport retry, `4xx`
terminal; exponential backoff cap 1h, `INTEGRATION_WEBHOOK_MAX_ATTEMPTS`
default 8). Retry sends the **same raw body** + `event_id`, re-signed with a
fresh timestamp. Dispatch:

```bash
php artisan integrations:push-webhooks            # schedule every minute
php artisan integrations:notify-clinical-document <encounter_ref> [document_ref] \
    --status=AVAILABLE --source=lab_result
```

## Idempotency (inbound)

Every inbound callback carries `Idempotency-Key`. First response for
`(partner='emrs', key)` saved in `integration_events`; retry returns it with
the current `X-Request-ID`. Unique index makes concurrent retries safe.

## Patient mapping (required first)

`patient_ref` is meaningless on its own. PatientCare generates partner-scoped
opaque UUIDs (`integration_reference_maps`) and, since their Dec 8 delivery
fixes, exports them with:

```bash
# PatientCare side: input CSV columns patient_id,patient_no ->
# output CSV columns patient_ref,patient_no,partner
php artisan integrations:export-patient-refs crosswalk.csv patientrefs-emrs.csv --partner=emrs
```

> **Crosswalk requirement (agree this with them first):** the export echoes the
> `patient_no` from its input file verbatim. That value must be **our** HIMS
> `P-…` patient number — their `patient_id` → our `patient_no` pairing is the
> hospital master-patient-index crosswalk. Their export itself contains no
> patient names or MRNs.

Then import that output here (the `partner` column is honoured):

```bash
php artisan integrations:import-patient-refs patientrefs-emrs.csv --partner=emrs --dry-run
php artisan integrations:import-patient-refs patientrefs-emrs.csv --partner=emrs
```

CSV columns `patient_ref,patient_no[,partner]`. Unknown `patient_ref` → 404;
the patient is never auto-created. The mapping CSV contains patient numbers —
treat it as sensitive; don't commit it. `encounter_ref` is the opaque reference
PatientCare sends and stores in `integration_encounters.encounter_ref`.

## Data stored

| Table | Contents |
|---|---|
| `integration_events` | inbound idempotency keys + first responses |
| `integration_patient_refs` | `patient_ref` → local `patients.id` |
| `integration_encounters` | encounter ref/type, timestamps, optional ICD, status |
| `integration_discharge_summaries` | discharge ref + timestamp, linked to encounter |
| `integration_clinical_documents` | opaque `document_ref`, `encounter_ref`, status, source |
| `integration_webhook_outbox` | signed webhook queue + last response |

No names, contact details, free text or remote files are stored.

## Pages

- **Patient List** (`emr.patient-registry`): source filter (`EMRS`) + `EMRS (n)`
  badge on mapped patients with received encounters.
- **Patient Records** (`emr.patient-records`): "External Records — PatientCare /
  EMRS" panel: opaque patient ref, encounters, discharge summaries, and
  **clinical-document** `document_ref` + status.
- Existing PII masking and module permissions unchanged.

## Configuration

| Key | Purpose |
|---|---|
| `INTEGRATION_EMRS_OUTBOUND_TOKEN` | Bearer token issued by PatientCare **for them to call us** — **Secret** |
| `INTEGRATION_EMRS_PARTNER_CODE` | `emrs` |
| `INTEGRATION_WEBHOOK_TOLERANCE_SECONDS` | replay window (300) |
| `INTEGRATION_EMRS_WEBHOOK_ENABLED` | outbound webhook on/off (default false) |
| `INTEGRATION_EMRS_WEBHOOK_URL` | PatientCare clinical-document URL |
| `INTEGRATION_EMRS_INTEGRATION_KEY` | **our key issued by PatientCare** → `X-Integration-Key` — **Secret** |
| `INTEGRATION_EMRS_WEBHOOK_SECRET` | shared HMAC secret for `X-Webhook-Signature` — **Secret** |
| `INTEGRATION_WEBHOOK_MAX_ATTEMPTS` | outbound attempts before DEAD (8) |

On PatientCare's side: `INTEGRATION_EMRS_BASE_URL`, `INTEGRATION_EMRS_OUTBOUND_TOKEN`
(same value), `INTEGRATION_EMRS_API_KEY`, `INTEGRATION_EMRS_WEBHOOK_SECRET`
(same value), and they must move `emrs` + global `INTEGRATION_MODE` to `live`.

After setting env values: `php artisan config:clear`, `composer release`;
scheduler `php artisan schedule:run` every minute; a queue worker running.
Secrets live in HostForge; never in the repo.
