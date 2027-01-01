{{-- One reflection question, as an OT answers it. Shared by the OT form and the
     admin's Form Preview so the two cannot differ.

     Props: $field, $answer (stored text or null), $disabled (preview) --}}
@php
    $disabled = $disabled ?? false;
    $type = $field->response_type ?? \App\Support\PeerReflectionType::TEXT;
    $inputId = 'reflection_' . $field->id;
    $parsed = \App\Support\PeerReflectionType::parse($field, $answer ?? null);
    $isChoice = $type !== \App\Support\PeerReflectionType::TEXT;
@endphp
<div class="pe-field pe-reflection mb-3" data-label="{{ $field->field_label }}"
     data-required="{{ ($field->is_required ?? false) ? 1 : 0 }}"
     data-min="{{ $field->min_select ?? '' }}"
     data-max="{{ $type === \App\Support\PeerReflectionType::CHECKBOX ? ($field->max_select ?? '') : '' }}"
     @if ($isChoice) role="{{ $type === 'radio' ? 'radiogroup' : 'group' }}" aria-labelledby="{{ $inputId }}_label" @endif>
    <div class="mb-2">
        @if ($isChoice)
            <span class="pe-form-label mb-0" id="{{ $inputId }}_label">{{ $field->field_label }}@if ($field->is_required ?? false)<span class="pe-req">*</span>@endif</span>
        @else
            <label class="pe-form-label mb-0" for="{{ $inputId }}">{{ $field->field_label }}@if ($field->is_required ?? false)<span class="pe-req">*</span>@endif</label>
        @endif
        @if ($hint = \App\Support\PeerReflectionType::hint($field))
            <div class="pe-form-hint">{{ $hint }}</div>
        @endif
    </div>

    @if ($isChoice)
        <div class="pe-choices">
            @foreach (\App\Support\PeerReflectionType::options($field) as $i => $option)
                <label class="pe-choice">
                    <input type="{{ $type }}" class="form-check-input m-0"
                           name="reflections[{{ $field->id }}]{{ $type === 'checkbox' ? '[]' : '' }}"
                           value="{{ $option }}" @checked(in_array($option, $parsed['picked'], true)) @disabled($disabled)>
                    <span>{{ $option }}</span>
                </label>
            @endforeach
            @if ($field->allow_other ?? false)
                <label class="pe-choice">
                    <input type="{{ $type }}" class="form-check-input m-0 pe-choice-other"
                           name="reflections[{{ $field->id }}]{{ $type === 'checkbox' ? '[]' : '' }}"
                           value="{{ \App\Support\PeerReflectionType::OTHER }}" @checked($parsed['other'] !== '') @disabled($disabled)>
                    <span>Other</span>
                </label>
                <input type="text" class="form-control pe-control pe-choice-other-text" maxlength="255"
                       name="reflection_other[{{ $field->id }}]" value="{{ $parsed['other'] }}"
                       placeholder="Please specify" aria-label="Other answer for {{ $field->field_label }}" @disabled($disabled)>
            @endif
        </div>
    @else
        <textarea class="form-control pe-control" id="{{ $inputId }}" name="reflections[{{ $field->id }}]" rows="3"
                  maxlength="{{ \App\Support\PeerReflectionType::maxChars($field) }}"
                  placeholder="{{ ($field->placeholder ?? null) ?: 'Write your thoughts here' }}" @disabled($disabled)>{{ $answer ?? '' }}</textarea>
    @endif
    <div class="pe-error"></div>
</div>
