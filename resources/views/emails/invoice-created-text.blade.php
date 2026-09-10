Invoice {{ $invoice->invoice_no }} for {{ $invoice->patient->full_name ?? 'you' }}.

Total: PHP {{ number_format((float) $invoice->total_amount, 2) }}
Paid: PHP {{ number_format((float) $invoice->paid_amount, 2) }}
Balance: PHP {{ number_format((float) $invoice->total_amount - (float) $invoice->paid_amount, 2) }}
Status: {{ $invoice->status }}

@if(!empty($invoice->due_date))
Due: {{ \Carbon\Carbon::parse($invoice->due_date)->format('M d, Y') }}
@endif

Please settle at the billing office. Reply to this email for questions.
