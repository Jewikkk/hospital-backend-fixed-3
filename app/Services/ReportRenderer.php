<?php

namespace App\Services;

use App\Models\Report;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns a Report row into an actual file on disk.
 *
 * Until this existed, "generate report" wrote only a metadata row and the
 * download link rebuilt the whole thing on the fly from a CSV string with a PDF
 * content type bolted on. The bytes were never a PDF and nothing recorded that
 * a file was supposed to exist, so there was no way to tell a real report from a
 * broken one without opening it.
 *
 * Now the artifact is rendered once, stored on the local disk, and its path,
 * filename, byte size and row count are recorded on the row. A download serves
 * that file; if it has gone missing, it is regenerated rather than silently
 * handing back something different from what the row describes.
 */
class ReportRenderer
{
    /** Reports live on the local disk, alongside other private uploads. */
    public const DIRECTORY = 'reports';

    /**
     * Render and persist.
     *
     * @return array{path:string,file_name:string,bytes:int,row_count:int,format:string}
     */
    public function render(Report $report, bool $regenerate = true): array
    {
        $format = $this->normaliseFormat($report->format);

        // An existing artifact is reused unless the caller explicitly wants a
        // fresh one, so opening a report twice does not churn the disk.
        if (! $regenerate && $report->file_path && Storage::disk('local')->exists($report->file_path)) {
            return [
                'path' => $report->file_path,
                'file_name' => $report->file_name,
                'bytes' => Storage::disk('local')->size($report->file_path),
                'row_count' => $report->row_count,
                'format' => $format,
            ];
        }

        $dataset = $this->dataset($report);
        $bytes = $this->bytes($report, $dataset, $format);

        $filename = $this->fileName($report, $format);
        $path = $this->path($report, $format);

        $disk = Storage::disk('local');
        $disk->put($path, $bytes);

        // A report whose artifact vanished from under us should not keep its old
        // path recorded, or the row would point at nothing forever.
        $previous = $report->file_path;
        if ($previous && $previous !== $path) {
            $disk->delete($previous);
        }

        return [
            'path' => $path,
            'file_name' => $filename,
            'bytes' => strlen($bytes),
            'row_count' => $dataset['rowCount'],
            'format' => $format,
        ];
    }

    /**
     * Resolve the report's data.
     *
     * The window comes from the row's own date_from / date_to, not from the
     * free-text date_range label, so what the document says it covers is what
     * the rows were selected with.
     *
     * @return array<string,mixed>
     */
    public function dataset(Report $report): array
    {
        $window = ReportDateWindow::parse(
            $report->date_from?->toDateString(),
            $report->date_to?->toDateString(),
        );

        return ReportBuilder::forDates(
            $report->date_from?->toDateString(),
            $report->date_to?->toDateString(),
        )->build($report->category);
    }

    /** The file's bytes, for the requested format. */
    private function bytes(Report $report, array $dataset, string $format): string
    {
        if ($format === 'CSV') {
            return $this->csv($report, $dataset);
        }

        return $this->pdf($report, $dataset);
    }

    /**
     * A real PDF.
     *
     * dompdf's own output, which begins with %PDF- and opens in any reader.
     * The previous implementation prepended a plain-text header to CSV bytes and
     * served them as application/pdf, which no reader accepts.
     */
    private function pdf(Report $report, array $dataset): string
    {
        $html = view('reports.pdf.report', [
            'report' => $report,
            'dataset' => $dataset,
            'format' => 'PDF',
            'generatedAt' => Carbon::now(),
            'hospital' => $this->hospital(),
        ])->render();

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                // A report that renders nothing is a failure, not a valid PDF.
                // Without this dompdf can emit a blank page and say nothing.
                'isPhpEnabled' => false,
                'chroot' => realpath(public_path()).DIRECTORY_SEPARATOR,
            ]);

        $output = $pdf->output();

        if (! str_starts_with($output, '%PDF-')) {
            throw new RuntimeException(
                "Report renderer produced a non-PDF payload for report #{$report->id}."
            );
        }

        return $output;
    }

    /**
     * CSV, for the formats that genuinely are tabular text.
     *
     * "Excel" is served as CSV with a .csv name and a text/csv type. It used to
     * be CSV bytes under an application/vnd.ms-excel type with a .csv filename,
     * which is the mismatch that made spreadsheets open with a warning.
     */
    private function csv(Report $report, array $dataset): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ['Report', $report->report_name]);
        fputcsv($handle, ['Category', $report->category]);
        fputcsv($handle, ['Prepared by', $report->generated_by]);
        fputcsv($handle, ['Generated at', Carbon::now()->format('Y-m-d H:i:s')]);
        fputcsv($handle, ['Period', $dataset['window']->label()]);
        fputcsv($handle, ['Rows', $dataset['rowCount']]);
        fputcsv($handle, []);

        foreach ($dataset['kpis'] as $kpi) {
            fputcsv($handle, [$kpi['label'], $kpi['value']]);
        }

        fputcsv($handle, []);
        fputcsv($handle, array_map(fn ($c) => $c['label'], $dataset['columns']));

        foreach ($dataset['rows'] as $row) {
            fputcsv($handle, array_map(
                fn ($c) => $row[$c['key']] ?? '',
                $dataset['columns']
            ));
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Notes']);
        foreach ($dataset['notes'] as $note) {
            fputcsv($handle, [$note]);
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /**
     * The formats this application can actually produce.
     *
     * "Excel" resolves to CSV, because there is no spreadsheet writer installed
     * and inventing one would be worse than being honest. It used to map to
     * anything that was not CSV, which quietly turned an Excel request into a
     * PDF - the row said Excel and the file was a PDF.
     */
    public function normaliseFormat(?string $format): string
    {
        return in_array(Str::upper(trim((string) $format)), ['CSV', 'EXCEL', 'XLS'], true)
            ? 'CSV'
            : 'PDF';
    }

    public function extension(string $format): string
    {
        return $format === 'CSV' ? 'csv' : 'pdf';
    }

    public function mimeType(string $format): string
    {
        return $format === 'CSV' ? 'text/csv' : 'application/pdf';
    }

    /** Slugged report name plus a timestamp, so regenerating never overwrites. */
    public function fileName(Report $report, string $format): string
    {
        $base = Str::slug($report->report_name) ?: 'report';

        return $base.'-'.$report->created_at?->format('Ymd-His').'.'.$this->extension($format);
    }

    /** Path on the local disk: reports/<category>/<id>/<filename>. */
    public function path(Report $report, string $format): string
    {
        $category = Str::slug((string) $report->category) ?: 'general';

        return sprintf('%s/%s/%d/%s', self::DIRECTORY, $category, $report->id, $this->fileName($report, $format));
    }

    public function absolutePath(string $relative): string
    {
        return Storage::disk('local')->path($relative);
    }

    public function exists(?string $relative): bool
    {
        return $relative !== null && Storage::disk('local')->exists($relative);
    }

    /**
     * Letterhead, from System Settings, with the same fallbacks the app uses.
     *
     * get() rather than array access: a Collection throws on a missing key
     * rather than returning null, so a hospital that has never filled in its
     * letterhead settings would otherwise 500 on the first report.
     */
    private function hospital(): array
    {
        $settings = Setting::whereIn('setting_key', [
            'hospital_name', 'hospital_address', 'hospital_phone', 'hospital_tin',
        ])->pluck('setting_value', 'setting_key');

        $read = fn (string $key, string $fallback) => (string) ($settings->get($key) ?: $fallback);

        return [
            'name' => $read('hospital_name', 'CITY CARE HOSPITAL'),
            'address' => $read('hospital_address', '123 Healthcare Ave., Medical City, PH 1000'),
            'phone' => $read('hospital_phone', '(02) 8123-4567'),
            'tin' => $read('hospital_tin', '000-123-456-000'),
        ];
    }

    /**
     * Delete a report's artifact.
     *
     * Archive and cascade deletes both land here, because a row whose file was
     * removed but whose file_path still points at it is how the empty-download
     * class of bug starts.
     */
    public function forget(?string $relative): void
    {
        if ($relative && Storage::disk('local')->exists($relative)) {
            Storage::disk('local')->delete($relative);
        }
    }

    /** Housekeeping for a directory of reports. Used by the scheduled run command. */
    public function purgeOlderThan(int $days): int
    {
        $root = Storage::disk('local')->path(self::DIRECTORY);

        if (! File::isDirectory($root)) {
            return 0;
        }

        $cutoff = Carbon::now()->subDays($days)->getTimestamp();
        $removed = 0;

        foreach (File::allFiles($root) as $file) {
            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
                $removed++;
            }
        }

        return $removed;
    }
}
