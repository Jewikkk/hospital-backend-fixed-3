# HIMS Privacy & Data Minimization

## PHI inventory (at rest)

| Column | Storage | Why |
|---|---|---|
| `patients.address`, `patients.emergency_contact` | `encrypted` cast (AES-256-CBC via `APP_KEY`) | Free-text PII, never searched |
| `patients.contact_number`, `patients.email`, names, `birth_date`, `gender` | Plaintext | `LIKE`-searched by EMR registry; blind index is future work |
| `claims.rejection_reason`, `reviewer` | Plaintext, `$hidden` from JSON | Needed for workflow display |
| Passwords / PINs | `bcrypt(12)` (`hashed` cast / `Hash::make`) | Never reversible |
| `activity_logs.details` | Plaintext, **masked** via `PiiMasker` | Operational audit; emails/phones masked |
| Backups (`storage/backups/*.zip`) | **AES-256 ZIP** (`BACKUP_ENCRYPTION_KEY`) + SHA-256 | Full DB + claim docs — highest sensitivity |

## Minimization rules
1. **API:** only `Patient/Invoice/ClaimResource` shapes leave the server
   (8 fields for patients; `rejection_reason`/FKs omitted). Never return
   models directly from `Api/*` controllers.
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

## Retention
- `activity_logs`: 90d hot + JSON archive 1yr (`audit:purge` daily 02:00).
- Backups: `retention_days` from `BackupSchedule` (default 30d,
  `backup:prune` daily 03:00).
- Failed logins stay in the same audit retention (no separate store).
