<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A coverage plan sold by an insurer.
 *
 * The quote is deliberately deterministic and explainable, matching the
 * project's rule-based approach elsewhere: deductible first, then the insurer's
 * percentage, then the patient's copay share, then the annual remaining limit.
 * Every intermediate figure is returned so a claims officer can show a patient
 * why a peso was or was not covered.
 */
class InsurancePackage extends Model
{
    public const COVERAGE_INPATIENT = 'Inpatient';

    public const COVERAGE_OUTPATIENT = 'Outpatient';

    public const COVERAGE_BOTH = 'Both';

    public const COVERAGE_TYPES = [
        self::COVERAGE_INPATIENT,
        self::COVERAGE_OUTPATIENT,
        self::COVERAGE_BOTH,
    ];

    protected $fillable = [
        'insurance_provider_id',
        'code',
        'name',
        'coverage_type',
        'coverage_percentage',
        'annual_limit',
        'room_limit',
        'deductible',
        'copay_percentage',
        'primary_care_required',
        'active',
        'notes',
    ];

    protected $casts = [
        'coverage_percentage' => 'decimal:2',
        'annual_limit' => 'decimal:2',
        'room_limit' => 'decimal:2',
        'deductible' => 'decimal:2',
        'copay_percentage' => 'decimal:2',
        'primary_care_required' => 'boolean',
        'active' => 'boolean',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(InsuranceProvider::class, 'insurance_provider_id');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function appliesToClaimType(?string $claimType): bool
    {
        if ($this->coverage_type === self::COVERAGE_BOTH || $claimType === null || $claimType === '') {
            return true;
        }

        if ($this->coverage_type === self::COVERAGE_OUTPATIENT) {
            return $claimType === 'Outpatient';
        }

        // Emergency and Surgery claims are inpatient stays in this schema.
        return in_array($claimType, ['Inpatient', 'Emergency', 'Surgery'], true);
    }

    /**
     * Quote what this package pays on a bill.
     *
     * @return array{
     *     covered: float,
     *     patient_share: float,
     *     billable: float,
     *     deductible: float,
     *     copay: float,
     *     coverage_percentage: float,
     *     copay_percentage: float,
     *     annual_limit: float|null,
     *     annual_used: float,
     *     annual_remaining: float|null,
     *     room_limit: float|null,
     *     applies: bool,
     *     reason: string
     * }
     */
    public function quote(float $billable, float $annualUsed = 0.0, ?string $claimType = null): array
    {
        $billable = max(0.0, round($billable, 2));
        $annualUsed = max(0.0, round($annualUsed, 2));
        $annualLimit = $this->annual_limit !== null ? max(0.0, (float) $this->annual_limit) : null;
        $annualRemaining = $annualLimit !== null ? max(0.0, round($annualLimit - $annualUsed, 2)) : null;
        $applies = $this->appliesToClaimType($claimType);

        if (! $applies) {
            return [
                'covered' => 0.0,
                'patient_share' => $billable,
                'billable' => $billable,
                'deductible' => 0.0,
                'copay' => 0.0,
                'coverage_percentage' => (float) $this->coverage_percentage,
                'copay_percentage' => (float) $this->copay_percentage,
                'annual_limit' => $annualLimit,
                'annual_used' => $annualUsed,
                'annual_remaining' => $annualRemaining,
                'room_limit' => $this->room_limit !== null ? (float) $this->room_limit : null,
                'applies' => false,
                'reason' => "Package covers {$this->coverage_type} claims only.",
            ];
        }

        $deductible = min($billable, max(0.0, (float) $this->deductible));
        $eligible = max(0.0, $billable - $deductible);
        $coveragePct = min(100.0, max(0.0, (float) $this->coverage_percentage));
        $copayPct = min(100.0, max(0.0, (float) $this->copay_percentage));

        $coveredBeforeCopay = $eligible * ($coveragePct / 100);
        $copay = $coveredBeforeCopay * ($copayPct / 100);
        $covered = $coveredBeforeCopay - $copay;

        $reason = 'Deductible and coverage applied.';

        if ($annualRemaining !== null && $covered > $annualRemaining) {
            $covered = $annualRemaining;
            $reason = 'Annual coverage limit applied.';
        }

        $covered = round(max(0.0, $covered), 2);

        return [
            'covered' => $covered,
            'patient_share' => round($billable - $covered, 2),
            'billable' => $billable,
            'deductible' => round($deductible, 2),
            'copay' => round($copay, 2),
            'coverage_percentage' => $coveragePct,
            'copay_percentage' => $copayPct,
            'annual_limit' => $annualLimit,
            'annual_used' => $annualUsed,
            'annual_remaining' => $annualRemaining,
            'room_limit' => $this->room_limit !== null ? (float) $this->room_limit : null,
            'applies' => true,
            'reason' => $reason,
        ];
    }

    /** What the insurer pays on a bill, ignoring prior annual usage. */
    public function coveredAmount(float $billable, ?string $claimType = null): float
    {
        return $this->quote($billable, 0.0, $claimType)['covered'];
    }

    /** Patient responsibility on a bill, ignoring prior annual usage. */
    public function patientShare(float $billable, ?string $claimType = null): float
    {
        return $this->quote($billable, 0.0, $claimType)['patient_share'];
    }

    public function getCoverageLabelAttribute(): string
    {
        $limit = $this->annual_limit !== null
            ? ' · PHP ' . number_format((float) $this->annual_limit, 2) . '/year'
            : ' · no annual limit';

        return $this->name . ' · ' . rtrim(rtrim(number_format((float) $this->coverage_percentage, 2), '0'), '.') . '%' . $limit;
    }
}
