@php
    /** @var \App\Models\InsurancePackage|null $package */
    /** @var string $prefix */
    $value = fn (string $field, $default = null) => old($field, $package?->{$field} ?? $default);
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="{{ $prefix }}Provider">Insurance provider <span class="text-danger">*</span></label>
        <select id="{{ $prefix }}Provider" name="insurance_provider_id" class="form-select" required>
            <option value="">Select provider...</option>
            @foreach ($providers as $provider)
                <option value="{{ $provider->id }}" @selected((string) $value('insurance_provider_id') === (string) $provider->id)>
                    {{ $provider->name }}{{ $provider->active ? '' : ' (inactive)' }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="{{ $prefix }}Code">Package code <span class="text-danger">*</span></label>
        <input type="text" id="{{ $prefix }}Code" name="code" class="form-control" required maxlength="40"
               value="{{ $value('code') }}" placeholder="MAX-BASIC">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="{{ $prefix }}CoverageType">Claim coverage <span class="text-danger">*</span></label>
        <select id="{{ $prefix }}CoverageType" name="coverage_type" class="form-select" required>
            @foreach (\App\Models\InsurancePackage::COVERAGE_TYPES as $coverageType)
                <option value="{{ $coverageType }}" @selected($value('coverage_type', 'Both') === $coverageType)>{{ $coverageType }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12">
        <label class="form-label" for="{{ $prefix }}Name">Package name <span class="text-danger">*</span></label>
        <input type="text" id="{{ $prefix }}Name" name="name" class="form-control" required maxlength="255"
               value="{{ $value('name') }}" placeholder="Maxicare Basic Inpatient Plan">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}Coverage">Coverage (%) <span class="text-danger">*</span></label>
        <input type="number" id="{{ $prefix }}Coverage" name="coverage_percentage" class="form-control" required
               min="0" max="100" step="0.01" value="{{ $value('coverage_percentage', 100) }}">
        <div class="form-text">Share of the eligible bill the insurer pays.</div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}Deductible">Deductible (PHP)</label>
        <input type="number" id="{{ $prefix }}Deductible" name="deductible" class="form-control"
               min="0" step="0.01" value="{{ $value('deductible', 0) }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}Copay">Copay (%)</label>
        <input type="number" id="{{ $prefix }}Copay" name="copay_percentage" class="form-control"
               min="0" max="100" step="0.01" value="{{ $value('copay_percentage', 0) }}">
        <div class="form-text">Patient share withheld after the insurer's percentage.</div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}AnnualLimit">Annual limit (PHP)</label>
        <input type="number" id="{{ $prefix }}AnnualLimit" name="annual_limit" class="form-control"
               min="0" step="0.01" value="{{ $value('annual_limit') }}" placeholder="Leave blank for no limit">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}RoomLimit">Room &amp; board limit (PHP/day)</label>
        <input type="number" id="{{ $prefix }}RoomLimit" name="room_limit" class="form-control"
               min="0" step="0.01" value="{{ $value('room_limit') }}" placeholder="Leave blank for no limit">
    </div>
    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check mb-2">
            <input type="hidden" name="primary_care_required" value="0">
            <input class="form-check-input" type="checkbox" value="1" id="{{ $prefix }}PrimaryCare"
                   name="primary_care_required" @checked((bool) $value('primary_care_required', false))>
            <label class="form-check-label" for="{{ $prefix }}PrimaryCare">
                Primary-care programme required
            </label>
        </div>
    </div>
    <div class="col-12">
        <label class="form-label" for="{{ $prefix }}Notes">Notes</label>
        <textarea id="{{ $prefix }}Notes" name="notes" class="form-control" rows="2" maxlength="2000">{{ $value('notes') }}</textarea>
    </div>
</div>
