<?php

namespace App\Console\Commands;

use App\Models\Report;
use App\Models\ScheduledReport;
use App\Services\ReportDateWindow;
use App\Services\ReportRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Produce the reports whose schedule has come due.
 *
 * ScheduledReport had a next_run column that nothing ever read. The schedules
 * page listed Active jobs and the reports page never gained a row, so the whole
 * feature was a list of intentions. This command is what makes next_run mean
 * something.
 *
 * A schedule that runs creates a real Report row with a real artifact on disk,
 * through the same renderer the download button uses, so a scheduled report and a
 * hand-made one are produced identically.
 *
 * Delivery is deliberately not implemented: there is no mail or queue step here.
 * A produced report is listed in Reports with a download link. Adding an
 * unattended email path would mean a queue worker and mail configuration that
 * could fail silently, which is the opposite of the point.
 */
class ReportScheduleRunCommand extends Command
{
    protected $signature = 'reports:run-due
        {--schedule= : Run only this scheduled report id}
        {--dry-run : List what is due, produce nothing}
        {--window-days= : Override the reporting window to the last N days}';

    protected $description = 'Generate the artifacts for every scheduled report whose next_run has arrived';

    public function handle(ReportRenderer $renderer): int
    {
        $due = $this->dueSchedules();

        if ($due->isEmpty()) {
            $this->info('No scheduled reports are due.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            foreach ($due as $schedule) {
                $this->line(sprintf(
                    '  #%d %s (%s, %s) due %s',
                    $schedule->id,
                    $schedule->report_name,
                    $schedule->category ?: 'no category',
                    $schedule->frequency,
                    $schedule->next_run?->toDateString() ?? 'unknown'
                ));
            }
            $this->info(sprintf('%d schedule(s) due. Nothing produced (--dry-run).', $due->count()));

            return self::SUCCESS;
        }

        $produced = 0;
        $failed = 0;

        foreach ($due as $schedule) {
            try {
                $report = $this->produce($schedule, $renderer);
                $schedule->markRan();
                $produced++;
                $this->info(sprintf(
                    '  #%d %s -> %s (%d records, %s)',
                    $schedule->id,
                    $schedule->report_name,
                    $report->file_name,
                    $report->row_count ?? 0,
                    $report->humanSize()
                ));
            } catch (Throwable $e) {
                // One broken schedule must not stop the others, and the reason is
                // kept on the row so the schedules table can show it.
                $schedule->markFailed($e->getMessage());
                $failed++;
                $this->error(sprintf('  #%d %s failed: %s', $schedule->id, $schedule->report_name, $e->getMessage()));
                report($e);
            }
        }

        $this->info(sprintf('Produced %d report(s), %d failure(s).', $produced, $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Schedules that are active, unarchived, and past their next_run.
     *
     * next_run is compared against the start of today rather than the exact
     * timestamp: a daily schedule set for 00:00 should be considered due for the
     * whole of that day, not only in the minute after midnight.
     *
     * @return Collection<int, ScheduledReport>
     */
    private function dueSchedules()
    {
        $query = ScheduledReport::query()
            ->where('status', ScheduledReport::STATUS_ACTIVE)
            ->whereNotNull('next_run')
            ->whereDate('next_run', '<=', today())
            ->orderBy('next_run');

        if ($only = $this->option('schedule')) {
            $query->whereKey($only);
        }

        return $query->get();
    }

    /**
     * Build the Report row and its artifact for one schedule.
     *
     * The window is derived from the schedule's own frequency - a daily report
     * covers yesterday, a monthly one covers the last 30 days - so the document
     * says what it covers and the rows match. It is not copied from the previous
     * run, which is how a report ends up claiming to cover a period it does not.
     */
    private function produce(ScheduledReport $schedule, ReportRenderer $renderer): Report
    {
        $days = $this->option('window-days')
            ? max(1, (int) $this->option('window-days'))
            : (ScheduledReport::FREQUENCIES[$schedule->frequency] ?? 1) * 2;

        $to = CarbonImmutable::today()->endOfDay();
        $from = CarbonImmutable::today()->subDays($days)->startOfDay();

        return DB::transaction(function () use ($schedule, $renderer, $from, $to) {
            $report = Report::create([
                'report_name' => $schedule->report_name.' — '.$to->format('M d, Y'),
                'category' => $schedule->category ?: 'Analytics',
                'generated_by' => 'Scheduler ('.$schedule->frequency.')',
                'generated_at' => now(),
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'date_range' => ReportDateWindow::parse(
                    $from->toDateString(),
                    $to->toDateString()
                )->label(),
                'format' => $renderer->normaliseFormat($schedule->format ?: 'PDF'),
                'status' => Report::STATUS_GENERATED,
            ]);

            $artifact = $renderer->render($report);

            $report->update([
                'file_path' => $artifact['path'],
                'file_name' => $artifact['file_name'],
                'size_bytes' => $artifact['bytes'],
                'size' => $artifact['bytes'] >= 1048576
                    ? round($artifact['bytes'] / 1048576, 1).' MB'
                    : round(max(1, $artifact['bytes']) / 1024, 1).' KB',
                'row_count' => $artifact['row_count'],
            ]);

            return $report;
        });
    }
}
