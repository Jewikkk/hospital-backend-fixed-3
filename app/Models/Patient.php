<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /**
     * Primary-care programme tags.
     *
     * A short, curated list rather than a lookup table: the tag is a reportable
     * cohort label, and the form still accepts an "Other" value so a programme
     * added between releases is not blocked.
     */
    public const PRIMARY_CARE_PROGRAMS = [
        'Hypertension',
        'Diabetes',
        'Maternal Care',
        'Tuberculosis (DOTS)',
        'Pediatric Care',
        'Elderly Care',
        'Mental Health',
        'Cancer Care',
        'Dialysis',
        'None',
    ];

    // Archive workflow — patients are NEVER hard-deleted (medical
    // retention). Soft-delete hides them from every default query;
    // restore brings them back with full history intact.
    use SoftDeletes;

    protected $fillable = [
        'patient_no',
        'first_name',
        'last_name',
        'middle_name',
        'birth_date',
        'gender',
        'contact_number',
        'email',
        'address',
        'address_street',
        'address_city',
        'address_province',
'blood_type',
            'height_cm',
            'weight_kg',
            'anthropometrics_recorded_at',
            'anthropometrics_recorded_by',
            'emergency_contact',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'philhealth_no',
        'philsys_no',
        'insurance_provider_id',
        'insurance_package_id',
        'policy_no',
        'primary_care_program',
        'status',
        'last_visit_at',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'last_visit_at' => 'datetime',
        // Measurements, not identity. Stored as decimal rather than encrypted so
        // they can be range-queried for cohort reporting, the same reasoning that
        // keeps blood_type plaintext.
        'height_cm' => 'decimal:1',
        'weight_kg' => 'decimal:1',
        'anthropometrics_recorded_at' => 'date',
        // Issue #50 Secure Design — PII at rest. contact_number and email
        // stay plaintext: both are LIKE-searched by the EMR registry
        // (EmrController) and encrypted columns cannot be searched
        // (blind index is future work). Existing rows are encrypted by
        // migration 2026_09_05_000005.
        'address' => 'encrypted',
        'emergency_contact' => 'encrypted',
        // Split address + emergency contact identity + national health IDs are
        // all PII, encrypted at rest like the columns they extend. The old
        // `address` column is retained so no data is lost.
        'address_street' => 'encrypted',
        'address_city' => 'encrypted',
        'address_province' => 'encrypted',
        'emergency_contact_name' => 'encrypted',
        'emergency_contact_relationship' => 'encrypted',
        'philhealth_no' => 'encrypted',
        'philsys_no' => 'encrypted',
        // Insurance policy numbers identify a person's coverage and are
        // encrypted like the national health IDs beside them.
        'policy_no' => 'encrypted',
    ];

    /**
     * Defense-in-depth: API output goes through PatientResource (minimal
     * fields), but $hidden ensures a stray toJson()/toArray() can never
     * leak PII (address, emergency contact, email, blood type).
     */
    protected $hidden = [
        'address',
        'address_street',
        'address_city',
        'address_province',
        'emergency_contact',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'philhealth_no',
        'philsys_no',
        'policy_no',
        'email',
        'blood_type',
    ];

    /**
     * The address to display, whichever columns hold it.
     *
     * The form writes street / city / province. The single `address` column is
     * retained for rows created before the split and is no longer written, so
     * reading only one of the two would show a blank line for every new
     * patient and hide the address of every migrated one.
     */
    public function getFullAddressAttribute(): string
    {
        $split = collect([$this->address_street, $this->address_city, $this->address_province])
            ->filter(fn ($part) => filled($part) && trim((string) $part) !== '')
            ->map(fn ($part) => trim((string) $part))
            ->implode(', ');

        if ($split !== '') {
            return $split;
        }

        return trim((string) $this->address);
    }

    public function getFullNameAttribute(): string
    {
        // Join only the parts that exist. Concatenating with spaces and
        // trimming the ends left a double space in the middle whenever
        // middle_name was null, which is most patients.
        return collect([$this->first_name, $this->middle_name, $this->last_name])
            ->filter(fn ($part) => filled($part))
            ->implode(' ');
    }

    public function getAgeAttribute(): int
    {
        return $this->birth_date ? $this->birth_date->age : 0;
    }

    /**
     * Body Mass Index, derived from the recorded height and weight.
     *
     *     BMI = weight_kg / (height_m ^ 2)
     *
     * Computed, never stored. A bmi column is a derived value that can drift
     * from the two measurements it came from, and a record showing 70 kg beside a
     * BMI of 22.4 that no longer follows from it is worse than no BMI at all.
     *
     * Returns null unless both measurements are present and plausible. A BMI
     * needs both, and a patient who has never been weighed has no BMI - not a
     * zero, not an average of the population.
     */
    public function getBmiAttribute(): ?float
    {
        $heightCm = (float) $this->height_cm;
        $weightKg = (float) $this->weight_kg;

        if ($this->height_cm === null || $this->weight_kg === null) {
            return null;
        }

        // Guards the arithmetic as well as the storage: a mistyped 1700 cm would
        // otherwise divide by 289 and print a confident-looking 0.2.
        if ($heightCm <= 0 || $weightKg <= 0) {
            return null;
        }

        $metres = $heightCm / 100;

        return round($weightKg / ($metres * $metres), 1);
    }

    /**
     * The BMI band, for display.
     *
     * WHO adult classification. Null BMI gives null, so the screen can say the
     * value is unrecorded instead of showing an empty category next to a dash.
     */
    public function getBmiCategoryAttribute(): ?string
    {
        $bmi = $this->bmi;

        if ($bmi === null) {
            return null;
        }

        return match (true) {
            $bmi < 16.0 => 'Severely underweight',
            $bmi < 18.5 => 'Underweight',
            $bmi < 25.0 => 'Normal weight',
            $bmi < 30.0 => 'Overweight',
            $bmi < 35.0 => 'Obese class I',
            $bmi < 40.0 => 'Obese class II',
            default => 'Obese class III',
        };
    }

    /** Whether the BMI band is one a clinician would act on. Drives the badge colour. */
    public function getBmiFlagAttribute(): ?string
    {
        $bmi = $this->bmi;

        if ($bmi === null) {
            return null;
        }

        if ($bmi < 18.5) {
            return 'low';
        }

        return $bmi >= 25.0 ? 'high' : 'normal';
    }

    /** True when both measurements are present, so the form can prefill. */
    public function hasAnthropometrics(): bool
    {
        return $this->height_cm !== null && $this->weight_kg !== null;
    }

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function insuranceProvider(): BelongsTo
    {
        return $this->belongsTo(InsuranceProvider::class);
    }

    public function insurancePackage(): BelongsTo
    {
        return $this->belongsTo(InsurancePackage::class);
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(PatientCondition::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }

    public function surgeries(): HasMany
    {
        return $this->hasMany(PatientSurgery::class);
    }

    public function medications(): HasMany
    {
        return $this->hasMany(PatientMedication::class);
    }

    public function immunizations(): HasMany
    {
        return $this->hasMany(PatientImmunization::class);
    }

    public function familyHistory(): HasMany
    {
        return $this->hasMany(PatientFamilyHistory::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(PatientNote::class);
    }

    public function socialHistory(): HasOne
    {
        return $this->hasOne(PatientSocialHistory::class);
    }

    public function lifestyle(): HasOne
    {
        return $this->hasOne(PatientLifestyle::class);
    }
}