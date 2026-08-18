<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'total_patients' => Patient::count(),
            'today_admissions' => Admission::whereDate('admission_date', today())->count(),
            'today_discharges' => Admission::whereDate('discharge_date', today())->whereNotNull('discharge_date')->count(),
            'daily_revenue' => Invoice::whereDate('invoice_date', today())->sum('paid_amount'),
            'pending_claims' => Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->count(),
            // Proxy for "at risk of readmission": patients with 2+ admissions
            // in the last 6 months. Not a clinical risk model — there isn't
            // one in this system — just a real, queryable signal instead of
            // a placeholder number.
            'high_readmission_risk' => Admission::where('admission_date', '>=', now()->subMonths(6))
                ->select('patient_id')
                ->groupBy('patient_id')
                ->havingRaw('COUNT(*) >= 2')
                ->get()
                ->count(),
            'total_predicted_patients' => Patient::count(),
        ];

        $completedStays = Admission::whereNotNull('discharge_date')->get(['admission_date', 'discharge_date']);
        $avgLengthOfStay = $completedStays->isNotEmpty()
            ? round($completedStays->avg(fn ($a) => $a->admission_date->diffInDays($a->discharge_date)), 1)
            : 0;

        $decidedClaims = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $approvedClaims = Claim::where('status', 'Approved')->count();

        $totalInvoiced = Invoice::sum('total_amount');
        $totalCollected = Invoice::sum('paid_amount');

        $overview = [
            'current_inpatients' => Admission::whereNull('discharge_date')->count(),
            'avg_length_of_stay' => $avgLengthOfStay,
            'readmission_rate_30' => $stats['total_patients'] > 0
                ? round(($stats['high_readmission_risk'] / $stats['total_patients']) * 100, 1)
                : 0,
            'insurance_approval_rate' => $decidedClaims > 0 ? round(($approvedClaims / $decidedClaims) * 100, 1) : 0,
            'billing_collection_rate' => $totalInvoiced > 0 ? round(($totalCollected / $totalInvoiced) * 100, 1) : 0,
            'outstanding_balance' => $totalInvoiced - $totalCollected,
        ];

        return view('pages.dashboard.index', compact('stats', 'overview'));
    }
}