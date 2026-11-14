<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupSchedule extends Model
{
    protected $fillable = [
        'backup_type',
        'frequency',
        'time',
        'retention_days',
        'status',
    ];
}
