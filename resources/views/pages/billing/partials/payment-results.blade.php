{{--
    Table + detail panel travel together so the highlighted row, the panel and
    the Refund action can never describe different receipts. The panel is
    replaced by its own id rather than wrapped, because it is a sticky grid item.

    Expects: $payments, $selectedPayment (Payment|null), $selectedPaymentId.
--}}
<div id="paymentsTableWrap">
    @include('pages.billing.partials.payment-table', [
        'payments' => $payments,
        'selectedPaymentId' => $selectedPaymentId ?? null,
    ])
</div>

@include('pages.billing.partials.payment-summary-panel', ['payment' => $selectedPayment ?? null])