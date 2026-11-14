<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Report extends Model
{
    /**
     * A generated report is an artifact, so the row has to know where the
     * artifact is. Without file_path the download had to re-derive a filename
     * from report_name, which is how a row and its file drift apart.
     */
    protected $fillable = [
        'report_name',
        'category',
        'generated_by',
        'generated_at',
        'date_range',
        'date_from',
        'date_to',
        'format',
        'file_path',
        'file_name',
        'size',
        'size_bytes',
        'row_count',
        'status',
    ];

    protected $casts = [
        'generated_at' => 'datetime',
        'date_from' => 'date',
        'date_to' => 'date',
        'row_count' => 'integer',
        'size_bytes' => 'integer',
    ];

    public const STATUS_GENERATED = 'Generated';

    public const STATUS_FAILED = 'Failed';

    public function hasArtifact(): bool
    {
        return filled($this->file_path) && Storage::disk('local')->exists($this->file_path);
    }

    /** The period the rows were actually filtered by. */
    public function resolvedPeriod(): string
    {
        if (! $this->date_from && ! $this->date_to) {
            return 'All activity to date';
        }

        return trim(sprintf(
            '%s to %s',
            $this->date_from?->format('M d, Y') ?? 'Start',
            $this->date_to?->format('M d, Y') ?? 'Today'
        ));
    }

    /**
     * Human-readable size from the real byte count.
     *
     * Kept as a string for compatibility with what the reports table has always
     * displayed, but it is now measured from the file rather than typed into
     * the seeder.
     */
    public function humanSize(): string
    {
        if (! $this->size_bytes) {
            return '—';
        }

        return $this->size_bytes >= 1048576
            ? round($this->size_bytes / 1048576, 1).' MB'
            : round(max(1, $this->size_bytes) / 1024, 1).' KB';
    }

    public function slug(): string
    {
        return Str::slug($this->report_name) ?: 'report';
    }
}
