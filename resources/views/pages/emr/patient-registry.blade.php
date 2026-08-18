@extends('layouts.app')

@section('title', 'Patient Registry')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/patient-registry.css') }}">
@endpush

@section('content')

    @php
        $initialsName = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };

        $deltaLabel = static function ($value, $suffix) {
            if ($value == 0) {
                return ['class' => 'neutral', 'label' => '0% ' . $suffix];
            }
            return [
                'class' => $value > 0 ? 'up' : 'down',
                'label' => ($value > 0 ? '+' : '') . $value . '% ' . $suffix,
            ];
        };

        $currentPage = $patients->currentPage();
        $lastPage = $patients->lastPage();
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

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Patient Registry</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Patient Registry</span>
            </p>
        </div>

        <div class="page-header-actions">
            <button class="btn-primary-pill">
                <i class="fa-solid fa-plus"></i>
                Register New Patient
            </button>
            <button class="btn-outline-pill">
                <i class="fa-solid fa-arrow-up-from-bracket"></i>
                Import Patients
            </button>
            <button class="btn-icon-square">
                <i class="fa-solid fa-sliders"></i>
            </button>
        </div>
    </div>

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-user-plus"></i></div>
                <p class="stat-label">Total Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['total_patients']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['total_delta'], 'from last month')['class'] }}">{{ $deltaLabel($stats['total_delta'], 'from last month')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="totalPatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-cart-shopping"></i></div>
                <p class="stat-label">New Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['new_patients']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['new_delta'], 'from yesterday')['class'] }}">{{ $deltaLabel($stats['new_delta'], 'from yesterday')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="newPatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon purple"><i class="fa-solid fa-user-group"></i></div>
                <p class="stat-label">Active Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['active_patients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['active_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="activePatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-chart-line"></i></div>
                <p class="stat-label">Inpatients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['inpatients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['inpatients_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="inpatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon rose"><i class="fa-solid fa-heart-pulse"></i></div>
                <p class="stat-label">Outpatients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['outpatients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['outpatients_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="outpatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon teal"><i class="fa-solid fa-circle-plus"></i></div>
                <p class="stat-label">Discharged <span class="stat-label-sub">(This Month)</span></p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['discharged']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['discharged_delta'], 'from last month')['class'] }}">{{ $deltaLabel($stats['discharged_delta'], 'from last month')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="dischargedRegSpark"></canvas></div>
            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-9">
            <div class="analytics-card h-100">

                <div class="analytics-header">
                    <h4>Patient List</h4>
                </div>

                <form class="patient-list-filters" method="GET" action="{{ route('emr.patient-registry') }}">
                    <div class="search-box table-search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="search" placeholder="Search patient by name, ID, or contact..." value="{{ request('search') }}">
                    </div>

                    <select class="analytics-filter" name="status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="Inpatient" {{ request('status') === 'Inpatient' ? 'selected' : '' }}>Inpatient</option>
                        <option value="Outpatient" {{ request('status') === 'Outpatient' ? 'selected' : '' }}>Outpatient</option>
                        <option value="Discharged" {{ request('status') === 'Discharged' ? 'selected' : '' }}>Discharged</option>
                    </select>

                    <select class="analytics-filter" name="gender" onchange="this.form.submit()">
                        <option value="">All Gender</option>
                        <option value="Male" {{ request('gender') === 'Male' ? 'selected' : '' }}>Male</option>
                        <option value="Female" {{ request('gender') === 'Female' ? 'selected' : '' }}>Female</option>
                    </select>

                    <select class="analytics-filter" name="age" onchange="this.form.submit()">
                        <option value="">All Age Groups</option>
                        <option value="0-17" {{ request('age') === '0-17' ? 'selected' : '' }}>0&ndash;17</option>
                        <option value="18-40" {{ request('age') === '18-40' ? 'selected' : '' }}>18&ndash;40</option>
                        <option value="41-60" {{ request('age') === '41-60' ? 'selected' : '' }}>41&ndash;60</option>
                        <option value="60-plus" {{ request('age') === '60-plus' ? 'selected' : '' }}>60+</option>
                    </select>

                    <button class="btn-icon-square" type="submit" title="Apply filters">
                        <i class="fa-solid fa-sliders"></i>
                    </button>
                </form>

                <div class="table-responsive">
                    <table class="table align-middle patient-table">
                        <thead>
                            <tr>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Age</th>
                                <th>Gender</th>
                                <th>Contact Number</th>
                                <th>Status</th>
                                <th>Last Visit</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>

                            @forelse ($patients as $patient)
                                <tr>
                                    <td>{{ $patient->patient_no }}</td>
                                    <td>{{ $patient->full_name }}</td>
                                    <td>{{ $patient->age }}</td>
                                    <td>{{ $patient->gender }}</td>
                                    <td>{{ $patient->contact_number }}</td>
                                    <td><span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span></td>
                                    <td>{{ $patient->last_visit_at ? $patient->last_visit_at->format('M d, Y') : '-' }}</td>
                                    <td class="row-actions">
                                        <button onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'"><i class="fa-regular fa-eye"></i></button>
                                        <button><i class="fa-regular fa-pen-to-square"></i></button>
                                        <button><i class="fa-solid fa-ellipsis"></i></button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center">No patients found.</td>
                                </tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>

                <div class="table-pagination">
                    <p>Showing {{ $patients->firstItem() ?? 0 }} to {{ $patients->lastItem() ?? 0 }} of {{ number_format($patients->total()) }} entries</p>
                    <div class="pagination-controls">
                        <button class="page-btn {{ $patients->onFirstPage() ? 'disabled' : '' }}"
                            onclick="window.location.href='{{ $patients->previousPageUrl() }}'"
                            {{ $patients->onFirstPage() ? 'disabled' : '' }}>
                            <i class="fa-solid fa-chevron-left"></i>
                        </button>

                        @foreach ($pageNumbers as $pageNumber)
                            @if ($pageNumber === '...')
                                <span class="page-ellipsis">&hellip;</span>
                            @else
                                <button class="page-btn {{ $pageNumber === $currentPage ? 'active' : '' }}"
                                    onclick="window.location.href='{{ $patients->url($pageNumber) }}'">
                                    {{ $pageNumber }}
                                </button>
                            @endif
                        @endforeach

                        <button class="page-btn {{ $patients->hasMorePages() ? '' : 'disabled' }}"
                            onclick="window.location.href='{{ $patients->nextPageUrl() }}'"
                            {{ $patients->hasMorePages() ? '' : 'disabled' }}>
                            <i class="fa-solid fa-chevron-right"></i>
                        </button>
                    </div>
                </div>

            </div>
        </div>

        <div class="col-xl-3">
            <div class="analytics-card h-100 patient-summary-card">

                <div class="analytics-header">
                    <h4>Patient Summary</h4>
                    <button class="btn-icon-plain"><i class="fa-solid fa-ellipsis"></i></button>
                </div>

                <div class="patient-summary-head">
                    <div class="patient-avatar">{{ $summaryPatient ? $initialsName($summaryPatient->full_name) : '--' }}</div>
                    <div>
                        <div class="patient-summary-name">
                            {{ $summaryPatient->full_name ?? 'No patient selected' }}
                            @if ($summaryPatient)
                                <span class="status {{ Str::lower($summaryPatient->status) }}">{{ $summaryPatient->status }}</span>
                            @endif
                        </div>
                        <p class="patient-summary-sub">@if ($summaryPatient) Age {{ $summaryPatient->age }} &bull; {{ $summaryPatient->gender }} @endif</p>
                    </div>
                </div>

                <ul class="patient-summary-list">
                    <li><div class="ps-label">Patient ID</div><div class="ps-value">{{ $summaryPatient->patient_no ?? '-' }}</div></li>
                    <li><div class="ps-label">Contact Number</div><div class="ps-value">{{ $summaryPatient->contact_number ?? '-' }}</div></li>
                    <li><div class="ps-label">Email Address</div><div class="ps-value">{{ $summaryPatient->email ?? '-' }}</div></li>
                    <li><div class="ps-label">Address</div><div class="ps-value">{{ $summaryPatient->address ?? '-' }}</div></li>
                    <li><div class="ps-label">Last Visit</div><div class="ps-value">{{ $summaryPatient && $summaryPatient->last_visit_at ? $summaryPatient->last_visit_at->format('M d, Y') : '-' }}</div></li>
                </ul>

                @if ($summaryPatient)
                    <button class="btn-readmission-intel" onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $summaryPatient->id]) }}'">
                        View Full Record
                        <i class="fa-solid fa-arrow-right"></i>
                    </button>
                @endif

            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-6">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Quick Actions</h4>
                </div>

                <div class="quick-actions-grid quick-actions-grid-5">

                    <button class="quick-action-btn">
                        <span class="quick-action-icon green-soft"><i class="fa-solid fa-user-plus"></i></span>
                        Register New Patient
                    </button>

                    <button class="quick-action-btn">
                        <span class="quick-action-icon blue-soft"><i class="fa-regular fa-folder-open"></i></span>
                        View Patient Records
                    </button>

                    <button class="quick-action-btn">
                        <span class="quick-action-icon purple-soft"><i class="fa-solid fa-id-card"></i></span>
                        Print Patient ID
                    </button>

                    <button class="quick-action-btn">
                        <span class="quick-action-icon orange-soft"><i class="fa-regular fa-calendar-check"></i></span>
                        Schedule Appointment
                    </button>

                    <button class="quick-action-btn">
                        <span class="quick-action-icon teal-soft"><i class="fa-solid fa-arrow-up-from-bracket"></i></span>
                        Import Patient Data
                    </button>

                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Recent Registrations</h4>
                    <a href="#" class="card-link-more small-link">View All</a>
                </div>

                <div class="recent-registrations-list">

                    @forelse ($recentPatients as $recent)
                        <div class="registration-item">
                            <span class="reg-dot"></span>
                            <span class="reg-name">{{ $recent->full_name }}</span>
                            <span class="reg-id">{{ $recent->patient_no }}</span>
                            <span class="reg-meta">{{ $recent->gender }}, {{ $recent->age }}</span>
                            <span class="reg-date">{{ $recent->created_at ? $recent->created_at->format('M d, Y') : '-' }}</span>
                        </div>
                    @empty
                        <div class="registration-item">
                            <span class="reg-dot"></span>
                            <span class="reg-name">No recent registrations</span>
                            <span class="reg-id">&ndash;</span>
                            <span class="reg-meta">&ndash;</span>
                            <span class="reg-date">&ndash;</span>
                        </div>
                    @endforelse

                </div>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/patient-registry.js') }}"></script>
@endpush