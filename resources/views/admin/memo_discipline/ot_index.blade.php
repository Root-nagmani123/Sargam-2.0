@extends('admin.layouts.master')

@section('title', 'Discipline Memos')

@section('setup_content')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css" />
<link rel="stylesheet" href="{{ asset('css/notice-memo-discipline.css') }}?v={{ @filemtime(public_path('css/notice-memo-discipline.css')) ?: time() }}">

<div class="container-fluid disc-page">
    <x-breadcrum title="Discipline Memos" />
    <x-session_message />

    <div class="card shadow-sm border-0 overflow-hidden">
        <div class="card-body">
            @php
                $today   = \Carbon\Carbon::today()->toDateString();
                $hasRange = $fromDateFilter || $toDateFilter;
            @endphp

            {{-- Filters — searchable dropdowns + time-period preset; full-page GET reload --}}
            <form method="GET" action="{{ route('memo.discipline.ot_index') }}" id="otFilterForm">
                <div class="disc-filter-bar mb-3">
                    <span class="disc-filter-label">Filters</span>

                    <select class="form-select" id="program_name" name="program_name" aria-label="Program Name">
                        <option value="">Program Name</option>
                        @foreach($courses as $course)
                        <option value="{{ $course->pk }}"
                            {{ (string)$programNameFilter === (string)$course->pk ? 'selected' : '' }}>
                            {{ $course->course_name }}
                        </option>
                        @endforeach
                    </select>

                    <select class="form-select" id="discipline_master_pk" name="discipline_master_pk" aria-label="Discipline Type">
                        <option value="">Discipline Type</option>
                        @foreach($disciplines as $disc)
                        <option value="{{ $disc->discipline_name }}"
                            {{ $disciplineFilter === $disc->discipline_name ? 'selected' : '' }}>
                            {{ $disc->discipline_name }}
                        </option>
                        @endforeach
                    </select>

                    <select class="form-select" id="status" name="status" aria-label="Status">
                        <option value="">Status</option>
                        <option value="1" {{ (string)$statusFilter === '1' ? 'selected' : '' }}>Recorded</option>
                        <option value="2" {{ (string)$statusFilter === '2' ? 'selected' : '' }}>Memo Sent</option>
                        <option value="3" {{ (string)$statusFilter === '3' ? 'selected' : '' }}>Closed</option>
                    </select>

                    <select class="form-select" id="minor_major" name="minor_major" aria-label="Category">
                        <option value="">Category</option>
                        <option value="2" {{ (string)$categoryFilter === '2' ? 'selected' : '' }}>Major</option>
                        <option value="1" {{ (string)$categoryFilter === '1' ? 'selected' : '' }}>Minor</option>
                    </select>

                    <select class="form-select" id="otTimePeriod" aria-label="Time Period">
                        <option value="all" {{ !$hasRange ? 'selected' : '' }}>All Time</option>
                        <option value="today">Today</option>
                        <option value="week">This Week</option>
                        <option value="month">This Month</option>
                        <option value="custom" {{ $hasRange ? 'selected' : '' }}>Custom Range</option>
                    </select>

                    <input type="date" class="form-control {{ $hasRange ? '' : 'd-none' }}" id="from_date"
                        name="from_date" value="{{ $fromDateFilter }}" max="{{ $today }}" style="max-width:160px;" aria-label="From date">
                    <input type="date" class="form-control {{ $hasRange ? '' : 'd-none' }}" id="to_date"
                        name="to_date" value="{{ $toDateFilter }}" max="{{ $today }}" style="max-width:160px;" aria-label="To date">

                    <a href="{{ route('memo.discipline.ot_index') }}" class="disc-reset">Reset Filters</a>

                    <div class="ms-auto d-flex align-items-center gap-2">
                        <button type="button" class="disc-icon-btn" id="discSearchToggle" aria-label="Search"><i class="bi bi-search"></i></button>
                        <div class="disc-search-wrap {{ $searchFilter ? '' : 'd-none' }}" id="discSearchWrap" style="position:relative;">
                            <input type="text" class="disc-search-input" id="search" name="search" placeholder="Search..."
                                value="{{ $searchFilter }}" autocomplete="off" style="padding-right:1.9rem;">
                            <button type="button" id="discSearchClear" aria-label="Clear search" title="Clear"
                                style="position:absolute;top:50%;right:.35rem;transform:translateY(-50%);border:0;background:transparent;color:#94a3b8;line-height:1;padding:.15rem;{{ $searchFilter ? '' : 'display:none;' }}">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            <hr class="my-3">

            <div class="table-responsive">
                <table class="table align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>S. No.</th>
                            <th>Program Name</th>
                            <th>Date of Infraction</th>
                            <th>Infraction</th>
                            <th>Category</th>
                            @if($showSubmittedMarks)
                            <th class="text-center">Marks Submitted</th>
                            @endif
                            <th class="text-center">Final Marks</th>
                            <th>Remarks</th>
                            <th>Conclusion Remark</th>
                            <th>Created Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($memos as $index => $memo)
                        <tr>
                            <td class="fw-semibold text-muted">{{ $memos->firstItem() + $index }}</td>
                            <td class="fw-semibold">{{ $memo->course->course_name ?? 'N/A' }}</td>
                            <td class="text-muted">{{ $memo->date ? \Carbon\Carbon::parse($memo->date)->format('d M Y') : 'N/A' }}</td>
                            <td><span class="badge bg-info-subtle text-info">{{ $memo->discipline->discipline_name ?? 'N/A' }}</span></td>
                            <td>
                                @if($memo->minor_major == 2)
                                <span class="badge bg-danger-subtle text-danger">Major</span>
                                @elseif($memo->minor_major == 1)
                                <span class="badge bg-secondary-subtle text-secondary">Minor</span>
                                @else
                                <span class="text-muted">—</span>
                                @endif
                            </td>
                            @if($showSubmittedMarks)
                            <td class="text-center fw-semibold text-warning">{{ $memo->mark_deduction_submit }}</td>
                            @endif
                            <td class="text-center fw-semibold text-danger">{{ $memo->final_mark_deduction }}</td>
                            @php
                                // Everything this row shows, for the Read more modal (partials/remark_cell).
                                // Marks Submitted only when the Training Section switch shows it in the table.
                                $memoStatus = match ((int) $memo->status) {
                                    1 => ['Recorded', 'bg-success-subtle text-success'],
                                    2 => ['Memo Sent', 'bg-warning-subtle text-warning'],
                                    default => ['Closed', 'bg-secondary-subtle text-secondary'],
                                };
                                $memoDetails = [
                                    ['title' => 'Memo', 'fields' => array_values(array_filter([
                                        ['label' => 'Program Name', 'value' => $memo->course->course_name ?? 'N/A'],
                                        ['label' => 'Infraction', 'value' => $memo->discipline->discipline_name ?? 'N/A', 'badge' => 'bg-info-subtle text-info'],
                                        ['label' => 'Category', 'value' => $memo->minor_major == 2 ? 'Major' : ($memo->minor_major == 1 ? 'Minor' : '—'),
                                            'badge' => $memo->minor_major == 2 ? 'bg-danger-subtle text-danger' : ($memo->minor_major == 1 ? 'bg-secondary-subtle text-secondary' : null)],
                                        ['label' => 'Date of Infraction', 'value' => $memo->date ? \Carbon\Carbon::parse($memo->date)->format('d M Y') : 'N/A'],
                                        ['label' => 'Created Date', 'value' => !empty($memo->created_date) ? \Carbon\Carbon::parse($memo->created_date)->format('d M Y') : 'N/A'],
                                        $showSubmittedMarks ? ['label' => 'Marks Submitted', 'value' => $memo->mark_deduction_submit] : null,
                                        ['label' => 'Final Marks', 'value' => $memo->final_mark_deduction],
                                        ['label' => 'Status', 'value' => $memoStatus[0], 'badge' => $memoStatus[1]],
                                    ]))],
                                    ['title' => 'Remarks', 'fields' => [
                                        ['label' => 'Remarks', 'value' => $memo->remarks, 'wide' => true],
                                        ['label' => 'Conclusion Remark', 'value' => $memo->conclusion_remark, 'wide' => true],
                                    ]],
                                ];
                            @endphp
                            <td class="text-muted disc-wrap">@include('admin.memo_discipline.partials.remark_cell', ['text' => $memo->remarks, 'details' => $memoDetails])</td>
                            <td class="text-muted disc-wrap">@include('admin.memo_discipline.partials.remark_cell', ['text' => $memo->conclusion_remark, 'details' => $memoDetails])</td>
                            <td class="text-muted">{{ !empty($memo->created_date) ? \Carbon\Carbon::parse($memo->created_date)->format('d M Y') : 'N/A' }}</td>
                            <td>
                                @if ($memo->status == 1)
                                <span class="badge bg-success-subtle text-success">
                                    <i class="bi bi-check-circle me-1"></i> Recorded
                                </span>
                                <div class="mt-1 d-flex gap-2">
                                    <a href="{{ route('memo.discipline.memo.show', encrypt($memo->pk)) }}"
                                        class="link-primary small fw-medium">View Memo</a>
                                </div>
                                @elseif ($memo->status == 2)
                                <span class="badge bg-warning-subtle text-warning">
                                    <i class="bi bi-envelope me-1"></i> Memo Sent
                                </span>
                                <div class="mt-1 d-flex gap-2">
                                    <a href="{{ route('memo.discipline.memo.show', encrypt($memo->pk)) }}"
                                        class="link-primary small fw-medium">View Memo</a>
                                    <a class="text-success view-conversation" data-bs-toggle="offcanvas"
                                        data-bs-target="#chatOffcanvas" data-id="{{ $memo->pk }}" data-type="OT"
                                        title="Open conversation">
                                        <i class="material-icons material-symbols-rounded fs-5">chat</i>
                                    </a>
                                </div>
                                @else
                                <span class="badge bg-secondary-subtle text-secondary">
                                    <i class="bi bi-lock me-1"></i> Closed
                                </span>
                                <div class="mt-1 d-flex gap-2">
                                    <a href="{{ route('memo.discipline.memo.show', encrypt($memo->pk)) }}"
                                        class="link-primary small fw-medium">View Memo</a>
                                    <a class="text-success view-conversation" data-bs-toggle="offcanvas"
                                        data-bs-target="#chatOffcanvas" data-id="{{ $memo->pk }}" data-type="OT"
                                        title="Open conversation">
                                        <i class="material-icons material-symbols-rounded fs-5">chat</i>
                                    </a>
                                </div>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="{{ $showSubmittedMarks ? 11 : 10 }}" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                <span class="fw-medium">No discipline memos available</span>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="text-muted small">
                    Showing {{ $memos->firstItem() ?? 0 }} to {{ $memos->lastItem() ?? 0 }}
                    of {{ $memos->total() }} records
                </div>
                <div>
                    {{ $memos->links('vendor.pagination.custom') }}
                </div>
            </div>
        </div>
    </div>

    {{-- Conversation offcanvas — the reply form + send/poll logic ship inside the
         AJAX-loaded conversation partial, so we only need the shell + loader here. --}}
    <div class="offcanvas offcanvas-end chat-panel" tabindex="-1" id="chatOffcanvas" aria-labelledby="conversationTopic" role="dialog">
        <div class="offcanvas-header conv-header">
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div>
                    <h4 class="conv-title mb-1" id="conversationTopic">Conversation</h4>
                    <p id="type_side_menu">Loading...</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close conversation panel" title="Close"></button>
            </div>
        </div>
        <input type="hidden" id="userType" value="" aria-hidden="true">

        <div class="offcanvas-body d-flex flex-column">
            <div class="chat-body flex-grow-1" id="chatBody" role="log" aria-live="polite" aria-label="Conversation messages">
                <div class="d-flex align-items-center justify-content-center h-100">
                    <div class="text-center">
                        <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading conversation...</span>
                        </div>
                        <p class="text-muted">Loading conversation...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@include('admin.memo_discipline.partials.remark_modal')
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
<script>
$(document).ready(function () {

    /* ── Searchable dropdowns (match the admin page) ── */
    if (typeof window.Choices !== 'undefined') {
        ['program_name', 'discipline_master_pk', 'status', 'minor_major', 'otTimePeriod'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el || el.dataset.choicesInitialized === 'true') return;
            new Choices(el, {
                shouldSort: false,
                searchEnabled: true,
                searchResultLimit: 50,
                itemSelectText: '',
                allowHTML: false,
                classNames: {
                    containerInner: ['choices__inner', 'form-select', 'shadow-sm'],
                    input: ['choices__input', 'form-control', 'form-control-sm', 'border-0', 'shadow-none', 'my-1'],
                    inputCloned: ['choices__input--cloned'],
                    listDropdown: ['choices__list--dropdown', 'dropdown-menu', 'mt-1', 'p-0', 'shadow-sm', 'w-100'],
                    item: ['choices__item', 'dropdown-item', 'rounded-0'],
                    itemSelectable: ['choices__item--selectable'],
                    itemDisabled: ['choices__item--disabled', 'disabled'],
                    itemChoice: ['choices__item--choice'],
                    placeholder: ['choices__placeholder', 'text-muted', 'opacity-75'],
                    highlightedState: ['is-highlighted', 'active'],
                    notice: ['choices__notice', 'dropdown-item-text', 'text-muted', 'small', 'py-2']
                }
            });
            el.dataset.choicesInitialized = 'true';
        });
    }

    function otRunFilter() { document.getElementById('otFilterForm').submit(); }

    // Dropdowns + explicit date pickers reload immediately.
    $('#program_name, #discipline_master_pk, #status, #minor_major, #from_date, #to_date').on('change', otRunFilter);

    /* ── Time Period preset → from/to dates ── */
    function otFmt(d) { return d.toISOString().split('T')[0]; }
    $('#otTimePeriod').on('change', function () {
        var v = $(this).val();
        var today = new Date();
        $('#from_date, #to_date').addClass('d-none');
        if (v === 'custom') {
            $('#from_date, #to_date').removeClass('d-none');
            return; // let the user pick a range, then the date-change handler reloads
        }
        var from = '', to = '';
        if (v === 'today') {
            from = to = otFmt(today);
        } else if (v === 'week') {
            var ws = new Date(today);
            ws.setDate(today.getDate() - today.getDay());
            from = otFmt(ws); to = otFmt(today);
        } else if (v === 'month') {
            from = otFmt(new Date(today.getFullYear(), today.getMonth(), 1)); to = otFmt(today);
        }
        // 'all' → leave both empty (controller returns full history)
        $('#from_date').val(from);
        $('#to_date').val(to);
        otRunFilter();
    });

    /* ── Search: toggle, Enter to search, clear ── */
    $('#discSearchToggle').on('click', function () {
        var $wrap = $('#discSearchWrap');
        $wrap.toggleClass('d-none');
        if (!$wrap.hasClass('d-none')) { $('#search').trigger('focus'); }
    });
    $('#search').on('input', function () {
        $('#discSearchClear').toggle(this.value.length > 0);
    });
    $('#search').on('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); otRunFilter(); }
    });
    $('#discSearchClear').on('click', function () {
        var $s = $('#search');
        $s.val('');
        $(this).hide();
        otRunFilter();
    });

    // Open a discipline-memo conversation in the offcanvas (Officer Trainee view).
    $(document).on('click', '.view-conversation', function () {
        var memoId = $(this).data('id');
        var type   = $(this).data('type') || 'OT';

        $('#conversationTopic').text('Discipline Memo Conversation');
        $('#type_side_menu').text('Officer Trainee view');
        $('#userType').val(type);
        $('#chatBody').html('<p class="text-muted text-center">Loading conversation...</p>');

        $.ajax({
            url: '/memo/discipline/get_conversation_model/' + memoId + '/' + type,
            type: 'GET',
            success: function (res) { $('#chatBody').html(res); },
            error: function () {
                $('#chatBody').html('<p class="text-danger text-center">Failed to load conversation.</p>');
            }
        });

        // Reuse the data-bs-toggle instance: a second `new Offcanvas` adds a backdrop that never closes.
        var oc = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('chatOffcanvas'));
        oc.show();
    });
});
</script>
@endpush
