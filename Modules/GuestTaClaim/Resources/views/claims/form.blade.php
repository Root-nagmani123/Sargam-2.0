@extends('admin.layouts.master')
@section('title', $claim ? 'Edit claim' : 'Claim form')
@section('page_title', $claim ? 'Edit claim' : 'Claim form')
@section('page_subtitle', $claim ? 'Edit claim' : 'Claim form')
@include('guesttaclaim::partials.style')
@section('content')
@php
    $fmt = \Modules\GuestTaClaim\Support\Format::class;
    $rates = config('guest-ta-claim.honorarium_rates');
    $manual = $manual ?? false;
    $sessionReturnFilters = $returnFilters ?? [];
    if (! $manual && ! $sessionReturnFilters) {
        $sessionReturnFilters = [
            'course_id' => $course['id'],
            'from' => $prepare['period_from'],
            'to' => $prepare['period_to'],
        ];
    }
    $v = fn ($k) => old($k, $values[$k] ?? '');
    $rows = old('sessions', $sessions);
    $travelRows = old('travelling_allowances', $travelAllowances ?? []);
    $travelRows = array_filter(is_array($travelRows) ? $travelRows : [], 'is_array');
    $nextTravelIndex = $travelRows ? max(array_map('intval', array_keys($travelRows))) + 1 : 1;
    $hasTravelData = collect($travelRows)->contains(fn ($row) => collect($row)->contains(fn ($value) => $value !== null && $value !== '' && $value !== 0 && $value !== '0'));
    $legacyFare = $claim && $claim->travellingAllowances->isEmpty() ? (float) $claim->travel_fare : 0;
    $legacyAccommodation = $claim && $claim->travellingAllowances->isEmpty() ? (float) $claim->local_conveyance : 0;
    $travelFare = $hasTravelData ? (float) collect($travelRows)->sum(fn ($row) => (float) ($row['fare_admissible'] ?? 0)) : $legacyFare;
    $accommodation = $hasTravelData ? (float) collect($travelRows)->sum(fn ($row) => (float) ($row['accommodation'] ?? 0)) : $legacyAccommodation;
    $daDays = (int) $v('da_journey_days') + (int) $v('da_stay_days');
    $taken = collect($rows)->where('status', 'taken')->count();
    $calc = [
        'sessions_taken' => $taken, 'honorarium_rate' => $v('honorarium_rate'), 'honorarium_amount' => $taken * (float) $v('honorarium_rate'),
        'travel_fare' => $travelFare, 'local_conveyance' => $accommodation, 'da_days' => $daDays, 'da_rate' => $v('da_rate'),
        'da_percentage' => $v('da_percentage') ?: 100,
        'da_amount' => $daDays * (float) $v('da_rate') * ((int) ($v('da_percentage') ?: 100) / 100),
    ];
    $calc['total_amount'] = $calc['honorarium_amount'] + $travelFare + $accommodation + $calc['da_amount'];
    $back = $claim ? ($returnTo ?? route('guest-ta-claim.claims.show', $claim)) : ($manual
        ? route('guest-ta-claim.claims.create')
        : route('guest-ta-claim.claims.create', ['course_id' => $course['id'], 'from' => $prepare['period_from'], 'to' => $prepare['period_to']]));
@endphp
<div class="container-fluid profile-page">
    @include('guesttaclaim::partials.page-head', ['title' => $claim ? 'Edit claim '.$claim->claim_no : 'Claim form', 'crumb' => 'Claim form', 'back' => $back])
@include('guesttaclaim::partials.flash')

    <form method="POST" id="gtcClaimForm" enctype="multipart/form-data"
        @if ($manual && ! $claim) data-manual-phone-lookup-url="{{ route('guest-ta-claim.claims.manual.speaker-lookup') }}" @endif
        action="{{ $claim ? route('guest-ta-claim.claims.update', $claim) : route('guest-ta-claim.claims.store') }}" class="gtc-card {{ $manual ? 'gtc-manual-claim-form' : '' }}">
        @csrf
        @if ($claim) @method('PUT') @endif
        @if ($manual)
            <input type="hidden" name="manual_claim" value="1">
        @endif
        @foreach (($returnFilters ?? []) as $key => $value)
            <input type="hidden" name="return_{{ $key }}" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="sessions_confirmed" value="{{ $sessionsConfirmed ? '1' : '0' }}">
        @unless ($claim)
            <input type="hidden" name="course_id" value="{{ $course['id'] }}">
            <input type="hidden" name="faculty_id" value="{{ $faculty['id'] }}">
            @unless ($manual)
                <input type="hidden" name="period_from" value="{{ $prepare['period_from'] }}">
                <input type="hidden" name="period_to" value="{{ $prepare['period_to'] }}">
            @endunless
        @endunless

        <div class="d-flex align-items-center gap-3">
            @unless ($manual)
                <span class="gtc-avatar">{{ $fmt::initials($faculty['name']) }}</span>
            @endunless
            <div>
                @if ($manual)
                    <h2 class="mb-2">{{ $claim ? 'Edit manual session record' : 'Create session record' }}</h2>
                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <label class="form-label req" for="manual_faculty_name">Guest speaker name</label>
                            <input class="form-control" id="manual_faculty_name" name="manual_faculty_name" value="{{ $v('manual_faculty_name') }}" maxlength="255" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label req" for="manual_faculty_phone">Phone number</label>
                            <input type="tel" inputmode="numeric" pattern="[6-9][0-9]{9}" class="form-control" id="manual_faculty_phone" name="manual_faculty_phone" value="{{ $v('manual_faculty_phone') }}" maxlength="10" minlength="10" required>
                            <div class="form-text">Enter a valid 10-digit mobile number</div>
                            @error('manual_faculty_phone')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="alert alert-danger d-none mt-2 mb-0" role="alert" data-manual-phone-error></div>
                    <input type="hidden" name="manual_speaker_key" value="{{ old('manual_speaker_key', $manualSpeakerKey ?? '') }}">
                    <input type="hidden" name="manual_speaker_mode" value="{{ old('manual_speaker_mode', 'phone') }}">
                @else
                    <h2 class="mb-0">{{ $faculty['name'] }}</h2><p class="gtc-sub">{{ collect([$faculty['designation'] ?? null, $faculty['organisation'] ?? null])->filter()->join(', ') }}</p>
                @endif
            </div>
        </div>
        <div class="gtc-kv gtc-section {{ $manual ? 'gtc-manual-details' : '' }}">
            @if ($manual)
                <div>
                    <label class="form-label req" for="manual_course_id">Course</label>
                    <select class="form-select" id="manual_course_id" name="manual_course_id" required>
                        <option value="">Select active course</option>
                        @foreach ($courses as $manualCourse)
                            <option value="{{ $manualCourse['id'] }}" {{ (string) $v('manual_course_id') === (string) $manualCourse['id'] ? 'selected' : '' }}>{{ $manualCourse['name'] }}</option>
                        @endforeach
                    </select>
                    @error('manual_course_id')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div><label class="form-label req" for="period_from">Period from</label><input type="date" class="form-control" id="period_from" name="period_from" value="{{ $v('period_from') }}" required></div>
                <div><label class="form-label req" for="period_to">Period to</label><input type="date" class="form-control" id="period_to" name="period_to" value="{{ $v('period_to') }}" required></div>
                <div><label class="form-label" for="manual_faculty_designation">Designation</label><input class="form-control" id="manual_faculty_designation" name="manual_faculty_designation" value="{{ $v('manual_faculty_designation') }}" maxlength="255"></div>
                <div><label class="form-label" for="manual_faculty_organisation">Organisation</label><input class="form-control" id="manual_faculty_organisation" name="manual_faculty_organisation" value="{{ $v('manual_faculty_organisation') }}" maxlength="255"></div>
                <div><label class="form-label" for="manual_faculty_city">Home station</label><input class="form-control" id="manual_faculty_city" name="manual_faculty_city" value="{{ $v('manual_faculty_city') }}" maxlength="120"></div>
                <div>
                    <label class="form-label" for="manual_faculty_email">Email</label>
                    <input type="email" class="form-control" id="manual_faculty_email" name="manual_faculty_email" value="{{ $v('manual_faculty_email') }}" maxlength="254">
                    @error('manual_faculty_email')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
            @else
                <div><span>Course</span><b>{{ $course['name'] }}</b></div>
                <div><span>Period</span><b>{{ $fmt::date($prepare['period_from']) }} to {{ $fmt::date($prepare['period_to']) }}</b></div>
                <div><span>Home station</span><b>{{ $faculty['city'] ?? '' }}</b></div>
            @endif
        </div>

        <div class="gtc-section">
            <h2>Sessions</h2>
            <p class="gtc-sub">Cancelled sessions are not counted for honorarium.</p>
            @if ($manual)
                <div id="gtcManualSessions" class="table-responsive" data-next-index="{{ count($rows) }}">
                    @foreach ($rows as $i => $s)
                        <div class="gtc-manual-session border rounded p-3 mb-2" data-manual-session>
                            <input type="hidden" name="sessions[{{ $i }}][source_session_id]" value="">
                            <input type="hidden" name="sessions[{{ $i }}][status]" value="taken" data-field="status">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-2"><label class="form-label req">Date</label><input type="date" class="form-control" name="sessions[{{ $i }}][session_date]" value="{{ $s['session_date'] ?? '' }}" required></div>
                                <div class="col-6 col-md-2"><label class="form-label req">Start</label><input type="time" class="form-control" name="sessions[{{ $i }}][start_time]" value="{{ $s['start_time'] ?? '' }}" required></div>
                                <div class="col-6 col-md-2"><label class="form-label req">End</label><input type="time" class="form-control" name="sessions[{{ $i }}][end_time]" value="{{ $s['end_time'] ?? '' }}" required></div>
                                <div class="col-12 col-md-3"><label class="form-label req">Topic</label><input class="form-control" name="sessions[{{ $i }}][topic]" value="{{ $s['topic'] ?? '' }}" maxlength="255" required></div>
                                <div class="col-8 col-md-2"><label class="form-label">Venue</label><input class="form-control" name="sessions[{{ $i }}][venue]" value="{{ $s['venue'] ?? '' }}" maxlength="120"></div>
                                <div class="col-4 col-md-1"><button type="button" class="btn btn-outline-danger w-100" data-remove-manual-session aria-label="Remove session">&times;</button></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="gtcManualSessionTemplate">
                    <div class="gtc-manual-session border rounded p-3 mb-2" data-manual-session>
                        <input type="hidden" name="sessions[__INDEX__][source_session_id]" value="">
                        <input type="hidden" name="sessions[__INDEX__][status]" value="taken" data-field="status">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-2"><label class="form-label req">Date</label><input type="date" class="form-control" name="sessions[__INDEX__][session_date]" required></div>
                            <div class="col-6 col-md-2"><label class="form-label req">Start</label><input type="time" class="form-control" name="sessions[__INDEX__][start_time]" required></div>
                            <div class="col-6 col-md-2"><label class="form-label req">End</label><input type="time" class="form-control" name="sessions[__INDEX__][end_time]" required></div>
                            <div class="col-12 col-md-3"><label class="form-label req">Topic</label><input class="form-control" name="sessions[__INDEX__][topic]" maxlength="255" required></div>
                            <div class="col-8 col-md-2"><label class="form-label">Venue</label><input class="form-control" name="sessions[__INDEX__][venue]" maxlength="120"></div>
                            <div class="col-4 col-md-1"><button type="button" class="btn btn-outline-danger w-100" data-remove-manual-session aria-label="Remove session">&times;</button></div>
                        </div>
                    </div>
                </template>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-add-manual-session>Add another session</button>
            @else
                @include('guesttaclaim::partials.sessions-table', [
                    'sessions' => $rows,
                    'editable' => Gate::allows('gtc.claim.edit'),
                    'prefix' => 'sessions',
                    'returnFilters' => $sessionReturnFilters,
                ])
            @endif
        </div>

        <div class="gtc-section">
            <h2>Guest speaker details and allowances</h2>
            <div class="row g-3 mt-1">
                <div class="col-md-6"><span class="form-label d-block">1. Name of the Guest Speaker</span><strong @if ($manual) data-manual-preview="speaker-name" @endif>{{ $manual ? $v('manual_faculty_name') : $faculty['name'] }}</strong></div>
                <div class="col-md-6"><span class="form-label d-block">2. Designation</span><strong @if ($manual) data-manual-preview="designation" @endif>{{ $manual ? $v('manual_faculty_designation') : ($faculty['designation'] ?? '') }}</strong></div>
                <div class="col-md-6">
                    <label class="form-label" for="faculty_official_address">3. Official Address</label>
                    <textarea class="form-control" id="faculty_official_address" name="faculty_official_address" rows="2" maxlength="2000">{{ $v('faculty_official_address') }}</textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="basic_pay">4. Basic Pay (if in government service) (₹)</label>
                    <input type="number" min="0" step="0.01" class="form-control" id="basic_pay" name="basic_pay" value="{{ $v('basic_pay') }}">
                </div>
                <div class="col-md-6"><span class="form-label d-block">5. Course for which invited</span><strong @if ($manual) data-manual-preview="course-name" @endif>{{ $manual ? 'Select a course' : $course['name'] }}</strong></div>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-12"><h3 class="h5 mb-0">Bank details</h3></div>
                @foreach (['bank_name' => 'Bank name', 'account_no' => 'Account number', 'ifsc_code' => 'IFSC code', 'pan_no' => 'PAN number'] as $field => $label)
                    <div class="col-md-3">
                        @can('gtc.claim.forward')
                            <label class="form-label {{ $manual && $field !== 'pan_no' ? 'req' : '' }}" for="{{ $field }}">{{ $label }}</label>
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $v($field)) }}" maxlength="{{ $field === 'bank_name' ? 200 : ($field === 'account_no' ? 100 : 20) }}" {{ $manual && $field !== 'pan_no' ? 'required' : '' }}>
                        @else
                            <span class="form-label d-block">{{ $label }}</span><strong>{{ $v($field) ?: 'Not provided' }}</strong>
                        @endif
                    </div>
                @endforeach
                @can('gtc.claim.forward')
                    <div class="col-12"><small class="text-muted">Changes are saved to this claim and to Faculty Master for existing faculty.</small></div>
                @else
                    <div class="col-12"><small class="text-muted">Users with permission to forward claims can update bank details here.</small></div>
                @endcan
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-3 col-sm-6">
                    <label class="form-label req" for="faculty_category">Faculty category</label>
                    <select class="form-select" id="faculty_category" name="faculty_category" required>
                        @foreach ($rates as $cat => $rate)
                            <option value="{{ $cat }}" data-rate="{{ $rate }}" {{ ($v('faculty_category') === $cat) ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 col-sm-6 d-none" data-category-other-wrap>
                    <label class="form-label req" for="faculty_category_other">Specify other category</label>
                    <input type="text" class="form-control" id="faculty_category_other" name="faculty_category_other" maxlength="64" value="{{ $v('faculty_category_other') }}" data-category-other>
                </div>
                <div class="col-md-3 col-sm-6"><label class="form-label req" for="honorarium_rate">Honorarium per session (₹)</label>
                    <input type="number" min="0" step="0.01" class="form-control" id="honorarium_rate" name="honorarium_rate" value="{{ $v('honorarium_rate') }}" required></div>
            </div>
            <div class="gtc-section">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div><h3 class="h5 mb-1">A. Travelling Allowance</h3><p class="gtc-sub mb-0">Enter each journey in its own section below.</p></div>
                    <button type="button" class="btn btn-outline-primary btn-sm" data-gtc-add-travel-row>Add journey</button>
                </div>
                <div id="gtcTravelRows" class="gtc-travel-list mt-3" data-next-index="{{ $nextTravelIndex }}">
                    @forelse ($travelRows as $i => $travelRow)
                        @include('guesttaclaim::claims._travelling-allowance-row', ['index' => $i, 'row' => $travelRow])
                    @empty
                        @include('guesttaclaim::claims._travelling-allowance-row', ['index' => 0, 'row' => []])
                    @endforelse
                </div>
                <template id="gtcTravelRowTemplate">
                    @include('guesttaclaim::claims._travelling-allowance-row', ['index' => '__INDEX__', 'row' => []])
                </template>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-12"><h3 class="h5 mb-0">Journey declarations</h3></div>
                <div class="col-md-4"><label class="form-label" for="admissible_journey_numbers">Journey serial numbers performed by admissible mode/class</label>
                    <input class="form-control" id="admissible_journey_numbers" name="admissible_journey_numbers" maxlength="500" value="{{ $v('admissible_journey_numbers') }}"></div>
                <div class="col-md-4"><label class="form-label" for="higher_class_journey_numbers">Journey serial numbers performed by a higher mode/class</label>
                    <input class="form-control" id="higher_class_journey_numbers" name="higher_class_journey_numbers" maxlength="500" value="{{ $v('higher_class_journey_numbers') }}"></div>
                <div class="col-md-4"><label class="form-label" for="higher_class_reimbursement_basis">Reimbursement for higher-class journeys</label>
                    <select class="form-select" id="higher_class_reimbursement_basis" name="higher_class_reimbursement_basis">
                        <option value="">Select</option>
                        <option value="admissible_rate" {{ $v('higher_class_reimbursement_basis') === 'admissible_rate' ? 'selected' : '' }}>Pay at admissible rate</option>
                        <option value="actual_fare_public_interest" {{ $v('higher_class_reimbursement_basis') === 'actual_fare_public_interest' ? 'selected' : '' }}>Reimburse actual fare (essential/public interest)</option>
                    </select></div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-12"><h3 class="h5 mb-0">B. Dearness Allowance</h3></div>
                <div class="col-md-3 col-sm-6"><label class="form-label" for="da_journey_days">DA for journey period (days)</label>
                    <input type="number" min="0" max="{{ config('guest-ta-claim.max_da_days') }}" class="form-control" id="da_journey_days" name="da_journey_days" value="{{ $v('da_journey_days') }}"></div>
                <div class="col-md-3 col-sm-6"><label class="form-label" for="da_stay_days">DA for stay in Academy (days)</label>
                    <input type="number" min="0" max="{{ config('guest-ta-claim.max_da_days') }}" class="form-control" id="da_stay_days" name="da_stay_days" value="{{ $v('da_stay_days') }}"></div>
                <div class="col-md-3 col-sm-6"><label class="form-label" for="da_rate">DA rate per day (₹)</label>
                    <input type="number" min="0" step="0.01" class="form-control" id="da_rate" name="da_rate" value="{{ $v('da_rate') }}"></div>
                <div class="col-md-3 col-sm-6"><label class="form-label" for="da_rate_basis">DA rate basis</label>
                    <select class="form-select" id="da_rate_basis" name="da_rate_basis">
                        <option value="">Select</option>
                        <option value="old" {{ $v('da_rate_basis') === 'old' ? 'selected' : '' }}>Old rate</option>
                        <option value="revised" {{ $v('da_rate_basis') === 'revised' ? 'selected' : '' }}>Revised rate</option>
                    </select></div>
                <div class="col-md-3 col-sm-6"><label class="form-label" for="da_percentage">DA rate percentage</label>
                    <select class="form-select" id="da_percentage" name="da_percentage">
                        <option value="">Select</option>
                        <option value="100" {{ (int) $v('da_percentage') === 100 ? 'selected' : '' }}>Full (100%)</option>
                        <option value="70" {{ (int) $v('da_percentage') === 70 ? 'selected' : '' }}>70%</option>
                    </select></div>
            </div>
        </div>

        <div class="gtc-section d-flex gap-4 flex-wrap align-items-start">
            <div class="flex-grow-1" style="min-width:260px">
                <label class="form-label" for="remarks">Remarks for the course coordinator</label>
                <textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="2000" placeholder="Anything the approver should know">{{ $v('remarks') }}</textarea>
                <label class="form-label mt-3" for="attachments">Other supporting documents (tickets, receipts)</label>
                <input type="file" class="form-control" id="attachments" name="attachments[]" multiple accept=".{{ implode(',.', config('guest-ta-claim.attachments.mimes')) }}">
                <div class="form-text">PDF, JPG or PNG, up to {{ (int) (config('guest-ta-claim.attachments.max_kb') / 1024) }} MB each.</div>
                @if ($claim && $claim->attachments->isNotEmpty())
                    <div class="mt-2 gtc-sub">Already attached:
                        @foreach ($claim->attachments as $a)<a href="{{ route('guest-ta-claim.attachments.download', $a) }}">{{ $a->original_name }}</a>@if (! $loop->last), @endif @endforeach
                    </div>
                @endif
            </div>
            @include('guesttaclaim::partials.calc', ['c' => $calc])
        </div>

        <div class="gtc-actions">
            <a href="{{ $back }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" name="action" value="draft" class="btn btn-outline-primary"><i class="bi bi-save"></i> Save draft</button>
            @can('gtc.claim.forward')
                <button type="submit" name="action" value="forward" class="btn btn-primary"><i class="bi bi-send"></i> Forward to course coordinator</button>
            @else
                <span class="gtc-sub align-self-center">You can save this draft. Someone with forward permission sends it to the course coordinator.</span>
            @endcan
        </div>
    </form>
</div>
@if ($manual)
    <div class="modal fade" id="gtcExistingSpeakerModal" tabindex="-1" aria-labelledby="gtcExistingSpeakerTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="gtcExistingSpeakerTitle">Phone number already exists</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">A manual guest speaker record uses this phone number. Fetch the saved speaker details, or continue with a new record?</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-manual-add-new>Continue as new</button>
                    <button type="button" class="btn btn-primary" data-manual-use-existing>Fetch existing details</button>
                </div>
            </div>
        </div>
    </div>
@endif
@include('guesttaclaim::partials.session-modal')
@include('guesttaclaim::partials.session-confirmation-modal')
@endsection

@push('scripts')
    <script>{!! \Modules\GuestTaClaim\Support\Format::js() !!}</script>
@endpush
