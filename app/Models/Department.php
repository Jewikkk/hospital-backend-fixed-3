<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = [
        'name',
        'code',
    ];

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class, 'department', 'name');
    }
}
