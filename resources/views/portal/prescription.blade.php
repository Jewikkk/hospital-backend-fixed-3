@extends('layouts.portal')

@section('title', 'Prescription')

@section('content')
    <div class="portal-card">
        <h2>Prescription — {{ $prescription->date_prescribed?->format('M d, Y') ?? '' }}</h2>
        <p class="portal-muted">Prescribed by {{ $prescription->prescribed_by ?? '—' }} · Dispensed</p>
        <table class="portal-table">
            <thead><tr><th>Medication</th><th>Dosage</th><th>Route</th><th>Frequency</th><th>Duration</th></tr></thead>
            <tbody>
                @forelse ($prescription->items as $item)
                    <tr>
                        <td>{{ $item->medication }}</td>
                        <td>{{ $item->dosage ?? '—' }}</td>
                        <td>{{ $item->route ?? '—' }}</td>
                        <td>{{ $item->frequency ?? '—' }}</td>
                        <td>{{ $item->duration ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="portal-muted">No items recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
