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

## Compliance mapping: DPA (RA 10173) and HIPAA

The hospital operates under the **Philippine Data Privacy Act of 2012
(RA 10173)**; the HIPAA Security/Privacy Rules are mapped as the
international benchmark the panel asked for. This table is documentation
only - the system is not "certified" against either framework, but every
control below is implemented and testable in this codebase.

| Implemented control (evidence) | DPA 10173 principle / NPC measure | HIPAA reference |
|---|---|---|
| Named staff accounts, 10 granular RBAC roles + 5 user types, `module:` middleware per route (`EnsureUserCanAccessModule`) | Security measures: access control, least privilege (NPC Circ. 16-01, IRR Sec. 20) | Security Rule **§164.312(a)(1)** access control + **§164.502(b)** minimum necessary |
| PHI columns encrypted with AES-256-CBC (`patients.address/emergency_contact`, `policy_no` on patients and claims) | Technical security measure for sensitive personal information | **§164.312(a)(2)(iv)** encryption/decryption (addressable) |
| Patient portal isolates the `patient_accounts` guard; a patient only reaches their own record | Data-subject right of access (Sec. 18) limited to own data | Privacy Rule **§164.524** individual right of access |
| Registry edits show full PII only to `canEditModule('emr')`; read-only EMR roles get `PiiMasker::maskPhone/maskEmail` and no `data-address` | Proportionality + transparency | **§164.514(d)** minimum-necessary standard |
| `activity_logs` audit trail with masked details, 90d hot + 1yr archive, `audit:purge` | Accountability, record of processing | **§164.312(b)** audit controls; **§164.316(b)** 6-year documentation retention (archive) |
| Backups: AES-256 ZIP + SHA-256 checksum, `backup:prune` retention | Security + integrity of stored copies | **§164.312(c)(1)** integrity; **§164.308(a)(7)** contingency plan |
| 3-minute idle session (`EnsureSessionTimeout`/`EnsurePatientSessionTimeout`), 5-minute single-use OTP, 2-minute verification links | Session security for shared workstations | **§164.312(a)(2)(iii)** automatic logoff (addressable) |
| Soft-delete archiving; patients/claims are never hard-deleted (medical retention) | Retention limits + accuracy of the record | **§164.526** amendment; records retained per hospital policy |
| `$hidden` on models + dedicated API resources only (`Patient/Invoice/ClaimResource`); policy number never exposed over the generic API | Transparency about disclosed fields | **§164.514(b)** limited data set discipline |
| HMO/insurer exchange of adjudication data via structured claims (provider/package/policy snapshot) | Legitimate purpose + consent basis for claims processing; sharing recorded per claim | **§164.504(e)** business associate terms with payer |
| Breach response: audit trail to investigate, backup integrity, documented re-encrypt/rotation procedure | Mandatory breach notification to NPC within 72h when sensitive PII is involved | **§164.404** notification to individuals (60 days); **§164.408** to HHS |

Two honest gaps are tracked, not hidden: (1) contact numbers/emails are
plaintext because registry `LIKE` search exists - the HMAC blind-index
replacement is future work; (2) the breach-notification steps above are a
manual runbook (the system provides evidence, not automatic NPC filing).
