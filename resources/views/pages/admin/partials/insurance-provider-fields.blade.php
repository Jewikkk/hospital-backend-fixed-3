@php
    /** @var \App\Models\InsuranceProvider|null $provider */
    /** @var string $prefix */
    $value = fn (string $field, $default = null) => old($field, $provider?->{$field} ?? $default);
@endphp

<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label" for="{{ $prefix }}Code">Code <span class="text-danger">*</span></label>
        <input type="text" id="{{ $prefix }}Code" name="code" class="form-control" required maxlength="40"
               value="{{ $value('code') }}" placeholder="MAXICARE">
        <div class="form-text">Letters, numbers, dots, dashes. Unique.</div>
    </div>
    <div class="col-md-8">
        <label class="form-label" for="{{ $prefix }}Name">Provider name <span class="text-danger">*</span></label>
        <input type="text" id="{{ $prefix }}Name" name="name" class="form-control" required maxlength="255"
               value="{{ $value('name') }}" placeholder="Maxicare Healthcare Corporation">
    </div>
    <div class="col-md-6">
        <label class="form-label" for="{{ $prefix }}Type">Type <span class="text-danger">*</span></label>
        <select id="{{ $prefix }}Type" name="type" class="form-select" required>
            @foreach (\App\Models\InsuranceProvider::TYPES as $type)
                <option value="{{ $type }}" @selected($value('type', 'HMO') === $type)>{{ $type }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="{{ $prefix }}ContactPerson">Contact person</label>
        <input type="text" id="{{ $prefix }}ContactPerson" name="contact_person" class="form-control" maxlength="255"
               value="{{ $value('contact_person') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label" for="{{ $prefix }}ContactNumber">Contact number</label>
        <input type="text" id="{{ $prefix }}ContactNumber" name="contact_number" class="form-control" maxlength="40"
               value="{{ $value('contact_number') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label" for="{{ $prefix }}Email">Email</label>
        <input type="email" id="{{ $prefix }}Email" name="email" class="form-control" maxlength="255"
               value="{{ $value('email') }}">
    </div>
    <div class="col-12">
        <label class="form-label" for="{{ $prefix }}Address">Address</label>
        <input type="text" id="{{ $prefix }}Address" name="address" class="form-control" maxlength="255"
               value="{{ $value('address') }}">
    </div>
    <div class="col-12">
        <label class="form-label" for="{{ $prefix }}Notes">Notes</label>
        <textarea id="{{ $prefix }}Notes" name="notes" class="form-control" rows="2" maxlength="2000">{{ $value('notes') }}</textarea>
    </div>
</div>
