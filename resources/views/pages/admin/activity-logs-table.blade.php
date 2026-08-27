@php
    $moduleClasses = [
        'Electronic Medical Records' => 'emr',
        'Billing & Discharge' => 'billing',
        'Insurance Claims' => 'insurance',
        'Healthcare Analytics' => 'analytics',
        'Authentication' => 'auth',
        'Administration' => 'admin',
    ];
    $severityClasses = [
        'Info' => 'info',
        'Warning' => 'warning',
        'Critical' => 'critical',
    ];
@endphp

@forelse ($logs as $log)
    <tr>
        <td><span class="al-log-icon {{ $severityClasses[$log->severity] ?? 'info' }}"><i class="fa-regular fa-pen-to-square"></i></span>{{ $log->logged_at->format('M d, Y h:i A') }}<br><small>{{ $log->device }}</small></td>
        <td><div class="al-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($log->user) }}&background=2563EB&color=fff" alt=""><div><strong>{{ $log->user }}</strong><span>User</span></div></div></td>
        <td>{{ $log->action }}</td>
        <td><span class="al-module-tag {{ $moduleClasses[$log->module] ?? 'emr' }}">{{ $log->module }}</span></td>
        <td>{{ $log->details }}</td>
        <td>{{ $log->ip_address }}</td>
        <td>{{ $log->device }}</td>
        <td><span class="al-severity-pill {{ $severityClasses[$log->severity] ?? 'info' }}">{{ $log->severity }}</span></td>
        <td><span class="al-status-pill {{ Str::lower($log->status) }}">{{ $log->status }}</span></td>
    </tr>
@empty
    <tr>
        <td colspan="9" class="text-center">No activity logs found.</td>
    </tr>
@endforelse
