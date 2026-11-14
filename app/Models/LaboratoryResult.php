<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaboratoryResult extends Model
{
    protected $fillable = [
        'request_id',
        'parameter',
        'result',
        'reference_range',
        'interpretation',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(LaboratoryRequest::class, 'request_id');
    }
}
