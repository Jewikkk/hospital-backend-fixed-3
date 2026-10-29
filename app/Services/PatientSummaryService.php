<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientMedication;
use App\Models\PatientNote;
use App\Models\Prescription;
use App\Models\User;
use App\Models\VitalSign;

/**
 * One patient, every module.
 *
 * The EMR chart, billing ledger and claims register each answer a different
 * question about the same person. This service assembles the shared view the
 * panel asked for: a centralized patient summary that a clinician or
 * administrator can read without hopping between five screens.
 *
 * Access is still enforced by the caller. Financial and claims sections are
 * only populated for viewers with the matching module permission, so the
 * summary cannot become a side door around RBAC.
 */
class PatientSummaryService
{
    /**
     * @return array<string,mixed>
     */
    public function build(Patient $patient, ?User $viewer = null): array
    {
        $canBilling = $viewer?->canAccessModule('billing') ?? false;
        $canClaims = $viewer?->canAccessModule('claims') ?? false;

        $admissions = Admission::where('patient_id', $patient->id)
            ->orderByDesc('admission_date')
            ->limit(10)
            ->get();

        $latestAdmission = $admissions->first();

        $labs = LaboratoryRequest::with('results')
            ->where('patient_id', $patient->id)
            ->orderByDesc('date_requested')
            ->limit(10)
            ->get();

        $prescriptions = Prescription::with('items')
            ->where('patient_id', $patient->id)
            ->orderByDesc('date_prescribed')
            ->limit(10)
            ->get();

        $conditions = PatientCondition::where('patient_id', $patient->id)
            ->orderByDesc('diagnosis_date')
            ->get();

        $allergies = PatientAllergy::where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->get();

        $medications = PatientMedication::where('patient_id', $patient->id)
            ->orderByDesc('start_date')
            ->get();

        $notes = PatientNote::where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $latestVitals = VitalSign::where('patient_id', $patient->id)
            ->orderByDesc('recorded_at')
            ->first();

        $invoices = collect();
        $claims = collect();
        $balance = null;

        if ($canBilling) {
            $invoices = Invoice::withDrafts()
                ->where('patient_id', $patient->id)
                ->orderByDesc('invoice_date')
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            $balance = [
                'billed' => (new PatientBalance)->billed((int) $patient->id),
                'paid' => (new PatientBalance)->paid((int) $patient->id),
                'insurance_covered' => (new PatientBalance)->insuranceCovered((int) $patient->id),
                'outstanding' => (new PatientBalance)->outstanding((int) $patient->id),
            ];
        }

        if ($canClaims) {
            $claims = Claim::where('patient_id', $patient->id)
                ->orderByDesc('date_filed')
                ->limit(10)
                ->get();
        }

        return [
            'patient' => $patient,
            'latest_admission' => $latestAdmission,
            'admissions' => $admissions,
            'latest_vitals' => $latestVitals,
            'conditions' => $conditions,
            'allergies' => $allergies,
            'medications' => $medications,
            'lab_requests' => $labs,
            'prescriptions' => $prescriptions,
            'notes' => $notes,
            'invoices' => $invoices,
            'claims' => $claims,
            'balance' => $balance,
            'modules' => [
                'emr' => true,
                'billing' => $canBilling,
                'claims' => $canClaims,
                'analytics' => $viewer?->canAccessModule('analytics') ?? false,
            ],
        ];
    }
}
