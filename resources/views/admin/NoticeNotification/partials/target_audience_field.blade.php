{{--
    Target Audience: one selectable card per audience, shared by the create + edit forms.
    Checkboxes, because a notice may go to Officer Trainees and Staff/Faculty at once;
    audience_scripts ticks the saved / old() choice on load and keeps "All" on its own.
--}}
@php
// [icon, title, hint] per stored value. Titles match the audience panels' headings;
// the value posted and saved stays the TARGETS string.
$targetCards = [
    'Office trainee' => ['bi-people-fill', 'Officer Trainees', 'Courses, groups or named OTs'],
    'Staff/Faculty'  => ['bi-person-badge-fill', 'Staff / Faculty', 'Departments or named staff'],
    'All'            => ['bi-globe2', 'All', 'Everyone who signs in'],
];
@endphp
<div class="col-12">
    <fieldset id="targetAudience" aria-describedby="target_audience_help @error('target_audience') target_audience_error @enderror">
        <legend class="ds-form-label float-none">Send this notice to <span class="ds-req" aria-hidden="true">*</span></legend>
        <div class="row g-2">
            @foreach($target as $t)
            <div class="col-md-4">
                <div class="audience-target-wrap">
                    <input class="form-check-input audience-target-input @error('target_audience') is-invalid @enderror" type="checkbox"
                        name="target_audience[]" value="{{ $t }}" id="targetAudience{{ $loop->index }}">
                    <label class="audience-target" for="targetAudience{{ $loop->index }}">
                        <span class="audience-target-icon" aria-hidden="true"><i class="bi {{ $targetCards[$t][0] ?? 'bi-people' }}"></i></span>
                        <span>
                            <span class="audience-target-title">{{ $targetCards[$t][1] ?? $t }}</span>
                            <span class="audience-target-desc">{{ $targetCards[$t][2] ?? '' }}</span>
                        </span>
                    </label>
                </div>
            </div>
            @endforeach
        </div>
        <div id="target_audience_help" class="ds-form-help mt-2">Select one or both groups. "All" means everyone and cannot be combined.</div>
    </fieldset>
    @error('target_audience')
    <div id="target_audience_error" class="ds-field-error" role="alert">{{ $message }}</div>
    @enderror
</div>
