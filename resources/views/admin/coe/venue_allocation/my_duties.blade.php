@extends('admin.layouts.master')

@section('title', 'My Invigilation Duty')

@push('styles')
{{-- CoeGrid turns the Status filter into a Select2: without its CSS the list opened inline over the table. --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
/* My Invigilation Duty (VenueAllocationController::myDuties): the logged-in faculty / MTS
   member's rooms on frozen seating plans. */
.mid-counts        { display:grid;grid-template-columns:repeat(auto-fit, minmax(160px, 1fr));gap:12px;margin-bottom:16px; }
.mid-count         { border:1px solid var(--ds-line, #eaecf0);border-radius:10px;padding:12px 16px;background:#fff; }
.mid-count b       { display:block;font-size:22px;color:#004384;line-height:1.2; }
.mid-count span    { font-size:13px;color:#667085; }
.mid-when          { display:inline-block;border-radius:10px;padding:2px 10px;font-size:12px;font-weight:500;white-space:nowrap; }
.mid-when.is-today     { background:#fef3c7;color:#b54708; }
.mid-when.is-upcoming  { background:#eef4ff;color:#004384; }
.mid-when.is-completed { background:#f2f4f7;color:#667085; }
.mid-provisional  { display:inline-block;margin-top:4px;border-radius:10px;padding:1px 8px;font-size:11px;font-weight:500;white-space:nowrap;background:#fff4e5;color:#b54708; }
.mid-role          { font-weight:600;color:#101828; }
/* Room for the sort arrows: they sat over short headers (Building, Floor, OTs). */
#midTable thead th.sorting, #midTable thead th.sorting_asc, #midTable thead th.sorting_desc { padding-right:24px !important; }
.mid-act           { display:inline-flex;flex-direction:column;align-items:center;gap:2px;font-size:11px;color:#004384;
                     text-decoration:none;padding:0 4px; }
.mid-act i         { font-size:16px; }
/* Actions side by side, one line. */
.mid-acts          { display:flex;justify-content:center;gap:12px;white-space:nowrap; }
.mid-where         { display:block;font-size:12px;color:#667085; }
.mid-act span      { white-space:nowrap; }
.mid-act--cancel   { color:#dc3545;background:none;border:none;cursor:pointer; }
</style>
@endpush

@section('setup_content')
@php
    $upcoming = $duties->whereIn('when', ['today', 'upcoming']);
    $today = $duties->where('when', 'today')->count();
    $whenLabel = ['today' => 'Today', 'upcoming' => 'Upcoming', 'completed' => 'Completed'];
@endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="My Invigilation Duty" :showBack="false"
                 :items="['Setup', 'COE', 'Examination Management', 'My Invigilation Duty']" />

    <div class="mid-counts">
        <div class="mid-count"><b>{{ $today }}</b><span>Today</span></div>
        <div class="mid-count"><b>{{ $upcoming->count() }}</b><span>Upcoming (incl. today)</span></div>
        <div class="mid-count"><b>{{ $duties->count() - $upcoming->count() }}</b><span>Completed</span></div>
        <div class="mid-count"><b>{{ $duties->count() }}</b><span>Total Duties</span></div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select id="midFilterWhen" class="form-select" aria-label="Status">
                            <option value="">Status</option>
                            @foreach ($whenLabel as $label)<option value="{{ $label }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <button type="button" id="midResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" id="midDownloadBtn" class="btn programme-dt-btn-columns">
                        <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                    </button>
                    <button type="button" id="midPrintBtn" class="btn programme-dt-btn-columns">
                        <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
                    </button>
                    <div id="midDtSearch" class="programme-dt-search d-none" data-dt-search-for="midTable"></div>
                    <button type="button" id="midSearchToggle" class="coe-search-toggle" aria-controls="midDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="midTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Exam Date</th>
                                <th class="coe-col-center">Status</th>
                                <th>My Role</th>
                                <th>Examination Drive</th>
                                <th>Course</th>
                                <th>Subject / Component</th>
                                <th>Topic</th>
                                <th>Exam Mode</th>
                                <th>Venue</th>
                                <th>OTs</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($duties as $d)
                                <tr>
                                    <td></td>
                                    <td class="text-nowrap">{{ $d['date'] }}</td>
                                    <td class="coe-col-center"><span class="mid-when is-{{ $d['when'] }}">{{ $whenLabel[$d['when']] }}</span>
                                        @unless ($d['frozen'])
                                            <br><span class="mid-provisional" title="Assigned on Venue Allocation; the seating plan is not frozen yet, so it may still change.">Not frozen</span>
                                        @endunless
                                    </td>
                                    <td class="mid-role">{{ $d['role'] }}</td>
                                    <td>{{ $d['drive'] }}</td>
                                    <td>{{ $d['course'] }}</td>
                                    <td>{{ $d['paper'] }}</td>
                                    <td>{{ $d['topic'] ?: '—' }}</td>
                                    <td>{{ $d['mode'] }}</td>
                                    {{-- Room, with Building · Floor under it (were three columns; the table ran off the screen). --}}
                                    <td><span class="fw-semibold">{{ $d['room'] }}</span>
                                        <span class="mid-where">{{ $d['building'] }} · {{ $d['floor'] }}</span></td>
                                    <td>{{ $d['ots'] }}</td>
                                    <td><div class="mid-acts">
                                        <a class="mid-act" href="{{ route('admin.coe.venue-allocation.show', $d['id']) }}" title="Who sits where in this room">
                                            <i class="bi bi-eye" aria-hidden="true"></i><span>View Seating</span></a>
                                        @if ($d['frozen'])
                                            <a class="mid-act" href="{{ route('admin.coe.venue-allocation.print', $d['id']) }}" target="_blank" rel="noopener" title="Print the room's seating plan">
                                                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span></a>
                                        @endif
                                        @if ($d['cancellable'])
                                            {{-- Until the day before the exam; a reason is required and goes to COE. --}}
                                            <button type="button" class="mid-act mid-act--cancel" title="Cancel this duty (COE is told)"
                                                    data-url="{{ route('admin.coe.my-invigilation.cancel', $d['id']) }}"
                                                    data-what="{{ $d['role'] }} · {{ $d['paper'] }} · {{ $d['date'] }} · {{ $d['room'] }}">
                                                <i class="bi bi-x-circle" aria-hidden="true"></i><span>Cancel Duty</span></button>
                                        @endif
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="midTable"></div>
            </div>
        </div>
    </div>
</div>
@include('admin.coe.partials.print_brand')
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';
    // Soonest first, as the server orders it: no client re-sort by default.
    CoeGrid.init({
        table: '#midTable',
        title: 'My Invigilation Duty',
        snoCol: 0,
        order: [],
        noSort: [0, 11],
        exclude: [11],
        filters: { '#midFilterWhen': 2 },
        reset: '#midResetFilters',
        download: '#midDownloadBtn',
        print: '#midPrintBtn',
        searchToggle: '#midSearchToggle',
        searchSlot: '#midDtSearch',
        empty: { title: 'No Invigilation Duty', text: 'Duties appear here once the Controller of Examinations assigns you to a room on Venue Allocation.' }
    });

    // Cancel Duty: a reason is required; COE gets it in a bell and assigns someone else.
    $('#midTable').on('click', '.mid-act--cancel', function () {
        var $btn = $(this);
        Swal.fire({
            icon: 'warning',
            title: 'Cancel invigilation duty?',
            text: $btn.attr('data-what'),
            input: 'textarea',
            inputLabel: 'Reason (required)',
            inputPlaceholder: 'Why can you not take this duty?',
            inputAttributes: { maxlength: 500 },
            showCancelButton: true,
            confirmButtonText: 'Cancel Duty',
            cancelButtonText: 'Keep Duty',
            inputValidator: function (v) { return $.trim(v || '') ? null : 'Please give the reason.'; }
        }).then(function (res) {
            if (!res.isConfirmed) { return; }
            $.ajax({ url: $btn.attr('data-url'), method: 'POST', data: { reason: $.trim(res.value) },
                     headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } })
                .done(function (r) {
                    Swal.fire({ icon: 'success', title: 'Duty cancelled', text: r.message }).then(function () { location.reload(); });
                })
                .fail(function (xhr) {
                    var r = xhr.responseJSON || {};
                    var msg = r.errors ? Object.keys(r.errors).map(function (k) { return r.errors[k][0]; }).join('\n') : (r.message || 'The duty could not be cancelled.');
                    Swal.fire({ icon: 'error', title: 'Not cancelled', text: msg });
                });
        });
    });
});
</script>
@endpush
