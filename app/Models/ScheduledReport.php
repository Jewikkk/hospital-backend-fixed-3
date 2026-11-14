<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A recurring report job.
 *
 * This used to hold a name, a frequency and a next_run, and that was all. Nothing
 * ever read next_run, so a "Monthly Financial Summary" schedule sat there
 * forever producing nothing while the reports page listed it as Active - which
 * is worse than no scheduler, because the list looks identical either way.
 *
 * So a schedule now says what to produce (category, format), records when it
 * last actually ran, and keeps the reason if it failed.
 */
class ScheduledReport extends Model
{
    use SoftDeletes;

    public const STATUS_ACTIVE = 'Active';

    public const STATUS_PAUSED = 'Paused';

    /** How often a schedule may fire, and how next_run advances after one. */
    public const FREQUENCIES = [
        'Daily' => 1,
        'Weekly' => 7,
        'Monthly' => 30,
        'Quarterly' => 90,
    ];

    protected $fillable = [
        'report_name',
        'category',
        'format',
        'frequency',
        'next_run',
        'last_run',
        'last_error',
        'status',
    ];

    protected $casts = [
        'next_run' => 'date',
        'last_run' => 'datetime',
    ];

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Ready to fire: active, not archived, and its next_run has arrived. */
    public function isDue(): bool
    {
        return $this->isActive()
            && $this->next_run !== null
            && $this->next_run->startOfDay()->lte(today());
    }

    /**
     * The next occurrence after the given moment.
     *
     * Monthly advances by calendar month rather than by 30 days, so a schedule
     * does not drift across the month and fire twice in some months and not at
     * all in others.
     */
    public function nextOccurrence(?Carbon $from = null): Carbon
    {
        $from = ($from ?? now())->copy()->startOfDay();

        return match ($this->frequency) {
            'Daily' => $from->addDay(),
            'Weekly' => $from->addWeek(),
            'Monthly' => $from->addMonthNoOverflow(),
            'Quarterly' => $from->addMonthsNoOverflow(3),
            // An unrecognised frequency would otherwise never run again, which is
            // how a schedule goes quietly stale. Fall back to daily so it still
            // produces something.
            default => $from->addDay(),
        };
    }

    /** Record a successful run and move the schedule forward. */
    public function markRan(?Carbon $at = null): void
    {
        $at = $at ?? now();

        $this->forceFill([
            'last_run' => $at,
            'last_error' => null,
            // Advance from the scheduled time, not from now: if the scheduler was
            // down for three days, a daily report catches up one day at a time
            // instead of jumping forward and silently skipping days.
            'next_run' => $this->nextOccurrence(
                $this->next_run && $this->next_run->gt($at) ? $this->next_run : $at
            ),
        ])->save();
    }

    /**
     * Record a failure and still move the schedule forward.
     *
     * Not advancing on failure would mean one broken report is retried on every
     * scheduler pass forever. The error is kept so the cause stays visible.
     */
    public function markFailed(string $reason, ?Carbon $at = null): void
    {
        $at = $at ?? now();

        $this->forceFill([
            'last_run' => $at,
            'last_error' => Str::limit($reason, 500, ''),
            'next_run' => $this->nextOccurrence($at),
        ])->save();
    }

    /** Human-readable outcome for the schedules table. */
    public function healthLabel(): string
    {
        if ($this->last_error) {
            return 'Failed';
        }

        if ($this->last_run) {
            return 'Ran '.$this->last_run->diffForHumans();
        }

        return $this->isDue() ? 'Due now' : 'Not run yet';
    }
}
