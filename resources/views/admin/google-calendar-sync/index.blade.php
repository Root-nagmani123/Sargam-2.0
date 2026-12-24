@extends('admin.layouts.master')

@section('title', 'Google Calendar Sync - Sargam')

@php
    $badge = [
        'synced' => 'success', 'success' => 'success',
        'failed' => 'danger',
        'skipped' => 'secondary',
        'cancelled' => 'dark',
        'pending' => 'warning',
    ];
    $statusLabel = [
        'synced' => 'On Google', 'failed' => 'Failed', 'skipped' => 'Skipped',
        'cancelled' => 'Cancelled', 'pending' => 'Pending',
    ];
    $baseQuery = ['tab' => $tab];
@endphp

@section('setup_content')
<div class="container-fluid px-2 px-sm-3 px-md-4">
    <x-breadcrum title="Google Calendar Sync"></x-breadcrum>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Setup --}}
    <div class="card shadow-sm border-0 rounded-3 mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h1 class="h4 fw-bold text-dark mb-1">Google Calendar Sync</h1>
                    <p class="text-muted small mb-0">
                        Faculty get each session as a Google Calendar invitation; Officer Trainees subscribe to their own calendar link.
                        This page shows whether each session reached Google, and the record of every share.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('calendar.gcal-sync.check-connection') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary btn-sm">Check connection</button>
                    </form>
                    <form method="POST" action="{{ route('calendar.gcal-sync.sync-upcoming') }}"
                          onsubmit="return confirm('Queue every session of the next 14 days? Sessions that have not changed are left alone; changed ones send their guests an update.');">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary btn-sm" @disabled(! $setup['enabled'])>Sync next 14 days</button>
                    </form>
                    <form method="POST" action="{{ route('calendar.gcal-sync.retry-failed') }}"
                          onsubmit="return confirm('Queue every failed session again?');">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm" @disabled(! $setup['enabled'] || $counts['failed'] === 0)>
                            Retry all failed ({{ $counts['failed'] }})
                        </button>
                    </form>
                </div>
            </div>

            <div class="row g-3 small">
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Invitations (faculty)</div>
                    <div class="fw-semibold">
                        <span class="badge bg-{{ $setup['enabled'] ? 'success' : 'secondary' }}">{{ $setup['enabled'] ? 'On' : 'Off' }}</span>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Calendar links (OT)</div>
                    <div class="fw-semibold">
                        <span class="badge bg-{{ $setup['feed_enabled'] ? 'success' : 'secondary' }}">{{ $setup['feed_enabled'] ? 'On' : 'Off' }}</span>
                        @if ($setup['feed_enabled'] && ! $setup['https'])
                            <span class="text-danger d-block">APP_URL is not https: Google cannot subscribe.</span>
                        @endif
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Google account</div>
                    <div class="fw-semibold">
                        {{ $setup['auth_mode'] === 'service_account' ? 'Service account' : 'OAuth' }} ·
                        @if ($setup['credentials'])
                            <span class="text-success">credentials present</span>
                        @else
                            <span class="text-danger">not connected</span>
                        @endif
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Waiting in queue</div>
                    <div class="fw-semibold">
                        {{ $setup['queued'] ?? 'jobs table missing' }}
                        @if (! $setup['scheduler_worker'])
                            <span class="text-muted d-block">worker runs outside the scheduler</span>
                        @endif
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Last weekly share</div>
                    <div class="fw-semibold">{{ $setup['last_weekly'] ? \Carbon\Carbon::parse($setup['last_weekly'])->format('d M Y, h:i A') : 'never' }}</div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="text-muted">Last nightly check</div>
                    <div class="fw-semibold">{{ $setup['last_reconcile'] ? \Carbon\Carbon::parse($setup['last_reconcile'])->format('d M Y, h:i A') : 'never' }}</div>
                </div>
            </div>
            @if ($setup['only_emails'])
                <div class="alert alert-warning small mt-3 mb-0">
                    <strong>Test mode (GCAL_ONLY_EMAILS):</strong> only {{ implode(', ', $setup['only_emails']) }} receives anything. Every other guest is left out.
                </div>
            @endif
            @if ($setup['pilot'])
                <div class="small text-muted mt-2">Pilot: only course {{ implode(', ', $setup['pilot']) }} is synced.</div>
            @endif
        </div>
    </div>

    {{-- Counts --}}
    <div class="row g-3 mb-4">
        @foreach (['synced', 'failed', 'skipped', 'cancelled'] as $s)
            <div class="col-6 col-md-3">
                <a class="card shadow-sm border-0 rounded-3 text-decoration-none h-100"
                   href="{{ route('calendar.gcal-sync.index', ['status' => $s]) }}">
                    <div class="card-body py-3">
                        <div class="small text-muted">{{ $statusLabel[$s] }}</div>
                        <div class="h4 mb-0 text-{{ $badge[$s] }}">{{ number_format($counts[$s]) }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'sessions' ? 'active' : '' }}" href="{{ route('calendar.gcal-sync.index') }}">Sessions</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'log' ? 'active' : '' }}" href="{{ route('calendar.gcal-sync.index', ['tab' => 'log']) }}">
                Share log
                @if ($counts['failed_log_7d'] > 0)
                    <span class="badge bg-danger ms-1" title="Failed shares in the last 7 days">{{ $counts['failed_log_7d'] }}</span>
                @endif
            </a>
        </li>
    </ul>

    <div class="card shadow-sm border-0 rounded-3">
        <div class="card-body p-3 p-md-4">
            {{-- Filters --}}
            <form method="GET" action="{{ route('calendar.gcal-sync.index') }}" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f_status">Status</label>
                    <select class="form-select form-select-sm" id="f_status" name="status">
                        <option value="">All</option>
                        @foreach ($tab === 'log' ? $logStatuses : $statuses as $s)
                            <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ ucfirst($statusLabel[$s] ?? $s) }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($tab === 'log')
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1" for="f_action">Action</label>
                        <select class="form-select form-select-sm" id="f_action" name="action">
                            <option value="">All</option>
                            @foreach ($logActions as $a)
                                <option value="{{ $a }}" @selected($filters['action'] === $a)>{{ ucfirst($a) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1" for="f_trigger">Trigger</label>
                        <select class="form-select form-select-sm" id="f_trigger" name="trigger">
                            <option value="">All</option>
                            @foreach ($triggers as $t)
                                <option value="{{ $t }}" @selected($filters['trigger'] === $t)>{{ ucfirst($t) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f_from">{{ $tab === 'log' ? 'Logged from' : 'Session from' }}</label>
                    <input type="date" class="form-control form-control-sm" id="f_from" name="from" value="{{ $filters['from'] }}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f_to">to</label>
                    <input type="date" class="form-control form-control-sm" id="f_to" name="to" value="{{ $filters['to'] }}">
                </div>
                <div class="col-12 col-md">
                    <label class="form-label small mb-1" for="f_q">Search</label>
                    <input type="search" class="form-control form-control-sm" id="f_q" name="q" value="{{ $filters['q'] }}"
                           placeholder="{{ $tab === 'log' ? 'Email, session or session #' : 'Session, course or session #' }}">
                </div>
                <div class="col-12 col-md-auto d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="{{ route('calendar.gcal-sync.index', $baseQuery) }}" class="btn btn-outline-secondary btn-sm">Clear</a>
                    @if ($tab === 'log')
                        <a href="{{ route('calendar.gcal-sync.log.export', request()->query()) }}" class="btn btn-outline-primary btn-sm">Download CSV</a>
                    @endif
                </div>
            </form>

            @if ($tab === 'sessions')
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Session</th>
                                <th>When</th>
                                <th>Status</th>
                                <th class="text-end">Guests</th>
                                <th>Last update</th>
                                <th>Note</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr>
                                    <td class="text-muted">{{ $r->timetable_pk }}</td>
                                    <td>
                                        @if ($r->row_pk === null)
                                            <span class="text-muted fst-italic">Deleted from the timetable</span>
                                        @else
                                            <div class="fw-semibold">{{ $r->subject_topic ?: 'Session' }}</div>
                                            <div class="small text-muted">{{ $r->course_name }}</div>
                                        @endif
                                    </td>
                                    <td class="small text-nowrap">{{ $r->when ?? '—' }}</td>
                                    <td>
                                        <span class="badge bg-{{ $badge[$r->status] ?? 'secondary' }}">{{ $statusLabel[$r->status] ?? $r->status }}</span>
                                        @if ($r->attempts > 0)
                                            <div class="small text-muted">{{ $r->attempts }} {{ (int) $r->attempts === 1 ? 'try' : 'tries' }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $r->guest_count }}</td>
                                    <td class="small text-nowrap">
                                        {{ \Carbon\Carbon::parse($r->last_synced_at ?? $r->updated_at)->format('d M Y, h:i A') }}
                                    </td>
                                    <td class="small" style="max-width: 22rem;">
                                        @if ($r->last_error)
                                            <span class="{{ $r->status === 'failed' ? 'text-danger' : 'text-muted' }}" title="{{ $r->last_error }}">
                                                {{ \Illuminate\Support\Str::limit($r->last_error, 120) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a class="btn btn-link btn-sm px-1"
                                           href="{{ route('calendar.gcal-sync.index', ['tab' => 'log', 'q' => $r->timetable_pk]) }}">Log</a>
                                        @if ($setup['enabled'])
                                            <form method="POST" action="{{ route('calendar.gcal-sync.retry', $r->timetable_pk) }}" class="d-inline"
                                                  @if ($r->status === 'synced') onsubmit="return confirm('Send this session to its guests again? Google emails each of them an update.');" @endif>
                                                @csrf
                                                @if ($r->status === 'synced')
                                                    <input type="hidden" name="force" value="1">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Send again</button>
                                                @else
                                                    <button type="submit" class="btn btn-outline-primary btn-sm">Retry</button>
                                                @endif
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">No session matches. Sessions appear here once the sync has run for them.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Logged at</th>
                                <th>Session</th>
                                <th>Email</th>
                                <th>Action</th>
                                <th>Status</th>
                                <th>Trigger</th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr>
                                    <td class="small text-nowrap">{{ \Carbon\Carbon::parse($r->created_at)->format('d M Y, h:i A') }}</td>
                                    <td class="small">
                                        @if ($r->timetable_pk)
                                            <span class="text-muted">#{{ $r->timetable_pk }}</span>
                                            {{ $r->session_title }}
                                            @if ($r->session_date)
                                                <span class="text-muted">({{ \Carbon\Carbon::parse($r->session_date)->format('d M Y') }})</span>
                                            @endif
                                        @else
                                            <span class="text-muted">Whole timetable</span>
                                        @endif
                                    </td>
                                    <td class="small">{{ $r->email ?? '—' }}</td>
                                    <td class="small">{{ ucfirst($r->action) }}</td>
                                    <td><span class="badge bg-{{ $badge[$r->status] ?? 'secondary' }}">{{ ucfirst($r->status) }}</span></td>
                                    <td class="small">{{ ucfirst($r->trigger) }}</td>
                                    <td class="small" style="max-width: 22rem;">
                                        @if ($r->error_message)
                                            <span class="{{ $r->status === 'failed' ? 'text-danger' : 'text-muted' }}" title="{{ $r->error_message }}">
                                                {{ \Illuminate\Support\Str::limit($r->error_message, 120) }}
                                            </span>
                                            @if ($r->http_status)
                                                <span class="text-muted">(HTTP {{ $r->http_status }})</span>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No share matches.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="mt-3">{{ $rows->links('pagination::bootstrap-5') }}</div>
        </div>
    </div>
</div>
@endsection
