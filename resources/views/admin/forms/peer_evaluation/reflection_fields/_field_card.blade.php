{{-- One reflection question's settings. Add repeats this card, Edit shows one.

     Every control carries data-name; the page script turns that into the real
     name (fields[2][options][] for Add, options[] for Edit) in syncFieldCards(),
     so a card never knows its own position.

     Props: $repeat (bool) - inside the Add repeater --}}
<div class="prf-field-card" data-repeat="{{ $repeat ? 1 : 0 }}">
    @if ($repeat)
        <div class="d-flex align-items-center justify-content-between mb-2">
            <h6 class="prf-card-title mb-0">Field <span class="prf-card-no">1</span></h6>
            <div class="d-flex gap-3">
                <button type="button" class="btn btn-link p-0 prf-card-link prf-duplicate">Duplicate</button>
                <button type="button" class="btn btn-link p-0 prf-card-link prf-card-link--danger prf-remove">Delete</button>
            </div>
        </div>
    @endif

    <div class="pe-field mb-3">
        <label class="d-block mb-0">
            <span class="pe-form-label">Field Name / Question<span class="pe-req">*</span></span>
            <input type="text" class="form-control pe-control prf-label" data-name="field_label"
                   placeholder="eg. Presentation Skills" maxlength="255" required>
        </label>
        <div class="pe-error"></div>
    </div>

    <fieldset class="pe-field mb-3">
        <legend class="pe-form-label">Response type<span class="pe-req">*</span></legend>
        <div class="prf-types">
            @foreach ([
                ['text', 'bi-text-left', 'bi-text-left'],
                ['radio', 'bi-circle', 'bi-record-circle'],
                ['checkbox', 'bi-square', 'bi-check-square'],
            ] as [$type, $icon, $iconOn])
                <label class="prf-type">
                    <input type="radio" class="visually-hidden" data-name="response_type" value="{{ $type }}" @checked($type === 'text')>
                    <i class="bi {{ $icon }} prf-type__off" aria-hidden="true"></i>
                    <i class="bi {{ $iconOn }} prf-type__on" aria-hidden="true"></i>
                    <span>{{ \App\Support\PeerReflectionType::LABELS[$type] }}</span>
                </label>
            @endforeach
        </div>
        <div class="pe-error"></div>
    </fieldset>

    <div class="pe-field mb-3" data-for="radio checkbox">
        <span class="pe-form-label">Options<span class="pe-req">*</span></span>
        <div class="prf-options">
            <div class="prf-option d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-circle prf-option__mark" aria-hidden="true"></i>
                <input type="text" class="form-control pe-control" data-name="options" data-list="1"
                       maxlength="150" placeholder="Option" aria-label="Option">
                <button type="button" class="pec-card-btn pec-card-btn--remove prf-option-remove" aria-label="Remove this option">
                    <i class="bi bi-dash-lg" aria-hidden="true"></i>
                </button>
            </div>
        </div>
        <div class="pe-error"></div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <button type="button" class="btn btn-link p-0 prf-card-link prf-option-add">+ Add option</button>
            <span class="pe-form-hint mt-0 ms-2">Quick fill:</span>
            @foreach (['Good|Better|Best', 'Good|Okay|Best', 'Yes|No', '1|2|3|4|5'] as $set)
                <button type="button" class="prf-quick" data-set="{{ $set }}">{{ $set === '1|2|3|4|5' ? '1–5' : str_replace('|', ' · ', $set) }}</button>
            @endforeach
        </div>
    </div>

    <div class="row g-3 mb-3" data-for="checkbox">
        @foreach (['min_select' => 'Minimum selections', 'max_select' => 'Maximum selections'] as $name => $label)
            <div class="col-6 pe-field">
                <label class="d-block mb-0">
                    <span class="pe-form-label">{{ $label }}</span>
                    <input type="number" class="form-control pe-control" data-name="{{ $name }}" min="1" max="20" placeholder="No limit">
                </label>
                <div class="pe-error"></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3" data-for="text">
        <div class="col-8 pe-field">
            <label class="d-block mb-0">
                <span class="pe-form-label">Placeholder</span>
                <input type="text" class="form-control pe-control" data-name="placeholder" maxlength="255" placeholder="Write your thoughts here">
            </label>
            <div class="pe-error"></div>
        </div>
        <div class="col-4 pe-field">
            <label class="d-block mb-0">
                <span class="pe-form-label">Maximum characters</span>
                <input type="number" class="form-control pe-control" data-name="max_chars" min="10" max="5000" placeholder="5000">
            </label>
            <div class="pe-error"></div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-4">
        <label class="d-inline-flex align-items-center gap-2 prf-check">
            <input type="checkbox" class="form-check-input m-0" data-name="is_required" value="1"> Required
        </label>
        <label class="d-inline-flex align-items-center gap-2 prf-check" data-for="radio checkbox">
            <input type="checkbox" class="form-check-input m-0" data-name="allow_other" value="1"> Add “Other” with a text box
        </label>
    </div>
</div>
