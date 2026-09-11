# Enterprise BPA — IHIMS All Levels (Team 10 Highlighted)

> **Scope:** Whole capstone system from **Image 1** (section map, 10 teams).
> **Spotlight:** **Team 10 = ADMINISTRATION, FINANCE & HEALTHCARE INTELLIGENCE**
> = `EMRS + BDMS + HICS + HADS + SAS` — **this repo** (`hospital-backend-fixed-3`).
> Companion diagrams: `08-enterprise-bpa.mmd` (paste each block into Mermaid Live → export PNG).
> Internal detail (already defended): `01-bpa.md` + `01-bpa.mmd`.
> Code grounding: `routes/web.php`, `routes/api.php`, `app/Http/Controllers/*/`, `README.md §2-§5`.

**How to present (3 slides):**
1. L0+L1 — where we sit in the enterprise.
2. **Integration spotlight — Team 10 as hub (yellow box).**
3. L3/L4 — our 5 modules + Admit-to-Cash activity.

---
## L0 — Enterprise Value Chain (Level 0)

```
Suppliers | Patients | Payers (PhilHealth/HMO) | Regulators (DOH/BIR)
        → [ 1.GOVERN → 2.RESOURCE → 3.CARE DELIVERY → 4.REVENUE & INTELLIGENCE ★ TEAM 10 ]
        → Outcomes: Treated patient + Clean claim + Posted GL + Executive insight
```

| L0 stage | Covers (Image 1 headers) | Team 10 role |
|---|---|---|
| 1. Govern | HRMS + SAS | **SAS** provides RBAC, audit hash-chain, backup AES-256, settings (`AdminController`) |
| 2. Resource | FIN-CORE (Transaction Core) + Supply Chain + Fleet | **BDMS → FIN-CORE GL posting** (outbox + retry, Post-Defense #47) |
| 3. Care Delivery | Patient Access (SPRS/ASS/TOCS/EERTS/IBMS) + Diagnostics (LIS/RIS/PMS/SORS/DNMS) | **EMRS consumes**: registration, admission, labs, Rx |
| 4. **Revenue & Intelligence ★** | **EMRS / BDMS / HICS / HADS / SAS** | **Hub**: longitudinal record → bill → claim → insight → governance |

---
## L1 — Business Domains (Level 1 = Image 1 black headers)

| # | L1 Domain (Image 1) | Sub-systems (white rows) | Team | Relation to Team 10 |
|---|---|---|---|---|
| 1 | **Human Resource Management System (HRMS/HCM)** | Recruitment & Onboarding: Applicant, Recruitment, New Hire Onboarding · Core HR: HCM, ESS, Employee Records · Workforce: Time&Attendance, Shift/Schedule, Timesheet, Leave, Workforce Analytics · Performance: Performance, Competency, Learning, Training, Succession, Social Recognition · Payroll & Benefits: Payroll, Compensation, Claims&Reimbursement, HMO & Benefits Admin, HR Analytics Dashboard | Teams 1-2 | Provides `users`, `attending_physician`, dept master → our SAS/EMRS. Our audit feeds HR Analytics. |
| 2 | **Financial Management System (TRANSACTION CORE)** | General Ledger, AP, AR, Disbursement, Collection, Budget, Cash Mgmt, Financial Reporting & Analytics, Tax Mgmt | Team 2 | **Downstream**: our BDMS posts `POST /gl/journal-entries` (INV/RCPT/void) → their GL. No direct DB FK. |
| 3 | **Supply Chain & Inventory Mgmt** | SWS, Inventory Mgmt, PSM, Supplier/Vendor, PO Mgmt, DTRS | Team 3-4 | Indirect: PMS dispense decrements inventory; our invoice item references chargeables. |
| 4 | **Fleet & Transportation Mgmt** | FVM, VRDS, Driver/Trip Monitoring, Fuel, TCAO, Route Planning, Mobile Fleet Command App | Team 4 | Indirect: ER transport (EERTS) event → admission. |
| 5 | **Patient Access & Care Coordination** | SPRS, ASS, TOCS, EERTS, IBMS | Team 5 | **Upstream #1**: `SPRS → EMRS` patient sync (`source_patient_no`), `IBMS → BDMS` admission sync + `bed-release` callback on finalize (#45, #46). |
| 6 | **Diagnostics, Treatment & Clinical Services** | LIS, RIS, PMS, SORS, DNMS | Team 6 | **Upstream #2**: `LIS → EMRS` lab results, `PMS → EMRS+BDMS` Rx + billable items. |
| 7 | **★ ADMINISTRATION, FINANCE & HEALTHCARE INTELLIGENCE (TEAM 10)** | **EMRS, BDMS, HICS, HADS, SAS** | **Team 10 (you)** | **Hub — detailed in L3/L4 below.** |

> Note: section has 10 teams; headers 1,5,6 are each split across 2 teams in practice, but Image 1 groupings above are the grading source of truth.

---
## L2 — End-to-End Value Streams (Level 2, cross-domain)

| Value stream | Flow (domain handoff) | Team 10 touchpoint + contract |
|---|---|---|
| **A. Register-to-Record** | SPRS registers → **EMRS charts** → LIS/PMS fulfil → ASS follow-up | `POST /api/emr/patients/sync` idempotent on `source_patient_no`. Tables: `patients + 10 satellites`, `vital_signs`, `patient_notes`. Code: `EmrController@storePatient`, `Api/EMR/PatientController@index/show`. |
| **B. Admit-to-Discharge (core)** | EERTS/IBMS admits → EMRS inpatient chart → BDMS bills → IBMS releases bed | `POST /api/billing/admissions/sync` on `admission_no` + `POST {ibms}/api/beds/release` callback on `finalizeDischarge`. Tables: `admissions`, `discharge_clearances`. |
| **C. Order-to-Result / Prescribe-to-Dispense** | Physician orders → LIS/RIS/PMS → **EMRS result + BDMS charge** | Local today: `laboratory_requests/results`, `prescriptions(+items)` via `EmrController@storeLabRequest/storePrescription`. Post-defense: LIS/PMS webhooks. |
| **D. Bill-to-Cash (revenue cycle)** | BDMS invoices → collects → receipts → **FIN-CORE GL** | `POST {finance}/api/gl/journal-entries` outbox pattern (`PostGlEntryJob` retry). Sequences `P-/INV-/RCPT-/CLM-` atomic. Code: `BillingController@storeInvoice/storePayment/voidInvoice`, `Api/Billing/InvoiceController`. |
| **E. Claim-to-Reimbursement** | BDMS finalized bill → HICS files → PhilHealth/HMO adjudicates → payout posts to GL | `claims`, `claim_documents` lifecycle pending/approved/rejected + verify. Code: `ClaimsController@storeClaim/approve/reject/returnForRequirements`, `Api/Claims/ClaimController`. |
| **F. Data-to-Decision** | All domains → **HADS aggregates** → exec action | Reads all above, writes `reports/scheduled_reports`. `AnalyticsController@executive/patient/financial/operational/readmission` + `Api/Analytics/SummaryController@executive`. Star feature: **Readmission Risk 0-100** (`ReadmissionRiskService`). |
| **G. Hire-to-Retire / Govern** | HRMS employs → SAS provisions → every action audited → backup | `users`, `activity_logs` (hash-chain), `settings`, `backup_*`. `AdminController@storeUser/usersRoles/activityLogs/runBackup`. Guards: `auth→verified→active→session.timeout→module:*`. |

---
## L3 — Team 10 Decomposition (Level 3, our 5 modules)

### 3.1 EMRS — Electronic Medical Records System
**Purpose:** single longitudinal patient truth. **Owner:** Medical Records Officer / Physician / Nurse.
- P1 Register patient (`P-` sequence, import CSV) → P2 Admit (`ADM-`) → P3 Chart (vitals, conditions/allergies/surgeries/family/immunizations/medications/social/lifestyle, notes) → P4 Lab order→result → P5 Prescribe→dispense → P6 Appointment.
- Routes: `emr.*` ~30 routes (`routes/web.php:38-71`) + `GET /api/emr/patients` (`routes/api.php:18-21`).
- Tables: `patients`, `patients_conditions/allergies/surgeries/family_history/immunizations/medications`, `patient_social_histories/lifestyles`, `patient_notes`, `vital_signs`, `admissions`, `appointments`, `laboratory_requests/results`, `prescriptions(+items)`.
- **Integration in:** SPRS, IBMS, LIS, PMS, ASS, HRMS (see L2 A-C).

### 3.2 BDMS — Billing and Discharge Management System
**Purpose:** revenue cycle + medically-cleared discharge. **Owner:** Billing Officer / Cashier.
- P1 Invoice (`INV-`, idempotent, `billing_sequences`) → P2 Payment → P3 Receipt (`RCPT-`) → P4 Clearance (auto 4-checklist: Billing/Insurance/Pharmacy/Lab) → P5 Clear/Reopen items → P6 Finalize → P7 Notify patient → P8 Ledger/SOA.
- Routes: `billing.*` ~16 routes (`routes/web.php:74-100`) + `GET /api/billing/invoices` (`routes/api.php:23-26`). Mutations guarded `idempotency` middleware; void needs supervisor PIN + throttle.
- Tables: `invoices/invoice_items`, `payments`, `discharge_clearances(+checklist_items)`, `financials`.
- **Integration out:** FIN-CORE GL posting; IBMS bed-release. **In:** IBMS admission, PMS chargeables.

### 3.3 HICS — HMO and Insurance Claims System
**Purpose:** clean-claim lifecycle vs PhilHealth/HMO. **Owner:** Claims Officer.
- P1 File (`CLM-`) → P2 Attach docs → P3 Verify docs → P4 Review → P5 Approve / Reject / Return-for-requirements → P6 Payout reconcile → P7 Export.
- Routes: `claims.*` ~13 routes (`routes/web.php:103-120`) + `GET /api/claims/claims` (`routes/api.php:28-31`).
- Tables: `claims`, `claim_documents (+file_path)`.
- **Integration:** in from BDMS finalize; out payout → GL.

### 3.4 HADS — Healthcare Analytics and Dashboard System ★
**Purpose:** executive/financial/operational/readmission intelligence. **Owner:** Data Analyst / Dept Head.
- P1 Aggregate (admissions+conditions+meds+invoices+payments+claims) → P2 Score readmission 0–100 (prior stays 30 + chronic 15 + age 15 + LOS 12 + 30-day hx 12 + emergency 10 + polypharmacy 6; bands ≥70 High / 30–69 Med / <30 Low) → P3 Flag + recommend + predicted date → P4 Monitor → P5 Schedule/Export report.
- Routes: `analytics.*` 9 routes (`routes/web.php:124-136`) + `GET /api/analytics/executive` (`routes/api.php:33-35`).
- Tables: reads all; writes `reports`, `scheduled_reports`.
- **Integration:** pure consumer — no upstream writes, feeds execs/DOH/BIR.

### 3.5 SAS — Security and Administration System
**Purpose:** governance wrapper over all 4 above. **Owner:** System Administrator.
- P1 Self-register → Unassigned/Pending → P2 Admin promotes (last-admin guard) → P3 RBAC gate (10 roles × 5 modules, `User::PERMISSIONS`) → P4 Audit hash-chain (`logPatientActivity/logBillingActivity`) → P5 Backup AES-256 + restore + settings.
- Routes: `admin.*` 8 routes (`routes/web.php:139-155`). No public API (by design).
- Tables: `users`, `activity_logs`, `settings`, `backup_schedules/history`, `departments`.
- **Integration:** validates machine tokens (`personal_access_tokens`) for SPRS/IBMS/GL post-defense (#48).

---
## L4 — Activity Detail (Level 4, Admit-to-Cash — happiest path + integration keys)

```
[Team5 IBMS] admit ──admission_no──▶ [EMRS storeAdmission ADM-] ─▶ chart/vitals/Rx/Labs
        │                                                        │
        │ admission_no                                           │ patient_no + admission_no
        ▼                                                        ▼
[Team5 IBMS sync] ───────────────────────────────▶ [BDMS storeInvoice INV- idempotent]
        ▲                                                        │ finalize → [HICS storeClaim CLM-]
        │ bed-release callback                                   │ verify → approve/reject/return
        │                                                        ▼
        └◀── [BDMS finalizeDischarge + notify] ◀── clearance 4-check ── [HADS aggregates + GL post]
```

Every mutation: `activity_logs` hash-chain + `module:*` RBAC + idempotency key. Void: supervisor PIN + throttle + soft-delete + reversal (Issue #50).

---
## Integration Matrix — Highlight Summary (for panel)

| # | Direction | Contract (Post-Defense #43-#49) | Keys | Status |
|---|---|---|---|---|
| I-1 | SPRS → **EMRS** | `POST https://admin.hims.local/api/emr/patients/sync` | `source_patient_no` idempotent | Spec'd #45, OPEN |
| I-2 | IBMS → **BDMS/EMRS** | `POST https://admin.hims.local/api/billing/admissions/sync` | `admission_no` | Spec'd #46, OPEN |
| I-3 | **BDMS** → IBMS | `POST https://ibms.hims.local/api/beds/release` on finalize | `admission_no` + clearance id | Spec'd #46, OPEN |
| I-4 | LIS/PMS → **EMRS/BDMS** | Lab-result + dispense webhooks (local CRUD today) | `labRequest_id`, `prescription_id` | Local done, webhook OPEN |
| I-5 | **BDMS/HICS** → FIN-CORE GL | `POST https://finance.hims.local/api/gl/journal-entries` outbox + `PostGlEntryJob` | `INV-/RCPT-/CLM-` + idempotency | Spec'd #47, OPEN |
| I-6 | HRMS → **SAS/EMRS** | Employee/physician master lookup | `emp_id`, dept | Lookup by code, OPEN |
| I-7 | **HADS** → Execs | `GET /api/analytics/executive` + report export | — | ✅ Done (internal) |
| X | Cross-cutting | Domain HTTPS + Sanctum tokens + CORS + idempotency + retry + health | `personal_access_tokens` | Spec'd #44/#48/#49, OPEN |

> Defense line: *“Per prof 2026-09-02 each team defends individually; cross-team uses real domains not localhost — so integration is spec’d with lookup keys (`patient_no`/`admission_no`), no cross-DB FKs, tracked in Milestone Phase 2.”*

---
## Deliverables checklist
- [ ] L0+L1 PNG from `08-enterprise-bpa.mmd` blocks 1-2 → slide 1 (enterprise context).
- [ ] Integration-spotlight PNG (block 3, **yellow Team 10**) → slide 2 (required highlight).
- [ ] Internal swimlane PNG from `01-bpa.mmd` → slide 3 (what you built).
- [ ] Live demo follows L4 path: Registry → Admit → Lab/Rx → Invoice → Pay → Clearance → Finalize → Claim → Readmission score → Audit log.
