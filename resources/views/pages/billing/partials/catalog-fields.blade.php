@php
    /** @var bool $editMode */
    $editMode = $editMode ?? false;

    /**
     * Both modals render on the same page, so every field needs its own ids.
     * Sc-prefixed ids used to be emitted twice, which makes a document with two
     * copies of every id: labels bind to the first match, so clicking "Code" in
     * the Edit dialog focused the Add dialog's field.
     */
    $idPrefix = $idPrefix ?? 'scAdd';

    /**
     * Every select below carries data-no-tomselect on purpose. Category, unit
     * and department are short fixed lists - nothing here is searchable - and
     * Tom Select is loaded from a CDN. On this page the widget bought nothing
     * in exchange for a rendering that depends on a third-party stylesheet
     * arriving before the arrow has a size.
     */
@endphp

<div class="sc-fields">
    <div class="sc-field">
        <label for="{{ $idPrefix }}Name">Item name <span class="req">*</span></label>
        <input type="text" id="{{ $idPrefix }}Name" name="name" required maxlength="255" value="{{ old('name') }}"
               placeholder="Room &amp; Board / Complete Blood Count / Paracetamol 500mg">
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Code">Code <span class="req">*</span></label>
        <input type="text" id="{{ $idPrefix }}Code" name="code" required maxlength="60"
               @disabled($editMode)
               value="{{ old('code') }}" placeholder="ROOM-SURGERY">
        @if ($editMode)
            <small class="sc-hint">Fixed once created — finalized bills point at it.</small>
        @else
            <small class="sc-hint">Letters, numbers, dots, dashes. Unique.</small>
        @endif
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Category">Category <span class="req">*</span></label>
        <select id="{{ $idPrefix }}Category" name="category" required data-no-tomselect>
            @foreach (\App\Models\ServiceCatalog::CATEGORIES as $category)
                <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
            @endforeach
        </select>
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Unit">Unit <span class="req">*</span></label>
        <select id="{{ $idPrefix }}Unit" name="unit" required data-no-tomselect>
            @foreach (\App\Models\ServiceCatalog::UNITS as $unit)
                <option value="{{ $unit }}" @selected(old('unit') === $unit)>{{ $unit }}</option>
            @endforeach
        </select>
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Department">Department</label>
        <select id="{{ $idPrefix }}Department" name="department" data-no-tomselect>
            <option value="">All departments (catch-all)</option>
            @foreach ($departments ?? [] as $department)
                <option value="{{ $department }}" @selected(old('department') === $department)>{{ $department }}</option>
            @endforeach
        </select>
        <small class="sc-hint">Leave as catch-all unless this rate is department-specific.</small>
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Price">Price (PHP) <span class="req">*</span></label>
        <input type="number" id="{{ $idPrefix }}Price" name="price" required step="0.01" min="0" max="99999999"
               value="{{ old('price') }}">
        <small class="sc-hint">VAT is added on top at invoice time, per the tax setting.</small>
    </div>

    <div class="sc-field">
        <label for="{{ $idPrefix }}Sort">Sort</label>
        <input type="number" id="{{ $idPrefix }}Sort" name="sort" min="0" max="9999" value="{{ old('sort', 0) }}">
        <small class="sc-hint">Higher sorts first when two rows both match a lookup.</small>
    </div>
</div>