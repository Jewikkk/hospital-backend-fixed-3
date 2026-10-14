@extends('layouts.app')

@section('title', 'Privacy Notices')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Notices</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Notices</span>
            </p>
        </div>
        <div class="page-header-actions">
            <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#noticeModal"><i class="fa-solid fa-plus"></i> New notice</button>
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

    <div class="alert alert-info" role="alert" style="margin:0 0 16px;">
        <i class="fa-solid fa-circle-info"></i>
        Versioned notices. Consents record the version shown, so withdrawing or replacing a notice never rewrites what a patient agreed to.
    </div>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Title</th><th>Version</th><th>Effective</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($notices as $notice)
                    <tr>
                        <td>{{ $notice->title }}</td>
                        <td>{{ $notice->version }}</td>
                        <td>{{ $notice->effective_at?->format('M d, Y') ?? '—' }}</td>
                        <td><span class="status {{ $notice->is_published ? 'active' : 'draft' }}">{{ $notice->is_published ? 'Published' : 'Draft' }}</span></td>
                        <td>
                            <div class="row-actions">
                                <form action="{{ route('admin.privacy.notices.toggle', $notice) }}" method="POST" style="display:inline;">
                                    @include('partials.idem-key')
                                    @csrf
                                    <button type="submit" data-no-global-action>{{ $notice->is_published ? 'Unpublish' : 'Publish' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="5" style="white-space:normal;">{{ \Illuminate\Support\Str::limit($notice->body, 300) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center">No notices yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $notices->firstItem() ?? 0 }} to {{ $notices->lastItem() ?? 0 }} of {{ number_format($notices->total()) }} entries</p>
    </div>

    <div class="modal fade" id="noticeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('admin.privacy.notices.store') }}" method="POST">
                    @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">New privacy notice</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Title</label><input type="text" name="title" class="form-control" required maxlength="255"></div>
                        <div class="mb-3"><label class="form-label">Version</label><input type="text" name="version" class="form-control" required maxlength="50" placeholder="e.g. 2026.1"></div>
                        <div class="mb-3"><label class="form-label">Effective date</label><input type="date" name="effective_at" class="form-control"></div>
                        <div class="mb-3"><label class="form-label">Body</label><textarea name="body" class="form-control" rows="8" required></textarea></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Save notice</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
