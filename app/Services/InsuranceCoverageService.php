<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\InsurancePackage;
use App\Models\Patient;

/**
 * Applies an insurance package's coverage rules to a bill or claim.
 *
 * Kept separate from the model so annual-limit usage is queryable once and the
 * same answer is used by the claim form, the claim detail page and the admin
 * coverage preview. The calculation is intentionally rule-based and
 * explainable: deductible, coverage percentage, copay then annual remaining.
 */
class InsuranceCoverageService
{
    /**
     * Quote a package for a patient or a raw bill.
     *
     * @return array<string,mixed>
     */
    public function quote(?InsurancePackage $package, float $billable, ?Patient $patient = null, ?string $claimType = null): array
    {
        $billable = max(0.0, round($billable, 2));

        if (! $package) {
            return [
                'package_id' => null,
                'package' => null,
                'provider' => null,
                'covered' => 0.0,
                'patient_share' => $billable,
                'billable' => $billable,
                'deductible' => 0.0,
                'copay' => 0.0,
                'coverage_percentage' => 0.0,
                'annual_limit' => null,
                'annual_used' => 0.0,
                'annual_remaining' => null,
                'applies' => false,
                'reason' => 'No insurance package is linked to this patient.',
            ];
        }

        $annualUsed = $patient ? $this->annualUsed($patient) : 0.0;
        $quote = $package->quote($billable, $annualUsed, $claimType);

        return array_merge($quote, [
            'package_id' => $package->id,
            'package' => $package->name,
            'provider' => $package->provider?->name,
            'provider_id' => $package->insurance_provider_id,
        ]);
    }

    /**
     * Quote using the package linked to the patient (if any).
     *
     * @return array<string,mixed>
     */
    public function quoteForPatient(Patient $patient, float $billable, ?string $claimType = null): array
    {
        return $this->quote($patient->insurancePackage, $billable, $patient, $claimType);
    }

    /**
     * Quote a claim using its own package snapshot, falling back to the
     * patient's current package when the claim predates structured coverage.
     *
     * @return array<string,mixed>
     */
    public function quoteForClaim(Claim $claim, float $billable): array
    {
        $package = $claim->insurancePackage ?: $claim->patient?->insurancePackage;

        return $this->quote($package, $billable, $claim->patient, $claim->claim_type);
    }

    /**
     * Approved insurer money already committed for the patient this year.
     *
     * Uses amount_approved rather than credits because a claim that was approved
     * but whose remittance has not landed is still an annual-limit commitment.
     */
    public function annualUsed(Patient|int $patient, ?int $year = null): float
    {
        $patientId = $patient instanceof Patient ? $patient->id : $patient;
        $year ??= (int) now()->year;

        return round((float) Claim::query()
            ->where('patient_id', $patientId)
            ->where('status', 'Approved')
            ->whereYear('date_filed', $year)
            ->sum('amount_approved'), 2);
    }

    /**
     * What remains under a package's annual limit for a patient.
     */
    public function annualRemaining(Patient $patient, ?InsurancePackage $package = null): ?float
    {
        $package ??= $patient->insurancePackage;

        if (! $package || $package->annual_limit === null) {
            return null;
        }

        return max(0.0, round((float) $package->annual_limit - $this->annualUsed($patient), 2));
    }

    /**
     * A filing suggestion: what this package should cover on an outstanding
     * bill, capped at what is actually owed.
     *
     * @return array<string,mixed>
     */
    public function suggestedClaim(Patient $patient, float $outstanding, ?string $claimType = null): array
    {
        $outstanding = max(0.0, round($outstanding, 2));
        $quote = $this->quoteForPatient($patient, $outstanding, $claimType);

        return array_merge($quote, [
            'suggested' => min($outstanding, (float) $quote['covered']),
        ]);
    }
}
