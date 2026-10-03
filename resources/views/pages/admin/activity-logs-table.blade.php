@php
    $moduleClasses = [
        'Electronic Medical Records' => 'emr',
        'Billing & Discharge' => 'billing',
        'Insurance Claims' => 'insurance',
        'Healthcare Analytics' => 'analytics',
        'Authentication' => 'auth',
        'Administration' => 'admin',
        // Written by StepUp and MfaService; without a class of its own, every
        // failed MFA attempt rendered as a medical-records event.
        'Security' => 'security',
    ];
    $severityClasses = [
        'Info' => 'info',
        'Warning' => 'warning',
        'Critical' => 'critical',
    ];
@endphp

@forelse ($logs as $log)
    <tr class="al-log-row" style="cursor:pointer;"
        data-id="{{ $log->id }}"
        data-user="{{ htmlspecialchars($log->user, ENT_QUOTES) }}"
        data-action="{{ htmlspecialchars($log->action, ENT_QUOTES) }}"
        data-module="{{ htmlspecialchars($log->module, ENT_QUOTES) }}"
        data-details="{{ htmlspecialchars($log->details ?? '', ENT_QUOTES) }}"
        data-ip="{{ htmlspecialchars($log->ip_address ?? '—', ENT_QUOTES) }}"
        data-device="{{ htmlspecialchars($log->device ?? 'Unknown device', ENT_QUOTES) }}"
        data-severity="{{ $log->severity }}"
        data-status="{{ $log->status }}"
        data-logged-at="{{ $log->logged_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}"
        data-logged-at-full="{{ $log->logged_at->timezone('Asia/Manila')->format('l, F d, Y h:i:s A') }} (Asia/Manila)"
        title="Click to view full details">
        <td class="al-td-time"><div class="al-time-cell"><span class="al-log-icon {{ $severityClasses[$log->severity] ?? 'info' }}"><i class="fa-regular fa-pen-to-square"></i></span><span class="al-time-text">{{ $log->logged_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}</span></div></td>
        <td class="al-td-user"><div class="al-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($log->user) }}&background=2563EB&color=fff" alt=""><div class="al-user-info"><strong>{{ $log->user }}</strong><span>User</span></div></div></td>
        <td class="al-td-action"><span class="al-action-text">{{ $log->action }}</span></td>
        <td class="al-td-module"><span class="al-module-tag {{ $moduleClasses[$log->module] ?? 'other' }}">{{ $log->module }}</span></td>
    </tr>
@empty
    <tr>
        <td colspan="4" class="text-center">No activity logs found.</td>
    </tr>
@endforelse
