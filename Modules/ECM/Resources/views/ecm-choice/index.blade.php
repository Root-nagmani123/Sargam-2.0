<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Choose ECM</title>
    <link rel="shortcut icon" type="image/ico" href="{{ asset('admin_assets/images/logos/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('admin_assets/css/styles.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .ecm-choice-form { max-width: 36rem; }
        /* Keep the select and Save the same height whatever the theme sets on .form-select */
        .ecm-choice-form .input-group > .form-select,
        .ecm-choice-form .input-group > .btn { min-height: 3rem; }
    </style>
</head>
<body class="bg-body-tertiary">
<main class="container py-4" style="max-width: 60rem;">
    <h1 class="h4 fw-bold mb-1">Choose ECM</h1>
    <p class="text-body-secondary mb-3">Group type: <strong>{{ $groupType->type_name }}</strong></p>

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

                @if ($course['selection'])
                    <div class="alert alert-success mb-0">
                        Your ECM: <strong>{{ $course['selection']->ecmMaster?->ecm_name ?? '—' }}</strong>.
                        It can only be changed by the administrator.
                    </div>
                @elseif ($course['error'])
                    <div class="alert alert-warning mb-0">{{ $course['error'] }}</div>
                @elseif (empty($course['options']))
                    <div class="alert alert-info mb-0">No ECM is available right now.</div>
                @else
                    <form method="POST" action="{{ route('ecm.choice.store', ['slug' => $slug]) }}" class="ecm-choice-form"
                          onsubmit="return confirm('You can choose your ECM only once. Save this choice?');">
                        @csrf
                        <input type="hidden" name="course_master_pk" value="{{ $course['course_pk'] }}">

                        <label for="ecm_{{ $course['course_pk'] }}" class="form-label fw-semibold">
                            ECM <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <select name="ecm_master_id" id="ecm_{{ $course['course_pk'] }}" class="form-select" required
                                    aria-describedby="ecmHelp_{{ $course['course_pk'] }}">
                                <option value="">Select ECM</option>
                                @foreach ($course['options'] as $option)
                                    <option value="{{ $option['id'] }}" @disabled(! $option['available'])
                                        @selected(old('course_master_pk') == $course['course_pk'] && old('ecm_master_id') == $option['id'] && $option['available'])>
                                        {{ $option['label'] }}
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check2" aria-hidden="true"></i> Save
                            </button>
                        </div>
                        <div class="form-text d-flex align-items-center gap-1" id="ecmHelp_{{ $course['course_pk'] }}">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            You can choose only once. Full ECMs cannot be selected.
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="alert alert-info">
            You are not part of any active {{ $groupType->type_name }} in an active course, so there is no ECM to choose.
        </div>
    @endforelse
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
