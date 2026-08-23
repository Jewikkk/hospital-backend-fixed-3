{{-- Shared empty state for Patient Records / Medical History pages when
     they are opened without a specific patient selected. --}}

<div class="no-patient-state">
    <span class="no-patient-icon"><i class="fa-solid fa-user-large"></i></span>
    <h4>No Patient Selected</h4>
    <p>Select a patient from the Patient Registry to view their records.</p>
    <button type="button" data-no-global-action onclick="window.location.href='{{ route('emr.patient-registry') }}'">
        <i class="fa-solid fa-arrow-left"></i>
        Go to Patient Registry
    </button>
</div>