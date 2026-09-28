{{-- AJAX response for the prescriptions page: the table and the preview card
     travel together in one payload so the highlighted row, the card and the
     table can never describe different prescriptions. Each block carries the
     id the JS swaps, matching the ids used in the full-page markup. --}}
<div id="rxTableWrap">
    @include('pages.emr.partials.prescription-table', ['prescriptions' => $prescriptions])
</div>

<div id="rxPreviewSlot">
    @include('pages.emr.partials.prescription-preview', [
        'previewPrescription' => $previewPrescription,
        'previewAdmission' => $previewAdmission,
    ])
</div>
