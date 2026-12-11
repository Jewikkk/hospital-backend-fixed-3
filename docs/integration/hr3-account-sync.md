# HR3 (Performance & Development) account sync — HIMS integration

HIMS initiates every call. HR3 gives us a base URL and a dedicated
`X-API-Key`; they do not need our domain or a HIMS token, and they never
call HIMS. No password is ever sent in either direction — HR3 issues its
own random temporary password (`must_change_password`) and activation
email for newly created accounts.

```
HR3 (hr3.djnrmhs.com)                       HIMS (administration.djnrmhs.com)
──────────────────────                      ─────────────────────────────────
 GET /users?role=administrator ◀── hr3:sync-users (every 5 min + button)
                                            → pull admin into Pending
                                              Account Requests (admin reviews)
 POST /users ◀─── HIMS creates an account ── after-commit queued job
 PATCH /users/{id} ◀─ HIMS updates / locks / archives an account
```

Phase 1 scope: **only the HR3 System Administrator account** is synced
(role `administrator`, narrowed further by `HR3_SYNC_ONLY_EMAIL`).
Staff sync later is a config change in `config/hr3.php` (clear the
whitelist, extend the role maps) — no code change. HR3 already supports
the phase-2 account-request endpoints (`GET /account-requests?status=pending`,
`PATCH /account-requests/{request_number}/reject`).

## Setup

Set these in the HostForge env editor (or locally in `.env`):

| Key | Value |
|---|---|
| `HR3_SYNC_ENABLED` | `true` (default); `false` makes both legs a logged no-op |
| `HR3_BASE_URL` | `https://hr3.djnrmhs.com/api/v1/integrations/admin` (no trailing slash) |
| `HR3_API_KEY` | the dedicated key, delivered out-of-band — never committed. Same value as `HIMS_SAS_API_KEY` on the HR3 server |
| `HR3_TIMEOUT` | seconds, default `10` |
| `HR3_SYNC_ONLY_EMAIL` | phase-1 whitelist, e.g. `sysadmin@djnrmhs.com`; empty = all mapped roles |

All fields live in [`config/hr3.php`](../../config/hr3.php). Only
`HR3_API_KEY` is a secret; the rest is plain configuration.

## 1. Inbound: `GET /users?role=administrator` → pending account requests

Runs automatically every 5 minutes via the scheduler
(`hr3:sync-users` in `routes/console.php`, `withoutOverlapping`), or on
demand:

```bash
php artisan hr3:sync-users --dry-run   # show what would import
php artisan hr3:sync-users             # import
```

Or press **Sync HR1-style "Sync HR3"** on Security & Administration →
Users & Roles (System Administrator only) — same `Hr3UserImportService`
code path as the command.

HR3's actual response for the phase-1 account (no pagination links
today; `fetchUsers()` tolerates a `links.next` if they add pagination
when staff sync starts):

```json
{
  "data": [
    { "id": 1, "external_id": "1", "sas_user_id": null,
      "name": "Lorenxz Fabriga", "email": "sysadmin@djnrmhs.com",
      "employee_id": "SYS-ADMIN", "department": "Hospital Administration",
      "role": "administrator", "status": "active" }
  ]
}
```

- Each row becomes `UserAccountRequest` with `source=hr3`,
  `external_ref=HR3-<HR3 id>`, `emp_id=employee_id`, suggested role from
  the inbound map (`administrator` → `System Administrator`), and the
  raw payload kept for review. **No user is auto-created** — an admin
  reviews and creates it on Users & Roles, exactly like
  SPRS/IBMS/Core HR/LOG1.
- Phase-1 scope: rows whose role has no inbound mapping, or whose email
  does not match `HR3_SYNC_ONLY_EMAIL` (when set), are skipped and
  counted as out-of-scope.
- Inactive accounts and emails that already exist in HIMS are skipped.
- Idempotent on `(source, external_ref)` and email; safe to re-run
  every 5 minutes. A run that imports nothing writes no audit row (no
  scheduler spam); imports are audited under module `Administration`.
- Converting a pulled request stores the HR3 id in
  `users.hr3_user_id` and marks the HIMS record **monitor-only**
  (`users.hr3_monitor_only`): an unknowable random password, held out
  of HIMS authentication by middleware at any status. The person logs
  in to HR3 only, but HIMS administers that login: local `status`
  mirrors the desired HR3 state, so HIMS Lock/Archive disables the
  HR3 login and Unlock/Restore re-enables it. See §2.

## 2. Outbound: HIMS changes → `POST`/`PATCH /users`

Triggers after the HIMS transaction commits, on **all** paths (web
console and `POST/PATCH /api/admin/users`): create, update,
lock/unlock, archive, restore. `PushUserToHr3` is queued (`tries=3`,
backoff 10/60/300s).

`POST /users` payload (no password) — matches the HR3 contract:

```json
{
  "sas_user_id": "HIMS-12",
  "email": "sysadmin@djnrmhs.com",
  "name": "Lorenxz Fabriga",
  "department": "Hospital Administration",
  "role": "administrator",
  "employee_id": "SYS-ADMIN",
  "send_activation_email": true
}
```

- `sas_user_id` is required: our stable unique id. Prefix `HIMS-`
  (config `hr3.sas_id_prefix`); HR3's POST is idempotent on it —
  re-sending returns `200` with the existing user, new users return
  `201` — so retries never duplicate.
- `department` max 100; `employee_id` optional (max 50);
  `role` must be an HR3 role (`administrator` in phase 1).
- `send_activation_email` defaults true; **no password is ever sent** —
  HR3 generates a random temporary password and emails the activation.
- Unknown/extra keys are not sent.

The response's **`external_id`** (top-level; HR3 also returns `id` and
`data.external_id`) is stored in `users.hr3_user_id`; later changes use
`PATCH /users/{external_id}` with the same identity fields plus
`status` (`active`/`inactive`) **only** — HR3 confirmed no `active`
boolean is wanted. `inactive` disables login (`is_active=false`);
`active` re-enables and clears any lockout counter. A user pulled from
HR3 already has that id recorded when the admin converts its request,
so it is PATCHed, never duplicated.

**Role filter:** only HIMS roles present in `config/hr3.php → role_map`
are synced (phase 1: `System Administrator` → `administrator`).
Hospital-only roles are deliberately absent: having a hospital account
must never grant HR3 access.

**Origin validation:** partner-origin accounts sync only to their own
system. `PushUserToSupplyChain` skips HR3-origin accounts
(monitor-only or converted from an `hr3` request) and `PushUserToHr3`
skips Supply Chain-origin accounts — without this, the
`System Administrator` role mapping in both systems would cross-sync
accounts (and mislabel their Activity Log entries). Manual creations
with no origin request still sync per the role maps.

**Monitor-only control:** users converted from a pulled HR3 account
are `hr3_monitor_only`. They can never authenticate into HIMS
(unknowable random password + middleware/token holdout at any status),
but HIMS controls their HR3 login: `PushUserToHr3` handles only
lock-state events for these records — Lock/Archive PATCH HR3 with
exactly `{status: "inactive"}`, Unlock/Restore PATCH exactly
`{status: "active"}` — and skips create/update events (HR3 is the
source of truth for identity fields). Archive moves the record to the
Archive Center as usual (restorable); permanent force-deletion stays
blocked (403) so the HR3 link/control record survives. Manual HIMS
account creation (not from a pulled HR3 request) is unaffected and
still syncs both ways; a future phase-2 account-request conversion
(`AR-...` ref) will likewise be a normal login-capable account.

## 3. Failure semantics and recovery

- `X-API-Key` is sent on every request and never logged.
- 4xx = terminal (they rejected the payload). Audited as `Failed`, no retry.
- 5xx / timeout / transport = retryable by the queue. After 3 attempts
  the job's `failed()` writes a `Critical` audit entry with the recovery
  command.
- Manual re-push, synchronous (works without a queue worker):

  ```bash
  php artisan hr3:repush 12                 # PATCH if id known, else POST
  php artisan hr3:repush 12 --event=status  # created|updated|status|archived
  ```

Re-runnable anytime. Prerequisites for the automatic paths: the
scheduler cron (`php artisan schedule:run` every minute) and a queue
worker must be running on the server.

## 4. Phase 2 (staff account requests) — contract already supported by HR3

When HR3 requests staff accounts, the LOG1 queue pattern applies
unchanged: `GET /account-requests?status=pending` pulls requests into
`UserAccountRequest`, Review & Create POSTs `/users` with `request_id`
+ `reviewed_by_name` so HR3 marks it provisioned and sends the
activation email, and Dismiss calls
`PATCH /account-requests/{request_number}/reject`. To enable: clear
`HR3_SYNC_ONLY_EMAIL`, extend both role maps in `config/hr3.php` with
HR3's staff role values, and add the queue pull (the `PushUserToHr3`
job already accepts `requestId`/`reviewedByName`).
