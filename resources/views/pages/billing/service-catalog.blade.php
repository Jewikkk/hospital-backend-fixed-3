@extends('layouts.app')

@section('title', 'Price List')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/service-catalog.css') }}">
@endpush

@php
    /**
     * The page window every other table in this application renders: all of
     * them, then first / current +/- 2 / last with ellipses. Kept identical so
     * this list paginates the way the invoice, payment and receipt lists do.
     */
    $currentPage = $rows->currentPage();
    $lastPage = $rows->lastPage();
    $pageNumbers = [];

    if ($lastPage <= 7) {
        $pageNumbers = range(1, $lastPage);
    } else {
        $pageNumbers = [1];
        $start = max(2, $currentPage - 2);
        $end = min($lastPage - 1, $currentPage + 2);

        if ($start > 2) {
            $pageNumbers[] = '...';
        }

        for ($i = $start; $i <= $end; $i++) {
            $pageNumbers[] = $i;
        }

        if ($end < $lastPage - 1) {
            $pageNumbers[] = '...';
        }

        $pageNumbers[] = $lastPage;
    }
@endphp

@section('content')

    <div class="sc-header-row no-print">
        <div>
            <div class="sc-title-row">
                <h1 class="sc-title">Billing &amp; Discharge <span class="sc-title-sep">/</span> Price List</h1>
                <span class="sc-secure-badge"><i class="fa-solid fa-lock"></i> Rates are versioned</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Price List</span>
            </p>
        </div>
        <div class="sc-header-actions">
            <a href="{{ route('billing.billing') }}" class="sc-btn-outline"><i class="fa-solid fa-arrow-left"></i> Billing</a>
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
        <span>Generated bills price themselves from this list. A charge the EMR records
        that has no active price here is reported as <strong>needs a price</strong>
        and left off the invoice &mdash; it is never added at PHP 0.00.
        <strong>Prices are immutable once used.</strong> To change a rate, add the new
        row and deactivate the old one, so bills that already used it keep the rate
        they were raised at.</span>
    </div>

    <div class="sc-gap-row no-print">
        @foreach ($categories as $category)
            @php $count = (int) ($categoryCounts[$category] ?? 0); @endphp
            <div class="sc-gap-card {{ $count > 0 ? 'ok' : 'missing' }}">
                <span class="sc-gap-dot"></span>
                <div>
                    <p class="sc-gap-label">{{ $category }}</p>
                    <p class="sc-gap-value">{{ $count > 0 ? $count.' active' : 'Nothing priced' }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('billing.service-catalog.index') }}" class="sc-filters no-print">
        <div class="sc-filters-grid">
            <div class="sc-field sc-field-wide">
                <label for="scFilterQ">Search</label>
                <div class="sc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="scFilterQ" name="q" value="{{ request('q') }}" placeholder="Name or code&hellip;">
                </div>
            </div>

            <div class="sc-field">
                <label for="scFilterCategory">Category</label>
                {{-- Native, not Tom Select: both lists are short and static, and the
                     enhanced control's arrow is sized by a CDN stylesheet. When that
                     request is slow the select is already upgraded but unstyled, and
                     the arrow renders as a full-screen chevron. The theme styles a
                     bare select identically (components/dropdown-enhance.css GLOBAL
                     UNIFY), so nothing is lost. --}}
                <select id="scFilterCategory" name="category" data-no-tomselect>
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sc-field">
                <label for="scFilterDepartment">Department</label>
                <select id="scFilterDepartment" name="department" data-no-tomselect>
                    <option value="">All departments</option>
                    <option value="{{ \App\Models\ServiceCatalog::GENERIC_DEPARTMENT }}" @selected(request('department') === \App\Models\ServiceCatalog::GENERIC_DEPARTMENT)>All departments (catch-all)</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sc-field sc-field-actions">
                <button type="submit" class="sc-btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
                <a href="{{ route('billing.service-catalog.index') }}" class="sc-btn-outline"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                @canEdit('billing')
                    <button type="button" class="sc-btn-primary" data-no-global-action data-bs-toggle="modal" data-bs-target="#addCatalogItemModal">
                        <i class="fa-solid fa-plus"></i> Add price
                    </button>
                @endcanEdit
            </div>
        </div>
    </form>

    <div class="sc-table-card">
        <div class="sc-table-header">
            <h4><i class="fa-solid fa-tags"></i> Prices</h4>
        </div>

        <div class="table-responsive">
            <table class="sc-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Item</th>
                        <th>Category</th>
                        <th>Unit</th>
                        <th>Department</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="{{ $row->active ? '' : 'sc-inactive' }}">
                            <td><code class="sc-code">{{ $row->code }}</code></td>
                            <td class="sc-name">{{ $row->name }}</td>
                            <td>{{ $row->category }}</td>
                            <td>{{ $row->unit }}</td>
                            <td>{{ $row->department_label }}</td>
                            <td>&#8369;{{ number_format((float) $row->price, 2) }}</td>
                            <td>
                                @if ($row->active)
                                    <span class="sc-pill active">Active</span>
                                @else
                                    <span class="sc-pill inactive">Inactive</span>
                                @endif
                            </td>
                            <td>
                                @canEdit('billing')
                                    <div class="sc-actions">
                                        <button type="button" class="sc-btn-outline sc-btn-sm"
                                                data-bs-toggle="modal" data-bs-target="#editCatalogItemModal"
                                                data-item="{{ $row->toJson() }}">Edit</button>
                                        <form method="POST" action="{{ route('billing.service-catalog.toggle', $row->id) }}"
                                              data-no-global-action data-confirm="Deactivate {{ $row->name }}? Bills that already used it keep the rate.">
                                            @csrf
                                            <input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
                                            <button type="submit" class="sc-btn-outline sc-btn-sm">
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

        <div class="sc-table-footer">
            <span class="showing">Showing {{ $rows->firstItem() ?? 0 }} to {{ $rows->lastItem() ?? 0 }} of {{ number_format($rows->total()) }} results</span>

            @if ($rows->lastPage() > 1)
                <div class="sc-pagination">
                    <a class="{{ $rows->onFirstPage() ? 'disabled' : '' }}"
                       href="{{ $rows->onFirstPage() ? '#' : $rows->previousPageUrl() }}"
                       aria-disabled="{{ $rows->onFirstPage() ? 'true' : 'false' }}"
                       aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></a>

                    @foreach ($pageNumbers as $pageNumber)
                        @if ($pageNumber === '...')
                            <span class="ellipsis">&hellip;</span>
                        @elseif ($pageNumber === $currentPage)
                            <a class="active" href="{{ $rows->url($pageNumber) }}" aria-current="page">{{ $pageNumber }}</a>
                        @else
                            <a href="{{ $rows->url($pageNumber) }}">{{ $pageNumber }}</a>
                        @endif
                    @endforeach

                    <a class="{{ $rows->hasMorePages() ? '' : 'disabled' }}"
                       href="{{ $rows->hasMorePages() ? $rows->nextPageUrl() : '#' }}"
                       aria-disabled="{{ $rows->hasMorePages() ? 'false' : 'true' }}"
                       aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></a>
                </div>
            @endif
        </div>
    </div>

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
                        <button type="button" class="sc-btn-outline" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="sc-btn-primary">Add price</button>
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
                        @include('pages.billing.partials.catalog-fields', ['idPrefix' => 'scEdit', 'editMode' => true])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="sc-btn-outline" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="sc-btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcanEdit

@endsection

@push('scripts')
    <script src="{{ vasset('assets/js/service-catalog.js') }}"></script>
@endpush