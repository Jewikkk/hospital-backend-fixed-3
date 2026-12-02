# Core HR account sync — end-to-end flow (HIMS ↔ Core HR)

The closed loop between HIMS and Core HR. Core HR decides WHO needs an
account; HIMS holds it as a pending request for a System Administrator to
review; when that admin creates the account, HIMS pushes the creation
details back to Core HR, which registers the employee account on its side.

> API endpoints (ingest + create): [`users-roles-api.md`](./users-roles-api.md)
> Partner push flow: [`account-requests-flow.md`](./account-requests-flow.md) —
> this doc covers the Core HR leg (inbound `corehr` source + outbound push).

```
Core HR                                        HIMS (administration.djnrmhs.com)
─────────                                        ─────────────────────────────────
 A.  COREHR → HIMS      POST /api/account-requests
        new-employee    source = "corehr"        → Pending Account Requests card
        data (contract  external_ref,            on Users & Roles; admin reviews
        in account-     name/email/emp_id/…    → Review & Create (Add User modal
        requests-flow)  (or Dismiss)              prefilled) or Dismiss

 B.  Admin creates the account (web Add User / API POST /api/admin/users)
        user Active, email pre-verified — the account EXISTS at this point
        and is never rolled back over this integration

 C.  HIMS → COREHR      POST {COREHR_BASE_URL}/api/accounts
        account-        queued job (retry 5xx/transport, 4xx terminal)
        creation        → Core HR uses it as the EMPLOYEE ACCOUNT
        details         (hims_user_id + external_ref correlate the records)

 D.  Fallback:          php artisan corehr:repush {userId|email}   (sync, works
                        without a queue worker; re-runnable anytime)
```

## 1. Direction A — how HR1's data gets INTO HIMS

The HR1 (Core HR) system **cannot be modified** (it is the other team's
system), and its API is behind a two-step password + verification-code
login — so instead of an HTTP push, HIMS reads HR1's database **read-only**
and imports new accounts as pending requests:

```bash
php artisan corehr:sync-accounts           # import what's new
php artisan corehr:sync-accounts --dry-run # show what would import
```

Or press the **Sync HR1** button on the Users & Roles page (System
Administrator only) — same import, run in-request.

Rules of the import (see `app/Services/Hr1AccountImportService.php`):

- Read-only SQL: joins HR1's `users` + `employees` tables.
- Every account the HIMS side has not seen before becomes a pending
  request: `source=corehr`, `external_ref=HR1-<hr1 user id>`,
  `emp_id=employees.employee_code` when present, else `HR1-<id>`,
  `department` from the employee profile, else `General`.
- Idempotent: the `(source, external_ref)` unique index + the email check
  against the `users` table make re-runs no-ops.
- Roles imported: `HR1`–`HR4`, `ADMIN`, `EMPLOYEE`, `TRAINEE`,
  `HR_OFFICER`, `HR_STAFF` — `SUPER_ADMIN` and `PATIENT` are excluded.
- The full HR1 snapshot (role, employee_code, position, created_at) is kept
  verbatim in the request's `payload`.

Configuration (env; the sync is on by default):

| Key | Purpose |
|---|---|
| `HR1_DB_HOST` / `HR1_DB_PORT` | HR1's MySQL host/port (default `127.0.0.1:3306`) |
| `HR1_DB_DATABASE` | HR1 database (default `hr3_system`) |
| `HR1_DB_USERNAME` / `HR1_DB_PASSWORD` | credentials (use a read-only user if possible) |
| `HR1_SYNC_ENABLED` | `false` disables the command and the button |
| `HR1_DB_CONNECTION` | override the named connection (default `hr1`) |

### Where to run it

- **On HostForge** — if BOTH apps live in the same HostForge account, the
  HR1 database (`mariadb-*.internal`) is usually reachable from the HIMS
  container. Set `HR1_DB_*` in the HIMS env editor with HR1's cloud
  credentials (host/database/user from HR SYSTEM's `hims.env`; the
  password is the one typed when H1 cloud mode starts), then trigger a
  deployment and run `php artisan corehr:sync-accounts` in the app shell.
- **From your PC** — when HR1 stays on the PC/XAMPP, the HIMS domain can
  never reach it; instead run the sync locally against a copy of HR1's DB
  (or let the pending import be created on the HIMS domain in a one-shot
  run when both systems come up together), or ask the HR1 team to add a
  push hook (POST /api/account-requests, `source=corehr`) — the HIMS side
  of that contract is fully built and documented.

## Direction A (HTTP push — HR1 built-in pusher, `POST /api/employees/sync`)

HR1 (the newer HR SYSTEM build) has its own push button: it POSTs the whole
employee roster to

```http
POST https://administration.djnrmhs.com/api/employees/sync
Authorization: Bearer <HR1_INTEGRATION_API_KEY>
x-api-key: <HR1_INTEGRATION_API_KEY>
Content-Type: application/json

{
  "source": "HIMS", "system": "HR1",
  "sentAt": "2026-11-18T18:54:17+08:00",
  "count": 4,
  "meta": {"source": "HIMS", "system": "HR1"},
  "data": [ {
      "employeeId": "USR-2", "firstName": "Maria", "lastName": "Santos",
      "middleName": null, "suffix": null,
      "employmentType": "Full-time", "employmentStatus": "Regular",
      "email": "maria@example.test", "department": "HR Administration",
      "position": "HR Officer", "status": "active",
      "hireDate": "2024-06-03", "updatedAt": "2026-11-18 18:22:46"
  } ]
}
```

Implemented in HIMS (`EmployeeSyncController`) — machine-to-machine, gated by
a **shared integration key**, not Sanctum. The key is sent in BOTH
`x-api-key` and `Authorization: Bearer`; either is accepted. Set
`HR1_INTEGRATION_API_KEY` in the HIMS env (empty key → 503). Constant-time
compared; the key never appears in the response.

Behaviour:

- Creates a **pending account request** per employee (`source=corehr`) —
  the same review pipeline as every other partner request. Nothing here
  creates, updates or locks a user.
- `external_ref` normalises to `HR1-<numeric id>` (`USR-2` → `HR1-2`) so a
  push deduplicates against the read-only DB import for the same employee.
  Re-pushes of the same roster are no-ops (`already_received`).
- Employees whose email already exists in HIMS are skipped
  (`skipped_existing_user`); employees with `status` ≠ `active` (or without
  a name) are rejected and listed under `rejected` with a reason.
- The verbatim employee object is stored in the request's `payload`.
- Response `200`:
  `{ ok, received, created, already_received, skipped_existing_user, rejected[] }`.
  `401` = wrong/missing key; `503` = not configured; `422` = malformed body.
- Audit: one `Administration` log line per push (`Info`).

Configuration (env; the push is disabled until the key is set):

| Key | Purpose |
|---|---|
| `HR1_INTEGRATION_API_KEY` | Shared secret; sent by HR1 as `x-api-key` and `Authorization: Bearer` |

Note: the older HTTP push hook described below (`/api/account-requests`,
`source=corehr`) still exists and accepts single partner requests; the
roster pusher above is the one HR1's "Sync Employees" button uses.

### Direction A (HTTP push hook — single request, legacy)

If the HR1 team ever agrees to a one-line push hook on account creation,
the same users flow through the ordinary ingest endpoint — the source is
the only difference:

```http
POST https://administration.djnrmhs.com/api/account-requests
Authorization: Bearer <corehr-ingest-token>
Content-Type: application/json

{
  "source": "corehr",
  "external_ref": "COREHR-2026-0042",
  "name": "Maria Santos",
  "email": "maria.santos@hospital.local",
  "emp_id": "EMP-CORE-0001",
  "department": "Nursing",
  "suggested_role": "Nurse"
}
```

- Sources accepted over the wire: `sprs`, `ibms`, `corehr`. `manual` is
  never accepted (it marks admin-created accounts, set server-side only).
- Token: `php artisan partner:token corehr-service@hims.local` on the
  server — ability `account-requests:ingest`, cannot create accounts.
- Everything else (validation, idempotency, pending queue, review) behaves
  exactly like [account-requests-flow.md](./account-requests-flow.md).

## 2. Direction B/C — Account created → Core HR receives the details (outbound)

Fires for EVERY new staff account (any creation path): web Add User,
Review & Create from a pending request, and the token API
`POST /api/admin/users`. Fire-and-forget, AFTER the account transaction
commits.

### Payload (JSON body, `Authorization: Bearer <COREHR_API_KEY>`)

```json
{
  "hims_user_id": 17,
  "emp_id": "EMP-CORE-0001",
  "name": "Maria Santos",
  "email": "maria.santos@hospital.local",
  "department": "Nursing",
  "role": "Nurse",
  "user_type": "staff",
  "source": "corehr",
  "external_ref": "COREHR-2026-0042",
  "requested_at": "2026-11-16T05:00:02+00:00",
  "reviewed_by": { "user_id": 15, "name": "Demo Admin" },
  "approved_at": "2026-11-16T05:00:04+00:00"
}
```

| Field | Meaning |
|---|---|
| `hims_user_id` | PK in HIMS — Core HR stores it as the cross-system link |
| `emp_id` | Employee number — the natural key back to the Core HR employee |
| `source` | `sprs` / `ibms` / `corehr` / **`manual`** (manually created) |
| `external_ref` | The id sent in Direction A (null for manual accounts) |
| `requested_at` | When Core HR pushed the request (null for manual) |
| `reviewed_by` | The System Administrator who approved + `approved_at` |

**No password is ever sent.** Core HR registers the account from this
identity/org payload and issues its own credentials.

### What Core HR must implement to accept this

1. Endpoint: `POST {COREHR_BASE_URL}{COREHR_PUSH_PATH}` (default `/api/accounts`,
   env-overridable without a code deploy).
2. Auth: `Authorization: Bearer <COREHR_API_KEY>` — the key is shared
   out-of-band and configured in HIMS via env.
3. Idempotency: treat `hims_user_id` (or `emp_id`) as unique; re-POSTs of
   the same account must return `200`/`201` and not duplicate the employee.
4. Status semantics: `2xx` = accepted. `4xx` = permanent rejection (HIMS
   will NOT retry). `5xx`/unreachable = HIMS retries.

### Failure behavior (contract of this integration)

| Core HR answers/behaves | HIMS does |
|---|---|
| 2xx | audit `Info — Pushed account … to Core HR` |
| 4xx | **no retry**; audit `Warning — Core HR rejected account …` |
| 5xx / timeout / DNS / refused | retries (3 attempts: 10s/60s/300s); audit `Critical — Core HR push FAILED …` after the last attempt |
| No queue worker (HostForge) | the job runs inline but never breaks account creation; failure is audited the same |
| Not configured (`COREHR_BASE_URL` empty) | push skipped, audited as skipped; accounts created normally |
| Deleted before push | push skipped, audited |

Recovery: `php artisan corehr:repush 17` (or the email) re-sends the SAME
correlation payload synchronously and exits non-zero on failure. Use it after
an outage or once the Core HR endpoint goes live.

## 3. Configuration (HostForge env editor — never commit keys)

| Key | Default | Notes |
|---|---|---|
| `COREHR_PUSH_ENABLED` | `true` | `false` disables the push silently (audited skip) |
| `COREHR_BASE_URL` | *(empty)* | Core HR origin, e.g. `https://corehr.example.test` |
| `COREHR_PUSH_PATH` | `/api/accounts` | Path on Core HR side |
| `COREHR_API_KEY` | *(empty)* | Shared bearer key from Core HR team |
| `COREHR_TIMEOUT` | `10` | Per-request timeout (s) |

Template values live in `.env.production.example` (and `.env.example`).

## 4. Domain deployment checklist

1. Deploy contains no new migration — run `composer release` only for the
   usual env/build steps (already part of the deploy).
2. Set `COREHR_*` in the HostForge env editor; start with `COREHR_BASE_URL`
   empty if Core HR's side isn't live yet (everything keeps working).
3. If Core HR pushes IN, mint the `corehr` token on the server:
   `php artisan partner:token corehr-service@hims.local` and hand it over.
4. Egress: the HostForge server must reach `COREHR_BASE_URL` (host allow-list
   + TLS); Core HR must accept the domain's egress IP if it restricts.
5. Live smoke (both directions): Core HR pushes a request → admin converts it
   → check `Activity Logs (Administration)` for `Pushed account … to Core HR`
   and confirm Core HR received the payload.

## 5. Troubleshooting

| Symptom | Check |
|---|---|
| Card empty after Core HR pushes | Token wrong (ingest ability) or `source` not in `sprs/ibms/corehr` |
| Accounts created, no rows in Core HR | `COREHR_BASE_URL` empty → audited as skipped; else `Activity Logs` for `Critical — Core HR push FAILED` |
| `Rejected — HTTP 4xx` in audit | Payload/auth rejected by Core HR — their side owns the contract; `corehr:repush` after they fix it |
| Want retries after an outage | `php artisan queue:work --tries=3 --stop-when-empty` once, or `php artisan corehr:repush <user>` |
