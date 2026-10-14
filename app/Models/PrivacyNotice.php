<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrivacyNotice extends Model
{
    protected $fillable = [
        'title',
        'version',
        'body',
        'effective_at',
        'is_published',
        'published_by',
    ];

    protected $casts = [
        'effective_at' => 'date',
        'is_published' => 'boolean',
    ];

    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }
}
