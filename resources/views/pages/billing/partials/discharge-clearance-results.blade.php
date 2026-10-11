{{-- Table + detail panel travel together so the highlighted row, the panel
     and the Finalize action can never describe different patients. Each block
     carries the id the JS swaps; the ids match the full-page markup. --}}
<div id="dcTableWrap">
    @include('pages.billing.partials.discharge-clearance-table', [
        'clearances' => $clearances,
        'balanceSettled' => $balanceSettled,
        'selectedClearanceId' => $selectedClearanceId ?? null,
    ])
</div>

<div id="dcPanelSlot">
    @include('pages.billing.partials.discharge-clearance-panel', [
        'clearance' => $selectedClearance ?? null,
        'balanceSettled' => $balanceSettled,
        'runningBills' => $runningBills ?? [],
    ])
</div>
