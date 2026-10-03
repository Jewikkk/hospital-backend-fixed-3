{{--
    Table + summary panel travel together so the highlighted row, the panel and
    the Void action can never describe different invoices. The panel is
    replaced by its own id rather than a wrapper element because it is a sticky
    grid item; wrapping it would take it out of the grid flow.

    Expects: $invoices, $selectedInvoice (Invoice|null), $selectedInvoiceId.
--}}
<div id="invoiceTableWrap">
    @include('pages.billing.partials.invoice-table', [
        'invoices' => $invoices,
        'selectedInvoiceId' => $selectedInvoiceId ?? null,
    ])
</div>

@include('pages.billing.partials.invoice-summary-panel', ['invoice' => $selectedInvoice ?? null])