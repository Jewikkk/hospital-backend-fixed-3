<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetentionPolicy extends Model
{
    protected $fillable = [
        'record_type',
        'retention_period',
        'archival_rule',
        'disposal_procedure',
        'legal_basis_note',
        'dpo_sign_off',
        'dpo_signed_at',
    ];

    protected $casts = [
        'dpo_signed_at' => 'datetime',
    ];
}
