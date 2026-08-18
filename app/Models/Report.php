<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = [
        'report_name',
        'category',
        'generated_by',
        'generated_at',
        'date_range',
        'format',
        'size',
        'status',
    ];

    protected $casts = [
        'generated_at' => 'datetime',
    ];
}