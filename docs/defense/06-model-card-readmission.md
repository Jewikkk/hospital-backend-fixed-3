# Model Card — Predictive Patient Readmission Risk ★ (Main Feature)

## 1. What it is

Transparent **rule-based risk score 0–100** for every patient, shown on
`Analytics > Readmission Intelligence` (`/analytics/readmission`).
Code: `app/Services/ReadmissionRiskService.php` — `RI-Model v2.4.0-rule-based`.
Controller: `AnalyticsController::readmission()`; View: `pages/analytics/readmission.blade.php`.

It is deliberately NOT a black-box ML model: capstone data is small and
labels are sparse, so an explainable score the panel can hand-trace is more
honest and more defensible than claiming “94% AUC”.

## 2. Inputs (all live tables, no hardcoding)

| Signal | Source | Points |
|---|---|---|
| Prior admissions (12 mo): 1/2/3/4+ | `admissions` | 8 / 18 / 25 / 30 |
| Age 50–64 / 65–79 / 80+ | `patients.birth_date` | 6 / 12 / 15 |
| Max length of stay 3–5d / >5d | `admissions.admission_date→discharge_date` | 6 / 12 |
| Any Emergency admission | `admissions.admission_type` | 10 |
| Chronic conditions 1 / 2 / 3+ | `patients_conditions` | 5 / 10 / 15 |
| Any admission gap ≤30 days | derived gaps | 12 |
| Active meds 3–4 / 5+ (polypharmacy) | `patients_medications` | 3 / 6 |
| **Total** | | **0–100** |

Bands: **≥70 High · 30–69 Medium · <30 Low.**

## 3. Outputs

- Per-patient: `score`, `band`, `factors{7}`, `inputs{7}`, `predicted_date`, `action`.
- Cohort: `featureImportance()` = share of awarded points per factor (sums to 100%, live bars).
- Evaluation: `evaluate()` vs 30-day-gap ground truth → TP/FP/TN/FN + precision/recall/F1/accuracy/specificity (all live; 0 when no denominator — never fake 88.9%).
- Ops: `predicted_date` = last discharge + patient avg gap (fallback cohort avg, clamped 7–90d); `action` = High → “follow-up ≤7d + med reconciliation”, Medium → “call ≤14d”, Low → “routine”.
- Monitoring table shows score/100 + (stays) + top-2 factors + predicted date + action.

## 4. Worked example (for defense)

Patient, 72 y/o, 3 admissions/12mo, max LOS 6d, 1 emergency, 2 chronic, 1 gap 18d, 4 active meds:

25 + 12 + 12 + 10 + 10 + 12 + 3 = **84 → High**. Top factors: prior_admissions, age. Predicted date: last discharge + 18d. Action: follow-up ≤7d.

Panel can verify each number in `patients`, `admissions`, `patients_conditions`, `patients_medications`.

## 4a. Training / recomputation step

The model is rule-based, so "training" is a deterministic recomputation rather
than weight fitting:

1. `ReadmissionRiskService::trainingSnapshot()` scores every patient with the
   current clinical weights and thresholds.
2. It recomputes cohort counts, high/medium/low bands, and honest
   precision/recall/F1/accuracy/specificity against 30-day-gap ground truth.
3. It records the current `HIGH_THRESHOLD` (70) and `MEDIUM_THRESHOLD` (30)
   plus the weight budget for review.
4. Any threshold change must be a reviewed release; the weights are clinical
   heuristics and are not overwritten by data.

This keeps the model auditable while still giving a documented data-driven
review step before a future ML model.

## 5. Limitations (say these first — panels trust honesty)

- Rule-based, not learned; weights are clinical-heuristic, not fitted.
- Small single-site data; no external validation; no calibration curve.
- No vitals/labs in score yet (available for v2); no SDOH.
- Future: logistic regression once ≥500 labeled 30-day outcomes; blind-index PII search; follow-up/intervention tracking to measure prevented readmissions.

## 6. Where to click in demo

`Analytics > Readmission Intelligence`: Risk Distribution donut (live) → Top Predictive Factors (live %) → monitoring table (score/100, predicted date, action) → 30-day trend → heatmap → Model Performance (live) → footer model version → `Reports > Generate` to export the cohort.
