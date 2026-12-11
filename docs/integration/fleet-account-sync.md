# Fleet Management (LOG2) account sync — HIMS integration

HIMS initiates every call. Fleet Management gives us a base URL and a
dedicated `X-API-Key`; they do not need our domain or a HIMS token, and they
never call HIMS. No password is ever sent in either direction — LOG2 sends
its own activation / password-setup email when a new account is provisioned.

```
Fleet Management (LOG2)                  HIMS (administration.djnrmhs.com)
──────────────────────                   ────────────────────────────────
 GET /users  ◀──── fleet:sync-users ──── pull staff into Pending
                                           Account Requests (admin reviews)
 GET /account-requests?status=pending ◀── fleet:sync-requests / Sync LOG2
 POST /users ◀─── HIMS creates an account ── after-commit queued job
 PATCH /users/{id} ◀─ HIMS profile updates for linked accounts
                        (lock/archive/restore deferred — no API call)
 PATCH /account-requests/{n}/reject ◀─ admin dismisses a queued request
 LOG2 sends its own activation / password-setup email — HIMS never
 transmits credentials.
```

Same approach as LOG1 (Supply Chain), with one deliberate deviation: a
fleet-origin account adopts the **fleet role originally requested** in the
outbound payload (see §2b), because LOG2 roles such as `driver` have no
HIMS equivalent and must not become HIMS roles.

## Setup

Set these in the HostForge env editor (or locally in `.env`):

| Key | Value |
|---|---|
| `FLEET_SYNC_ENABLED` | `true` (default); `false` makes both legs a logged no-op |
| `FLEET_BASE_URL` | `https://fleet.djnrmhs.com/api/v1/integrations/admin` (LOG2-confirmed production URL; LOG2 has no separate staging environment — local testing, then direct production deployment; no trailing slash) |
| `FLEET_API_KEY` | the dedicated key, issued and rotated by LOG2, delivered out-of-band once their receiver endpoints are deployed — never committed |
| `FLEET_TIMEOUT` | seconds, default `10` |

All fields live in [`config/fleet.php`](../../config/fleet.php).

## Authentication

Every HIMS → LOG2 call carries the dedicated machine key:

```http
X-API-Key: <FLEET_API_KEY>
Accept: application/json
Content-Type: application/json
```

The key is never a Sanctum user token, never logged, and only leaves the
HIMS server over HTTPS. LOG2 verifies it (constant-time compare recommended)
and answers `401`/`403` for a bad key. Fleet issues the dedicated production
key and owns rotation; HIMS stores it in the HostForge env editor only.

## 1. Inbound: roster + account-request queue → pending account requests

```bash
php artisan fleet:sync-users --dry-run     # show what would import
php artisan fleet:sync-users               # import roster
php artisan fleet:sync-requests            # import pending queue
```

Or press **Sync LOG2** on Security & Administration → Users & Roles
(System Administrator only). Uses `FleetUserImportService` — same code path
as the commands.

Expected roster response (`GET /users`):

```json
{
  "data": [
    { "id": "LOG2-7", "name": "Juan Dela Cruz", "email": "juan@fleet.test",
      "emp_id": "EMP-FL-007", "department": "Fleet Operations",
      "role": "dispatcher", "status": "active" }
  ],
  "links": { "next": null }
}
```

Expected account-request queue response (`GET /account-requests?status=pending`):

```json
{
  "data": [
    { "request_number": "AR-20261212-0001", "name": "Juan Dela Cruz",
      "email": "juan@fleet.test", "employee_id": "EMP-FL-001",
      "department": "Fleet Operations", "role": "driver",
      "status": "pending" }
  ],
  "links": { "next": null }
}
```

- Each row becomes `UserAccountRequest` with `source=fleet`,
  `external_ref=FLEET-<LOG2 id>` (roster) or `AR-<request_number>` (queue),
  the raw payload kept for review, and an **advisory** `suggested_role` from
  the inbound map (§4). **No user is auto-created** — an admin reviews and
  creates it on Users & Roles, exactly like SPRS/IBMS/Core HR/LOG1.
- Inactive staff and emails that already exist in HIMS are skipped.
  Idempotent on `(source, external_ref)` and email; safe to re-run.
- **Reconciliation:** a row is also skipped when its `emp_id` or email
  already belongs to a HIMS user, or when the same email is already
  pending from another request (roster vs queue), so one person can never
  be queued twice. Identity linking on conversion trusts only HIMS's own
  import-time `FLEET-<id>` external_ref — never ids inside the partner
  payload.
- **Pagination safety:** `links.next` is resolved against the current URL
  (preserving the complete query, e.g. `status=pending`), must stay on the
  configured Fleet origin (scheme/host/port), and HTTP redirects are never
  auto-followed — the `X-API-Key` is only ever sent to the configured
  origin.
- The queue may not provide a hospital `emp_id`; HIMS synthesizes
  `LOG2-<request_number>` so the admin can keep or replace it. A missing
  `department` defaults to LOG2's standard department, `Fleet Operations`.

## 2. Outbound: HIMS changes → `POST`/`PATCH /users`

Triggers after the HIMS transaction commits, on **all** paths (web console
and `POST/PATCH /api/admin/users`): create (provisioning, §2b gates) and
profile update. Lock/unlock, archive and restore are **deferred** — LOG2
does not support centralized lifecycle operations yet, so those events are
audited and skipped without any API call. `PushUserToFleet` is queued
(`tries=3`, backoff 10/60/300s).

`POST /users` payload (no password) — the approved-account callback:

```json
{
  "sas_user_id": "HIMS-12",
  "email": "juan@fleet.test",
  "name": "Juan Dela Cruz",
  "department": "Fleet Operations",
  "role": "dispatcher",
  "employee_id": "EMP-FL-001",
  "send_activation_email": true,
  "request_id": "AR-20261212-0001",
  "reviewed_by_name": "<System Administrator name>"
}
```

- `sas_user_id` is required (max 100): our stable unique id. Prefix `HIMS-`
  (config `fleet.sas_id_prefix`); re-sending the same id returns
  `200 linked`/`updated`/`unchanged`, so retries never duplicate.
- `department` max 100 (defaults to `Fleet Operations` when empty);
  `employee_id` optional (max 50; LOG2 may generate its own when absent);
  `role` must be one of the six LOG2 roles (§4), exact lowercase values.
- `send_activation_email` defaults true; **no password is ever sent** — LOG2
  issues its own activation/password-setup email (random temporary
  credential or one-time link, expiring, must-change-password).
- When the account came from LOG2's queue, `request_id` (the `AR-...` ref)
  and `reviewed_by_name` are included so LOG2 can mark the request
  provisioned.
- Unknown/extra keys are not sent; validation mismatch returns `422` with
  an `errors` object.

The created response's **top-level `external_id`** is stored in
`users.fleet_user_id`; later profile changes use
`PATCH /users/{external_id}` with the same identity fields only — no
`status`/`active`, because lifecycle operations are deferred (§2). A user
pulled from LOG2 already has that id recorded when the admin converts its
request, so it is PATCHed, never duplicated.

### 2b. Requested fleet role adoption + provisioning gate (deviation from LOG1)

For a **fleet-origin** account (converted from a `source=fleet` request),
the outbound `role` is the fleet role originally requested in that
account-request payload — validated against the six-role allowlist in
`config/fleet.php` — regardless of which HIMS role the administrator
picked. Example: a `dispatcher` request converted with HIMS role
*Data Analyst* still POSTs `role: "dispatcher"` to LOG2.

Fleet roles are **not** adopted as HIMS roles: HIMS roles are entries in
the permission matrix (`User::PERMISSIONS`), and an unknown role fails
safe to no module access. The HIMS role remains the administrator's pick;
only the LOG2 payload adopts the requested fleet role. If the requested
role is missing or not in the allowlist, the job falls back to the
HIMS-role map (§4); if that also has no entry, the push is skipped and
audited.

**Provisioning gate (LOG2-confirmed):** creating a *new* fleet account
requires an existing Fleet-origin account request — manually created HIMS
accounts are never provisioned — and initially only `dispatcher` and
`maintenance` (`fleet.provisioning_roles`) are enabled for automatic
provisioning. Privileged roles (`it_admin`, `fleet_manager`), `driver`
and `department_head` stay restricted pending LOG2's additional local
requirements; HIMS accounts for them are still created locally, but the
fleet push is skipped and audited. Profile PATCHes of already-linked
accounts are unaffected by this gate.

## 3. Failure semantics and recovery

- `X-API-Key` is sent on every request and never logged.
- 4xx = terminal (LOG2 rejected the payload). Audited as `Failed`, no retry.
- 5xx / timeout / transport = retryable by the queue. After 3 attempts the
  job's `failed()` writes a `Critical` audit entry with the recovery command.
- Manual re-push, synchronous (works without a queue worker):

  ```bash
  php artisan fleet:repush 12                 # PATCH if id known, else POST
  php artisan fleet:repush 12 --event=created # recovery keeps correlation (below)
  ```

  Recovery preserves the original approval correlation: for accounts
  converted from LOG2's queue, repush replays the linked request's
  `request_id` (AR-...) and the reviewing administrator's name into the
  provisioning call, instead of losing them.

## 3b. Rejecting a queued request

Dismissing a `source=fleet` request in HIMS also rejects it on LOG2
(best-effort; the local Dismissed state still records the decision):

```http
PATCH /account-requests/{request_number}/reject  X-API-Key: <key>
{ "rejection_reason": "...", "reviewed_by_name": "..." }
```

If that callback fails, the HIMS decision still stands but the local row
is flagged `fleet_reject_pending` in its payload. Recover it anytime with:

```bash
php artisan fleet:retry-rejects   # replays pending rejects, clears flags on success
```

## 4. Roles and mapping

The six LOG2 roles, verbatim: `it_admin` (IT Admin / Super Admin),
`fleet_manager` (Fleet Manager / Admin), `dispatcher`, `driver`,
`department_head`, `maintenance`.

**Outbound fallback map, `config/fleet.php → role_map`** (used when a
fleet-origin payload has no valid requested role, and for profile PATCHes;
manual creations are never provisioned — §2b):

| HIMS role | LOG2 role |
|---|---|
| System Administrator | `it_admin` |
| Hospital Administrator | `fleet_manager` |
| Department Head | `department_head` |

All other HIMS roles (Medical Records Officer, Billing Officer,
Cashier / Finance Officer, Claims Officer, Physician, Nurse, Data Analyst,
Unassigned) are deliberately absent: having a hospital account must never
grant fleet access. Fleet-origin accounts use §2b instead.

**Inbound advisory suggestions, `config/fleet.php → inbound_role_map`:**

| LOG2 role | Suggested HIMS role |
|---|---|
| `it_admin` | System Administrator |
| `fleet_manager` | Hospital Administrator |
| `department_head` | Department Head |
| `dispatcher`, `driver`, `maintenance` | *(none — admin decides)* |

**Origin validation:** partner-origin accounts sync only to their own
system. `PushUserToFleet` skips HR3- and Supply Chain-origin accounts;
symmetrically, `PushUserToSupplyChain` and `PushUserToHr3` skip
Fleet-origin accounts — `System Administrator` maps in several role maps
and must never cross-provision a partner admin.

## 5. Contract status (LOG2-confirmed)

Confirmed by LOG2: production base URL
`https://fleet.djnrmhs.com/api/v1/integrations/admin` (no separate staging
environment); `X-API-Key` issued and rotated by Fleet, delivered out-of-band
once their receiver endpoints are deployed; the five receiver endpoints;
wire format per this doc (`data` + `links.next` pagination, top-level
`external_id`, exact lowercase role values, `request_number`/`request_id`
correlation, single `name` field); the six roles and §2b adoption;
`Fleet Operations` as the standard department; activation via secure,
expiring one-time link (`send_activation_email: true`, no password transfer);
lifecycle operations deferred (§2).

Still pending joint verification: end-to-end compatibility against the
pushed HIMS implementation, and a smoke test once LOG2 creates an actual
test request (sample queue entry: `AR-20261212-0001`, role `dispatcher`)
and hands over the production API key through the secure channel.

Compatibility-review corrections (post-verification): pagination preserves
the complete query and refuses off-origin links/redirects so the API key
can never leave the configured origin; `fleet:repush` replays the original
`request_id` + reviewer; roster reconciliation skips email/emp_id
collisions and duplicate pending persons, and identity linking trusts only
HIMS's own `FLEET-<id>` refs; profile PATCHes stay identity-only for
explicitly linked, non-archived accounts; failed reject callbacks are
flagged locally and recovered via `fleet:retry-rejects`.
