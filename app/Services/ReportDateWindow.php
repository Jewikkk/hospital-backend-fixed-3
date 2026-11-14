<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The window a report's rows were actually selected with.
 *
 * This exists because `reports.date_range` is a free-text label. It was printed
 * on the report while nothing filtered on it, so a report titled "May 01 - May
 * 31" could contain today's rows and the document itself was the only evidence
 * that it had. A title is not a filter.
 *
 * So the window is a value object with two real bounds, and every query goes
 * through applyTo(). What the document prints is derived from these bounds, not
 * from a string somebody typed.
 *
 * Invalid or inverted input is discarded rather than clamped. A mangled
 * date_from must not silently produce an empty report that reads as "no money
 * outstanding", which is the dangerous direction for that particular failure.
 */
final class ReportDateWindow
{
    private function __construct(
        public readonly ?Carbon $start,
        public readonly ?Carbon $end,
        public readonly bool $rejectedInput,
    ) {}

    public static function parse(?string $from, ?string $to): self
    {
        $rawFrom = trim((string) $from);
        $rawTo = trim((string) $to);

        $rejected = false;
        $start = self::tryParse($rawFrom) ?? ($rawFrom !== '' ? $rejected = true : null);
        $end = self::tryParse($rawTo)?->endOfDay() ?? ($rawTo !== '' ? $rejected = true : null);

        // Inverted range: treat the input as unusable rather than returning an
        // empty window, which would read as "nothing happened".
        if ($start && $end && $start->gt($end)) {
            return new self(null, null, true);
        }

        return new self($start, $end, $rejected);
    }

    /** A window covering everything, used when a report is generated without dates. */
    public static function unbounded(): self
    {
        return new self(null, null, false);
    }

    private static function tryParse(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasAny(): bool
    {
        return $this->start !== null || $this->end !== null;
    }

    public function hasStart(): bool
    {
        return $this->start !== null;
    }

    public function hasEnd(): bool
    {
        return $this->end !== null;
    }

    public function startDateTime(): string
    {
        return $this->start->toDateTimeString();
    }

    public function endDateTime(): string
    {
        return $this->end->toDateTimeString();
    }

    /**
     * Constrain a query to this window on its own date column.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>
     */
    public function applyTo(Builder $query, string $column): Builder
    {
        if ($this->start) {
            $query->where($column, '>=', $this->startDateTime());
        }

        if ($this->end) {
            $query->where($column, '<=', $this->endDateTime());
        }

        return $query;
    }

    /** The sentence printed on the document, derived from the real bounds. */
    public function statement(): string
    {
        if ($this->rejectedInput) {
            return 'The requested date range could not be read and was ignored. This report covers all recorded activity.';
        }

        if (! $this->hasAny()) {
            return 'All recorded activity.';
        }

        $from = $this->start?->format('M d, Y') ?? 'the beginning';
        $to = $this->end?->format('M d, Y') ?? 'today';

        return "Covering {$from} to {$to}.";
    }

    /** Short form for a column header or a table caption. */
    public function label(): string
    {
        if ($this->rejectedInput) {
            return 'All activity (date range unreadable)';
        }

        if (! $this->hasAny()) {
            return 'All activity to date';
        }

        return trim(sprintf(
            '%s to %s',
            $this->start?->format('M d, Y') ?? 'Start',
            $this->end?->format('M d, Y') ?? 'Today'
        ));
    }
}
