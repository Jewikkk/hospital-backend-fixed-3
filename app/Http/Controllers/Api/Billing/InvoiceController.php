<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Policies\InvoicePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        // Object-level authorization via InvoicePolicy (issue #50 Phase 1):
        // explicit check survives route-middleware reordering.
        Gate::authorize('viewAny', Invoice::class);

        $query = Invoice::with('patient')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('patient_id'), fn ($q, $id) => $q->where('patient_id', $id));

        // Issue #50 close-out: READ lists match detail scoping.
        $query = InvoicePolicy::scopeViewable($query, $request->user());

        $invoices = $query->orderByDesc('invoice_date')
            ->paginate(min($request->integer('per_page', 25), 100));

        return InvoiceResource::collection($invoices);
    }

    public function show(Request $request, Invoice $invoice)
    {
        // Object-level authorization via InvoicePolicy (issue #50 Phase 1).
        // The route middleware already enforces module access, but this
        // explicit check prevents data exposure if middleware order changes.
        Gate::authorize('view', $invoice);

        return new InvoiceResource($invoice->load('patient', 'items'));
    }
}
