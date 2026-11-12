@extends('layouts.app')

@section('title', 'Insurance & HMO')

@php
    $canEdit = auth()->user()->canEditModule('admin');
    $money = fn ($value) => $value === null ? 'No limit' : 'PHP ' . number_format((float) $value, 2);
@endphp

@section('content')
    <div class="container-fluid py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h1 class="h3 mb-1">Insurance &amp; HMO</h1>
                <p class="text-muted mb-0">Maintain the insurer master list and the coverage packages the claims form can select.</p>
            </div>
            <a href="{{ route('admin.system-settings') }}" class="btn btn-outline-secondary">
                <i class="fa-solid fa-arrow-left"></i> System Settings
            </a>
        </div>

        @if (session('status'))
            <div class="alert alert-success" role="alert">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <strong>Check the form:</strong>
                <ul class="mb-0 mt-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted small">Active providers</div>
                    <div class="h4 mb-0">{{ $providers->where('active', true)->count() }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted small">Coverage packages</div>
                    <div class="h4 mb-0">{{ $packages->count() }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted small">Patients linked to a provider</div>
                    <div class="h4 mb-0">{{ $providers->sum('patients_count') }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted small">Claims with structured coverage</div>
                    <div class="h4 mb-0">{{ $packages->sum('claims_count') }}</div>
                </div></div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="fa-solid fa-building-shield"></i> Insurance Providers</strong>
                @if ($canEdit)
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addProviderModal">
                        <i class="fa-solid fa-plus"></i> Add provider
                    </button>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Provider</th>
                            <th>Type</th>
                            <th>Contact</th>
                            <th>Packages</th>
                            <th>Patients</th>
                            <th>Claims</th>
                            <th>Status</th>
                            @if ($canEdit)<th>Actions</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($providers as $provider)
                            <tr class="{{ $provider->active ? '' : 'text-muted' }}">
                                <td><code>{{ $provider->code }}</code></td>
                                <td>
                                    <strong>{{ $provider->name }}</strong>
                                    @if ($provider->notes)
                                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit($provider->notes, 80) }}</div>
                                    @endif
                                </td>
                                <td>{{ $provider->type }}</td>
                                <td>
                                    {{ $provider->contact_person ?: '—' }}
                                    @if ($provider->contact_number)
                                        <div class="small text-muted">{{ $provider->contact_number }}</div>
                                    @endif
                                </td>
                                <td>{{ $provider->packages_count }}</td>
                                <td>{{ $provider->patients_count }}</td>
                                <td>{{ $provider->claims_count }}</td>
                                <td>
                                    <span class="badge {{ $provider->active ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $provider->active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                @if ($canEdit)
                                    <td class="text-nowrap">
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                                data-bs-target="#editProvider{{ $provider->id }}">Edit</button>
                                        <form method="POST" action="{{ route('admin.insurance.providers.toggle', $provider) }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                            <button class="btn btn-sm btn-outline-secondary">{{ $provider->active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>

                        @empty
                            <tr><td colspan="9" class="text-center py-3">No insurance providers yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="fa-solid fa-layer-group"></i> Coverage Packages</strong>
                @if ($canEdit)
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addPackageModal" @disabled($providers->isEmpty())>
                        <i class="fa-solid fa-plus"></i> Add package
                    </button>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Package</th>
                            <th>Provider</th>
                            <th>Coverage</th>
                            <th>Deductible</th>
                            <th>Annual limit</th>
                            <th>Patients</th>
                            <th>Claims</th>
                            <th>Status</th>
                            @if ($canEdit)<th>Actions</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($packages as $package)
                            <tr class="{{ $package->active ? '' : 'text-muted' }}">
                                <td><code>{{ $package->code }}</code></td>
                                <td>
                                    <strong>{{ $package->name }}</strong>
                                    <div class="small text-muted">{{ $package->coverage_type }}@if($package->primary_care_required) · primary-care gate @endif</div>
                                </td>
                                <td>{{ $package->provider?->name ?? '—' }}</td>
                                <td>
                                    {{ rtrim(rtrim(number_format((float) $package->coverage_percentage, 2), '0'), '.') }}%
                                    @if ((float) $package->copay_percentage > 0)
                                        <div class="small text-muted">{{ rtrim(rtrim(number_format((float) $package->copay_percentage, 2), '0'), '.') }}% copay</div>
                                    @endif
                                </td>
                                <td>{{ $money($package->deductible) }}</td>
                                <td>{{ $money($package->annual_limit) }}</td>
                                <td>{{ $package->patients_count }}</td>
                                <td>{{ $package->claims_count }}</td>
                                <td>
                                    <span class="badge {{ $package->active ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $package->active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                @if ($canEdit)
                                    <td class="text-nowrap">
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                                data-bs-target="#editPackage{{ $package->id }}">Edit</button>
                                        <form method="POST" action="{{ route('admin.insurance.packages.toggle', $package) }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                            <button class="btn btn-sm btn-outline-secondary">{{ $package->active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>

                        @empty
                            <tr><td colspan="10" class="text-center py-3">No coverage packages yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($canEdit)
        <div class="modal fade" id="addProviderModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.insurance.providers.store') }}">
                        @csrf
                        <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                        <div class="modal-header">
                            <h5 class="modal-title">Add insurance provider</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('pages.admin.partials.insurance-provider-fields', ['provider' => null, 'prefix' => 'ap'])
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Add provider</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="addPackageModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.insurance.packages.store') }}">
                        @csrf
                        <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                        <div class="modal-header">
                            <h5 class="modal-title">Add coverage package</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('pages.admin.partials.insurance-package-fields', ['package' => null, 'prefix' => 'apkg'])
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Add package</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @foreach ($providers as $provider)
            <div class="modal fade" id="editProvider{{ $provider->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.insurance.providers.update', $provider) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit provider</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                @include('pages.admin.partials.insurance-provider-fields', ['provider' => $provider, 'prefix' => 'ep'.$provider->id])
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save provider</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach

        @foreach ($packages as $package)
            <div class="modal fade" id="editPackage{{ $package->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.insurance.packages.update', $package) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit coverage package</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                @include('pages.admin.partials.insurance-package-fields', ['package' => $package, 'prefix' => 'epkg'.$package->id])
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save package</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    @endif
@endsection
