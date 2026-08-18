<?php

namespace App\Http\Controllers\Claims;

use App\Http\Controllers\Controller;

use App\Models\Claim;
use App\Models\ClaimDocument;

class ClaimsController extends Controller
{
    public function dashboard()
    {
        $claims = Claim::with('patient')->orderByDesc('date_filed')->get();
        $stats = [
            'total' => Claim::count(),
            'pending' => Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->count(),
            'approved' => Claim::where('status', 'Approved')->count(),
            'rejected' => Claim::where('status', 'Rejected')->count(),
            'approval_rate' => Claim::count() > 0
                ? round((Claim::where('status', 'Approved')->count() / Claim::count()) * 100, 1)
                : 0,
            'total_value' => Claim::sum('amount_claimed'),
        ];

        return view('pages.claims.dashboard', compact('claims', 'stats'));
    }

    public function pending()
    {
        $claims = Claim::with('patient')
            ->whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])
            ->orderByDesc('date_filed')
            ->get();
        $stats = [
            'total_pending' => $claims->count(),
            'for_review' => $claims->where('status', 'For Review')->count(),
            'awaiting' => $claims->where('status', 'Awaiting Requirements')->count(),
            'authorization' => $claims->where('status', 'Pending Authorization')->count(),
            'verification' => $claims->where('status', 'Document Verification')->count(),
            'amount_pending' => $claims->sum('amount_claimed'),
        ];

        return view('pages.claims.pending', compact('claims', 'stats'));
    }

    public function approved()
    {
        $claims = Claim::with('patient')->where('status', 'Approved')->orderByDesc('date_approved')->get();
        $decided = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $stats = [
            'total_approved' => $claims->count(),
            'amount_approved' => $claims->sum('amount_approved'),
            'avg_claim' => $claims->avg('amount_approved'),
            'approval_rate' => $decided > 0 ? round((Claim::where('status', 'Approved')->count() / $decided) * 100, 1) : 0,
            'paid_amount' => $claims->where('status', 'Approved')->where('payment_status', 'Paid')->sum('amount_approved'),
            'outstanding' => $claims->whereIn('payment_status', ['Pending', 'Partially Paid'])->sum('amount_approved'),
        ];

        return view('pages.claims.approved', compact('claims', 'stats'));
    }

    public function rejected()
    {
        $claims = Claim::with('patient')->where('status', 'Rejected')->orderByDesc('date_filed')->get();
        $decided = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $stats = [
            'total_rejected' => $claims->count(),
            'rejected_amount' => $claims->sum('amount_rejected'),
            'appeal_eligible' => $claims->where('appeal_status', 'Eligible')->count(),
            'returned' => $claims->where('appeal_status', 'Returned')->count(),
            // Uses the existing days_pending column (already tracked on
            // every claim) rather than a computed date diff, since
            // rejected claims don't reliably have date_approved set.
            'processing_time' => $claims->isNotEmpty() ? round($claims->avg('days_pending'), 1) : 0,
            'rejection_rate' => $decided > 0 ? round(($claims->count() / $decided) * 100, 1) : 0,
        ];

        return view('pages.claims.rejected', compact('claims', 'stats'));
    }

    public function documents()
    {
        $documents = ClaimDocument::with('claim.patient')->orderByDesc('date_uploaded')->get();
        $stats = [
            'total_docs' => $documents->count(),
            'uploaded' => $documents->where('status', 'Verified')->count(),
            'file_size' => number_format($documents->count() * 0.245, 1),
            'pending_verify' => $documents->where('status', 'Pending')->count(),
            // No expiry_date column exists on claim_documents yet, so
            // this can't be computed from real data — left at 0 rather
            // than a fabricated number until that field is added.
            'expiring_soon' => 0,
        ];

return view('pages.claims.documents', compact('documents', 'stats'));
    }
}