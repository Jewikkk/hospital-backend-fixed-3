<?php

namespace App\Http\Controllers\Api\Analytics;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;

class SummaryController extends Controller
{
    public function executive()
    {
        return response()->json([
            'total_patients' => Patient::count(),
            'inpatients' => Admission::whereNull('discharge_date')->count(),
            'outstanding_balance' => (float) (Invoice::sum('total_amount') - Invoice::sum('paid_amount')),
            'claims_pending' => Claim::whereIn('status', [
                'Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization',
            ])->count(),
        ]);
    }
}
