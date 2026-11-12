<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An insurer / HMO master record.
 *
 * The claims module used to treat the provider as a free-text string typed at
 * filing time. That made "Maxicare", "MAXICARE" and "Maxicare Inc." three
 * unrelated payers in every report. This model is the structured list the claim
 * form now selects from; the old string column remains on claims as a
 * historical/API compatibility field.
 */
class InsuranceProvider extends Model
{
    public const TYPE_HMO = 'HMO';

    public const TYPE_PHILHEALTH = 'PhilHealth';

    public const TYPE_PRIVATE = 'Private';

    public const TYPE_GOVERNMENT = 'Government';

    public const TYPE_CORPORATE = 'Corporate';

    public const TYPES = [
        self::TYPE_HMO,
        self::TYPE_PHILHEALTH,
        self::TYPE_PRIVATE,
        self::TYPE_GOVERNMENT,
        self::TYPE_CORPORATE,
    ];

    protected $fillable = [
        'code',
        'name',
        'type',
        'contact_person',
        'contact_number',
        'email',
        'address',
        'active',
        'notes',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function packages(): HasMany
    {
        return $this->hasMany(InsurancePackage::class);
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

    /** "Maxicare (HMO)" for selects and detail labels. */
    public function getDisplayNameAttribute(): string
    {
        return trim($this->name . ($this->type ? " ({$this->type})" : ''));
    }
}
