@extends('layouts.app')

@section('title', 'Price List')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/service-catalog.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Billing &amp; Discharge <span class="page-title-sep">/</span> Price List</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Price List</span>
            </p>
        </div>
        <div class="page-header-actions">
            <a href="{{ route('billing.billing') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> Billing</a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success sc-alert" role="alert">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger sc-alert" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="alert alert-info sc-alert" role="alert">
        <i class="fa-solid fa-circle-info"></i>
        Generated bills price themselves from this list. A charge the EMR records
        that has no active price here is reported as <strong>needs a price</strong>
        and left off the invoice — it is never added at PHP 0.00.
        <strong>Prices are immutable once used.</strong> To change a rate, add the new
        row and deactivate the old one, so bills that already used it keep the rate
        they were raised at.
    </div>

    <div class="sc-gap-row">
        @foreach ($categories as $category)
            @php $count = (int) ($categoryCounts[$category] ?? 0); @endphp
            <div class="sc-gap-chip {{ $count > 0 ? 'ok' : 'missing' }}">
                <span class="lbl">{{ $category }}</span>
                <strong>{{ $count > 0 ? $count.' active' : 'Nothing priced' }}</strong>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('billing.service-catalog.index') }}" class="sc-filters">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search by name or code…">
        <select name="category" class="form-control">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
            @endforeach
        </select>
        <select name="department" class="form-control">
            <option value="">All departments</option>
            <option value="{{ \App\Models\ServiceCatalog::GENERIC_DEPARTMENT }}" @selected(request('department') === \App\Models\ServiceCatalog::GENERIC_DEPARTMENT)>All departments (catch-all)</option>
            @foreach ($departments as $department)
                <option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
        @canEdit('billing')
            <button type="button" class="btn-primary-pill" data-no-global-action data-bs-toggle="modal" data-bs-target="#addCatalogItemModal">
                <i class="fa-solid fa-plus"></i> Add price
            </button>
        @endcanEdit
    </form>

    <div class="table-responsive">
        <table class="table align-middle sc-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th>Unit</th>
                    <th>Department</th>
                    <th class="text-end">Price</th>
                    <th>State</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="{{ $row->active ? '' : 'sc-inactive' }}">
                        <td><code>{{ $row->code }}</code></td>
                        <td>{{ $row->name }}</td>
                        <td>{{ $row->category }}</td>
                        <td>{{ $row->unit }}</td>
                        <td>{{ $row->department_label }}</td>
                        <td class="text-end">PHP {{ number_format((float) $row->price, 2) }}</td>
                        <td>
                            @if ($row->active)
                                <span class="sc-pill active">Active</span>
                            @else
                                <span class="sc-pill inactive">Inactive</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @canEdit('billing')
                                <div class="sc-actions">
                                    <button type="button" class="btn-outline-pill btn-sm"
                                            data-bs-toggle="modal" data-bs-target="#editCatalogItemModal"
                                            data-item="{{ $row->toJson() }}">Edit</button>
                                    <form method="POST" action="{{ route('billing.service-catalog.toggle', $row->id) }}"
                                          data-no-global-action data-confirm="Deactivate {{ $row->name }}? Bills that already used it keep the rate.">
                                        @csrf
                                        <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                        <button type="submit" class="btn-outline-pill btn-sm">
                                            {{ $row->active ? 'Deactivate' : 'Reactivate' }}
                                        </button>
                                    </form>
                                </div>
                            @endcanEdit
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center sc-empty">No prices match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="sc-pager">{{ $rows->links() }}</div>

@canEdit('billing')
    <div class="modal fade" id="addCatalogItemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('billing.service-catalog.store') }}">
                    @csrf
                    <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                    <div class="modal-header">
                        <h5 class="modal-title">Add a price</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('pages.billing.partials.catalog-fields')
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-outline-pill" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-primary-pill">Add price</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editCatalogItemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('billing.service-catalog.update', 0) }}"
                      id="editCatalogItemForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit price</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('pages.billing.partials.catalog-fields', ['editMode' => true])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-outline-pill" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-primary-pill">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcanEdit

@endsection

@push('scripts')
    <script src="{{ asset('assets/js/service-catalog.js') }}"></script>
@endpush