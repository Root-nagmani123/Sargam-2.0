@extends('admin.layouts.master')

@section('title', 'Not Submitted OTs')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/select2-theme.css') }}?v={{ @filemtime(public_path('css/select2-theme.css')) ?: time() }}">
@endpush

@section('setup_content')
@php
    $shown = $status === '' ? $counts['pending'] : $counts[$status];
    $tiles = [
        ['bi-people', 'blue', number_format($counts['total']), 'Total Officer Trainees'],
        ['bi-person-check', 'indigo', number_format($counts['submitted']), 'Submitted'],
        ['bi-file-earmark-check', 'sky', number_format($counts['started']), 'Started, not submitted'],
        ['bi-file-earmark-x', 'pink', number_format($counts['pending']), 'Not Submitted'],
        ['bi-star-fill', 'navy', $closes ? $closes->format('d M') : '-', $closes ? ($closesVary ? 'First window closes · 11:59 PM' : 'Window closes · 11:59 PM') : 'No closing date'],
    ];
    $query = array_filter($filters, 'filled');
@endphp
<div class="container-fluid pe-page per-page pns-page">
    <x-breadcrum title="Not Submitted OTs" :showBack="false">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold shadow-sm"
                id="pnsRemindAll" @disabled($shown === 0)>
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span>Send reminder to all ({{ number_format($shown) }})</span>
        </button>
    </x-breadcrum>

    <p class="text-body-secondary mb-3">
        Officer Trainees who have not rated their group peers in a peer evaluation that is open now.
        Send reminders before the window closes.
    </p>

    <div class="row g-3 mb-3 per-stats">
        @foreach ($tiles as [$icon, $tone, $value, $label])
            <div class="col-6 col-lg">
                <div class="per-stat">
                    <span class="per-stat__icon per-stat__icon--{{ $tone }}" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
                    <span class="per-stat__body">
                        <span class="per-stat__value">{{ $value }}</span>
                        <span class="per-stat__label">{{ $label }}</span>
                    </span>
                </div>
            </div>
        @endforeach
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 pe-secondary-actions">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" aria-label="Filter by rating status">
            @foreach ([['', 'All not submitted', $counts['pending']], ['not_started', 'Not started', $counts['not_started']], ['started', 'Started, not submitted', $counts['started']]] as [$value, $label, $count])
                <li class="nav-item">
                    <a class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $status === $value ? 'active' : '' }}"
                       href="{{ route('admin.peer.not-submitted.index', array_filter($query + ['status' => $value])) }}"
                       @if ($status === $value) aria-current="page" @endif>{{ $label }} ({{ number_format($count) }})</a>
                </li>
            @endforeach
        </ul>

        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
            <div class="dropdown">
                <button type="button" id="pnsDownloadToggle" class="btn pe-export-btn dropdown-toggle border-0"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="pnsDownloadToggle">
                    @foreach ([['csv', 'bi-filetype-csv', 'CSV'], ['excel', 'bi-file-earmark-excel', 'Excel (.xlsx)'], ['pdf', 'bi-file-earmark-pdf', 'PDF']] as [$fmt, $icon, $label])
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2 py-2 pns-export-link"
                               href="{{ route('admin.peer.not-submitted.export', ['format' => $fmt]) }}">
                                <i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
            <a href="{{ route('admin.peer.not-submitted.export', ['format' => 'print']) }}"
               class="btn pe-export-btn pns-export-link border-0" target="_blank" rel="noopener">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </a>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3 programme-dt-toolbar">
                <form method="GET" id="pnsFilters" class="d-flex flex-wrap align-items-center gap-3">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <span class="programme-dt-filters-label">Filter</span>
                    @foreach ([['course', 'Course Name', $courses], ['event', 'Event Name', $events], ['group', 'Group Name', $groups]] as [$name, $label, $options])
                        <div class="programme-dt-filter-select">
                            <select name="{{ $name }}" class="form-select js-pns-select2" aria-label="Filter by {{ strtolower($label) }}">
                                <option value="">{{ $label }}</option>
                                @foreach ($options as $id => $text)
                                    <option value="{{ $id }}" @selected((string) $id === (string) ($filters[$name] ?? ''))>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    @if ($query)
                        <a class="btn programme-dt-btn-reset" href="{{ route('admin.peer.not-submitted.index', array_filter(['status' => $status])) }}">Remove Filter</a>
                    @endif
                </form>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns" data-bs-toggle="modal"
                            data-bs-target="#pnsColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="pnsDtSearch" class="programme-dt-search" data-dt-search-for="peerNotSubmittedTable"></div>
                </div>
            </div>

            <div class="pns-bar d-none" id="pnsBar">
                <strong id="pnsSelectedCount" aria-live="polite"></strong>
                <button type="button" class="btn btn-outline-primary btn-sm" id="pnsRemindSelected">
                    <i class="bi bi-bell" aria-hidden="true"></i> Send reminder
                </button>
                <button type="button" class="btn btn-link btn-sm p-0" id="pnsClear">Clear</button>
                @if ($window)
                    <span class="ms-md-auto">Window: {{ $window }}</span>
                @endif
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div id="pnsDtFooter"
                     class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="peerNotSubmittedTable"></div>
            </div>
        </div>
    </div>
</div>

{{-- ─────────────────────── Send reminder ─────────────────────── --}}
<div class="modal fade" id="pnsRemindModal" tabindex="-1" aria-labelledby="pnsRemindTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content pe-modal border-0 shadow">
            <form id="pnsRemindForm" novalidate>
                <div class="modal-header pe-modal-header">
                    <h5 class="modal-title" id="pnsRemindTitle">Send reminder</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pe-modal-body">
                    <div class="mb-3">
                        <span class="pe-form-label">To</span>
                        <div class="d-flex flex-wrap gap-2" id="pnsTo"></div>
                    </div>
                    <fieldset class="mb-3">
                        <legend class="pe-form-label">Send by</legend>
                        <div class="d-flex flex-wrap gap-4">
                            @foreach (\App\Services\Peer\PeerReminderService::CHANNELS as $channel => $label)
                                @php $off = $channel === 'sms' && $smsUnavailable; @endphp
                                <label class="d-inline-flex align-items-center gap-2 prf-check">
                                    <input type="checkbox" class="form-check-input m-0" name="channels[]" value="{{ $channel }}"
                                           @checked(! $off) @disabled($off)> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @if ($smsUnavailable)
                            <div class="pe-form-hint">{{ $smsUnavailable }}</div>
                        @endif
                    </fieldset>
                    <div class="mb-2">
                        <label class="pe-form-label" for="pnsMessage">Message</label>
                        <textarea class="form-control pe-control" id="pnsMessage" name="message" rows="4" maxlength="1000" required>{{ \App\Services\Peer\PeerReminderService::DEFAULT_MESSAGE }}</textarea>
                        <div class="pe-form-hint">
                            {OT Name}, {Event Name} and {End Date} are filled in automatically. Changes apply to email and
                            dashboard; SMS always uses the registered wording.
                        </div>
                    </div>
                    <div class="pe-error" id="pnsError" role="alert"></div>
                </div>
                <div class="modal-footer pe-modal-footer">
                    <button type="button" class="btn pe-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn pe-btn-submit" id="pnsSend"></button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ────────────────────── Column visibility ──────────────────── --}}
<div class="modal fade" id="pnsColumnVisibilityModal" tabindex="-1" aria-labelledby="pnsColumnVisibilityLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="pnsColumnVisibilityLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <div class="row g-3" id="peerNotSubmittedColumnToggleGrid"></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
(function ($) {
    'use strict';

    var COLVIS_KEY = 'peerNotSubmittedGrid:hiddenColumns:v1';
    var REMIND_URL = @json(route('admin.peer.not-submitted.remind'));
    var TOTAL = @json($shown);
    var $table = $('#peerNotSubmittedTable');
    var dt = null;

    /* ── Columns + export links ────────────────────────────────────── */

    function readHidden() {
        try {
            var saved = JSON.parse(window.localStorage.getItem(COLVIS_KEY) || '[]');
            return Array.isArray(saved) ? saved : [];
        } catch (e) { return []; }
    }

    // Columns are remembered by name, which is also the export's column key.
    function setupColumns() {
        var hidden = readHidden();
        dt.columns().every(function () {
            var column = this;
            var key = column.dataSrc();
            if (key === 'select' || key === 'action') { return; }
            column.visible(hidden.indexOf(key) === -1, false);

            var $box = $('<input type="checkbox" class="form-check-input m-0">')
                .prop('checked', hidden.indexOf(key) === -1)
                .on('change', function () {
                    var now = readHidden().filter(function (k) { return k !== key; });
                    if (!this.checked) { now.push(key); }
                    try { window.localStorage.setItem(COLVIS_KEY, JSON.stringify(now)); } catch (e) { /* not kept */ }
                    column.visible(this.checked);
                    syncExportLinks();
                });
            $('<div class="col-12 col-sm-6 col-md-4"></div>').append(
                $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0 w-100"></label>')
                    .append($box, $('<span></span>').text($(column.header()).text().trim()))
            ).appendTo('#peerNotSubmittedColumnToggleGrid');
        });
        dt.columns.adjust();
    }

    function syncExportLinks() {
        var cols = [];
        dt.columns().every(function () {
            var key = this.dataSrc();
            if (!this.visible() || key === 'select' || key === 'action') { return; }
            cols.push(key === 'DT_RowIndex' ? 'sno' : key);
        });
        $('.pns-export-link').each(function () {
            var url = new URL(this.href);
            url.search = window.location.search;
            url.searchParams.set('cols', cols.join(','));
            if (dt.search()) { url.searchParams.set('q', dt.search()); }
            this.href = url.toString();
        });
    }

    /* ── Selection: kept across pages ──────────────────────────────── */

    var selected = new Map();

    function syncSelection() {
        var $boxes = $table.find('.pns-select');
        $boxes.each(function () {
            this.checked = selected.has(this.value);
            $(this).closest('tr').toggleClass('pns-row-on', this.checked);
        });
        $('#pnsSelectPage').prop('checked', $boxes.length > 0 && $boxes.filter(':checked').length === $boxes.length);
        $('#pnsBar').toggleClass('d-none', selected.size === 0);
        $('#pnsSelectedCount').text(selected.size + ' selected');
    }

    function mark(box, on) {
        if (on) { selected.set(box.value, $(box).data('name')); } else { selected.delete(box.value); }
    }

    /* ── Reminder dialog ───────────────────────────────────────────── */

    var target = null; // { all: 1 } or { ids: [...] }

    function openReminder(next, names, count) {
        target = next;
        var shown = names.slice(0, 12);
        var more = names.length - shown.length;
        if (more > 0) { shown.push('+' + more + ' more'); }
        $('#pnsTo').empty().append($.map(shown, function (name) {
            return $('<span class="pns-chip"></span>').text(name).get(0);
        }));
        $('#pnsSend').text('Send reminder (' + count + ')').prop('disabled', false);
        $('#pnsError').removeClass('is-shown').text('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('pnsRemindModal')).show();
    }

    $(function () {
        if ($.fn.select2) {
            $('.js-pns-select2').each(function () {
                $(this).select2({ width: '100%', placeholder: $(this).find('option:first').text(), allowClear: true });
            });
        }

        // Course decides which events exist, and event which groups, so what is
        // below the changed filter is dropped.
        $('#pnsFilters').on('change', 'select', function () {
            $(this).closest('.programme-dt-filter-select').nextAll('.programme-dt-filter-select').find('select').val('');
            $('#pnsFilters').find('select, input').filter(function () { return !this.value; }).prop('disabled', true);
            this.form.submit();
        });

        var attempts = 0;
        (function waitForTable() {
            if ($.fn.DataTable.isDataTable($table)) {
                dt = $table.DataTable();
                setupColumns();
                syncExportLinks();
                syncSelection();
                $table.on('search.dt', syncExportLinks).on('draw.dt', syncSelection);
                return;
            }
            if (++attempts < 60) { window.setTimeout(waitForTable, 100); }
        })();

        $table.on('change', '.pns-select', function () { mark(this, this.checked); syncSelection(); });
        $table.on('change', '#pnsSelectPage', function () {
            var on = this.checked;
            $table.find('.pns-select').each(function () { mark(this, on); });
            syncSelection();
        });
        $('#pnsClear').on('click', function () { selected.clear(); syncSelection(); });

        $table.on('click', '.pns-remind', function () {
            openReminder({ ids: [$(this).data('id')] }, [$(this).data('name')], 1);
        });
        $('#pnsRemindSelected').on('click', function () {
            openReminder({ ids: Array.from(selected.keys()) }, Array.from(selected.values()), selected.size);
        });
        $('#pnsRemindAll').on('click', function () {
            openReminder({ all: 1 }, ['All ' + TOTAL + ' OTs in this list'], TOTAL);
        });

        $('#pnsRemindForm').on('submit', function (e) {
            e.preventDefault();
            var $send = $('#pnsSend').prop('disabled', true);
            $('#pnsError').removeClass('is-shown').text('');

            $.ajax({
                // The filters and tab travel in the query string, as on the page.
                url: REMIND_URL + window.location.search,
                type: 'POST',
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()) },
                data: $.extend({
                    channels: $('#pnsRemindForm [name="channels[]"]:checked').map(function () { return this.value; }).get(),
                    message: $('#pnsMessage').val()
                }, target)
            }).done(function (res) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('pnsRemindModal')).hide();
                selected.clear();
                syncSelection();
                window.Swal.fire(res.complete
                    ? { icon: 'success', title: res.message }
                    : { icon: 'warning', title: 'Some reminders were not sent', text: res.message });
            }).fail(function (xhr) {
                var body = xhr.responseJSON || {};
                var first = body.errors ? Object.values(body.errors)[0][0] : body.message;
                $('#pnsError').addClass('is-shown').text(first || 'Could not send the reminder. Please try again.');
            }).always(function () { $send.prop('disabled', false); });
        });
    });
})(jQuery);
</script>
@endpush
