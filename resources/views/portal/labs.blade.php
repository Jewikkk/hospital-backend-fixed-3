@extends('layouts.portal')

@section('title', 'Lab Results')

@section('content')
    <div class="portal-card">
        <h2>Lab Results</h2>
        <p class="portal-muted">Only released reports appear here. Ordered or processing tests are not shown until the laboratory releases them.</p>
        <table class="portal-table">
            <thead><tr><th>Test</th><th>Requested</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($labs as $lab)
                    <tr>
                        <td><a href="{{ route('portal.labs.show', $lab) }}">{{ $lab->test_type }}</a></td>
                        <td>{{ $lab->date_requested?->format('M d, Y') ?? '—' }}</td>
                        <td><span class="portal-pill">{{ $lab->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="portal-muted">No released results.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $labs])
    </div>
@endsection
