{{--
    My Timetable → "Share to Google Calendar" (GoogleCalendarShareController).
    Include with ['gcalMode' => 'student'] on the OT page or ['gcalMode' => 'faculty']
    on the faculty page; renders nothing unless that side of the feature is on.
    ['gcalTrigger' => false] leaves out the button (the page opens #gcalShareModal itself);
    ['gcalAutoload' => true] fetches the status on page load too. Each fetch is announced
    as a "gcal:status" event on document, so a page can show the same figures (the dashboard card).
    All text from the server goes in through textContent, never innerHTML.
--}}
@php
    $gcalOn = $gcalMode === 'student'
        ? (bool) config('gcal.feed.enabled') && isTraineeLogin()
        : (bool) config('gcal.enabled') && is_faculty_portal_user() && ! isTraineeLogin();
@endphp
@if ($gcalOn)
@if ($gcalTrigger ?? true)
<button type="button" id="gcalShareBtn"
    class="btn btn-outline-primary d-inline-flex align-items-center gap-2 rounded-2 px-3 py-2 text-nowrap"
    data-bs-toggle="modal" data-bs-target="#gcalShareModal" title="See your timetable in Google Calendar">
    <i class="bi bi-calendar-plus" aria-hidden="true"></i>
    <span class="fw-medium">Share to Google Calendar</span>
</button>
@endif

<div class="modal fade" id="gcalShareModal" tabindex="-1" aria-labelledby="gcalShareTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="gcalShareTitle">
                    <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i> Share to Google Calendar
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="gcal-alert alert d-none" role="status" aria-live="polite"></div>
                <div class="gcal-loading text-secondary small">Loading…</div>

                <div class="gcal-body d-none">
                    @if ($gcalMode === 'student')
                        <h3 class="fs-6 fw-semibold">Your timetable in your Google Calendar</h3>
                        <p class="small text-secondary mb-2">
                            Add it once and your sessions stay up to date. Google refreshes it every few hours,
                            so a late change can take that long to show.
                        </p>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <a class="gcal-google-link btn btn-primary d-inline-flex align-items-center gap-2" href="#" target="_blank" rel="noopener noreferrer">
                                <i class="bi bi-google" aria-hidden="true"></i> Add to Google Calendar
                            </a>
                        </div>
                        <label class="form-label small mb-1" for="gcalFeedUrl">Or copy your calendar address (keep it private):</label>
                        <div class="input-group input-group-sm mb-1">
                            <input type="text" class="form-control" id="gcalFeedUrl" readonly>
                            <button class="btn btn-outline-secondary gcal-copy" type="button">Copy</button>
                        </div>
                        <button type="button" class="btn btn-link btn-sm px-0 gcal-reset">Make a new address (the old one stops working)</button>
                        <hr>
                        <h3 class="fs-6 fw-semibold">Send it to another Gmail ID</h3>
                        <p class="small text-secondary mb-2">That address is emailed its own link, which stops working if you remove it here.</p>
                    @else
                        <h3 class="fs-6 fw-semibold">Your sessions in Google Calendar</h3>
                        <p class="small text-secondary mb-2">
                            Every week your coming sessions are sent as Google Calendar invitations to
                            <strong class="gcal-own-email"></strong>. Changes and cancellations are updated automatically.
                        </p>
                        <h3 class="fs-6 fw-semibold mt-3">Also send them to another Gmail ID</h3>
                    @endif

                    <form class="gcal-form d-flex flex-wrap gap-2 align-items-start mb-3" novalidate>
                        <div class="flex-grow-1">
                            <label class="visually-hidden" for="gcalEmail">Gmail ID</label>
                            <input type="email" class="form-control" id="gcalEmail" name="email" maxlength="191"
                                placeholder="name@gmail.com" autocomplete="email" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Share</button>
                    </form>

                    <div class="gcal-shares-wrap d-none">
                        <h4 class="fs-6 fw-semibold">Also shared with</h4>
                        <ul class="gcal-shares list-group list-group-flush mb-3"></ul>
                    </div>

                    @if ($gcalMode === 'faculty')
                        <div class="gcal-recent-wrap d-none">
                            <h4 class="fs-6 fw-semibold">Recent sharing status</h4>
                            <ul class="gcal-recent list-unstyled small mb-0"></ul>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('gcalShareModal');
    if (!modal) return;

    const urls = {
        status: @json(route('calendar.gcal.status')),
        share: @json(route('calendar.gcal.share')),
        unshare: @json(route('calendar.gcal.unshare', ['target' => '__ID__'])),
        reset: @json(route('calendar.gcal.reset-link')),
    };
    const csrf = @json(csrf_token());
    const $ = (sel) => modal.querySelector(sel);
    const alertBox = $('.gcal-alert');

    function say(message, kind) {
        alertBox.className = 'gcal-alert alert alert-' + (kind || 'info');
        alertBox.textContent = message;
        alertBox.classList.toggle('d-none', !message);
    }

    async function call(method, url, body) {
        const response = await fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        let data = {};
        try { data = await response.json(); } catch (e) { /* not JSON */ }
        if (!response.ok) {
            const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstError || data.message || (response.status === 429
                ? 'Too many attempts. Please try again later.'
                : 'Something went wrong. Please try again.'));
        }
        return data;
    }

    function setLinks(data) {
        if (!data.feed_url) return;
        $('#gcalFeedUrl').value = data.feed_url;
        $('.gcal-google-link').href = data.google_url;
    }

    function render(data) {
        $('.gcal-loading').classList.add('d-none');
        $('.gcal-body').classList.remove('d-none');

        const own = $('.gcal-own-email');
        if (own) own.textContent = data.own_email || 'your registered email (none on record)';
        setLinks(data);

        const list = $('.gcal-shares');
        list.replaceChildren();
        (data.shares || []).forEach(function (share) {
            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center px-0';
            const text = document.createElement('span');
            text.textContent = share.email;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.textContent = 'Remove';
            remove.addEventListener('click', async function () {
                remove.disabled = true;
                try {
                    const result = await call('DELETE', urls.unshare.replace('__ID__', share.id));
                    say(result.message, 'success');
                    load();
                } catch (e) {
                    say(e.message, 'danger');
                    remove.disabled = false;
                }
            });
            li.append(text, remove);
            list.append(li);
        });
        $('.gcal-shares-wrap').classList.toggle('d-none', !(data.shares || []).length);

        const recent = $('.gcal-recent');
        if (recent) {
            recent.replaceChildren();
            (data.recent || []).forEach(function (row) {
                const li = document.createElement('li');
                li.textContent = row.at + ' · ' + row.email + ' · ' + row.action + ' · ' + row.status;
                if (row.status === 'failed') li.className = 'text-danger';
                recent.append(li);
            });
            $('.gcal-recent-wrap').classList.toggle('d-none', !(data.recent || []).length);
        }

        document.dispatchEvent(new CustomEvent('gcal:status', { detail: data }));
    }

    async function load() {
        try {
            render(await call('GET', urls.status));
        } catch (e) {
            $('.gcal-loading').classList.add('d-none');
            say(e.message, 'danger');
            document.dispatchEvent(new CustomEvent('gcal:status', { detail: { error: e.message } }));
        }
    }

    modal.addEventListener('show.bs.modal', function () {
        say('');
        load();
    });
    @if ($gcalAutoload ?? false)
    load();
    @endif

    $('.gcal-form').addEventListener('submit', async function (event) {
        event.preventDefault();
        const input = $('#gcalEmail');
        const button = this.querySelector('button[type="submit"]');
        if (!input.value.trim() || !input.checkValidity()) {
            say('Please enter a valid Gmail ID.', 'warning');
            return;
        }
        button.disabled = true;
        try {
            const result = await call('POST', urls.share, { email: input.value.trim() });
            input.value = '';
            say(result.message, 'success');
            load();
        } catch (e) {
            say(e.message, 'danger');
        } finally {
            button.disabled = false;
        }
    });

    const copy = $('.gcal-copy');
    if (copy) {
        copy.addEventListener('click', async function () {
            const field = $('#gcalFeedUrl');
            try {
                await navigator.clipboard.writeText(field.value);
            } catch (e) {
                field.select();
                document.execCommand('copy');
            }
            copy.textContent = 'Copied';
            setTimeout(function () { copy.textContent = 'Copy'; }, 2000);
        });
    }

    const reset = $('.gcal-reset');
    if (reset) {
        reset.addEventListener('click', async function () {
            if (!window.confirm('Make a new calendar address? The current one will stop working, and you will need to add the new one to Google Calendar again.')) return;
            try {
                const result = await call('POST', urls.reset);
                setLinks(result);
                say(result.message, 'success');
            } catch (e) {
                say(e.message, 'danger');
            }
        });
    }
})();
</script>
@endif
