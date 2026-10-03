{{--
    Table + detail panel travel together so the highlighted row and the printed
    receipt always describe the same payment. The panel is replaced by its own
    id rather than wrapped, because it is a sticky grid item.

    Expects: $receipts, $selectedReceipt (Payment|null), $selectedReceiptId.
--}}
<div id="receiptsTableWrap">
    @include('pages.billing.partials.receipt-table', [
        'receipts' => $receipts,
        'selectedReceiptId' => $selectedReceiptId ?? null,
    ])
</div>

@include('pages.billing.partials.receipt-summary-panel', ['receipt' => $selectedReceipt ?? null])