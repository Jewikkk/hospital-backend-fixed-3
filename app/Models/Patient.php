<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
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
        'emergency_contact',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'philhealth_no',
        'philsys_no',
        'status',
        'last_visit_at',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'last_visit_at' => 'datetime',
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