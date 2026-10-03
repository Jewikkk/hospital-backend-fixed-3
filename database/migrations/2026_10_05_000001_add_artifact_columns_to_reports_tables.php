<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reports became files rather than labels.
 *
 * Until now the `reports` table had nowhere to put a generated artifact - no
 * file_path, no file_name - which is why "generate report" only ever wrote a
 * metadata row and the download link re-derived everything on the fly. The
 * download could not be honest about the file because the file was never
 * recorded as existing.
 *
 * date_from / date_to are the other half. `date_range` is a free-text label that
 * was printed on the report while no query filtered on it, so a report titled
 * "May 01 - May 31" could contain today's rows. The label stays for display;
 * these two columns are what the data is actually filtered by, and the document
 * prints the resolved dates rather than the label.
 *
 * scheduled_reports gains the columns it needed to be executable at all. It had
 * a name, a frequency and a next_run and nothing else, so even if a scheduler
 * had read next_run it could not have known what to produce.
 *
 * Every statement is guarded. This file was applied once before size_bytes was
 * added to it, so the columns may already exist in a developer's database; an
 * unguarded addColumn on an existing column is a hard failure on MySQL.
 */
return new class extends Migration
{
    private const REPORT_COLUMNS = [
        'file_path' => 'string',
        'file_name' => 'string',
        'date_from' => 'date',
        'date_to' => 'date',
        'row_count' => 'unsignedInteger',
        'size_bytes' => 'unsignedBigInteger',
    ];

    private const SCHEDULE_COLUMNS = [
        'category' => 'string',
        'format' => 'string',
        'last_run' => 'timestamp',
        'last_error' => 'text',
    ];

    private const INDEX = 'reports_category_generated_at_index';

    public function up(): void
    {
        foreach (self::REPORT_COLUMNS as $column => $type) {
            if (Schema::hasColumn('reports', $column)) {
                continue;
            }

            Schema::table('reports', function (Blueprint $table) use ($column, $type) {
                $table->{$type}($column)->nullable();
            });
        }

        foreach (self::SCHEDULE_COLUMNS as $column => $type) {
            if (Schema::hasColumn('scheduled_reports', $column)) {
                continue;
            }

            Schema::table('scheduled_reports', function (Blueprint $table) use ($column, $type) {
                if ($column === 'format') {
                    $table->string('format')->default('PDF');

                    return;
                }

                $table->{$type}($column)->nullable();
            });
        }

        // The index is created outside a hasIndex() guard because there is no
        // portable way to ask for one across MySQL and SQLite without
        // doctrine/dbal, which this project does not have. A duplicate is
        // swallowed; a genuine failure is not.
        try {
            Schema::table('reports', function (Blueprint $table) {
                $table->index(['category', 'generated_at'], self::INDEX);
            });
        } catch (\Throwable $e) {
            if (! $this->isDuplicateIndex($e)) {
                throw $e;
            }
        }
    }

    public function down(): void
    {
        try {
            Schema::table('reports', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        } catch (\Throwable $e) {
            if (! $this->isDuplicateIndex($e)) {
                throw $e;
            }
        }

        $this->dropColumns('reports', array_keys(self::REPORT_COLUMNS));
        $this->dropColumns('scheduled_reports', array_keys(self::SCHEDULE_COLUMNS));
    }

    /**
     * @param  array<int,string>  $columns
     */
    private function dropColumns(string $table, array $columns): void
    {
        $present = array_values(array_filter(
            $columns,
            fn (string $column) => Schema::hasColumn($table, $column)
        ));

        if ($present === []) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($present) {
            $blueprint->dropColumn($present);
        });
    }

    /**
     * An index that is already there, or already gone, is not a failure.
     *
     * The drivers word both cases differently ("Duplicate key name", "index
     * already exists", "Can't DROP ... check that column/key exists"), so match
     * on the shape rather than one exact string. Anything else propagates.
     */
    private function isDuplicateIndex(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'duplicate key name')
            || str_contains($message, 'already exists')
            || str_contains($message, 'duplicate index')
            || str_contains($message, "can't drop")
            || str_contains($message, 'check that column/key exists');
    }
};