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
        $invoices = Invoice::with('patient')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('patient_id'), fn ($q, $id) => $q->where('patient_id', $id))
            ->orderByDesc('invoice_date')
            ->paginate($request->integer('per_page', 25));

        return InvoiceResource::collection($invoices);
    }

    public function show(Invoice $invoice)
    {
        return new InvoiceResource($invoice->load('patient', 'items'));
    }
}
