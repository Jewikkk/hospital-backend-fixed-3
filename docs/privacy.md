# HIMS Privacy & Data Minimization

## PHI inventory (at rest)

| Column | Storage | Why |
|---|---|---|
| `patients.address`, `patients.emergency_contact` | `encrypted` cast (AES-256-CBC via `APP_KEY`) | Free-text PII, never searched |
| `patients.policy_no`, `claims.policy_no` | `encrypted` cast (AES-256-CBC via `APP_KEY`) | Insurance/HMO membership identifiers; structured package/provider links are not PII and are used for reporting |
| `patients.primary_care_program` | Plaintext | Cohort tag for programme reporting; it does not replace the clinical diagnosis and is omitted from generic API payloads |
| `patients.contact_number`, `patients.email`, names, `birth_date`, `gender` | Plaintext | `LIKE`-searched by EMR registry; blind index is future work |
| `claims.rejection_reason`, `reviewer` | Plaintext, `$hidden` from JSON | Needed for workflow display |
| Passwords / PINs | `bcrypt(12)` (`hashed` cast / `Hash::make`) | Never reversible |
| `activity_logs.details` | Plaintext, **masked** via `PiiMasker` | Operational audit; emails/phones masked |
| Backups (`storage/backups/*.zip`) | **AES-256 ZIP** (`BACKUP_ENCRYPTION_KEY`) + SHA-256 | Full DB + claim docs — highest sensitivity |

## Key rotation (APP_KEY)

Encrypted columns are bound to the writing key — rotating `APP_KEY`
without re-encrypting breaks every row (`DecryptException: The MAC is
invalid`, e.g. medical history 500s). Never rotate bare. Procedure:

1. `php artisan pii:re-encrypt --old-key="<current key>" --dry-run` (expect 0 unreadable)
2. `php artisan pii:re-encrypt --old-key="<current key>"` (no-op rewrite, proves writability)
3. Set the NEW key in `.env`, `php artisan config:clear`
4. `php artisan pii:re-encrypt --old-key="<previous key>"` (decrypts old, writes new)
5. Re-run with `--dry-run` to confirm 0 unreadable, then destroy the old key copy.

## Minimization rules
1. **API:** only `Patient/Invoice/ClaimResource` shapes leave the server
   (8 fields for patients; `rejection_reason`/FKs omitted). Never return
   models directly from `Api/*` controllers. `ClaimResource` exposes the
   structured insurer/package and programme tag, but not the encrypted policy
   number.
2. **Models:** `$hidden` on `Patient, Claim, Invoice, Payment,
   ClaimDocument, Prescription` + `User` — stray `toJson()` stays safe.
3. **Views:** full PII renders only for `canEditModule('emr')`; read-only
   EMR roles see `PiiMasker::maskPhone/maskEmail` (see
   `patient-table.blade.php`). `data-address` is never emitted to non-editors.
4. **Logs:** `AuditLogger` masks `email/contact/phone` keys by default.
   Never log full names + contact together; prefer IDs (`patient_id`,
   `claim_no`, `invoice_no`).
5. **Search:** keep `contact/email` plaintext while LIKE search exists.
   Phase 2 (if needed): HMAC blind-index column for exact lookup, keep
   LIKE only on `patient_no`/name.

## Short-lived authentication windows

- **Idle staff/patient sessions:** 3 minutes by default, enforced by
  `EnsureSessionTimeout` / `EnsurePatientSessionTimeout`. Two minutes remains
  selectable for stricter sites. The General-tab and Security-tab session
  fields are kept mirrored so the displayed value is the enforced value.
- **Email OTP:** 5 minutes by default (`mfa_email_code_ttl`); codes are
  single-use, bcrypt-hashed, and capped at five attempts.
- **Email verification links:** 2 minutes by default
  (`email_verification_expire`); the signed URL is built at notification time
  so the current System Settings value applies without a config cache rebuild.
- Defaults live in `app/Services/SecuritySettings.php`, so a missing setting
  or a pre-migration deploy still fails closed to the short window.

## Retention
- `activity_logs`: 90d hot + JSON archive 1yr (`audit:purge` daily 02:00).
- Backups: `retention_days` from `BackupSchedule` (default 30d,
  `backup:prune` daily 03:00).
- Failed logins stay in the same audit retention (no separate store).
