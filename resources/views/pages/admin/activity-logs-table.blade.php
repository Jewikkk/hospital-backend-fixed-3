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
    @php
        $decoded = json_decode($log->details, true);
        $summary = null;
        if (is_array($decoded) && !empty($decoded)) {
            $summary = $decoded['email'] ?? $decoded['role'] ?? array_values($decoded)[0];
            $summary = \Illuminate\Support\Str::limit((string)$summary, 28);
            $extra = count($decoded) > 1 ? ' +'.(count($decoded)-1) : '';
        } else {
            $summary = \Illuminate\Support\Str::limit((string)($log->details ?? '—'), 32);
            $extra = '';
        }
    @endphp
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
        <td><span class="al-log-icon {{ $severityClasses[$log->severity] ?? 'info' }}"><i class="fa-regular fa-pen-to-square"></i></span>{{ $log->logged_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}<br><small style="color:#64748b;">{{ $log->device }}</small></td>
        <td><div class="al-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($log->user) }}&background=2563EB&color=fff" alt=""><div><strong>{{ $log->user }}</strong><span>User</span></div></div></td>
        <td>{{ $log->action }}</td>
        <td><span class="al-module-tag {{ $moduleClasses[$log->module] ?? 'emr' }}">{{ $log->module }}</span></td>
        <td>
            <div style="display:flex;align-items:center;gap:8px;max-width:220px;">
                <span style="flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px;color:#334155;" title="{{ is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : $log->details }}">{{ $summary }}{{ $extra }}</span>
                <span style="flex-shrink:0;display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:999px;background:#f1f5f9;border:1px solid #e2e8f0;color:#2563EB;font-size:12px;font-weight:600;"><i class="fa-regular fa-eye"></i> View</span>
            </div>
        </td>
        <td><span style="font-family:monospace;font-size:12px;background:#f1f5f9;padding:4px 6px;border-radius:6px;">{{ $log->ip_address ?? '—' }}</span></td>
        <td><span title="{{ $log->device }}" style="font-size:13px;color:#0f172a;max-width:160px;display:inline-block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ \Illuminate\Support\Str::limit($log->device ?? 'Unknown device', 28) }}</span></td>
        <td><span class="al-severity-pill {{ $severityClasses[$log->severity] ?? 'info' }}">{{ $log->severity }}</span></td>
        <td><span class="al-status-pill {{ Str::lower($log->status) }}">{{ $log->status }}</span></td>
    </tr>
@empty
    <tr>
        <td colspan="9" class="text-center">No activity logs found.</td>
    </tr>
@endforelse
