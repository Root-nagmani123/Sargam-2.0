@extends('admin.layouts.master')

@section('title', 'Result Compilation')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<style>
/* "(Re-exam)" after the subject (Figma Result Compilation) */
.rcp-reexam-tag { color: var(--coe-brand); }
</style>
@endpush

@section('setup_content')
@php $isArchived = $scope === 'archived'; @endphp
<div class="container-fluid coe-page">
    <x-breadcrum title="Result Compilation" :showBack="false"
                 :items="['Setup', 'COE', 'Result Management', 'Result Compilation']">
    </x-breadcrum>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <nav class="coe-tabs" aria-label="Course scope">
            <a href="{{ route('admin.coe.result-compilation.index') }}"
               class="coe-tab {{ $isArchived ? '' : 'is-active' }}" @unless ($isArchived) aria-current="page" @endunless>Active</a>
            <a href="{{ route('admin.coe.result-compilation.index', ['scope' => 'archived']) }}"
               class="coe-tab {{ $isArchived ? 'is-active' : '' }}" @if ($isArchived) aria-current="page" @endif>Archived</a>
        </nav>
        <div class="d-flex flex-wrap gap-2 coe-secondary-actions">
            @include('admin.coe.partials.download_menu', ['prefix' => 'rcp'])
            <button type="button" id="rcpPrintBtn" class="btn programme-dt-btn-columns" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select id="rcpFilterCourse" class="form-select" data-placeholder="Course" aria-label="Course">
                            <option value="">Course</option>
                            @foreach ($courses as $c)
                                <option value="{{ $c }}">{{ $c }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Subject and Component (tester, 2026-12-02); they narrow with the Course picked. --}}
                    <div class="programme-dt-filter-select">
                        <select id="rcpFilterSubject" class="form-select" data-placeholder="Subject" aria-label="Subject">
                            <option value="">Subject</option>
                            @foreach (collect($rows)->pluck('subject')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select id="rcpFilterComponent" class="form-select" data-placeholder="Component" aria-label="Component">
                            <option value="">Component</option>
                            @foreach (collect($rows)->pluck('components')->flatten()->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Faculty: the names in "Marks Given By" (tester, 2026-12-03). --}}
                    <div class="programme-dt-filter-select">
                        <select id="rcpFilterFaculty" class="form-select" data-placeholder="Faculty" aria-label="Faculty">
                            <option value="">Faculty</option>
                            @foreach (collect($rows)->pluck('given_by')->flatten()->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" id="rcpResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                            data-bs-toggle="modal" data-bs-target="#rcpColumnVisibilityModal" title="Show / hide columns">
                        <span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="rcpDtSearch" class="programme-dt-search d-none" data-dt-search-for="rcpTable"></div>
                    <button type="button" id="rcpSearchToggle" class="coe-search-toggle"
                            aria-controls="rcpDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="rcpTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table coe-table--no-sno">
                        <thead>
                            <tr>
                                <th scope="col">Course</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Topic</th>
                                <th scope="col">Marks Given By</th>
                                <th scope="col">Marks Entry</th>
                                <th scope="col">Pending</th>
                                <th scope="col">Passing Average</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    // One row = one examination drive × subject: a main row opens with ?drive=,
                                    // a re-exam row (ResultMarksService::reexamCompilationRows) with ?reexam=.
                                    $q = ['course' => $row['course_pk'], 'subject' => $row['subject_pk'], 'scope' => $scope]
                                        + ($row['reexam'] ? ['reexam' => $row['reexam']] : [])
                                        + (($row['drive_id'] ?? null) ? ['drive' => $row['drive_id']] : []);
                                @endphp
                                <tr data-course="{{ $row['course'] }}" data-subject="{{ $row['subject'] }}"
                                    data-components="{{ json_encode(array_values($row['components'] ?? [])) }}"
                                    data-given-by="{{ json_encode(array_values($row['given_by'] ?? [])) }}"
                                    data-drive="{{ ($row['drive_id'] ?? null) ?: $row['reexam'] }}">
                                    {{-- The Course filter matches the course name exactly, not the drive under it. --}}
                                    <td data-search="{{ $row['course'] }}">
                                        {{ $row['course'] }}
                                        @if (! empty($row['drive']))<div class="coe-muted small">{{ $row['drive'] }}</div>@endif
                                    </td>
                                    <td class="coe-col-wrap">
                                        {{ $row['subject'] }}
                                        <div class="coe-muted small">{{ $row['code'] !== '' ? $row['code'].' · ' : '' }}Maximum {{ \App\Services\COE\ResultMarksService::number($row['max']) }}@if ($row['reexam']) <span class="rcp-reexam-tag">(Re-exam)</span>@endif</div>
                                        @if (! empty($row['components']))<div class="coe-muted small">{{ implode(', ', $row['components']) }}</div>@endif
                                    </td>
                                    {{-- One line per component that has a topic. --}}
                                    <td class="coe-col-wrap">
                                        @forelse ($row['topics'] ?? [] as $topic)
                                            <div>{{ $topic }}</div>
                                        @empty
                                            —
                                        @endforelse
                                    </td>
                                    {{-- Faculty, or the Training Section for a Director Assessment paper. --}}
                                    <td class="coe-col-wrap">
                                        {{ implode(', ', $row['given_by'] ?? []) ?: '—' }}
                                        @if (! empty($row['director']))<div class="coe-muted small">Director assessment · not faculty marks</div>@endif
                                        {{-- The Director's remarks per OT are on the Evaluated list (Director Remarks column). --}}
                                        @if (! empty($row['director_remarks']) && $row['approved'] > 0)
                                            <a class="small" href="{{ route('admin.coe.result-compilation.participants', $q + ['status' => 'evaluated']) }}">
                                                <i class="bi bi-chat-left-text" aria-hidden="true"></i> View Director remarks
                                            </a>
                                        @endif
                                    </td>
                                    {{-- OTs with every component of the subject approved; opens the Evaluated list. --}}
                                    <td data-order="{{ $row['approved'] }}" title="{{ $row['approved'] }} of {{ $row['total'] }} participants evaluated">
                                        <a href="{{ route('admin.coe.result-compilation.participants', $q + ['status' => 'evaluated']) }}">{{ $row['approved'] }}</a>
                                    </td>
                                    <td data-order="{{ $row['pending'] }}">
                                        <a href="{{ route('admin.coe.result-compilation.participants', $q + ['status' => 'pending']) }}">{{ $row['pending'] }}</a>
                                    </td>
                                    <td>{{ $row['average'] === null ? '—' : $row['average'].'%' }}</td>
                                    <td>
                                        @if ($row['pending'] > 0 && ! $isArchived && $row['blocker'])
                                            <span class="coe-muted small">{{ $row['blocker'] }}</span>
                                        @elseif ($row['pending'] > 0 && ! $isArchived)
                                            <button type="button" class="coe-act coe-act--edit coe-act--wide rcp-notify"
                                                    data-course="{{ $row['course_pk'] }}" data-subject="{{ $row['subject_pk'] }}"
                                                    data-reexam="{{ $row['reexam'] }}" data-drive="{{ $row['drive_id'] ?? '' }}">
                                                <span class="coe-act__icon"><i class="bi bi-chat-square-dots" aria-hidden="true"></i></span>
                                                <span class="coe-act__label">Notify for Pending</span>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="rcpTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.coe.partials.colvis_modal', ['id' => 'rcpColumnVisibilityModal', 'grid' => 'rcpColumnToggleGrid'])
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    var dt = CoeGrid.init({
        table: '#rcpTable',
        title: @json($isArchived ? 'Result Compilation - Archived' : 'Result Compilation'),
        snoCol: false,
        order: [],
        noSort: [7],
        exclude: [7],
        filters: { '#rcpFilterCourse': 0 },
        rowFilters: { '#rcpFilterSubject': 'subject' },
        reset: '#rcpResetFilters',
        download: '#rcpDownloadExcel',
        pdf: '#rcpDownloadPdf',
        print: '#rcpPrintBtn',
        searchToggle: '#rcpSearchToggle',
        searchSlot: '#rcpDtSearch',
        colvisGrid: '#rcpColumnToggleGrid',
        colvisKey: 'coeResultCompilation:hiddenColumns:v3',
        empty: { title: 'No Results', zeroTitle: 'No Results Found', text: 'Results appear here once faculty approve marks in Result Entry, or the Training Section sends the Director assessment.' }
    });

    // Component / Faculty: a row (drive × subject) matches when any of its components, or any
    // name in its "Marks Given By", is the one picked.
    var $component = $('#rcpFilterComponent');
    var $faculty = $('#rcpFilterFaculty');
    var preset = @json($preset);
    var onlyDrive = preset.drive ? String(preset.drive) : '';   // from the bell; Remove Filter drops it
    [[$component, 'Component'], [$faculty, 'Faculty']].forEach(function (f) {
        if (window.DropdownSearch) { window.DropdownSearch.init(f[0][0], { placeholder: f[1], allowClear: false }); }
    });
    function listOf(node, attr) {
        try { return JSON.parse((node && node.getAttribute(attr)) || '[]'); } catch (e) { return []; }
    }
    $.fn.dataTable.ext.search.push(function (settings, data, index) {
        if (settings.nTable.id !== 'rcpTable') { return true; }
        var node = dt.row(index).node();
        if (onlyDrive && (!node || node.getAttribute('data-drive') !== onlyDrive)) { return false; }
        if ($component.val() && listOf(node, 'data-components').indexOf($component.val()) === -1) { return false; }
        if ($faculty.val() && listOf(node, 'data-given-by').indexOf($faculty.val()) === -1) { return false; }
        return true;
    });
    $component.add($faculty).on('change', function () { dt.draw(); });
    $('#rcpResetFilters').on('click', function () {
        onlyDrive = '';
        $component.add($faculty).val('').trigger('change.select2');
        dt.draw();
    });

    // Opened from a COE bell (faculty approved marks / Director assessment sent): land on that
    // course, subject, component and faculty (and its drive).
    if (preset.course) { $('#rcpFilterCourse').val(preset.course).trigger('change'); }
    [['#rcpFilterSubject', preset.subject], ['#rcpFilterComponent', preset.component], ['#rcpFilterFaculty', preset.faculty]]
        .forEach(function (p) { if (p[1]) { $(p[0]).val(p[1]).trigger('change.select2'); } });
    if (onlyDrive || preset.subject || preset.component || preset.faculty) { dt.draw(); }

    // Bell notification to whoever still owes marks for this course + subject: the faculty, or
    // the Training Section for a Director assessment.
    $('#rcpTable').on('click', '.rcp-notify', function () {
        var $btn = $(this).prop('disabled', true);
        $.ajax({
            url: @json(route('admin.coe.result-compilation.notify')),
            method: 'POST',
            data: { course: $btn.data('course'), subject: $btn.data('subject'), reexam: $btn.data('reexam') || '', drive: $btn.data('drive') || '' },
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).done(function (res) {
            Swal.fire({ icon: 'success', title: 'Notify for Pending', text: res.message });
        }).fail(function (xhr) {
            Swal.fire({ icon: 'error', title: 'Notify for Pending',
                text: (xhr.responseJSON && xhr.responseJSON.message) || 'Could not send the reminder.' });
        }).always(function () { $btn.prop('disabled', false); });
    });
});
</script>
@endpush
