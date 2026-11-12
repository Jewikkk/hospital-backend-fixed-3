<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InsurancePackage;
use App\Models\InsuranceProvider;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * HMO / insurer and coverage-package administration.
 *
 * The claims module must select from a controlled provider list, otherwise the
 * same HMO appears under several spellings and no report can group it. This
 * controller is the only write path for those rows.
 */
class InsuranceController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canAccessModule('admin'), 403);

        $providers = InsuranceProvider::query()
            ->withCount(['packages', 'patients', 'claims'])
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();

        $packages = InsurancePackage::query()
            ->with('provider')
            ->withCount(['patients', 'claims'])
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();

        return view('pages.admin.insurance', [
            'providers' => $providers,
            'packages' => $packages,
            'providerTypes' => InsuranceProvider::TYPES,
            'coverageTypes' => InsurancePackage::COVERAGE_TYPES,
        ]);
    }

    public function storeProvider(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);

        $validated = $this->validateProvider($request);

        $provider = DB::transaction(fn () => InsuranceProvider::create($validated + ['active' => true]));

        $this->audit($request, "Created insurance provider {$provider->name}", $provider);

        return back()->with('status', "Insurance provider {$provider->name} created.");
    }

    public function updateProvider(Request $request, InsuranceProvider $provider): RedirectResponse
    {
        $this->authorizeEdit($request);

        $validated = $this->validateProvider($request, $provider);

        $provider->update($validated);

        $this->audit($request, "Updated insurance provider {$provider->name}", $provider);

        return back()->with('status', "Insurance provider {$provider->name} updated.");
    }

    public function toggleProvider(Request $request, InsuranceProvider $provider): RedirectResponse
    {
        $this->authorizeEdit($request);

        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $provider->update(['active' => ! $provider->active]);

        $this->audit(
            $request,
            ($provider->active ? 'Reactivated' : 'Deactivated') . " insurance provider {$provider->name}",
            $provider
        );

        return back()->with('status', "{$provider->name} is now " . ($provider->active ? 'active' : 'inactive') . '.');
    }

    public function storePackage(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);

        $validated = $this->validatePackage($request);

        $package = DB::transaction(fn () => InsurancePackage::create($validated + ['active' => true]));

        $this->audit($request, "Created insurance package {$package->name}", $package);

        return back()->with('status', "Coverage package {$package->name} created.");
    }

    public function updatePackage(Request $request, InsurancePackage $package): RedirectResponse
    {
        $this->authorizeEdit($request);

        $validated = $this->validatePackage($request, $package);

        $package->update($validated);

        $this->audit($request, "Updated insurance package {$package->name}", $package);

        return back()->with('status', "Coverage package {$package->name} updated.");
    }

    public function togglePackage(Request $request, InsurancePackage $package): RedirectResponse
    {
        $this->authorizeEdit($request);

        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $package->update(['active' => ! $package->active]);

        $this->audit(
            $request,
            ($package->active ? 'Reactivated' : 'Deactivated') . " insurance package {$package->name}",
            $package
        );

        return back()->with('status', "{$package->name} is now " . ($package->active ? 'active' : 'inactive') . '.');
    }

    private function authorizeEdit(Request $request): void
    {
        abort_unless($request->user()->canEditModule('admin'), 403, 'You do not have permission to manage insurance providers.');
    }

    /** @return array<string,mixed> */
    private function validateProvider(Request $request, ?InsuranceProvider $provider = null): array
    {
        $validated = $request->validate([
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('insurance_providers', 'code')->ignore($provider?->id),
            ],
            'name' => ['required', 'string', 'max:255', Rule::unique('insurance_providers', 'name')->ignore($provider?->id)],
            'type' => ['required', 'string', Rule::in(InsuranceProvider::TYPES)],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['code'] = strtoupper($validated['code']);

        return $validated;
    }

    /** @return array<string,mixed> */
    private function validatePackage(Request $request, ?InsurancePackage $package = null): array
    {
        $validated = $request->validate([
            'insurance_provider_id' => ['required', 'exists:insurance_providers,id'],
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('insurance_packages', 'code')->ignore($package?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'coverage_type' => ['required', 'string', Rule::in(InsurancePackage::COVERAGE_TYPES)],
            'coverage_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'annual_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'room_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'deductible' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'copay_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'primary_care_required' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['deductible'] = round((float) ($validated['deductible'] ?? 0), 2);
        $validated['copay_percentage'] = round((float) ($validated['copay_percentage'] ?? 0), 2);
        $validated['primary_care_required'] = (bool) ($validated['primary_care_required'] ?? false);

        return $validated;
    }

    private function audit(Request $request, string $action, InsuranceProvider|InsurancePackage $subject): void
    {
        AuditLogger::log(
            $action,
            'Billing',
            json_encode([
                'subject_type' => $subject::class,
                'subject_id' => $subject->id,
                'name' => $subject->name,
            ]),
            'Info',
            'Success',
            $request->user()
        );
    }
}
