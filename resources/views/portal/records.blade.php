@extends('layouts.portal')

@section('title', 'My Records')

@section('content')
    <div class="portal-card">
        <h2>My Records</h2>
        <p class="portal-muted">Your hospital visits. Select a visit for its summary.</p>
        <table class="portal-table">
            <thead><tr><th>Admission No.</th><th>Date</th><th>Department</th><th>Diagnosis</th><th>Physician</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($admissions as $admission)
                    <tr>
                        <td><a href="{{ route('portal.records.show', $admission) }}">{{ $admission->admission_no }}</a></td>
                        <td>{{ $admission->admission_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $admission->department ?? '—' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($admission->diagnosis ?? '—', 60) }}</td>
                        <td>{{ $admission->attending_physician ?? '—' }}</td>
                        <td><span class="portal-pill {{ $admission->status === 'Admitted' ? 'warn' : '' }}">{{ $admission->status ?? '—' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="portal-muted">No visits on file.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $admissions])
    </div>
@endsection
