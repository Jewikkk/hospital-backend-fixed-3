<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScheduledReport extends Model
{
    // Archive workflow — soft delete so schedules can be restored.
    use SoftDeletes;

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