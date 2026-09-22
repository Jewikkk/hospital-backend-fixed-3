<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Admission extends Model
{
    protected $fillable = [
        'admission_no',
        'patient_id',
        'admission_date',
        'discharge_date',
        'admission_type',
        'diagnosis',
        'department',
        'room',
        'bed',
        'attending_physician',
        'status',
    ];

    protected $casts = [
        'admission_date' => 'datetime',
        'discharge_date' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /**
     * Race-safe admission number generator (ADM-YYYY-####, matching seeder).
     * Uses billing_sequences with row lock + exists backstop, same pattern
     * as Claim::nextClaimNo().
     */
    public static function nextAdmissionNo(): string
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            $prefix = 'ADM-' . now()->format('Y') . '-';
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $row = \Illuminate\Support\Facades\DB::table('billing_sequences')
                    ->where('name', $prefix)->lockForUpdate()->first();
                if ($row) {
                    $next = (int) $row->last_number + 1;
                    \Illuminate\Support\Facades\DB::table('billing_sequences')
                        ->where('name', $prefix)->update(['last_number' => $next, 'updated_at' => now()]);
                } else {
                    $max = (int) static::where('admission_no', 'like', $prefix . '%')
                        ->get(['admission_no'])
                        ->map(fn ($a) => (int) substr($a->admission_no, strlen($prefix)))
                        ->max();
                    $next = $max + 1;
                    try {
                        \Illuminate\Support\Facades\DB::table('billing_sequences')->insert([
                            'name' => $prefix, 'last_number' => $next,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    } catch (\Illuminate\Database\QueryException $e) {
                        continue;
                    }
                }
                $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                if (! static::where('admission_no', $candidate)->exists()) {
                    return $candidate;
                }
            }

            $candidate = $prefix . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            while (static::where('admission_no', $candidate)->exists()) {
                $candidate = $prefix . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            }

            return $candidate;
        });
    }
}