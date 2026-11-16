# Users & Roles — token API integration

Token-based endpoints for integrating systems that need to list, create or
update HIMS user accounts and read the role catalog. Same Role Permission
Matrix, validation rules and audit trail as the web console.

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

## 3. Access control

Per the Role Permission Matrix (`app/Models/User.php`), the `admin` module
is **FULL only for System Administrator** — every other role gets `403` on
all endpoints in this group, including read-only ones. Validation failures
return `422` with a standard Laravel `errors` bag; writes always land in
the audit trail (`activity_logs`, module `Administration`) with the calling
account attached.

## 4. Smoke test (PowerShell, local)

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
