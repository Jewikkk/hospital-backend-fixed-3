<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupHistory extends Model
{
    protected $table = 'backup_history';

    protected $fillable = [
        'backup_name',
        'backup_type',
        'run_at',
        'size',
        'status',
        'created_by',
        'storage_path',
        'checksum_sha256',
        'encryption_algorithm',
        'encrypted_at',
        'expires_at',
        'restored_at',
    ];

    protected $casts = [
        'run_at' => 'datetime',
        'encrypted_at' => 'datetime',
        'expires_at' => 'datetime',
        'restored_at' => 'datetime',
    ];
}
