@extends('layouts.app')

@section('title', 'Insurance & HMO')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/insurance.css') }}">
@endpush

@php
    $canEdit = auth()->user()->canEditModule('admin');
    $money = fn ($value) => $value === null ? 'No limit' : 'PHP '.number_format((float) $value, 2);
@endphp

@section('content')

    <p class="breadcrumb">
        <a href="{{ route('dashboard') }}">Dashboard</a>
        <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
        <span>Administration</span>
        <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
        <span class="current">Insurance &amp; HMO</span>
    </p>

    <div class="page-header-row no-print">
        <div class="ins-title-row">
            <span class="ins-title-badge"><i class="fa-solid fa-building-shield"></i></span>
            <div>
                <h1 class="page-title" style="margin-bottom:4px;">Insurance &amp; HMO</h1>
                <p class="ins-subtitle">Maintain the insurer master list and the coverage packages the claims form can select.</p>
            </div>
        </div>
        <div class="page-header-actions no-print">
            <a href="{{ route('admin.system-settings') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> System Settings</a>
            @if ($canEdit)
                <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#addProviderModal"><i class="fa-solid fa-plus"></i> Add provider</button>
                <button class="btn-primary-pill" data-bs-toggle="modal" data-bs-target="#addPackageModal" @disabled($providers->isEmpty())><i class="fa-solid fa-plus"></i> Add package</button>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert"><i class="fa-solid fa-check-circle"></i> {{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong><i class="fa-solid fa-triangle-exclamation"></i> Check the form:</strong>
            <ul class="mb-0 mt-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="ins-kpi-strip no-print">
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Active providers</p>
            <div class="ac-kpi-value">{{ $providers->where('active', true)->count() }}</div>
            <p class="ac-kpi-sub">Insurers usable by the claims form</p>
        </div>
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Coverage packages</p>
            <div class="ac-kpi-value">{{ $packages->count() }}</div>
            <p class="ac-kpi-sub">Selectable on the claims screen</p>
        </div>
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Patients linked</p>
            <div class="ac-kpi-value">{{ $providers->sum('patients_count') }}</div>
            <p class="ac-kpi-sub">Enrolled across all providers</p>
        </div>
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Structured claims</p>
            <div class="ac-kpi-value">{{ $packages->sum('claims_count') }}</div>
            <p class="ac-kpi-sub">With coverage data attached</p>
        </div>
    </div>

    <section class="ins-section">
        <div class="ac-section-header">
            <h4>
                <i class="fa-solid fa-building-shield"></i> Insurance Providers
                <span class="ac-count-pill">{{ $providers->count() }}</span>
            </h4>
            @if ($canEdit)
                <button class="btn-outline-pill btn-small" data-bs-toggle="modal" data-bs-target="#addProviderModal"><i class="fa-solid fa-plus"></i> Add provider</button>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table">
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
                        <tr class="{{ $provider->active ? '' : 'ins-row-muted' }}">
                            <td><span class="ins-code">{{ $provider->code }}</span></td>
                            <td>
                                <strong>{{ $provider->name }}</strong>
                                @if ($provider->notes)
                                    <span class="ins-cell-sub">{{ \Illuminate\Support\Str::limit($provider->notes, 80) }}</span>
                                @endif
                            </td>
                            <td>{{ $provider->type }}</td>
                            <td>
                                {{ $provider->contact_person ?: '—' }}
                                @if ($provider->contact_number)
                                    <span class="ins-cell-sub">{{ $provider->contact_number }}</span>
                                @endif
                            </td>
                            <td>{{ $provider->packages_count }}</td>
                            <td>{{ $provider->patients_count }}</td>
                            <td>{{ $provider->claims_count }}</td>
                            <td><span class="status {{ $provider->active ? 'active' : 'inactive' }}">{{ $provider->active ? 'Active' : 'Inactive' }}</span></td>
                            @if ($canEdit)
                                <td class="row-actions-cell">
                                    <div class="row-actions">
                                        <button type="button" data-bs-toggle="modal" data-bs-target="#editProvider{{ $provider->id }}">Edit</button>
                                        <form method="POST" action="{{ route('admin.insurance.providers.toggle', $provider) }}">
                                            @csrf
                                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                            <button type="submit">{{ $provider->active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 9 : 8 }}" class="ins-empty-cell">No insurance providers yet — click <strong>Add provider</strong> to create the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="ins-section">
        <div class="ac-section-header">
            <h4>
                <i class="fa-solid fa-layer-group"></i> Coverage Packages
                <span class="ac-count-pill">{{ $packages->count() }}</span>
            </h4>
            @if ($canEdit)
                <button class="btn-outline-pill btn-small" data-bs-toggle="modal" data-bs-target="#addPackageModal" @disabled($providers->isEmpty())><i class="fa-solid fa-plus"></i> Add package</button>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table">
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
                        <tr class="{{ $package->active ? '' : 'ins-row-muted' }}">
                            <td><span class="ins-code">{{ $package->code }}</span></td>
                            <td>
                                <strong>{{ $package->name }}</strong>
                                <span class="ins-cell-sub">{{ $package->coverage_type }}@if($package->primary_care_required) · primary-care gate @endif</span>
                            </td>
                            <td>{{ $package->provider?->name ?? '—' }}</td>
                            <td>
                                {{ rtrim(rtrim(number_format((float) $package->coverage_percentage, 2), '0'), '.') }}%
                                @if ((float) $package->copay_percentage > 0)
                                    <span class="ins-cell-sub">{{ rtrim(rtrim(number_format((float) $package->copay_percentage, 2), '0'), '.') }}% copay</span>
                                @endif
                            </td>
                            <td>{{ $money($package->deductible) }}</td>
                            <td>{{ $money($package->annual_limit) }}</td>
                            <td>{{ $package->patients_count }}</td>
                            <td>{{ $package->claims_count }}</td>
                            <td><span class="status {{ $package->active ? 'active' : 'inactive' }}">{{ $package->active ? 'Active' : 'Inactive' }}</span></td>
                            @if ($canEdit)
                                <td class="row-actions-cell">
                                    <div class="row-actions">
                                        <button type="button" data-bs-toggle="modal" data-bs-target="#editPackage{{ $package->id }}">Edit</button>
                                        <form method="POST" action="{{ route('admin.insurance.packages.toggle', $package) }}">
                                            @csrf
                                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                            <button type="submit">{{ $package->active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 10 : 9 }}" class="ins-empty-cell">No coverage packages yet — add an insurance provider first, then click <strong>Add package</strong>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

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
