@extends('layouts.app')

@section('title', 'Archive Center')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title"><i class="fa-solid fa-box-archive"></i> Archive Center</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Archive Center</span>
            </p>
            <p style="margin:8px 0 0;font-size:13.5px;color:var(--text-secondary);">Manage archived hospital records and restore eligible items.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:0 0 16px;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:0 0 16px;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="ac-kpi-strip">
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Total Archived</p>
            <h3 class="ac-kpi-value">{{ number_format($totalArchived) }}</h3>
            <p class="ac-kpi-sub">All record types</p>
        </div>
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Restored This Month</p>
            <h3 class="ac-kpi-value">{{ number_format($restoredThisMonth) }}</h3>
            <p class="ac-kpi-sub">Across all modules</p>
        </div>
        <div class="ac-kpi-card">
            <p class="ac-kpi-label">Archived by Module</p>
            <h3 class="ac-kpi-value">{{ count($visibleModules) }}</h3>
            <p class="ac-kpi-sub">Module categories visible to you</p>
        </div>
    </div>

    <form method="GET" action="{{ route('archive.center') }}" class="archive-search">
        <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search record ID or name…">
        <select name="module" class="form-control" style="max-width:220px;" onchange="this.form.submit()">
            <option value="all" {{ $activeModule === 'all' ? 'selected' : '' }}>All Modules ({{ number_format($totalArchived) }})</option>
            @foreach ($visibleModules as $key => $meta)
                <option value="{{ $key }}" {{ $activeModule === $key ? 'selected' : '' }}>{{ $meta['label'] }} ({{ number_format($counts[$key] ?? 0) }})</option>
            @endforeach
        </select>
        @if ($activeModule !== 'all' && ! empty($statusOptions))
            <select name="status" class="form-control" style="max-width:200px;" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                @foreach ($statusOptions as $statusOption)
                    <option value="{{ $statusOption }}" {{ $status === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                @endforeach
            </select>
        @endif
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        <a href="{{ route('archive.center') }}" class="btn-outline-pill"><i class="fa-solid fa-rotate-left"></i> Reset</a>
    </form>

    @if ($activeModule === 'all')
        @foreach ($sections as $key => $section)
            <div class="ac-section">
                <div class="ac-section-header">
                    <h4>{{ $section['meta']['label'] }} <span class="ac-count-pill">{{ number_format($section['total']) }}</span></h4>
                    @if ($section['total'] > count($section['records']))
                        <a href="{{ route('archive.center', ['module' => $key, 'search' => $search]) }}" class="btn-outline-pill btn-sm">View all</a>
                    @endif
                </div>
                @if (empty($section['records']))
                    <p class="ac-empty">No archived records{{ $search !== '' ? ' matching "'.$search.'"' : '' }}.</p>
                @else
                    <div class="ac-card-grid">
                        @foreach ($section['records'] as $record)
                            @include('pages.archive.partials.record-card', ['record' => $record, 'moduleKey' => $key])
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    @else
        <div class="ac-section">
            <div class="ac-section-header">
                <h4>{{ $visibleModules[$activeModule]['label'] }} <span class="ac-count-pill">{{ number_format($records->total()) }}</span></h4>
            </div>
            @if (count($records) === 0)
                <p class="ac-empty">No archived records found.</p>
            @else
                <div class="ac-card-grid">
                    @foreach ($records as $record)
                        @include('pages.archive.partials.record-card', ['record' => $record, 'moduleKey' => $activeModule])
                    @endforeach
                </div>
                <div class="table-pagination">
                    <p>Showing {{ $records->firstItem() ?? 0 }} to {{ $records->lastItem() ?? 0 }} of {{ number_format($records->total()) }} entries</p>
                    <div class="pagination-controls">
                        @if ($records->onFirstPage())
                            <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
                        @else
                            <a class="page-btn" href="{{ $records->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
                        @endif
                        <span class="page-btn active">{{ $records->currentPage() }}</span>
                        @if ($records->hasMorePages())
                            <a class="page-btn" href="{{ $records->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
                        @else
                            <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    @endif

@endsection
