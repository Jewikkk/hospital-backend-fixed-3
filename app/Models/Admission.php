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
     * Length of stay in whole days, or null while the stay is open.
     *
     * Single source of truth on purpose: the table cell and the headline
     * average previously used different floors (0 vs 1), so the average could
     * never equal the average of the column the user is looking at. A
     * same-day admission and discharge is genuinely zero days.
     */
    public function lengthOfStayDays(): ?int
    {
        if (! $this->admission_date || ! $this->discharge_date) {
            return null;
        }

        return max(0, (int) round($this->admission_date->diffInDays($this->discharge_date)));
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