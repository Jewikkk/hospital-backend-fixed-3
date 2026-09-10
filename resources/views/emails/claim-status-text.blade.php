Your claim {{ $claim->claim_no }} ({{ $claim->insurance_provider }}) has been {{ strtolower($action) }}.

Status: {{ $claim->status }}
Next action: {{ $claim->next_action ?? '-' }}
Amount claimed: PHP {{ number_format((float) $claim->amount_claimed, 2) }}
@if($claim->status === 'Approved')
Amount approved: PHP {{ number_format((float) $claim->amount_approved, 2) }}
@endif
@if($claim->status === 'Rejected' && $claim->rejection_reason)
Reason: {{ $claim->rejection_reason }}
@endif

Contact the claims office for questions.
