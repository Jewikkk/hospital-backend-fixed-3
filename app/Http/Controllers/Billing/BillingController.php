<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;

use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Payment;

class BillingController extends Controller
{
    public function billing()
    {
        $invoices = Invoice::with('patient')->orderByDesc('invoice_date')->get();

        // Real proxy: avg days between an invoice being raised and being
        // marked Paid (using updated_at as the paid timestamp, since
        // there's no separate "paid_at" column in this schema).
        $paidInvoices = Invoice::where('status', 'Paid')->get(['invoice_date', 'updated_at']);
        $avgCollectionDays = $paidInvoices->isNotEmpty()
            ? round($paidInvoices->avg(fn ($i) => $i->invoice_date->diffInDays($i->updated_at)), 1)
            : 0;

        $stats = [
            'total_revenue_today' => Payment::whereDate('payment_date', '=', today(), 'and')->sum('amount_paid'),
            'outstanding_balance' => Invoice::sum('total_amount') - Invoice::sum('paid_amount'),
            'invoices_generated' => Invoice::whereDate('invoice_date', '=', today(), 'and')->count(),
            'paid_invoices_today' => Invoice::whereDate('invoice_date', '=', today(), 'and')->where('status', 'Paid')->count(),
            'overdue_invoices' => Invoice::where('status', 'Overdue')->count(),
            'avg_collection_time' => $avgCollectionDays,
        ];

        return view('pages.billing.billing', compact('invoices', 'stats'));
    }

    public function payments()
    {
        $payments = Payment::with('patient')->orderByDesc('payment_date')->get();

        // Real proxy: avg hours between a payment record being created
        // and marked Completed (created_at -> updated_at).
        $completed = Payment::where('status', 'Completed')->get(['created_at', 'updated_at']);
        $avgProcessingHours = $completed->isNotEmpty()
            ? round($completed->avg(fn ($p) => $p->created_at->diffInHours($p->updated_at)), 1)
            : 0;

        $stats = [
            'collections' => Payment::whereDate('payment_date', today())->sum('amount_paid'),
            'success' => Payment::whereDate('payment_date', today())->where('status', 'Completed')->count(),
            'pending' => Payment::where('status', 'Pending')->count(),
            'refunds' => Payment::where('status', 'Refunded')->count(),
            'average' => Payment::avg('amount_paid'),
            'processing' => $avgProcessingHours,
        ];

        return view('pages.billing.payments', compact('payments', 'stats'));
    }

    public function dischargeClearance()
    {
        $clearances = DischargeClearance::with('patient')->orderByDesc('last_updated')->get();

        // Real proxy: avg hours between record creation and last update
        // for clearances that reached "Ready for Discharge".
        $ready = DischargeClearance::where('status', 'Ready for Discharge')->get(['created_at', 'last_updated']);
        $avgClearanceHours = $ready->isNotEmpty()
            ? round($ready->avg(fn ($c) => $c->created_at->diffInHours($c->last_updated ?? $c->created_at)), 1)
            : 0;

        $stats = [
            'waiting' => DischargeClearance::where('status', 'Waiting Billing')->count(),
            'ready' => DischargeClearance::where('status', 'Ready for Discharge')->count(),
            'billing' => DischargeClearance::where('status', 'Waiting Billing')->count(),
            'insurance' => DischargeClearance::where('status', 'Pending Insurance')->count(),
            'pharmacy' => DischargeClearance::where('status', 'Pending Pharmacy')->count(),
            'avg_time' => $avgClearanceHours,
        ];

        return view('pages.billing.discharge-clearance', compact('clearances', 'stats'));
    }

    public function receipts()
    {
        $receipts = Payment::with('patient')->orderByDesc('payment_date')->get();
        $stats = [
            'issued' => Payment::whereDate('payment_date', today())->count(),
            'total_amount' => Payment::whereDate('payment_date', today())->sum('amount_paid'),
            'month_receipts' => Payment::whereMonth('payment_date', now()->month)->count(),
            'month_amount' => Payment::whereMonth('payment_date', now()->month)->sum('amount_paid'),
            'refunds' => Payment::where('status', 'Refunded')->sum('amount_paid'),
            'average' => Payment::avg('amount_paid'),
        ];

        return view('pages.billing.receipts', compact('receipts', 'stats'));
    }

    public function billingReports()
    {
        $invoices = Invoice::with('patient')->orderByDesc('invoice_date')->get();

        return view('pages.billing.billing-reports', compact('invoices'));
    }
}