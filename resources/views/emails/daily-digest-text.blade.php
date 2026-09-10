HIMS daily digest for {{ $summary['date'] }}.

Pending claims: {{ $summary['pending_claims'] }}
Unpaid invoices: {{ $summary['unpaid_invoices'] }} (PHP {{ number_format((float) $summary['outstanding_php'], 2) }} outstanding)
High readmission-risk patients: {{ $summary['high_risk_patients'] }}
Latest backup: {{ $summary['backup'] }}
Storage usage: {{ $summary['storage_pct'] !== null ? $summary['storage_pct'] . '%' : 'unknown' }}

This digest is controlled by System Settings > Notifications > Daily Digest Email.
