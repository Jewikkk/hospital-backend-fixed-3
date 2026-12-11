# Supply Chain (LOG1) account sync — HIMS integration

HIMS initiates every call. Supply Chain gives us a base URL and a dedicated
`X-API-Key`; they do not need our domain or a HIMS token, and they never call
HIMS. No password is ever sent in either direction.

```
Supply Chain (LOG1)                       HIMS (administration.djnrmhs.com)
───────────────────                       ────────────────────────────────
 GET /users  ◀──── supplychain:sync-users ── pull staff into Pending
                                            Account Requests (admin reviews)
 POST /users ◀─── HIMS creates an account ── after-commit queued job
 PATCH /users/{id} ◀─ HIMS updates / locks / archives an account
 LOG1 sends its own activation / password-setup email — HIMS has no SSO and
 never transmits credentials.
```

## Setup

Set these in the HostForge env editor (or locally in `.env`):

| Key | Value |
|---|---|
| `SUPPLYCHAIN_SYNC_ENABLED` | `true` (default); `false` makes both legs a logged no-op |
| `SUPPLYCHAIN_BASE_URL` | `https://supply.djnrmhs.com/api/v1/integrations/admin` (no trailing slash) |
| `SUPPLYCHAIN_API_KEY` | the dedicated key, delivered out-of-band — never committed |
| `SUPPLYCHAIN_TIMEOUT` | seconds, default `10` |

All fields live in [`config/supplychain.php`](../../config/supplychain.php).

## 1. Inbound: `GET /users` → pending account requests

```bash
php artisan supplychain:sync-users --dry-run   # show what would import
php artisan supplychain:sync-users             # import
```

Or press **Sync LOG1** on Security & Administration → Users & Roles
(System Administrator only). Uses `SupplyChainUserImportService` — same code
path as the command.

Expected response shape (the one assumption to confirm with their team):

```json
{
  "data": [
    { "id": "LOG1-7", "name": "Juan Dela Cruz", "email": "juan@supply.test",
      "emp_id": "EMP-L1-007", "department": "Warehouse",
      "role": "inventory_manager", "status": "active" }
  ],
  "links": { "next": null }
}
```

- Each row becomes `UserAccountRequest` with `source=supplychain`,
  `external_ref=SUPPLY-<LOG1 id>`, suggested role from the inbound map, and
  the raw payload kept for review. **No user is auto-created** — an admin
  reviews and creates it on Users & Roles, exactly like SPRS/IBMS/Core HR.
- Inactive staff and emails that already exist in HIMS are skipped.
- Idempotent on `(source, external_ref)` and email; safe to re-run.
- Every run writes an audit entry (module `Administration`).

## 2. Outbound: HIMS changes → `POST`/`PATCH /users`

Triggers after the HIMS transaction commits, on **all** paths (web console
and `POST/PATCH /api/admin/users`): create, update, lock/unlock, archive.
`PushUserToSupplyChain` is queued (`tries=3`, backoff 10/60/300s).

`POST /users` payload (no password) — matches the partner contract:

```json
{
  "sas_user_id": "HIMS-12",
  "email": "juan@supply.test",
  "name": "Juan Dela Cruz",
  "department": "Warehouse",
  "role": "inventory_manager",
  "employee_id": "EMP-L1-007",
  "send_activation_email": true
}
```

- `sas_user_id` is required (max 100): our stable unique id. Prefix `HIMS-`
  (config `supplychain.sas_id_prefix`); re-sending the same id returns
  `200 linked`/`updated`/`unchanged`, so retries never duplicate.
- `name` may be our single full-name field, or we would send
  `first_name` + `surname` (+ `middle_name`) if our side split it. It doesn't.
- `department` max 100; `employee_id` optional (max 50; LOG1 generates
  `EMP-XXXX` when absent); `role` must be one of the seven LOG1 roles.
- `send_activation_email` defaults true; **no password is ever sent** — LOG1
  issues its own activation/password-setup email.
- Unknown/extra keys are not sent; validation mismatch returns `422` with an
  `errors` object.

The created response's **`external_id`** is stored in
`users.supplychain_user_id`; later changes use `PATCH /users/{external_id}`
with the same identity fields plus `status` (`inactive`/`active`) and
`active` (`false`/`true`) for deactivate/reactivate. A user pulled from LOG1
already has that id recorded when the admin converts its request, so it is
PATCHed, never duplicated.

**Role filter:** only HIMS roles present in `config/supplychain.php → role_map`
are synced. Physician, Nurse, Claims Officer and Unassigned are deliberately
HIMS-only: having a hospital account must never grant supply-chain access.
Accounts originating from HR3 (monitor-only, or converted from an `hr3`
request) are also skipped by origin validation in `PushUserToSupplyChain` —
`System Administrator` mapping in both role maps must never provision an
HR3 account into LOG1 (and symmetrically, `PushUserToHr3` skips
Supply Chain-origin accounts). Manual creations with no origin request
still sync per the role maps.

## 3. Failure semantics and recovery

- `X-API-Key` is sent on every request; it is constant-time irrelevant here
  (we are the client) but never logged.
- 4xx = terminal (they rejected the payload). Audited as `Failed`, no retry.
- 5xx / timeout / transport = retryable by the queue. After 3 attempts the
  job's `failed()` writes a `Critical` audit entry with the recovery command.
- Manual re-push, synchronous (works without a queue worker):

  ```bash
  php artisan supplychain:repush 12                 # PATCH if id known, else POST
  php artisan supplychain:repush 12 --event=status  # created|updated|status|archived
  ```

## 3b. LOG1 account-request queue

LOG1 can also request a new staff account itself. HIMS pulls it, an admin
reviews, then HIMS creates BOTH sides.

```http
GET /account-requests?status=pending    X-API-Key: <key>     (or ?status=all)
POST /users                              X-API-Key: <key>     + request_id, reviewed_by_name
PATCH /account-requests/{request_number}/reject  X-API-Key: <key>   { rejection_reason, reviewed_by_name }
```

- **Sync LOG1** (`php artisan supplychain:sync-requests` / button) pulls pending
  requests into `UserAccountRequest` (`source=supplychain`, `external_ref=AR-<request_number>`,
  `suggested_role=System Administrator` for `administrator`, admin can adjust).
  Nothing auto-creates; `emp_id` falls back to `LOG1-<request_number>`.
- **Review & Create** makes the local HIMS user AND POSTs `/users` with
  `request_id` (the `AR-...` ref) + `reviewed_by_name` so LOG1 marks it
  provisioned and sends the activation email.
- **Dismiss** calls `/reject` on LOG1 for `source=supplychain`, then marks
  the local request Dismissed. Best-effort; local state still records it.

## 4. Answer to their two questions

**a. HIMS fields / roles.** Staff fields: `name`, `email`, `emp_id`,
`department`, `role`, derived `user_type` (`super_admin`/`admin`/`staff`/
`doctor`/`patient`), `status` (`Active`/`Locked`), `mfa`, `email_verified_at`.
Assignable roles (10): System Administrator, Hospital Administrator, Medical
Records Officer, Billing Officer, Cashier / Finance Officer, Claims Officer,
Department Head, Physician, Nurse, Data Analyst (plus `Unassigned`). Mapping
to LOG1 roles is the `role_map` above and is a business decision to confirm
with them; the seven LOG1 roles are `administrator`, `inventory_manager`,
`warehouse_staff`, `pharmacy_staff`, `finance_reviewer`, `auditor`, `viewer`.

**b. Login to LOG1.** HIMS has no SSO and sends no staff activation email —
the admin sets a temporary password in HIMS and the account starts Active
with email pre-verified. For LOG1, **LOG1 must send its own activation /
password-setup email**; HIMS pushes identity and role only. SSO would be a
separate project.

## 5. Contract items still to confirm with their team

The service isolates all wire-format assumptions in `SupplyChainApiService`;
adjust there when their real contract arrives:

- exact field names (`emp_id` vs `employeeId`), and role values casing;
- pagination (`links.next` vs page/per_page);
- whether `POST /users` returns the new id in `external_id` or `data.external_id`;
- exact `GET /account-requests` field names (`request_number`, name parts, `employee_id`).

Known: deactivate sends `status:"inactive"` + `active:false`; `administrator`→`System Administrator`;
`external_id` stores the LOG1 user id; `POST /users` adds `request_id` + `reviewed_by_name`.
