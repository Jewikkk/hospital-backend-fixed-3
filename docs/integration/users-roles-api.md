# Users & Roles — token API integration

Token-based endpoints for integrating systems that need to list, create or
update HIMS user accounts and read the role catalog. Same Role Permission
Matrix, validation rules and audit trail as the web console.

> Looking for the end-to-end **integration flow** with the partner systems
> (SPRS / IBMS / Core HR pushing account data for admin review)? See
> [`account-requests-flow.md`](./account-requests-flow.md).

## Base URL (local testing)

```
http://localhost:8000/api
```

All endpoints require a **Bearer token** (Laravel Sanctum) and an **Active**
account. Account status `Pending`/`Locked` → `403`.

## 1. Get a token

```http
POST /api/token
Content-Type: application/json

{
  "email": "admin@example.com",
  "password": "...",
  "device_name": "integration-client"
}
```

Response: `{ "token": "1|xxxxxxxx..." }` — send it on every call:

```http
Authorization: Bearer 1|xxxxxxxx...
```

If the account has MFA enrolled with the email method, first call
`POST /api/mfa/send-code` and include the emailed code as `mfa_code` in
`POST /api/token`.

## 2. Endpoints

| Method | Path | Body | Notes |
|---|---|---|---|
| `GET` | `/admin/roles` | — | All 11 roles (10 assignable + `Unassigned`) with their module permissions |
| `GET` | `/admin/users` | — | Paginated; filters: `search`, `role`, `user_type`, `status`, `department`, `per_page` (max 100) |
| `POST` | `/admin/users` | see below | Create account (`201`); validated like the web Add User form |
| `GET` | `/admin/users/{id}` | — | Single user + its resolved `permissions` row |
| `PUT`/`PATCH` | `/admin/users/{id}` | see below | Update fields and/or change role |
| `PATCH` | `/admin/users/{id}/toggle-lock` | — | Flip `Active` ↔ `Locked` (cannot lock yourself) |
| `POST` | `/account-requests` | see below | Push an account-creation request (`201`) — **ingest-only token**, see section 3 |

### Create (`POST /api/admin/users`)

```json
{
  "name": "Integration Nurse",
  "email": "integration.nurse@example.test",
  "emp_id": "EMP-8001",
  "department": "Nursing",
  "role": "Physician",
  "password": "Str0ng!Passw0rd",
  "password_confirmation": "Str0ng!Passw0rd"
}
```

Response `201`:

```json
{
  "data": {
    "id": 12,
    "name": "Integration Nurse",
    "email": "integration.nurse@example.test",
    "emp_id": "EMP-8001",
    "department": "Nursing",
    "role": "Physician",
    "user_type": "doctor",
    "user_type_label": "Doctor",
    "status": "Active",
    "mfa_enabled": false,
    "permissions": { "dashboard": "full", "emr": "full", "billing": "none", "claims": "read", "analytics": "read", "admin": "none" }
  }
}
```

Accounts created through this endpoint are pre-approved (`Active`, email
pre-verified) — an administrator is vouching for them, exactly like the web
Add User screen.

### Update (`PATCH /api/admin/users/{id}`)

`name`, `email`, `emp_id`, `department`, `role` — all required (same as the
web edit form). `user_type` follows `role` automatically. `password` is not
updated here (that stays with the profile/password flows).

## 3. Partner account requests (ingest — SPRS / IBMS / Core HR)

Partner systems that need HIMS staff accounts do **not** create them. They
push the data needed for the account and a System Administrator creates the
account after reviewing it on **Security & Administration > Users & Roles**
(sidebar card "Pending Account Requests").

```
SPRS/IBMS ──POST /api/account-requests──▶ pending request (user_account_requests)
                                                   │
Users & Roles sidebar card ── Review & Create ──▶ Add User modal prefilled
                                                   │ admin submits
                                                   ▼
                                    user account (Active) + request Converted
```

### One-time setup: the ingest token

The ingest endpoint is deliberately **outside** the `module:admin` group and
requires the dedicated Sanctum ability `account-requests:ingest` — a token
that can push requests but can never create, update or lock users. The
normal login endpoint issues only `module:...` abilities, so mint the
partner token once per partner system on the HIMS server:

```bash
php artisan partner:token sprs-service@hims.local
```

Use a dedicated (not human) account. The command prints the token once and
writes an audit entry; `--revoke` rotates it.

### Push a request

```http
POST /api/account-requests
Authorization: Bearer <ingest-token>
Content-Type: application/json

{
  "source": "sprs",
  "external_ref": "SPRS-REQ-0007",
  "name": "Maria Santos",
  "email": "maria.santos@hospital.local",
  "emp_id": "EMP-SPRS-001",
  "department": "Nursing",
  "suggested_role": "Nurse",
  "payload": { "issued_by": "hr.officer@sprs.local" }
}
```

| Field | Rules |
|---|---|
| `source` | required — fixed allow-list: `sprs`, `ibms` or `corehr` |
| `external_ref` | optional — your own request id; makes retries idempotent |
| `name` / `email` / `emp_id` / `department` | required (this is the data the admin sees in the card) |
| `suggested_role` | optional — must be one of the 10 assignable roles; advisory only, the admin picks the real one |
| `payload` | optional — stored verbatim for review; never returned by the API |

Responses:

- `201` — stored; the admin sees it on the Users & Roles sidebar card.
- `200` `{ "message": "Account request already received.", ... }` — the same
  `source` + `external_ref` was pushed before (safe retry); the original row
  is returned either way.
- `422` — validation errors (unknown source, unknown role, missing fields).
- `403` — token lacks `account-requests:ingest`.

The admin then either **Review & Create** (opens the existing Add User modal
prefilled; submitting it marks the request `Converted` and links the new
user) or **Dismiss** (marks it `Dismissed` with a reason). Both actions land
in the same audit trail.

## 4. Access control

Per the Role Permission Matrix (`app/Models/User.php`), the `admin` module
is **FULL only for System Administrator** — every other role gets `403` on
all endpoints in this group, including read-only ones. Validation failures
return `422` with a standard Laravel `errors` bag; writes always land in
the audit trail (`activity_logs`, module `Administration`) with the calling
account attached.

## 5. Smoke test (PowerShell, local)

```powershell
$base = 'http://localhost:8000/api'
$token = (Invoke-RestMethod -Method Post -Uri "$base/token" -ContentType 'application/json' -Body (@{ email='turbanada.jeric.villamor@gmail.com'; password='TurbanadaAdmin2026' } | ConvertTo-Json)).token
$auth = @{ Authorization = "Bearer $token" }

# Role catalog
Invoke-RestMethod -Uri "$base/admin/roles" -Headers $auth

# List users
Invoke-RestMethod -Uri "$base/admin/users?per_page=5" -Headers $auth

# Create a user
Invoke-RestMethod -Method Post -Uri "$base/admin/users" -Headers ($auth + @{ 'Content-Type' = 'application/json' }) -Body (@{
  name='Integration Nurse'; email='integration.nurse@example.test'; emp_id='EMP-8001'
  department='Nursing'; role='Physician'; password='Str0ng!Passw0rd'; password_confirmation='Str0ng!Passw0rd'
} | ConvertTo-Json)

# Lock / unlock (idempotent flip)
Invoke-RestMethod -Method Patch -Uri "$base/admin/users/12/toggle-lock" -Headers $auth
```

Note: the local dev account above only exists on a machine with seeded data
(`php artisan db:seed`). Use your own System Administrator credentials.

### Partner ingest smoke (after `php artisan partner:token ...`)

```powershell
$partner = @{ Authorization = "Bearer <ingest-token>" }
Invoke-RestMethod -Method Post -Uri "$base/account-requests" -Headers ($partner + @{ 'Content-Type' = 'application/json' }) -Body (@{
  source='sprs'; external_ref='SPRS-REQ-0007'
  name='Maria Santos'; email='maria.santos@hospital.local'; emp_id='EMP-SPRS-001'
  department='Nursing'; suggested_role='Nurse'
} | ConvertTo-Json)
# 201 → check the Users & Roles sidebar card, then Review & Create or Dismiss.
```
