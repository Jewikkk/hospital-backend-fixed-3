<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Claim extends Model
{
    // Archive Center: duplicate or administratively-closed claims archive
    // like every other record type. The global scope drops them from the
    // dashboard, pending/approved/rejected lists, exports and claimable
    // amounts automatically; restore brings them back with history intact.
    use SoftDeletes;
    protected $fillable = [
        'claim_no',
        'patient_id',
        'insurance_provider',
        'insurance_provider_id',
        'insurance_package_id',
        'policy_no',
        'primary_care_program',
        'admission_id',
        'date_filed',
        'claim_type',
        'amount_claimed',
        'amount_approved',
        'amount_rejected',
        'status',
        'next_action',
        'date_approved',
        'payment_status',
        'date_paid',
        'rejection_reason',
        'reviewer',
        'appeal_status',
        'days_pending',
        // One live claim per admission+type while set; NULL once rejected or
        // voided, so a legitimate re-file is still allowed.
        'dedupe_key',
    ];

    protected $casts = [
        'date_filed' => 'date',
        'date_approved' => 'date',
        'date_paid' => 'date',
        'amount_claimed' => 'decimal:2',
        'amount_approved' => 'decimal:2',
        'amount_rejected' => 'decimal:2',
        // Policy numbers are encrypted at rest, matching the patient record.
        'policy_no' => 'encrypted',
    ];

    /**
     * Sensitive review fields stay out of stray toJson() output.
     * API consumers use ClaimResource (which already omits these).
     */
    protected $hidden = [
        'rejection_reason',
        'reviewer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function insuranceProvider(): BelongsTo
    {
        return $this->belongsTo(InsuranceProvider::class);
    }

    public function insurancePackage(): BelongsTo
    {
        return $this->belongsTo(InsurancePackage::class);
    }

    /**
     * The structured provider name when one was selected, otherwise the
     * historical free-text value. Reports and old claims keep working while new
     * claims show the canonical name.
     */
    public function getInsuranceLabelAttribute(): string
    {
        return (string) ($this->insuranceProvider?->name ?: $this->insurance_provider ?: '-');
    }

    /**
     * Issue #50 close-out: race-safe claim number generator for future
     * server-side creates (post-defense SPRS/IBMS syncs). Format comes from
     * System Settings > Insurance > Claim Number Format (default CLM-YYYY-####).
     * Uses billing_sequences with row lock + exists backstop.
     */
    public static function nextClaimNo(): string
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            $parts = \App\Services\BillingSettings::claimNumberParts();
            $prefix = $parts['prefix'];
            $width = $parts['width'];
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $row = \Illuminate\Support\Facades\DB::table('billing_sequences')
                    ->where('name', $prefix)->lockForUpdate()->first();
                if ($row) {
                    $next = (int) $row->last_number + 1;
                    \Illuminate\Support\Facades\DB::table('billing_sequences')
                        ->where('name', $prefix)->update(['last_number' => $next, 'updated_at' => now()]);
                } else {
                    $max = (int) static::where('claim_no', 'like', $prefix . '%')
                        ->get(['claim_no'])
                        ->map(fn ($c) => (int) substr($c->claim_no, strlen($prefix)))
                        ->max();
                    $next = $max + 1;
                    try {
                        \Illuminate\Support\Facades\DB::table('billing_sequences')->insert([
                            'name' => $prefix, 'last_number' => $next,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    } catch (\Illuminate\Database\QueryException $e) {
                        continue;
                    }
                }
                $candidate = $prefix . str_pad((string) $next, $width, '0', STR_PAD_LEFT);
                if (! static::where('claim_no', $candidate)->exists()) {
                    return $candidate;
                }
            }

            $candidate = $prefix . str_pad((string) random_int(1, 9999), $width, '0', STR_PAD_LEFT);
            while (static::where('claim_no', $candidate)->exists()) {
                $candidate = $prefix . str_pad((string) random_int(1, 9999), $width, '0', STR_PAD_LEFT);
            }

            return $candidate;
        });
    }

    /**
     * Days the claim has been waiting since filing (stored column wins).
     */
    public function pendingDays(): int
    {
        if ($this->days_pending !== null && (int) $this->days_pending > 0) {
            return (int) $this->days_pending;
        }

        return $this->date_filed
            ? (int) \Carbon\Carbon::parse($this->date_filed)->diffInDays(now())
            : 0;
    }

    public function submissionDeadline(): \Carbon\Carbon
    {
        return \App\Services\BillingSettings::submissionDeadlineFor($this->date_filed ?? now());
    }

    public function isSubmissionOverdue(): bool
    {
        return in_array($this->status, ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'], true)
            && now()->greaterThan($this->submissionDeadline()->endOfDay());
    }

    public function appealDeadline(): ?\Carbon\Carbon
    {
        return \App\Services\BillingSettings::appealDeadlineFor($this);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class);
    }
}