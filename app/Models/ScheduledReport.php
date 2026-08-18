<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledReport extends Model
{
    protected $fillable = [
        'report_name',
        'frequency',
        'next_run',
        'status',
    ];

    protected $casts = [
        'next_run' => 'date',
    ];
}