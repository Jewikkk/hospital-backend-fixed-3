# Data Dictionary (core — defense excerpt)

Full schema: `docs/erd/hospital-erd.mmd` + `database/migrations/*.php`.

| Table | Key fields | Meaning |
|---|---|---|
| `patients` | `patient_no UQ`, names, `birth_date`, `gender`, `status`, `address/ emergency_contact [encrypted]` | Master record; hub of ERD |
| `patients_conditions` | `patient_id FK`, `condition`, `status`, `severity` | Chronic list → risk factor |
| `patients_medications` | `patient_id FK`, `medication`, `status` | Polypharmacy signal |
| `admissions` | `admission_no UQ (ADM-YYYY-####)`, `patient_id FK`, `admission/discharge_date`, `admission_type`, `department`, `diagnosis`, `status` | Stays; LOS + 30-day gaps → risk |
| `invoices` | `invoice_no UQ (INV-)`, `patient/admission_id`, `total/paid_amount`, `status`, soft-delete | Billing |
| `invoice_items` | `invoice_id FK`, `description`, `amount` | Line items |
| `payments` | `receipt_no UQ (RCPT-)`, `invoice/patient_id`, `payment_method`, `amount_paid`, `status` | Collections + receipts |
| `discharge_clearances` | `patient/admission_id`, `progress`, `status` | 4-way clearance header |
| `discharge_checklist_items` | `clearance_id FK`, `type Billing/Insurance/Pharmacy/Lab`, `status` | Clearance lines |
| `claims` | `claim_no UQ (CLM-)`, `patient/admission_id`, `insurance_provider`, `amount_claimed/approved`, `status` | Claims lifecycle |
| `claim_documents` | `claim_id FK`, `document_name/type`, `status`, `file_path` | Attachments |
| `users` | `emp_id`, `department`, `role (11)`, `user_type (5: super_admin/admin/staff/doctor/patient)`, `status Active/Pending/Locked` | RBAC + panel-facing user types |
| `activity_logs` | `user/action/module/details/ip/severity`, `hash_chain`, `request_id` | Append-only audit |
| `reports/scheduled_reports` | `report_name/category/format/size/status`, `frequency/next_run` | HADS outputs |
| `billing_sequences` | `name (prefix)`, `last_number` | Atomic `ADM-/INV-/RCPT-/CLM-` |
| `settings` | `setting_key/value/group` | Capacity, notifications, features |

Numbers are atomic via `billing_sequences` + row lock (`Admission::nextAdmissionNo`, `Claim::nextClaimNo`).
Cross-team keys are `patient_no` / `admission_no` lookups (no cross-DB FK — integration is post-defense).
