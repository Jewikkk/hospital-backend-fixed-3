<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * The reconciliation view FIN-CORE pulls back after posting GL entries.
 *
 * Same money lenses as the Billing Reports screen: invoices are the receivable
 * book (paid_amount is authoritative), payments are the collection book
 * (Completed only, Refunded listed separately). Draft bills never appear.
 */
class FinanceBillingReport
{
    public function build(array $filters): array
    {
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;

        // Aggregates must not carry eager loads: selectRaw() leaves no id for
        // the patient/admission relations to hydrate from.
        $base = Invoice::query();
        $this->applyWindow($base, $from, $to, 'invoice_date');
        if (! empty($filters['department'])) {
            $base->where('department', $filters['department']);
        }
        $invoiceQuery = (clone $base)->with(['patient', 'admission']);

        $totalsQuery = clone $base;
        $billed = (float) $totalsQuery->sum('total_amount');
        $collected = (float) (clone $totalsQuery)->sum('paid_amount');

        $limit = max(1, min(5000, (int) config('finance.report_row_limit', 500)));
        $invoices = (clone $invoiceQuery)
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $truncated = $invoices->count() > $limit;
        $rows = $invoices->take($limit)->map(fn (Invoice $invoice) => [
            'invoice_no' => (string) $invoice->invoice_no,
            'patient_ref' => $invoice->patient?->patient_no,
            'admission_ref' => $invoice->admission?->admission_no,
            'department' => $invoice->department,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'total_amount' => $this->money($invoice->total_amount),
            'tax_amount' => $this->money($invoice->tax_amount),
            'paid_amount' => $this->money($invoice->paid_amount),
            'balance' => $this->money($invoice->total_amount - $invoice->paid_amount),
            'status' => $invoice->status,
            'finalized_at' => $invoice->finalized_at?->toIso8601String(),
        ])->all();

        $byDepartment = (clone $base)
            ->selectRaw('department, COUNT(*) as invoice_count, SUM(total_amount) as billed, SUM(paid_amount) as collected')
            ->groupBy('department')
            ->orderByDesc('billed')
            ->get()
            ->map(fn ($row) => [
                'department' => $row->department ?? 'Unassigned',
                'invoice_count' => (int) $row->invoice_count,
                'billed' => $this->money($row->billed),
                'collected' => $this->money($row->collected),
                'outstanding' => $this->money((float) $row->billed - (float) $row->collected),
            ])->all();

        $paymentQuery = Payment::query();
        $this->applyWindow($paymentQuery, $from, $to, 'payment_date');
        if (! empty($filters['payer'])) {
            $paymentQuery->where('payer', $filters['payer']);
        }
        if (! empty($filters['payment_method'])) {
            $paymentQuery->where('payment_method', $filters['payment_method']);
        }

        $cashCollected = (float) (clone $paymentQuery)->collected()->sum('amount_paid');
        $refunded = (float) (clone $paymentQuery)->reversals()->sum('amount_paid');
        $byMethod = (clone $paymentQuery)->collected()
            ->selectRaw('payment_method, COUNT(*) as receipt_count, SUM(amount_paid) as collected')
            ->groupBy('payment_method')
            ->orderByDesc('collected')
            ->get()
            ->map(fn ($row) => [
                'payment_method' => $row->payment_method,
                'receipt_count' => (int) $row->receipt_count,
                'collected' => $this->money($row->collected),
            ])->all();

        return [
            'currency' => (string) config('finance.currency', 'PHP'),
            'window' => [
                'date_from' => $from,
                'date_to' => $to,
                'department' => $filters['department'] ?? null,
            ],
            'kpis' => [
                'billed' => $this->money($billed),
                'collected' => $this->money($collected),
                'outstanding' => $this->money($billed - $collected),
                'collection_rate' => $billed > 0 ? round($collected / $billed * 100, 1).'%' : '0%',
                'cash_collected' => $this->money($cashCollected),
                'refunded' => $this->money($refunded),
            ],
            'invoices' => $rows,
            'by_department' => $byDepartment,
            'collections_by_method' => $byMethod,
            'ar_aging' => $this->aging($base),
            'truncated' => $truncated,
            'row_count' => count($rows),
            'notes' => [
                'Draft bills are excluded — a draft is not a receivable.',
                'Collected (invoice lens) uses invoices.paid_amount; cash_collected uses Completed payments only.',
                'Amounts are fixed-point strings to avoid floating-point drift.',
            ],
        ];
    }

    private function aging($query): array
    {
        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            'over_90' => 0.0,
        ];

        $today = now()->startOfDay();
        foreach ((clone $query)->select(['due_date', 'invoice_date', 'total_amount', 'paid_amount'])->cursor() as $invoice) {
            $balance = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);
            if ($balance <= 0) {
                continue;
            }

            $due = $invoice->due_date ?? $invoice->invoice_date;
            $days = $due ? $today->diffInDays(Carbon::parse($due)->startOfDay(), false) : 0;

            $key = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => '1_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => 'over_90',
            };
            $buckets[$key] += $balance;
        }

        return array_map(fn ($value) => $this->money($value), $buckets);
    }

    private function applyWindow($query, ?string $from, ?string $to, string $column): void
    {
        if ($from !== null && $from !== '') {
            $query->whereDate($column, '>=', $from);
        }
        if ($to !== null && $to !== '') {
            $query->whereDate($column, '<=', $to);
        }
    }

    private function money(float|int|string|null $value): string
    {
        return number_format(round((float) ($value ?? 0), 2), 2, '.', '');
    }
}
