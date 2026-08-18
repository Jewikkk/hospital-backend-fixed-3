<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = [
        'logged_at',
        'user',
        'action',
        'module',
        'details',
        'ip_address',
        'device',
        'severity',
        'status',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
    ];
}