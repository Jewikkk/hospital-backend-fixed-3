<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClaimDocument extends Model
{
    protected $fillable = [
        'claim_id',
        'document_name',
        'document_type',
        'linked_to',
        'uploaded_by',
        'date_uploaded',
        'status',
        'size',
        'file_path',
    ];

    protected $casts = [
        'date_uploaded' => 'date',
    ];

    protected $hidden = [
        'file_path',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }
}
