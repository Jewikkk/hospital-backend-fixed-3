# Data Dictionary (core — defense excerpt)

Full schema: `docs/erd/hospital-erd.mmd` + `database/migrations/*.php`.

| Table | Key fields | Meaning |
|---|---|---|
| `patients` | `patient_no UQ`, names, `birth_date`, `gender`, `status`, `address/ emergency_contact [encrypted]`, `insurance_provider_id FK`, `insurance_package_id FK`, `policy_no [encrypted]`, `primary_care_program` | Master record; hub of ERD |
| `patients_conditions` | `patient_id FK`, `condition`, `status`, `severity` | Chronic list → risk factor |
| `patients_medications` | `patient_id FK`, `medication`, `status` | Polypharmacy signal |
| `admissions` | `admission_no UQ (ADM-YYYY-####)`, `patient_id FK`, `admission/discharge_date`, `admission_type`, `department`, `diagnosis`, `status` | Stays; LOS + 30-day gaps → risk |
| `invoices` | `invoice_no UQ (INV-)`, `patient/admission_id`, `total/paid_amount`, `status`, soft-delete | Billing |
| `invoice_items` | `invoice_id FK`, `description`, `amount` | Line items |
| `payments` | `receipt_no UQ (RCPT-)`, `invoice/patient_id`, `payment_method`, `amount_paid`, `status` | Collections + receipts |
| `discharge_clearances` | `patient/admission_id`, `progress`, `status` | 4-way clearance header |
| `discharge_checklist_items` | `clearance_id FK`, `type Billing/Insurance/Pharmacy/Lab`, `status` | Clearance lines |
| `claims` | `claim_no UQ (CLM-)`, `patient/admission_id`, `insurance_provider` (historical free text), `insurance_provider_id FK`, `insurance_package_id FK`, `policy_no [encrypted]`, `primary_care_program` snapshot, `amount_claimed/approved`, `status` | Claims lifecycle; structured coverage plus historical string |
| `insurance_providers` | `code UQ`, `name UQ`, `type (HMO/PhilHealth/Private/Government/Corporate)`, contact, `active` | Controlled insurer list for claims/reports |
| `insurance_packages` | `insurance_provider_id FK`, `code UQ`, `name`, `coverage_type (Inpatient/Outpatient/Both)`, `coverage_percentage`, `annual_limit`, `room_limit`, `deductible`, `copay_percentage`, `primary_care_required`, `active` | Coverage terms used by the explainable claim quote |
| `service_catalog` | `code UQ`, `name`, `category (12)`, `unit`, `price`, `department` | Price list; expanded categories and versioned by deactivation |
| `claim_documents` | `claim_id FK`, `document_name/type`, `status`, `file_path` | Attachments |
| `users` | `emp_id`, `department`, `role (11)`, `user_type (5: super_admin/admin/staff/doctor/patient)`, `status Active/Pending/Locked` | RBAC + panel-facing user types |
| `activity_logs` | `user/action/module/details/ip/severity`, `hash_chain`, `request_id` | Append-only audit |
| `reports/scheduled_reports` | `report_name/category/format/size/status`, `frequency/next_run` | HADS outputs |
| `billing_sequences` | `name (prefix)`, `last_number` | Atomic `ADM-/INV-/RCPT-/CLM-` |
| `settings` | `setting_key/value/group` | Capacity, notifications, features |
| `laboratory_requests` | `request_no UQ`, `patient_id FK`, `test_type`, `department`, `requested_by`, `priority`, `status Pending/Processing/Released/Cancelled`, `date_requested` | Lab order; `Released` and `Cancelled` are terminal |
| `laboratory_results` | `request_id FK`, `parameter`, `result`, `reference_range`, `interpretation` | Per-parameter lab result |
| `archive_events` | `record_type`, `record_id`, `record_ref`, `module`, `action`, `reason`, `actor_id`, `actor_name` | Append-only archive/restore history |
| patients/invoices/claims/scheduled_reports/users | `archived_by`, `archive_reason`, `restored_at`, `restored_by`, `restore_reason` | Display fields for latest archive cycle; full history is in `archive_events` |

Numbers are atomic via `billing_sequences` + row lock (`Admission::nextAdmissionNo`, `Claim::nextClaimNo`).
Cross-team keys are `patient_no` / `admission_no` lookups (no cross-DB FK — integration is post-defense).
