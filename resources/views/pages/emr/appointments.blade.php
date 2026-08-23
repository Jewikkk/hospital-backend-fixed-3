@extends('layouts.app')

@section('title', 'Appointments')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/appointments.css') }}">
@endpush

@section('content')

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

        // Current week (Monday .. Sunday) used for the schedule day strip.
        $weekStart = now()->startOfWeek(); // Carbon Monday
        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $weekDays[] = ['date' => $day->format('Y-m-d'), 'label' => $day->format('D'), 'num' => $day->format('j')];
        }
        $todayLabel = now()->format('Y-m-d');
    @endphp

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Appointments</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Appointments</span>
            </p>
        </div>

        <div class="page-header-actions">
            <button class="btn-primary-pill" type="button" data-apt-goto-form>
                <i class="fa-regular fa-calendar-plus"></i>
                Book Appointment
            </button>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-regular fa-calendar-check"></i></div>
                    <p class="stat-label">Today's Appointments</p>
                </div>
                <h2 class="stat-value">{{ $stats['today'] }}</h2>
                <p class="stat-delta neutral">Scheduled for today</p>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-regular fa-clock"></i></div>
                    <p class="stat-label">Pending</p>
                </div>
                <h2 class="stat-value">{{ $stats['scheduled'] }}</h2>
                <p class="stat-delta neutral">Awaiting confirmation</p>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon purple"><i class="fa-solid fa-circle-check"></i></div>
                    <p class="stat-label">Completed</p>
                </div>
                <h2 class="stat-value">{{ $stats['completed'] }}</h2>
                <p class="stat-delta neutral">All time</p>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-ban"></i></div>
                    <p class="stat-label">Cancelled</p>
                </div>
                <h2 class="stat-value">{{ $stats['cancelled'] }}</h2>
                <p class="stat-delta neutral">All time</p>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon rose"><i class="fa-solid fa-calendar-days"></i></div>
                    <p class="stat-label">Total Appointments</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['total']) }}</h2>
                <p class="stat-delta neutral">All records</p>
            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-8">
            <div class="analytics-card h-100">

                <div class="analytics-header">
                    <h4>Appointment Schedule</h4>
                    <select class="analytics-filter" id="aptStatusFilter">
                        <option value="">All Status</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="no-show">No Show</option>
                    </select>
                </div>

                <div class="apt-week-strip" id="aptWeekStrip">
                    <button type="button" class="apt-day-chip active" data-date="">All</button>
                    @foreach ($weekDays as $weekDay)
                        <button type="button" class="apt-day-chip {{ $weekDay['date'] === $todayLabel ? 'today' : '' }}" data-date="{{ $weekDay['date'] }}">
                            <span class="apt-day-label">{{ $weekDay['label'] }}</span>
                            <span class="apt-day-num">{{ $weekDay['num'] }}</span>
                        </button>
                    @endforeach
                </div>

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
                                    <td colspan="5" class="text-center">No appointments scheduled yet.</td>
                                </tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>

            </div>
        </div>

        <div class="col-xl-4">
            <div class="analytics-card h-100 apt-booking-card" id="aptBookingCard">

                <div class="analytics-header">
                    <h4>Book New Appointment</h4>
                </div>

                <form method="POST" action="{{ route('emr.appointments.store') }}" class="apt-booking-form">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label" for="patient_id">Patient</label>
                        <select class="form-select" id="patient_id" name="patient_id" required>
                            <option value="">Select patient...</option>
                            @foreach ($patients as $patientOption)
                                <option value="{{ $patientOption->id }}">{{ $patientOption->full_name }} ({{ $patientOption->patient_no }})</option>
                            @endforeach
                        </select>
                        @error('patient_id')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="physician">Physician</label>
                        <select class="form-select" id="physician" name="physician" required>
                            <option value="">Select physician...</option>
                            @forelse ($physicians as $physician)
                                <option value="{{ $physician->name }}">{{ $physician->name }}</option>
                            @empty
                                <option value="">No physicians available</option>
                            @endforelse
                        </select>
                        @error('physician')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="scheduled_at">Date &amp; Time</label>
                        <input type="datetime-local" class="form-control" id="scheduled_at" name="scheduled_at"
                            value="{{ old('scheduled_at') }}" required>
                        @error('scheduled_at')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="reason">Reason for Visit</label>
                        <input type="text" class="form-control" id="reason" name="reason" value="{{ old('reason') }}" placeholder="e.g. Follow-up consultation">
                        @error('reason')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Additional instructions...">{{ old('notes') }}</textarea>
                        @error('notes')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>

                    <button type="submit" class="btn-apt-primary" data-no-global-action>
                        <i class="fa-regular fa-calendar-check"></i>
                        Schedule Appointment
                    </button>
                </form>

            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="{{ asset('assets/js/appointments.js') }}"></script>
@endpush