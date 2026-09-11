# BPA — Business Process Architecture (AS-IS → TO-BE)

## AS-IS pains (manual)

- Paper charts scattered per department; admission history re-encoded per visit.
- Billing in Excel; receipts handwritten; discharge requires walking 4 offices (Billing, Insurance, Pharmacy, Lab).
- PhilHealth/HMO claims filed on paper; documents lost; no approval tracking.
- No executive view; readmission risk is “tantya” (gut feel); no audit trail.

## TO-BE lanes (this system)

| Lane | Steps | Tables touched | Code |
|---|---|---|---|
| EMR | Register (`P-`) → Admit (`ADM-`) → Vitals/MedHx/Notes → Lab order→result → Rx→dispense → Appointment | `patients(+10 satellites)`, `admissions`, `vital_signs`, `laboratory_*`, `prescriptions*`, `appointments` | `EmrController` |
| Revenue (BDMS) | Invoice (`INV-`, idempotent) → Payment → Receipt (`RCPT-`) → Clearance auto-4-checklist → clear/reopen → Finalize → Notify → Ledger/SOA | `invoices(+items)`, `payments`, `discharge_clearances(+checklist)`, `financials` | `BillingController` |
| Claims (HICS) | File (`CLM-`) → Attach docs → Verify → Review → Approve/Reject/Return → Payout → Export | `claims`, `claim_documents` | `ClaimsController` |
| Intelligence (HADS ★) | Aggregate → **Score readmission 0–100** → Flag High/Med/Low → Recommend action → Monitor → Schedule/Export report | reads all above; writes `reports/scheduled_reports` | `AnalyticsController::readmission` + `ReadmissionRiskService` |
| Governance (SAS) | Register→Unassigned/Pending → Admin promotes → RBAC gate → Audit hash-chain → Backup AES-256 → Restore | `users`, `activity_logs`, `settings`, `backup_*` | `AdminController` |

Post-defense only (dashed in diagrams): `SPRS → EMRS sync`, `IBMS → BDMS sync + bed-release callback`, `BDMS → FIN-CORE GL posting`.
