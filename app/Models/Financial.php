<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Financial extends Model
{
    protected $fillable = [
        'item_type',
        'category',
        'amount',
        'recorded_at',
        'description',
    ];

    protected $casts = [
        'recorded_at' => 'date',
        'amount' => 'decimal:2',
    ];
}
