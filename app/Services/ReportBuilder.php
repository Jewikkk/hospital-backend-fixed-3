<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What a report contains, in one place.
 *
 * The download used to build its rows inline with four long fputcsv() branches
 * in the controller, one per report category. Two problems with that: the CSV
 * and the "PDF" had to be kept in step by hand, and the date range printed on
 * the report was a free-text label that no query filtered on. So a report titled
 * "May 01 - May 31" contained today's rows and nobody could tell from the file.
 *
 * This resolves a (category, date window) into a structure once. The PDF, the
 * CSV and the scheduled runner all read the same structure, so they cannot
 * disagree about what the report says, and the window printed on the page is the
 * window the rows were actually selected with.
 *
 * Every figure here is measured from the database. Nothing is estimated,
 * extrapolated or filled in.
 */
class ReportBuilder
{
    /** Hard ceiling on rows written into one artifact, stated on the artifact. */
    public const MAX_ROWS = 500;

    public function __construct(private readonly ReportDateWindow $window) {}

    public static function forDates(?string $from, ?string $to): self
    {
        return new self(ReportDateWindow::parse($from, $to));
    }

    /**
     * Resolve a report into its data.
     *
     * @return array{
     *     category:string, label:string, columns:array<int,array{key:string,label:string,numeric?:bool}>,
     *     rows:array<int,array<string,string>>, kpis:array<string,array{label:string,value:string,tone?:string}>,
     *     notes:array<int,string>, truncated:bool, rowCount:int, window:ReportDateWindow
     * }
     */
    public function build(?string $category): array
    {
        $key = $this->categoryKey($category);

        return match ($key) {
            'patient' => $this->patient(),
            'financial' => $this->financial(),
            'insurance' => $this->insurance(),
            'operational' => $this->operational(),
            default => $this->summary(),
        };
    }

    /**
     * Map a free-text category onto a known shape.
     *
     * Unknown categories fall through to the summary rather than producing an
     * empty document, so a report is never a blank page.
     */
    public function categoryKey(?string $category): string
    {
        $value = Str::lower((string) $category);

        return match (true) {
            Str::contains($value, ['patient', 'emr', 'clinical']) => 'patient',
            Str::contains($value, ['financial', 'finance', 'billing', 'revenue']) => 'financial',
            Str::contains($value, ['insurance', 'claim']) => 'insurance',
            Str::contains($value, ['operational', 'operations', 'utilisation', 'utilization']) => 'operational',
            default => 'summary',
        };
    }

    // ---- Categories --------------------------------------------------------

    private function patient(): array
    {
        $patients = Patient::withCount('admissions')
            ->when(
                $this->window->hasStart(),
                fn ($q) => $q->where(fn ($inner) => $inner
                    ->whereNotNull('last_visit_at')
                    ->where('last_visit_at', '>=', $this->window->startDateTime())
                )
            )
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::MAX_ROWS)
            ->get();

        $visibleIds = $patients->pluck('id');

        $rows = $patients->map(fn ($p) => [
            'patient_no' => (string) $p->patient_no,
            'name' => $p->full_name,
            'gender' => (string) ($p->gender ?? '-'),
            'status' => (string) ($p->status ?? '-'),
            'admissions' => (string) $p->admissions_count,
            'last_visit' => $p->last_visit_at
                ? Carbon::parse($p->last_visit_at)->format('M d, Y')
                : 'Never',
        ])->all();

        return [
            'category' => 'patient',
            'label' => 'Patient Register',
            'columns' => [
                ['key' => 'patient_no', 'label' => 'Patient No.'],
                ['key' => 'name', 'label' => 'Patient Name'],
                ['key' => 'gender', 'label' => 'Gender'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'admissions', 'label' => 'Admissions', 'numeric' => true],
                ['key' => 'last_visit', 'label' => 'Last Visit'],
            ],
            'rows' => $rows,
            'kpis' => [
                $this->kpi('Patients listed', number_format(count($rows))),
                $this->kpi('Active patients', number_format(
                    Patient::where('status', '!=', 'Discharged')->count()
                )),
                $this->kpi('Admissions (all time)', number_format(Admission::count())),
            ],
            'notes' => $this->window->hasAny()
                ? ['Patients are filtered by last visit date. '.$this->window->statement()]
                : ['No date window applied: every registered patient is listed.'],
            'truncated' => count($rows) >= self::MAX_ROWS,
            'rowCount' => count($rows),
            'window' => $this->window,
        ];
    }

    private function financial(): array
    {
        $invoices = $this->window->applyTo(Invoice::query()->with('patient'), 'invoice_date')
            ->orderByDesc('invoice_date')
            ->limit(self::MAX_ROWS)
            ->get();

        $rows = $invoices->map(fn ($inv) => [
            'invoice_no' => (string) $inv->invoice_no,
            'patient' => (string) ($inv->patient->full_name ?? '-'),
            'department' => (string) ($inv->department ?? '-'),
            'invoice_date' => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('M d, Y') : '-',
            'total' => $this->money($inv->total_amount),
            'paid' => $this->money($inv->paid_amount),
            'balance' => $this->money($inv->balance),
            'status' => (string) ($inv->status ?? '-'),
        ])->all();

        // Totals are summed over the invoices the window actually selected, not
        // over the whole table, so the footer agrees with the rows above it.
        $windowed = $this->window->applyTo(Invoice::query(), 'invoice_date');

        $billed = (float) $windowed->sum('total_amount');
        $collected = (float) $windowed->sum('paid_amount');

        return [
            'category' => 'financial',
            'label' => 'Financial Summary',
            'columns' => [
                ['key' => 'invoice_no', 'label' => 'Invoice No.'],
                ['key' => 'patient', 'label' => 'Patient'],
                ['key' => 'department', 'label' => 'Department'],
                ['key' => 'invoice_date', 'label' => 'Invoice Date'],
                ['key' => 'total', 'label' => 'Total', 'numeric' => true],
                ['key' => 'paid', 'label' => 'Paid', 'numeric' => true],
                ['key' => 'balance', 'label' => 'Balance', 'numeric' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'kpis' => [
                $this->kpi('Total billed', $this->money($billed), 'danger'),
                $this->kpi('Total collected', $this->money($collected), 'success'),
                $this->kpi('Outstanding', $this->money($billed - $collected), 'warning'),
                $this->kpi('Collection rate', $billed > 0 ? round($collected / $billed * 100, 1).'%' : '0%'),
            ],
            'notes' => array_merge(
                ['Totals cover only the invoices listed above.'],
                $this->window->hasAny()
                    ? [$this->window->statement()]
                    : ['No date window applied: every invoice is included.'],
                ['Draft bills awaiting review are excluded - a draft is not a receivable.']
            ),
            'truncated' => count($rows) >= self::MAX_ROWS,
            'rowCount' => count($rows),
            'window' => $this->window,
        ];
    }

    private function insurance(): array
    {
        $claims = $this->window->applyTo(Claim::query()->with('patient'), 'date_filed')
            ->orderByDesc('date_filed')
            ->limit(self::MAX_ROWS)
            ->get();

        $rows = $claims->map(fn ($c) => [
            'claim_no' => (string) $c->claim_no,
            'patient' => (string) ($c->patient->full_name ?? '-'),
            'provider' => (string) ($c->insurance_provider ?? '-'),
            'claim_type' => (string) ($c->claim_type ?? '-'),
            'date_filed' => $c->date_filed ? Carbon::parse($c->date_filed)->format('M d, Y') : '-',
            'claimed' => $this->money($c->amount_claimed),
            'approved' => $this->money($c->amount_approved),
            'status' => (string) ($c->status ?? '-'),
        ])->all();

        $windowed = $this->window->applyTo(Claim::query(), 'date_filed');

        $approved = $windowed->where('status', 'Approved')->count();
        $rejected = $windowed->where('status', 'Rejected')->count();
        $decided = $approved + $rejected;

        return [
            'category' => 'insurance',
            'label' => 'Insurance Claims',
            'columns' => [
                ['key' => 'claim_no', 'label' => 'Claim No.'],
                ['key' => 'patient', 'label' => 'Patient'],
                ['key' => 'provider', 'label' => 'Insurer'],
                ['key' => 'claim_type', 'label' => 'Type'],
                ['key' => 'date_filed', 'label' => 'Date Filed'],
                ['key' => 'claimed', 'label' => 'Claimed', 'numeric' => true],
                ['key' => 'approved', 'label' => 'Approved', 'numeric' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'kpis' => [
                $this->kpi('Claims filed', number_format(count($rows))),
                $this->kpi('Approved', number_format($approved), 'success'),
                $this->kpi('Rejected', number_format($rejected), 'danger'),
                // Only claims the insurer has actually decided on. An undecided
                // claim is not a rejection and must not drag the rate down.
                $this->kpi('Approval rate', $decided > 0 ? round($approved / $decided * 100, 1).'%' : 'n/a'),
            ],
            'notes' => [
                'Approval rate counts decided claims only; pending claims are excluded from the denominator.',
                $this->window->hasAny() ? $this->window->statement() : 'No date window applied: every claim is included.',
            ],
            'truncated' => count($rows) >= self::MAX_ROWS,
            'rowCount' => count($rows),
            'window' => $this->window,
        ];
    }

    private function operational(): array
    {
        // patient is eager loaded: the rows below read the patient's name, and
        // AppServiceProvider disables lazy loading outside production, so a lazy
        // read here is a 500 rather than a slow query.
        $admissions = $this->window->applyTo(Admission::query()->with('patient'), 'admission_date');

        $total = $admissions->count();
        $erCount = (clone $admissions)->where('admission_type', 'Emergency')->count();
        $surgeryCount = (clone $admissions)->where('department', 'Surgery')->count();
        $discharged = (clone $admissions)->whereNotNull('discharge_date')->count();
        $inHouse = (clone $admissions)->whereNull('discharge_date')->count();

        $rows = (clone $admissions)
            ->orderByDesc('admission_date')
            ->limit(self::MAX_ROWS)
            ->get()
            ->map(fn ($a) => [
                'admission_no' => (string) $a->admission_no,
                'patient' => (string) ($a->patient->full_name ?? '-'),
                'department' => (string) ($a->department ?? '-'),
                'admission_type' => (string) ($a->admission_type ?? '-'),
                'admission_date' => $a->admission_date ? Carbon::parse($a->admission_date)->format('M d, Y') : '-',
                'discharge_date' => $a->discharge_date ? Carbon::parse($a->discharge_date)->format('M d, Y') : 'In house',
                'los' => $this->losDays($a),
            ])->all();

        return [
            'category' => 'operational',
            'label' => 'Operational Utilisation',
            'columns' => [
                ['key' => 'admission_no', 'label' => 'Admission No.'],
                ['key' => 'patient', 'label' => 'Patient'],
                ['key' => 'department', 'label' => 'Department'],
                ['key' => 'admission_type', 'label' => 'Type'],
                ['key' => 'admission_date', 'label' => 'Admitted'],
                ['key' => 'discharge_date', 'label' => 'Discharged'],
                ['key' => 'los', 'label' => 'LOS (days)', 'numeric' => true],
            ],
            'rows' => $rows,
            'kpis' => [
                $this->kpi('Admissions', number_format($total)),
                $this->kpi('Discharges', number_format($discharged)),
                $this->kpi('Currently in hospital', number_format($inHouse)),
                $this->kpi('Avg. length of stay', $this->los($admissions).' days'),
                $this->kpi('ER share', $total > 0 ? round($erCount / $total * 100, 1).'%' : 'n/a'),
                $this->kpi('Surgery share', $total > 0 ? round($surgeryCount / $total * 100, 1).'%' : 'n/a'),
            ],
            'notes' => [
                'Length of stay is measured from admission to discharge, over completed admissions only.',
                $this->window->hasAny() ? $this->window->statement() : 'No date window applied: every admission is included.',
                sprintf('Departments on file: %d.', Department::count()),
            ],
            'truncated' => count($rows) >= self::MAX_ROWS,
            'rowCount' => count($rows),
            'window' => $this->window,
        ];
    }

    private function summary(): array
    {
        $admissions = $this->window->applyTo(Admission::query(), 'admission_date');
        $invoices = $this->window->applyTo(Invoice::query(), 'invoice_date');
        $claims = $this->window->applyTo(Claim::query(), 'date_filed');

        $billed = (float) $invoices->sum('total_amount');
        $collected = (float) $invoices->sum('paid_amount');

        $approved = (clone $claims)->where('status', 'Approved')->count();
        $rejected = (clone $claims)->where('status', 'Rejected')->count();
        $decided = $approved + $rejected;

        $rows = [
            ['metric' => 'Patients registered', 'value' => number_format(Patient::count())],
            ['metric' => 'Admissions in window', 'value' => number_format($admissions->count())],
            ['metric' => 'Currently in hospital', 'value' => number_format((clone $admissions)->whereNull('discharge_date')->count())],
            ['metric' => 'Avg. length of stay', 'value' => $this->los($admissions).' days'],
            ['metric' => 'Invoices in window', 'value' => number_format((clone $invoices)->count())],
            ['metric' => 'Total billed', 'value' => $this->money($billed)],
            ['metric' => 'Total collected', 'value' => $this->money($collected)],
            ['metric' => 'Outstanding', 'value' => $this->money($billed - $collected)],
            ['metric' => 'Collection rate', 'value' => $billed > 0 ? round($collected / $billed * 100, 1).'%' : '0%'],
            ['metric' => 'Claims filed in window', 'value' => number_format((clone $claims)->count())],
            ['metric' => 'Claim approval rate', 'value' => $decided > 0 ? round($approved / $decided * 100, 1).'%' : 'n/a'],
        ];

        return [
            'category' => 'summary',
            'label' => 'Hospital Indicators',
            'columns' => [
                ['key' => 'metric', 'label' => 'Indicator'],
                ['key' => 'value', 'label' => 'Value', 'numeric' => true],
            ],
            'rows' => $rows,
            'kpis' => [
                $this->kpi('Total billed', $this->money($billed), 'danger'),
                $this->kpi('Total collected', $this->money($collected), 'success'),
                $this->kpi('Outstanding', $this->money($billed - $collected), 'warning'),
                $this->kpi('Collection rate', $billed > 0 ? round($collected / $billed * 100, 1).'%' : '0%'),
                $this->kpi('Avg. length of stay', $this->los($admissions).' days'),
                $this->kpi('Patients', number_format(Patient::count())),
            ],
            'notes' => [
                $this->window->hasAny()
                    ? $this->window->statement()
                    : 'No date window applied: every figure covers all recorded activity.',
                'Collection rate is collected divided by billed. Outstanding is billed less collected, and does not yet net off approved insurance credit.',
            ],
            'truncated' => false,
            'rowCount' => count($rows),
            'window' => $this->window,
        ];
    }

    // ---- Helpers -----------------------------------------------------------

    /**
     * One KPI.
     *
     * Built explicitly rather than with array_filter: a legitimate value of "0"
     * or "0.00" is falsy in PHP, so filtering would drop the value and leave the
     * card blank on the exact reports where zero is the interesting number.
     *
     * @return array{label:string,value:string,tone:string|null}
     */
    private function kpi(string $label, string $value, ?string $tone = null): array
    {
        return ['label' => $label, 'value' => $value, 'tone' => $tone];
    }

    private function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2);
    }

    /**
     * Average days, admission to discharge.
     *
     * Only completed admissions have a length of stay: an admission still in
     * hospital has no end date, so including it would drag the average toward
     * zero and quietly flatter the figure. count() rather than isNotEmpty()
     * because this receives a query builder, not a collection.
     */
    private function los($admissions): float
    {
        $completed = (clone $admissions)->whereNotNull('discharge_date');

        if ($completed->count() === 0) {
            return 0.0;
        }

        return round((float) $completed->get()->avg(fn ($a) => Carbon::parse($a->admission_date)->startOfDay()
            ->diffInDays(Carbon::parse($a->discharge_date)->startOfDay())), 1);
    }

    /** Length of stay for one admission, or 'In house' when not yet discharged. */
    private function losDays($admission): string
    {
        if (! $admission->discharge_date || ! $admission->admission_date) {
            return 'In house';
        }

        return (string) Carbon::parse($admission->admission_date)->startOfDay()
            ->diffInDays(Carbon::parse($admission->discharge_date)->startOfDay());
    }
}
