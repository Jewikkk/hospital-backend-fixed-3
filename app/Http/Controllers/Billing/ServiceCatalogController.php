<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\ServiceCatalog;
use App\Services\ChargeCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The price list, editable by the people who need it.
 *
 * This lives in the Billing module rather than System Settings on purpose.
 * A billing officer generating a draft bill sees "3 lines need a price" when
 * the EMR records something the catalog has never heard of, and that message
 * is only actionable if the same officer can go and price it. Burying the
 * catalog behind the admin module would make that message a dead end for
 * everyone except a System Administrator.
 *
 * Prices are versioned by history, not by editing in place: an existing row's
 * price is never changed, because finalized invoices point at the catalog item
 * that priced them. Superseding a rate means deactivating the old row and
 * adding a new one, so a bill raised last year still shows the rate it was
 * actually charged at.
 */
class ServiceCatalogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403);

        $rows = ServiceCatalog::query()
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('department'), fn ($q) => $q->where('department', $request->input('department')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $needle = (string) $request->input('q');
                $q->where(fn ($w) => $w->where('name', 'like', "%{$needle}%")
                    ->orWhere('code', 'like', "%{$needle}%"));
            })
            ->orderBy('category')
            ->orderByDesc('active')
            ->orderByDesc('sort')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        // Which categories have nothing priced at all. A gap here is why a
        // generated draft comes back with lines that need a price.
        $gaps = ServiceCatalog::query()
            ->select('category', DB::raw('COUNT(*) as total'))
            ->where('active', true)
            ->groupBy('category')
            ->pluck('total', 'category');

        return view('pages.billing.service-catalog', [
            'rows' => $rows,
            'categories' => ServiceCatalog::CATEGORIES,
            'units' => ServiceCatalog::UNITS,
            'departments' => Department::orderBy('name')->pluck('name'),
            'categoryCounts' => $gaps,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to edit the price list.');

        $data = $this->validated($request);

        $item = ServiceCatalog::create($data + ['active' => true]);
        ChargeCatalog::flush();

        return back()->with('status', "{$item->name} added to the price list at {$this->pesos($item->price)}.");
    }

    public function update(Request $request, ServiceCatalog $catalogItem)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to edit the price list.');

        $data = $this->validated($request, $catalogItem);

        // Only the display fields move. Price and code are immutable once
        // invoices reference the row, so a rate change is deactivate + add.
        $catalogItem->update([
            'name' => $data['name'],
            'category' => $data['category'],
            'unit' => $data['unit'],
            'department' => $data['department'],
            'sort' => $data['sort'],
        ]);

        ChargeCatalog::flush();

        return back()->with('status', "{$catalogItem->name} updated. Its price is unchanged — supersede it instead if the rate moved.");
    }

    /** Deactivate, or reactivate. Never deleted: invoices reference the row. */
    public function toggle(Request $request, ServiceCatalog $catalogItem)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to edit the price list.');

        $active = ! $catalogItem->active;

        if ($active) {
            $request->validate([
                'reason' => ['nullable', 'string', 'max:500'],
            ]);
        }

        $catalogItem->update(['active' => $active]);
        ChargeCatalog::flush();

        return back()->with(
            'status',
            $active
                ? "{$catalogItem->name} is active again at {$this->pesos($catalogItem->price)}."
                : "{$catalogItem->name} deactivated. It stays on every bill that already used it."
        );
    }

    private function validated(Request $request, ?ServiceCatalog $existing = null): array
    {
        $codeRule = $existing
            ? ['nullable', 'string', 'max:60']
            : ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:service_catalog,code'];

        $validated = $request->validate([
            'code' => $codeRule,
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(ServiceCatalog::CATEGORIES)],
            'unit' => ['required', 'string', Rule::in(ServiceCatalog::UNITS)],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'department' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'code.regex' => 'The code may only contain letters, numbers, dots, dashes and underscores.',
        ]);

        return [
            'code' => $validated['code'] ?? $existing->code,
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'price' => round((float) $validated['price'], 2),
            'department' => $validated['department'] ?? ServiceCatalog::GENERIC_DEPARTMENT,
            'sort' => (int) ($validated['sort'] ?? 0),
        ];
    }

    private function pesos(float|string $amount): string
    {
        return 'PHP '.number_format((float) $amount, 2);
    }
}
