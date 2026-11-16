# Account-creation flow — other systems → HIMS via API

How a partner system (SPRS / IBMS / Core HR) gets staff accounts for HIMS. The partner
**never creates accounts**: it pushes the data an account needs over the API,
HIMS holds it as a pending request, and a System Administrator creates the
account on the Users & Roles screen from that data.

> API reference (endpoints, payloads, smoke tests):
> [`users-roles-api.md`](./users-roles-api.md) — this document is the flow.

---

## 1. Systems and direction of data

| System | Team | Role in this flow |
|---|---|---|
| **SPRS** | Team 5 — Patient Access | Source system: pushes account-creation data for its staff |
| **IBMS** | Team 5 — Inpatient / bed mgmt | Source system: same, second fixed partner |
| **Core HR** | Employee system of record | Also an inbound source (`corehr`); HIMS pushes the created account back to it — see [`corehr-account-sync.md`](./corehr-account-sync.md) |
| **HIMS SAS** (this repo) | Team 7 — Security & Administration | Receives requests, stores them, admin creates accounts; pushes the created account to Core HR |

Data flows **one way** for account creation: partner → HIMS. For Core HR
there is a matching outbound leg (HIMS → Core HR once the account is
created); see [`corehr-account-sync.md`](./corehr-account-sync.md). Other
partners learn the outcome by pushing the same `external_ref` again
(idempotent 200) or out-of-band.

```
┌──────────────┐  account data    ┌───────────────────────────┐  Review &    ┌───────────────┐
│ SPRS (T5)    │ ───────────────▶ │                           │  Create      │               │
│ IBMS (T5)    │  POST /api/      │  HIMS — SAS (Team 7)      │ ───────────▶ │ Active user   │
│              │  account-requests│  Users & Roles console    │  (System     │ account       │
└──────────────┘                  └───────────────────────────┘  Admin)      └───────────────┘
```

## 2. The rule: request now, account later

An automated system is not allowed to mint logins for the hospital's core
system. So the integration is split by trust:

- **Machine (partner)** — may *push data only*. Its token carries the single
  Sanctum ability `account-requests:ingest`, which unlocks
  `POST /api/account-requests` and nothing else. `GET/POST /api/admin/users`
  returns `403` for it.
- **Human (System Administrator)** — the only path that creates the account:
  the pending request opens the existing Add User form prefilled; the admin
  edits, sets the initial password, and submits. Submitting marks the
  request `Converted` and links it to the new user.

Nothing is auto-approved. Every conversion names the admin who did it
(`reviewed_by`) and lands in the audit trail.

## 3. One-time setup (per partner system)

```
Partner team                          HIMS team (SAS)
────────────                          ────────────────────────────────────────
1. Agree on the source tag:           4. Create a dedicated service account
   "sprs" / "ibms" / "corehr"          (any Active account; not a human)
2. Nominate the service account       5. php artisan partner:token <email>
   email to HIMS                         → prints the ingest token ONCE
3. Await token                        6. Hand the token over securely
                                      7. Rotate anytime: rerun with --revoke
```

The token is shown once and audited (`Minted partner ingest token …`).
Whoever holds it can only push account requests — losing it exposes nothing
else.

## 4. Runtime flow (one request, start to finish)

```
[Partner: SPRS/IBMS]        [HIMS ingest API]         [SA — Users & Roles]        [HIMS DB]
        │                           │                          │                       │
        │ (1) POST /api/account-requests                       │                       │
        │     source, external_ref, name, email, emp_id,       │                       │
        │     department, suggested_role?, payload?            │                       │
        ├──────────────────────────▶│                          │                       │
        │                           │ (2) validate + store     │                       │
        │      201 { Pending }      │     status = Pending     │                       │
        │◀──────────────────────────┼──────────────────────────┼──────────────────────▶│
        │                           │                          │                       │
        │                           │        (3) sidebar card "Pending Account         │
        │                           │            Requests" shows the data              │
        │                           │                          │                       │
        │                           │        (4a) Review & Create ──────┐              │
        │                           │        Add User modal prefilled   │              │
        │                           │        → 201 user Active          │              │
        │                           │        → request Converted        │              │
        │                           │        → converted_user_id linked │              │
        │                           │                          │        (5) audit trail │
        │                           │        (4b) Dismiss (with reason)                │
        │                           │            → request Dismissed                   │
        │                           │                          │                       │
        │ (6) optional retry of the SAME external_ref           │                       │
        ├──────────────────────────▶│                          │                       │
        │      200 { same row }     │  idempotent — original   │                       │
        │◀──────────────────────────┤  status wins             │                       │
```

Partner-side loop: push once; if the HTTP call failed or timed out, push the
same body again — `(source, external_ref)` makes the retry safe. Never reuse
an `external_ref` for a different person.

## 5. The data the partner sends (the contract)

This is the payload an account is created FROM — send it complete:

| Field | Req? | Rules | Used for |
|---|---|---|---|
| `source` | ✔ | `sprs`, `ibms` or `corehr` (fixed allow-list) | Tag shown on the request card |
| `external_ref` | — | ≤100 chars, unique per source | Idempotent retries; your traceability |
| `name` | ✔ | ≤255 chars | Prefills "Full Name" in Add User |
| `email` | ✔ | valid email, ≤255 chars | Prefills "Email"; becomes the login |
| `emp_id` | ✔ | ≤50 chars, becomes unique in HIMS | Prefills "Employee ID" |
| `department` | ✔ | ≤255 chars | Prefills "Department" |
| `suggested_role` | — | one of the 10 assignable roles | Advisory chip — the **admin decides** |
| `payload` | — | any JSON object | Stored verbatim for review; never returned |

Minimum viable push:

```json
{
  "source": "sprs",
  "external_ref": "SPRS-REQ-0007",
  "name": "Maria Santos",
  "email": "maria.santos@hospital.local",
  "emp_id": "EMP-SPRS-001",
  "department": "Nursing"
}
```

## 6. Responses the partner must handle

| Status | Meaning | Partner action |
|---|---|---|
| `201` | Stored as `Pending` | Done — wait for admin review |
| `200` + "already received" | Same `(source, external_ref)` pushed before | Treat as success; inspect `data.status` |
| `422` | Validation failed (`errors` bag) | Fix the field(s), re-push with the same `external_ref` |
| `401` | No/expired token | Get a new ingest token from HIMS |
| `403` | Token lacks `account-requests:ingest` | Use the ingest token, not a human login token |
| `429` | Rate limit (30/min) | Back off and retry |

## 7. Request lifecycle (state machine)

```
                 push                admin Review & Create
   (nothing) ─────────▶ ● Pending ────────────────────────▶ ● Converted
                            │                               (linked user id,
                            │ admin Dismiss                  reviewed_by/at)
                            ▼
                       ● Dismissed (reason kept)
```

- No state is ever deleted — Converted/Dismissed rows keep who reviewed them
  and when, so the decision history survives account archival.
- A Converted/Dismissed request can never be linked or dismissed again
  (validated server-side; a stale retry gets a validation error).

## 8. Security properties

1. **Least privilege** — ingest token ≠ admin token. Push ≠ create.
2. **Human in the loop** — accounts exist only after an admin submits the
   Add User form; suggested roles are advisory.
3. **Attributable** — ingest, mint, conversion and dismissal all land in
   `activity_logs` (module *Administration*, PII-masked details).
4. **Idempotent** — safe retries, no duplicate queues on network flaps.
5. **Rate-limited** — 30 pushes/min per token (brute-force spam guard).
6. **Fixed sources** — only `sprs`, `ibms` and `corehr` accepted; adding a partner is a
   code change (one allow-list entry), never an open-ended free-text field.

## 9. Who does what

| | Partner (SPRS / IBMS) | HIMS (SAS) |
|---|---|---|
| Setup | Nominate service account email | Create account, mint + hand over token |
| Runtime | Push complete data, handle the response table | Validate, store, show pending card |
| Approval | — | Review & Create (or Dismiss) as System Administrator |
| Identity data accuracy | Owns it (names/emails/emp_ids) | Reviews before creating the login |
| Password | Never sent | Admin sets the initial password in the form |
| Audit | — | Every step recorded |

## 10. Try it (local)

```powershell
# as HIMS team: mint the token (once)
php artisan partner:token sprs-service@hims.local

# as the partner: push
$tok = @{ Authorization = "Bearer <ingest-token>" }
Invoke-RestMethod -Method Post -Uri "http://localhost:8000/api/account-requests" `
  -Headers ($tok + @{ 'Content-Type' = 'application/json' }) -Body (@{
    source='sprs'; external_ref='SPRS-REQ-0007'; name='Maria Santos'
    email='maria.santos@hospital.local'; emp_id='EMP-SPRS-001'
    department='Nursing'; suggested_role='Nurse'
  } | ConvertTo-Json)
# → open Users & Roles → "Pending Account Requests" → Review & Create
```

Full smoke suite incl. the admin side: [`users-roles-api.md` §5](./users-roles-api.md).
