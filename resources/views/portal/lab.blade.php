@extends('layouts.portal')

@section('title', $lab->test_type)

@section('content')
    <div class="portal-card">
        <h2>{{ $lab->test_type }}</h2>
        <p class="portal-muted">Released {{ $lab->date_requested?->format('M d, Y') ?? '' }}</p>
        <table class="portal-table">
            <thead><tr><th>Result</th><th>Value</th><th>Reference</th></tr></thead>
            <tbody>
                @forelse ($lab->results as $result)
                    <tr>
                        <td>{{ $result->parameter ?? '—' }}</td>
                        <td>{{ $result->result ?? '—' }}</td>
                        <td>{{ $result->reference_range ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="portal-muted">No result lines recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
