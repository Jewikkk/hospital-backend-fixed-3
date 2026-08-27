@php
    $aptStatus = static function ($status) {
        return match (Str::lower($status)) {
            'scheduled' => 'scheduled',
            'confirmed' => 'confirmed',
            'completed' => 'completed',
            'cancelled' => 'cancelled',
            'no show' => 'no-show',
            default => 'scheduled',
        };
    };
@endphp

<div class="table-responsive">
    <table class="table align-middle appointment-table" id="appointmentTable">
        <thead>
            <tr>
                <th>Patient</th>
                <th>Physician</th>
                <th>Schedule</th>
                <th>Reason</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($appointments as $appointment)
                <tr data-date="{{ $appointment->scheduled_at ? $appointment->scheduled_at->format('Y-m-d') : '' }}" data-status="{{ $aptStatus($appointment->status) }}">
                    <td>
                        <div class="apt-patient">
                            <span class="apt-avatar">{{ $appointment->patient ? $appointment->patient->full_name[0] : '?' }}</span>
                            <span>
                                <span class="apt-patient-name">{{ $appointment->patient ? $appointment->patient->full_name : 'Unknown' }}</span>
                                <span class="apt-patient-id">{{ $appointment->patient ? $appointment->patient->patient_no : '-' }}</span>
                            </span>
                        </div>
                    </td>
                    <td>{{ $appointment->physician }}</td>
                    <td>
                        <span class="apt-schedule">
                            <span>{{ $appointment->scheduled_at ? $appointment->scheduled_at->format('M d, Y') : '-' }}</span>
                            <span class="apt-schedule-time">{{ $appointment->scheduled_at ? $appointment->scheduled_at->format('h:i A') : '' }}</span>
                        </span>
                    </td>
                    <td>{{ $appointment->reason }}</td>
                    <td><span class="apt-status {{ $aptStatus($appointment->status) }}">{{ $appointment->status }}</span></td>
                </tr>
            @empty
                <tr class="apt-empty-row">
                    <td colspan="5" class="text-center">No appointments found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>
