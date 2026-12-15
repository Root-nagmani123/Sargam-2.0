<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
    <link rel="shortcut icon" type="image/ico" href="{{ asset('admin_assets/images/logos/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('admin_assets/css/styles.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .ecm-choice-form { max-width: 36rem; }
        /* Keep the select and Save the same height whatever the theme sets on .form-select */
        .ecm-choice-form .input-group > .form-select,
        .ecm-choice-form .input-group > .btn { min-height: 3rem; }
        .ecm-choice-icon {
            width: 3.5rem; height: 3.5rem; flex: 0 0 auto;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: .75rem; background: #0f6b63;
        }
        .ecm-choice-icon img { width: 2rem; height: 2rem; object-fit: contain; }
    </style>
</head>
<body class="bg-body-tertiary">
<main class="container py-4" style="max-width: 60rem;">
    {{-- Back to the OT dashboard (/dashboard): this page has no menu of its own. --}}
    <a href="{{ route('admin.dashboard') }}"
       class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 mb-3">
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
        <span>Back to Dashboard</span>
    </a>

    {{-- Header from the choice link (ECM Choice Links): title, subtitle, icon, and its rules. --}}
    <div class="d-flex align-items-start gap-3 mb-3">
        <span class="ecm-choice-icon" aria-hidden="true">
            <img src="{{ $iconUrl ?: asset('images/dashboard/drive/ecm-trophy.svg') }}" alt="">
        </span>
        <div>
            <h1 class="h4 fw-bold mb-1">{{ $title }}</h1>
            @if ($subtitle)
                <p class="text-body-secondary mb-2">{{ $subtitle }}</p>
            @endif
            <div class="d-flex flex-wrap gap-2 small">
                <span class="badge rounded-pill bg-light text-dark border px-3 py-2">
                    <i class="bi bi-people me-1" aria-hidden="true"></i>{{ $groupType->type_name ?? 'Group' }}
                </span>
                <span class="badge rounded-pill bg-light text-dark border px-3 py-2">
                    <i class="bi bi-ui-checks me-1" aria-hidden="true"></i>{{ $multiple ? 'Select one or more activities' : 'Select one activity' }}
                </span>
                @if ($isOpen)
                    <span class="badge rounded-pill bg-light text-dark border px-3 py-2">
                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>{{ $canUpdate ? 'You can change your choice while the drive is open' : 'You can choose only once' }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    @unless ($isOpen)
        <div class="alert alert-warning d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-lock-fill mt-1" aria-hidden="true"></i>
            <div>
                <strong>This activity drive is closed.</strong>
                Choices cannot be made or changed right now. Your saved choices are shown below.
                Please contact the administrator if you need a change.
            </div>
        </div>
    @endunless

    <x-session_message />

    @forelse ($courses as $course)
        <div class="card overflow-hidden rounded-3 mb-3">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3 pb-3 border-bottom">
                    <h2 class="h6 fw-bold mb-0 me-auto">{{ $course['course_name'] }}</h2>
                    @if ($course['group_name'])
                        <span class="badge rounded-pill bg-primary-subtle text-primary px-3 py-2">
                            <i class="bi bi-people me-1" aria-hidden="true"></i>Group: {{ $course['group_name'] }}
                        </span>
                    @endif
                </div>

                @php
                    $cpk = $course['course_pk'];
                    $hasChosen = $course['selections']->isNotEmpty();
                    $canChoose = $isOpen && ! $course['error'] && (! $hasChosen || $canUpdate);
                    // Ticked: what was just submitted (after an error), else what is saved.
                    $picked = old('course_master_pk') == $cpk
                        ? array_map('intval', (array) old('ecm_master_ids', []))
                        : $course['selections']->pluck('ecm_master_id')->map(fn ($id) => (int) $id)->all();
                @endphp

                @if ($hasChosen)
                    <div class="alert alert-success {{ $canChoose ? 'mb-3' : 'mb-0' }}">
                        Your {{ $course['selections']->count() > 1 ? 'activities' : 'activity' }}:
                        <strong>{{ $course['selections']->map(fn ($s) => $s->ecmMaster?->ecm_name ?? '—')->implode(', ') }}</strong>.
                        @if (! $isOpen)
                            The drive is closed.
                        @elseif ($canUpdate)
                            You can change {{ $course['selections']->count() > 1 ? 'them' : 'it' }} below while the drive is open.
                        @else
                            {{ $course['selections']->count() > 1 ? 'They' : 'It' }} can only be changed by the administrator.
                        @endif
                    </div>
                @endif

                @if ($course['error'])
                    <div class="alert alert-warning mb-0">{{ $course['error'] }}</div>
                @elseif (! $isOpen && ! $hasChosen)
                    <div class="alert alert-secondary mb-0">You did not choose an activity for this course before the drive closed.</div>
                @elseif ($canChoose && empty($course['options']))
                    <div class="alert alert-info mb-0">No activity is available right now.</div>
                @elseif ($canChoose)
                    <form method="POST" action="{{ route('ecm.choice.store', ['slug' => $slug]) }}" class="ecm-choice-form"
                          onsubmit="return confirm(@js($canUpdate ? 'Save your activity choice?' : 'You can choose your activity only once. Save this choice?'));">
                        @csrf
                        <input type="hidden" name="course_master_pk" value="{{ $cpk }}">

                        @if ($multiple)
                            <fieldset aria-describedby="ecmHelp_{{ $cpk }}">
                                <legend class="form-label fw-semibold fs-6">
                                    Activities <span class="text-danger" aria-hidden="true">*</span>
                                    <span class="fw-normal text-body-secondary small">(select one or more)</span>
                                </legend>
                                <div class="list-group mb-3">
                                    @foreach ($course['options'] as $option)
                                        <label class="list-group-item d-flex align-items-center gap-2 {{ $option['available'] ? '' : 'text-body-secondary' }}">
                                            <input type="checkbox" class="form-check-input m-0" name="ecm_master_ids[]" value="{{ $option['id'] }}"
                                                   @disabled(! $option['available'])
                                                   @checked($option['available'] && in_array($option['id'], $picked, true))>
                                            {{ $option['label'] }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check2" aria-hidden="true"></i> {{ $hasChosen ? 'Update' : 'Save' }}
                            </button>
                        @else
                            <label for="ecm_{{ $cpk }}" class="form-label fw-semibold">
                                Activity <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group">
                                <select name="ecm_master_ids[]" id="ecm_{{ $cpk }}" class="form-select" required
                                        aria-describedby="ecmHelp_{{ $cpk }}">
                                    <option value="">Select Activity</option>
                                    @foreach ($course['options'] as $option)
                                        <option value="{{ $option['id'] }}" @disabled(! $option['available'])
                                            @selected($option['available'] && in_array($option['id'], $picked, true))>
                                            {{ $option['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-check2" aria-hidden="true"></i> {{ $hasChosen ? 'Update' : 'Save' }}
                                </button>
                            </div>
                        @endif

                        <div class="form-text d-flex align-items-center gap-1" id="ecmHelp_{{ $cpk }}">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            {{ $canUpdate ? 'You can change your choice while the drive is open.' : 'You can choose only once.' }}
                            Full activities cannot be selected.
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="alert alert-info">
            You are not part of any active {{ $groupType->type_name }} in an active course, so there is no activity to choose.
        </div>
    @endforelse
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
