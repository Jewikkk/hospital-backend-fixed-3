{{--
    Shared patient field block for registration and edit.

    These 11 fields were duplicated verbatim between the register modal
    (patient-registry.blade.php) and the per-row edit modal
    (partials/patient-table.blade.php), so adding the demographics below
    would have meant editing the same markup twice and letting them drift.
    One source now.

    Enumerated fields use the global data-combo-select + "__other" pattern
    (layouts/app.blade.php), which is how every other enumerated field in the
    EMR already behaves. gender, blood_type and status were the only three
    without it, so a patient whose gender was not Male/Female/Other could not
    be registered at all — the server rule was a whitelist and the control
    offered no escape.

    Expects one variable:
      $patient  — null for registration, the Patient being edited otherwise.

    The free-text inputs are named `<field>_other` and the selects carry the
    literal "__other" sentinel; StorePatientRequest::prepareForValidation()
    resolves the pair down to one value.
--}}
@php
    $isEdit = isset($patient) && $patient !== null;
    $value = fn (string $field, $default = null) => old($field, $isEdit ? $patient->{$field} : $default);

    // Picks the option matching the stored value, falling back to the Other
    // sentinel when the stored value is not one of the suggestions — so an
    // existing free-text value survives a round trip through the edit form
    // instead of being silently dropped.
    $comboState = function (string $field, array $options) use ($value) {
        $current = trim((string) $value($field));

        if ($current !== '' && ! in_array($current, $options, true)) {
            return '__other';
        }

        return $current;
    };

    $provinces = [
        'Metro Manila', 'Abra', 'Agusan del Norte', 'Agusan del Sur', 'Aklan', 'Albay',
        'Antique', 'Apayao', 'Aurora', 'Bataan', 'Basilan', 'Benguet', 'Biliran',
        'Bohol', 'Bukidnon', 'Bulacan', 'Cagayan', 'Camarines Norte', 'Camarines Sur',
        'Camiguin', 'Capiz', 'Catanduanes', 'Cavite', 'Cebu', 'Cotabato', 'Davao del Norte',
        'Davao del Sur', 'Davao Occidental', 'Davao Oriental', 'Dinagat Islands',
        'Eastern Samar', 'Guimaras', 'Ifugao', 'Ilocos Norte', 'Ilocos Sur', 'Iligan',
        'Isabela', 'Kalinga', 'La Union', 'Laguna', 'Lanao del Norte', 'Lanao del Sur',
        'Leyte', 'Maguindanao', 'Maguindanao del Norte', 'Maguindanao del Sur',
        'Marinduque', 'Masbate', 'Mayo', 'Misamis Occidental', 'Misamis Oriental',
        'Mountain Province', 'Negros Occidental', 'Negros Oriental', 'Northern Samar',
        'Nueva Ecija', 'Nueva Vizcaya', 'Occidental Mindoro', 'Oriental Mindoro',
        'Palawan', 'Pampanga', 'Pangasinan', 'Quezon', 'Quirino', 'Rizal', 'Romblon',
        'Samar', 'Sarangani', 'Siquijor', 'South Cotabato', 'Southern Leyte',
        'Sultan Kudarat', 'Surigao del Norte', 'Surigao del Sur', 'Tarlac', 'Tawi-Tawi',
        'Tawi-Tawi', 'Western Samar', 'Zamboanga del Norte', 'Zamboanga del Sur',
        'Zamboanga Sibugay',
    ];
@endphp

<p class="form-section-label">Identity</p>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">First Name <span class="text-danger">*</span></label>
        <input type="text" name="first_name" class="form-control" value="{{ $value('first_name') }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Middle Name</label>
        <input type="text" name="middle_name" class="form-control" value="{{ $value('middle_name') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Last Name <span class="text-danger">*</span></label>
        <input type="text" name="last_name" class="form-control" value="{{ $value('last_name') }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Birth Date <span class="text-danger">*</span></label>
        {{-- max stops today being selectable: the rule is before:today, and
             the control used to offer a value the rule refused. --}}
        <input type="date" name="birth_date" class="form-control"
               value="{{ $value('birth_date') ? \Illuminate\Support\Carbon::parse($value('birth_date'))->format('Y-m-d') : '' }}"
               max="{{ now()->subDay()->toDateString() }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Gender <span class="text-danger">*</span></label>
        <select name="gender" id="ptGender" class="form-select" data-combo-select="ptGenderOther" data-required="1" required>
            @foreach (['Male', 'Female', 'Other'] as $genderOption)
                <option value="{{ $genderOption }}" @selected($comboState('gender', ['Male', 'Female', 'Other']) === $genderOption)>{{ $genderOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="gender_other" id="ptGenderOther" class="form-control mt-2"
               value="{{ old('gender_other', in_array(trim((string) $value('gender')), ['Male', 'Female', 'Other'], true) ? '' : $value('gender')) }}"
               placeholder="Specify gender..." style="display:none;">
    </div>
    <div class="col-md-6">
        <label class="form-label">Blood Type</label>
        <select name="blood_type" id="ptBloodType" class="form-select" data-combo-select="ptBloodTypeOther">
            <option value="">Not specified</option>
            @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bloodOption)
                <option value="{{ $bloodOption }}" @selected($comboState('blood_type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']) === $bloodOption)>{{ $bloodOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="blood_type_other" id="ptBloodTypeOther" class="form-control mt-2"
               value="{{ old('blood_type_other', in_array(trim((string) $value('blood_type')), ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', ''], true) ? '' : $value('blood_type')) }}"
               placeholder="Specify blood type..." style="display:none;">
    </div>
</div>

{{-- Each field names its owner. Two fields both reading "Contact
     Number" in one form is ambiguous at the moment of entry: the emergency
     section is below the patient's own, and the labels look identical. --}}
<p class="form-section-label">Contact Details</p>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Patient Mobile Number</label>
        <input type="text" name="contact_number" class="form-control" value="{{ $value('contact_number') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" value="{{ $value('email') }}">
    </div>
    <div class="col-12">
        <label class="form-label">Street Address</label>
        {{-- The address used to be one free-text line, which cannot be
             validated or aggregated and cannot answer "admissions by city".
             Split into street / city / province; the original column is kept
             for existing rows. --}}
        <input type="text" name="address_street" class="form-control"
               value="{{ old('address_street', $isEdit ? $patient->address_street : '') }}"
               placeholder="Street, house number, barangay">
    </div>
    <div class="col-md-6">
        <label class="form-label">City / Municipality</label>
        <select name="address_city" id="ptCity" class="form-select" data-combo-select="ptCityOther">
            <option value="">Select city or municipality...</option>
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="address_city_other" id="ptCityOther" class="form-control mt-2"
               value="{{ old('address_city_other', $isEdit ? $patient->address_city : '') }}"
               placeholder="Specify city or municipality..." style="display:none;">
    </div>
    <div class="col-md-6">
        <label class="form-label">Province</label>
        <select name="address_province" id="ptProvince" class="form-select" data-combo-select="ptProvinceOther">
            <option value="">Select province...</option>
            @foreach ($provinces as $provinceOption)
                <option value="{{ $provinceOption }}" @selected($comboState('address_province', $provinces) === $provinceOption)>{{ $provinceOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="address_province_other" id="ptProvinceOther" class="form-control mt-2"
               value="{{ old('address_province_other', $isEdit ? $patient->address_province : '') }}"
               placeholder="Specify province..." style="display:none;">
    </div>
</div>

<p class="form-section-label">Emergency Contact</p>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Full Name</label>
        {{-- A bare number was not enough to call someone. --}}
        <input type="text" name="emergency_contact_name" class="form-control" value="{{ $value('emergency_contact_name') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Relationship to Patient</label>
        <select name="emergency_contact_relationship" id="ptRelationship" class="form-select" data-combo-select="ptRelationshipOther">
            <option value="">Select relationship...</option>
            @foreach (['Spouse', 'Parent', 'Child', 'Sibling', 'Guardian', 'Friend', 'Employer'] as $relOption)
                <option value="{{ $relOption }}" @selected($comboState('emergency_contact_relationship', ['Spouse', 'Parent', 'Child', 'Sibling', 'Guardian', 'Friend', 'Employer']) === $relOption)>{{ $relOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="emergency_contact_relationship_other" id="ptRelationshipOther" class="form-control mt-2"
               value="{{ old('emergency_contact_relationship_other', in_array(trim((string) $value('emergency_contact_relationship')), ['Spouse', 'Parent', 'Child', 'Sibling', 'Guardian', 'Friend', 'Employer', ''], true) ? '' : $value('emergency_contact_relationship')) }}"
               placeholder="Specify relationship..." style="display:none;">
    </div>
    <div class="col-md-6">
        <label class="form-label">Mobile Number</label>
        <input type="text" name="emergency_contact" class="form-control" value="{{ $value('emergency_contact') }}">
    </div>
</div>

<p class="form-section-label">Insurance &amp; Primary Care</p>
@php
    // Read through the models rather than adding a second view-data contract to
    // every screen that includes this shared partial (registry + edit modal).
    $insuranceProviderOptions = \App\Models\InsuranceProvider::query()->active()->orderBy('name')->get();
    $insurancePackageOptions = \App\Models\InsurancePackage::query()->active()->with('provider')->orderBy('name')->get();
@endphp
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Primary Care Program</label>
        <input type="text" name="primary_care_program" class="form-control" list="primaryCarePrograms"
               value="{{ $value('primary_care_program') }}" placeholder="e.g. Hypertension">
        <datalist id="primaryCarePrograms">
            @foreach (\App\Models\Patient::PRIMARY_CARE_PROGRAMS as $program)
                <option value="{{ $program }}"></option>
            @endforeach
        </datalist>
        <small class="text-muted">Cohort tag for primary-care reporting. Leave blank for none.</small>
    </div>
    <div class="col-md-6">
        <label class="form-label">Insurance / HMO Provider</label>
        <select name="insurance_provider_id" class="form-select">
            <option value="">Self-pay / no provider</option>
            @foreach ($insuranceProviderOptions as $providerOption)
                <option value="{{ $providerOption->id }}" @selected((string) old('insurance_provider_id', $isEdit ? $patient->insurance_provider_id : '') === (string) $providerOption->id)>
                    {{ $providerOption->name }} ({{ $providerOption->type }})
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Coverage Package</label>
        <select name="insurance_package_id" class="form-select">
            <option value="">No package linked</option>
            @foreach ($insurancePackageOptions as $packageOption)
                <option value="{{ $packageOption->id }}" @selected((string) old('insurance_package_id', $isEdit ? $patient->insurance_package_id : '') === (string) $packageOption->id)>
                    {{ $packageOption->provider?->name ?? 'Provider' }} — {{ $packageOption->name }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Policy / Member Number</label>
        <input type="text" name="policy_no" class="form-control" value="{{ $value('policy_no') }}"
               placeholder="Policy or HMO member number">
    </div>
</div>

<p class="form-section-label">Administrative</p>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">PhilHealth Number</label>
        <input type="text" name="philhealth_no" class="form-control" value="{{ $value('philhealth_no') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">PhilSys Number</label>
        <input type="text" name="philsys_no" class="form-control" value="{{ $value('philsys_no') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Occupation</label>
        <input type="text" name="occupation" class="form-control" value="{{ $value('occupation') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Civil Status</label>
        <select name="marital_status" id="ptCivilStatus" class="form-select" data-combo-select="ptCivilStatusOther">
            <option value="">Select civil status...</option>
            @foreach (['Single', 'Married', 'Widowed', 'Separated', 'Annulled'] as $civilOption)
                <option value="{{ $civilOption }}" @selected($comboState('marital_status', ['Single', 'Married', 'Widowed', 'Separated', 'Annulled']) === $civilOption)>{{ $civilOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="marital_status_other" id="ptCivilStatusOther" class="form-control mt-2"
               value="{{ old('marital_status_other', in_array(trim((string) $value('marital_status')), ['Single', 'Married', 'Widowed', 'Separated', 'Annulled', ''], true) ? '' : $value('marital_status')) }}"
               placeholder="Specify civil status..." style="display:none;">
    </div>
    <div class="col-md-6">
        <label class="form-label">Status <span class="text-danger">*</span></label>
        <select name="status" id="ptStatus" class="form-select" data-combo-select="ptStatusOther" data-required="1" required>
            @foreach (['Inpatient', 'Outpatient', 'Discharged'] as $statusOption)
                <option value="{{ $statusOption }}" @selected(old('status', $value('status', 'Outpatient')) === $statusOption)>{{ $statusOption }}</option>
            @endforeach
            <option value="__other">Other (please specify)</option>
        </select>
        <input type="text" name="status_other" id="ptStatusOther" class="form-control mt-2"
               value="{{ old('status_other', in_array(trim((string) $value('status', 'Outpatient')), ['Inpatient', 'Outpatient', 'Discharged'], true) ? '' : $value('status')) }}"
               placeholder="Specify status..." style="display:none;">
    </div>
</div>