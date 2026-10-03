@php
    /** @var bool $editMode */
    $editMode = $editMode ?? false;
@endphp

<div class="sc-fields">
    <div class="sc-field">
        <label for="scName">Item name <span class="req">*</span></label>
        <input type="text" id="scName" name="name" required maxlength="255" value="{{ old('name') }}"
               placeholder="Room &amp; Board / Complete Blood Count / Paracetamol 500mg">
    </div>

    <div class="sc-field">
        <label for="scCode">Code <span class="req">*</span></label>
        <input type="text" id="scCode" name="code" required maxlength="60"
               @disabled($editMode)
               value="{{ old('code') }}" placeholder="ROOM-SURGERY">
        @if ($editMode)
            <small class="sc-hint">Fixed once created — finalized bills point at it.</small>
        @else
            <small class="sc-hint">Letters, numbers, dots, dashes. Unique.</small>
        @endif
    </div>

    <div class="sc-field">
        <label for="scCategory">Category <span class="req">*</span></label>
        <select id="scCategory" name="category" required>
            @foreach (\App\Models\ServiceCatalog::CATEGORIES as $category)
                <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
            @endforeach
        </select>
    </div>

    <div class="sc-field">
        <label for="scUnit">Unit <span class="req">*</span></label>
        <select id="scUnit" name="unit" required>
            @foreach (\App\Models\ServiceCatalog::UNITS as $unit)
                <option value="{{ $unit }}" @selected(old('unit') === $unit)>{{ $unit }}</option>
            @endforeach
        </select>
    </div>

    <div class="sc-field">
        <label for="scDepartment">Department</label>
        <select id="scDepartment" name="department">
            <option value="">All departments (catch-all)</option>
            @foreach ($departments ?? [] as $department)
                <option value="{{ $department }}" @selected(old('department') === $department)>{{ $department }}</option>
            @endforeach
        </select>
        <small class="sc-hint">Leave as catch-all unless this rate is department-specific.</small>
    </div>

    <div class="sc-field">
        <label for="scPrice">Price (PHP) <span class="req">*</span></label>
        <input type="number" id="scPrice" name="price" required step="0.01" min="0" max="99999999"
               value="{{ old('price') }}">
        <small class="sc-hint">VAT is added on top at invoice time, per the tax setting.</small>
    </div>

    <div class="sc-field">
        <label for="scSort">Sort</label>
        <input type="number" id="scSort" name="sort" min="0" max="9999" value="{{ old('sort', 0) }}">
        <small class="sc-hint">Higher sorts first when two rows both match a lookup.</small>
    </div>
</div>