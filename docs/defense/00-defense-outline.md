# Capstone Defense Pack — Administration, Finance & Healthcare Intelligence (Domain 7 of 8 IHIMS)

> Repo: `hospital-backend-fixed-3` — Laravel 13.8 / PHP 8.3 / Sanctum / SQLite(dev) / Blade+Tailwind+Vite
> Defense mode: **individual system** (per prof 2026-09-02). Cross-team domain-API integration is Post-Defense (Epics #43–#49).

## 1. System in one page

**5 modules, ~71 web routes + 7 API routes, 33 models, 42 tables, ~43 Blade pages:**

| Module | Entry routes (`routes/web.php`) | Core tables | Demo path |
|---|---|---|---|
| EMRS | `emr.*` (registry, records, admission-history, medical-history, labs, Rx, appointments) | `patients` + 10 satellites, `admissions`, `vital_signs`, `laboratory_requests/results`, `prescriptions(+items)`, `appointments` | Registry → Admit → Chart → Lab/Rx |
| BDMS | `billing.*` (invoices, payments, receipts, discharge-clearance, ledger, SOA) | `invoices/invoice_items`, `payments`, `discharge_clearances/checklist_items`, `financials`, `billing_sequences` | Invoice `INV-` → Pay → Receipt `RCPT-` → 4-way clearance → Finalize |
| HICS | `claims.*` (dashboard, pending/approved/rejected, documents) | `claims`, `claim_documents` | File `CLM-` → Attach → Verify → Approve/Reject/Return |
| HADS ★ | `analytics.*` (executive, patient, financial, operational, **readmission**, reports) | aggregates + `reports/scheduled_reports` | **Readmission Intelligence → score → intervene → export** |
| SAS | `admin.*` (users-roles, activity-logs, settings, backup-restore) | `users`, `activity_logs` (hash-chain), `settings`, `backup_*`, `departments` | Promote Unassigned → audit → backup AES-256 |

RBAC: 10 roles × 5 modules (`app/Models/User.php:46 PERMISSIONS`). Stack: `auth → verified → active → session.timeout → module:*`.

## 2. Main feature — Predictive Patient Readmission Risk ★

File: `app/Services/ReadmissionRiskService.php` (`RI-Model v2.4.0-rule-based`), wired in `AnalyticsController::readmission()` → `pages/analytics/readmission.blade.php`.

- **Transparent 0–100 score** (NOT black-box ML): prior stays 30 · chronic 15 · age 15 · LOS 12 · 30-day history 12 · emergency 10 · polypharmacy 6. Bands ≥70 High / 30–69 Medium / <30 Low.
- **Live outputs:** per-patient score + top-2 factors + predicted date (last discharge + avg gap) + recommended action; cohort feature-importance (% of awarded points); honest precision/recall/F1/accuracy/specificity vs 30-day gap ground truth; live top diagnoses/departments; avg + median interval.
- **Defense line:** “Rule-based and fully auditable — every point traces to a live row. No fake 88%/0.94 claims; metrics recompute from the DB.”
- Full card: `06-model-card-readmission.md`.

## 3. Diagrams — what to show (in slide order)

| # | Diagram | Source file here | Panel question it answers |
|---|---|---|---|
| 1 | System Architecture | README §5 + `01-bpa.md` | Where does our domain sit in the 8-domain IHIMS? |
| 2 | BPA TO-BE swimlanes | `01-bpa.mmd` | What manual process did you digitize? |
| 3 | Context Diagram (DFD L0) | `02-context-dfd.mmd` | Who talks to the system? |
| 4 | DFD Level 1 (5 processes) | `02-context-dfd.mmd` (second chart) | How does data flow EMRS→BDMS→HICS→HADS? |
| 5 | Use-Case + RBAC matrix | `03-usecase.mmd` | Who can do what? |
| 6 | ERD simplified | `04-erd-simplified.mmd` (full: `docs/erd/hospital-erd.mmd`) | How is patient the hub? |
| 7 | Activity: discharge clearance | `05-activity-sequence.mmd` | Hardest workflow? |
| 8 | Sequence: predict → intervene | `05-activity-sequence.mmd` | How does the main feature run? |
| 9 | Deployment / network | `docs/architecture/network-topology.mmd` + `docs/deploy/tls.md` | How to deploy securely? |
| 10 | Security + audit | `docs/architecture/security-architecture.mmd` + `docs/privacy.md` | How do you protect PHI? |

Render: paste each `.mmd` into Mermaid Live / `npx @mermaid-js/mermaid-cli -i x.mmd -o x.png`, or redraw in draw.io using the same labels.

## 4. Live demo script (7 min)

1. `EMR > Patient List` — search, admit `ADM-` (show `nextAdmissionNo` sequence). Patients are created by CSV import; there is no per-patient registration dialog.
2. `EMR > Medical History / Labs / Rx` — add condition + lab request + prescription.
3. `Billing > Invoices` — create `INV-` (idempotency), partial pay, receipt `RCPT-`, `Patient Ledger` + `SOA`.
4. `Billing > Discharge Clearance` — show auto 4-checklist, clear/reopen, finalize, notify.
5. `Claims` — file `CLM-`, upload doc, verify, approve/reject/return.
6. ★ `Analytics > Readmission Intelligence` — point to Risk Distribution donut (live), Top Predictive Factors (live %), monitoring table (score/100 + predicted date + action), trend + heatmap, Model Performance (live precision/recall), footer `RI-Model v2.4.0-rule-based`.
7. `Analytics > Reports` — generate + download (measured KB size). `Admin > Activity Logs` — show hash-chain audit of everything just done. `Admin > Backup & Restore` — AES-256 + SHA256.

## 5. Likely panel Q&A (one-liners)

> Post-defense correction traceability (user types, department filtering,
> centralized patient summary): `09-panel-corrections.md`.

- “ML ba yan?” → No — transparent weighted score, auditable; ML is future work once enough labeled 30-day outcomes exist.
- “Platform / database / hosting?” → Web-based responsive app; SQLite in dev, MySQL/MariaDB in production; PHP 8.3+ behind Nginx/Apache over HTTPS (`docs/deploy/tls.md`).
- “Lab release / archiving?” → Lab requests move `Pending → Processing → Released/Cancelled`, with `Released` and `Cancelled` terminal; archiving is soft-delete plus an append-only `archive_events` trail, with eligibility checks and mandatory reasons.
- “Bakit hindi 88% accuracy?” → Old UI had placeholder numbers; now all metrics recompute live from the DB (show `evaluate()`).
- “Paano predicted date?” → last discharge + patient avg gap (fallback cohort avg, clamped 7–90d).
- “Integration sa ibang teams?” → Deferred per prof; contracts spec’d in #45/#46/#47, `patient_no`/`admission_no` lookup keys (no cross-DB FK).
- “Security?” → RBAC + active + timeout + idempotency + void-PIN throttle + soft-delete + PII encrypted/hidden/masked + audit hash-chain + CSP/SecurityHeaders.
- “Scale?” → 16→24 migrations, `billing_sequences` atomic numbers, pagination on every list, measured report sizes.
