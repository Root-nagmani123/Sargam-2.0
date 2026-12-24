{{--
    Dashboard → "Google Calendar sync": which addresses get the signed-in person's
    sessions, and a button to add another Gmail ID. Only for faculty and Officer
    Trainees, and only when their side of the feature is on; the figures, the form
    and the saving are the My Timetable share modal's (GoogleCalendarShareController).
--}}
@php
    $gcalCardMode = null;
    if (isTraineeLogin()) {
        $gcalCardMode = config('gcal.feed.enabled') ? 'student' : null;
    } elseif (is_faculty_portal_user()) {
        $gcalCardMode = config('gcal.enabled') ? 'faculty' : null;
    }
@endphp
@if ($gcalCardMode)
<div class="card dashboard-panel shadow-sm rounded-4 mb-3" id="dashboard-gcal-card">
    <div class="card-body px-3 px-md-4 py-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary p-2">
                <i class="bi bi-calendar-check" aria-hidden="true"></i>
            </span>
            <div class="flex-grow-1 min-w-0">
                <h2 class="fs-6 fw-semibold mb-1">Google Calendar sync</h2>

                <p class="small text-secondary mb-2 gcal-card-loading">Loading…</p>
                <p class="small text-danger mb-2 gcal-card-error d-none" role="alert"></p>

                <div class="gcal-card-body d-none" aria-live="polite">
                    @if ($gcalCardMode === 'faculty')
                        <p class="small mb-1">Your sessions are sent as Google Calendar invitations to:</p>
                    @else
                        <p class="small mb-1">
                            Add your timetable to your own Google Calendar once; it stays up to date.
                            Also shared with:
                        </p>
                    @endif
                    <ul class="gcal-card-emails list-unstyled d-flex flex-wrap gap-2 mb-0"></ul>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 ms-auto">
                @if ($gcalCardMode === 'student')
                    <a class="btn btn-primary btn-sm d-none gcal-card-google d-inline-flex align-items-center gap-1" href="#" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-google" aria-hidden="true"></i> Add to Google Calendar
                    </a>
                @endif
                <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1"
                    data-bs-toggle="modal" data-bs-target="#gcalShareModal">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Add Gmail ID
                </button>
            </div>
        </div>
    </div>
</div>

@include('admin.calendar.partials.gcal-share', ['gcalMode' => $gcalCardMode, 'gcalTrigger' => false, 'gcalAutoload' => true])

<script>
(function () {
    const card = document.getElementById('dashboard-gcal-card');
    if (!card) return;
    const mode = @json($gcalCardMode);

    function chip(text, muted) {
        const li = document.createElement('li');
        li.className = 'badge rounded-pill fw-normal ' + (muted ? 'text-bg-light border text-secondary' : 'text-bg-primary');
        li.textContent = text;
        return li;
    }

    document.addEventListener('gcal:status', function (event) {
        const data = event.detail || {};
        card.querySelector('.gcal-card-loading').classList.add('d-none');
        const error = card.querySelector('.gcal-card-error');
        if (data.error) {
            error.textContent = data.error;
            error.classList.remove('d-none');
            return;
        }
        error.classList.add('d-none');
        card.querySelector('.gcal-card-body').classList.remove('d-none');

        const list = card.querySelector('.gcal-card-emails');
        list.replaceChildren();
        if (mode === 'faculty') {
            list.append(data.own_email ? chip(data.own_email + ' (registered)') : chip('No registered email on record', true));
        }
        (data.shares || []).forEach(function (share) { list.append(chip(share.email)); });
        if (mode === 'student' && !(data.shares || []).length) {
            list.append(chip('No other Gmail ID yet', true));
        }

        const google = card.querySelector('.gcal-card-google');
        if (google && data.google_url) {
            google.href = data.google_url;
            google.classList.remove('d-none');
        }
    });
})();
</script>
@endif
