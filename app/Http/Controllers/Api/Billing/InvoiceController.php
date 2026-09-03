<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(
            $request->user()->canAccessModule('billing'),
            403,
            'You do not have access to billing.'
        );

        $invoices = Invoice::with('patient')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('patient_id'), fn ($q, $id) => $q->where('patient_id', $id))
            ->orderByDesc('invoice_date')
            ->paginate(min($request->integer('per_page', 25), 100));

        return InvoiceResource::collection($invoices);
    }

    public function show(Request $request, Invoice $invoice)
    {
        // IDOR defense: verify the user has billing module access before
        // returning a specific invoice.  The route middleware already
        // enforces module access, but this explicit check prevents
        // accidental data exposure if middleware order changes.
        abort_unless(
            $request->user()->canAccessModule('billing'),
            403,
            'You do not have access to this invoice.'
        );

        return new InvoiceResource($invoice->load('patient', 'items'));
    }
}
