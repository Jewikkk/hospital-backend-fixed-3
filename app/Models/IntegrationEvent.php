<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationEvent extends Model
{
    protected $fillable = [
        'partner', 'event_key', 'request_id', 'response_status', 'response_body',
    ];

    protected $casts = [
        'response_body' => 'array',
    ];
}
