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
        <td><span class="al-log-icon {{ $severityClasses[$log->severity] ?? 'info' }}"><i class="fa-regular fa-pen-to-square"></i></span>{{ $log->logged_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}<br><small style="color:#64748b;">{{ $log->logged_at->timezone('Asia/Manila')->format('D') }} • {{ $log->device }}</small></td>
        <td><div class="al-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($log->user) }}&background=2563EB&color=fff" alt=""><div><strong>{{ $log->user }}</strong><span>User</span></div></div></td>
        <td>{{ $log->action }}</td>
        <td><span class="al-module-tag {{ $moduleClasses[$log->module] ?? 'emr' }}">{{ $log->module }}</span></td>
        <td>
            @php
                $detailsRaw = $log->details;
                $decoded = json_decode($detailsRaw, true);
            @endphp
            @if (is_array($decoded))
                <div style="display:flex;flex-wrap:wrap;gap:6px;max-width:320px;">
                    @foreach ($decoded as $k => $v)
                        @php
                            $label = ucwords(str_replace(['_','-'], ' ', $k));
                            $isHighlight = in_array(strtolower($k), ['email','role','emp_id','emp id']);
                            $val = is_array($v) ? json_encode($v) : (string)$v;
                        @endphp
                        <span style="display:inline-flex;align-items:center;gap:4px;padding:4px 8px;border-radius:999px;font-size:12px;line-height:1;{{ $isHighlight ? 'background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-weight:600;' : 'background:#f8fafc;border:1px solid #e2e8f0;color:#334155;' }}">
                            <strong style="font-weight:700;">{{ $label }}:</strong> {{ $val }}
                        </span>
                    @endforeach
                </div>
            @else
                <span style="color:#334155;font-size:13px;">{{ $detailsRaw }}</span>
            @endif
        </td>
        <td><span style="font-family:monospace;font-size:12px;background:#f1f5f9;padding:4px 6px;border-radius:6px;">{{ $log->ip_address ?? '—' }}</span></td>
        <td><span title="{{ $log->device }}" style="font-size:13px;color:#0f172a;">{{ $log->device ?? 'Unknown device' }}</span></td>
        <td><span class="al-severity-pill {{ $severityClasses[$log->severity] ?? 'info' }}">{{ $log->severity }}</span></td>
        <td><span class="al-status-pill {{ Str::lower($log->status) }}">{{ $log->status }}</span></td>
    </tr>
@empty
    <tr>
        <td colspan="9" class="text-center">No activity logs found.</td>
    </tr>
@endforelse
