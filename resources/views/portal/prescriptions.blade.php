@extends('layouts.portal')

@section('title', 'Prescriptions')

@section('content')
    <div class="portal-card">
        <h2>Prescriptions</h2>
        <p class="portal-muted">Only dispensed medication appears here, with the instructions from the pharmacy.</p>
        <table class="portal-table">
            <thead><tr><th>Prescribed</th><th>By</th><th>Items</th></tr></thead>
            <tbody>
                @forelse ($prescriptions as $prescription)
                    <tr>
                        <td><a href="{{ route('portal.prescriptions.show', $prescription) }}">{{ $prescription->date_prescribed?->format('M d, Y') ?? '—' }}</a></td>
                        <td>{{ $prescription->prescribed_by ?? '—' }}</td>
                        <td>{{ $prescription->items->count() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="portal-muted">No dispensed prescriptions.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $prescriptions])
    </div>
@endsection
