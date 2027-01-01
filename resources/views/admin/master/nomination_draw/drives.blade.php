@extends('admin.layouts.master')

@section('title', 'Club and Society Result Drive')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .nd-page .nd-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .nd-page .nd-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .nd-page .nd-chip { display: inline-flex; align-items: center; padding: .2rem .65rem; border-radius: .375rem; font-size: .8125rem; font-weight: 500; background: var(--bs-secondary-bg); }
    .nd-page .nd-chip-PUBLISHED { background: var(--bs-success-bg-subtle); color: var(--bs-success-text-emphasis); }
    .nd-page .nd-chip-IN_PROGRESS { background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis); }
    .nd-page .nd-chip-COPIED { background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); }
    .nd-page .nd-action { display: inline-flex; flex-direction: column; align-items: center; gap: .125rem; font-size: .8125rem; text-decoration: none; min-width: 4.5rem; }
    .nd-page .nd-action.disabled { color: var(--bs-secondary-color); pointer-events: none; }
    .nd-page .nd-step { display: inline-block; padding: .35rem .85rem; border-radius: 999px; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); font-size: .875rem; }
    .nd-page .nd-steps li:first-child .nd-step { background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); border-color: transparent; }
    .nd-page .nd-segment { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .nd-page .nd-segment a { padding: .5rem 1.25rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .nd-page .nd-segment a.active { background: var(--bs-primary); color: #fff; }
    .nd-page .nd-segment a:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .nd-page .nd-tool { background: #fff; border: 1px solid var(--bs-border-color); color: var(--bs-primary); }
    .nd-page .nd-search { width: 14rem; }
    .nd-page .nd-hide { display: none; }
    @media print { .nd-noprint, .nd-page .nd-tool, .nd-page .nd-segment, .nd-page td:last-child, .nd-page th:last-child { display: none !important; } }
</style>
@endpush

@section('setup_content')
<div class="container-fluid nd-page">
    <x-breadcrum title="Club and Society Result Drive" />
    <x-session_message />

    {{-- Figma 01: the workflow, Active / Archived, Download and Print. --}}
    <div class="nd-card p-3 p-md-4 mb-3">
        <h2 class="h6 mb-3">Workflow for Office Bearer Selection</h2>
        <ol class="nd-steps list-unstyled d-flex flex-wrap align-items-center gap-2 mb-0">
            @foreach (['Nominations', 'Stage 1 · Select Members', 'Resolve Two-Post Selections', 'Stage 2 · Allocate Roles', 'Publish Appointment Order'] as $i => $step)
                <li class="d-inline-flex align-items-center gap-2">
                    <span class="nd-step">{{ $i + 1 }}. {{ $step }}</span>
                    @if (! $loop->last)<i class="bi bi-chevron-right nd-sub" aria-hidden="true"></i>@endif
                </li>
            @endforeach
        </ol>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="nd-segment" role="group" aria-label="Course status">
            <a class="{{ $status === 'active' ? 'active' : '' }}" @if ($status === 'active') aria-current="page" @endif href="{{ route('master.election.draw.index') }}">Active</a>
            <a class="{{ $status === 'archive' ? 'active' : '' }}" @if ($status === 'archive') aria-current="page" @endif href="{{ route('master.election.draw.index', ['status' => 'archive']) }}">Archived</a>
        </div>
        <div class="d-flex gap-2">
            @include('admin.master.partials.download_menu', [
                'excelHref' => route('master.election.draw.drives.export', ['format' => 'excel', 'status' => $status]), 'excelId' => 'ndXlsx',
                'pdfHref' => route('master.election.draw.drives.export', ['format' => 'pdf', 'status' => $status]), 'pdfId' => 'ndPdf',
                'buttonClass' => 'btn btn-light nd-tool',
            ])
            <button type="button" class="btn btn-light nd-tool" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print</button>
        </div>
    </div>

    <div class="nd-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 nd-noprint">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="ndCourseFilter" class="nd-sub mb-0">Filter</label>
                <select id="ndCourseFilter" class="form-select w-auto">
                    <option value="">Course Name</option>
                    @foreach ($drives->unique('coursePk') as $d)
                        <option value="{{ $d->coursePk }}">{{ $d->course }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-outline-danger" id="ndRemoveFilter">Remove Filter</button>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Columns <i class="bi bi-layout-three-columns" aria-hidden="true"></i></button>
                    <div class="dropdown-menu dropdown-menu-end p-2">
                        @foreach (['schedule' => 'Schedule Status', 'bodies' => 'Houses / Societies', 'nominations' => 'Nominations'] as $key => $label)
                            <div class="form-check">
                                <input class="form-check-input nd-col-toggle" type="checkbox" id="ndCol{{ $key }}" data-col="{{ $key }}" checked>
                                <label class="form-check-label" for="ndCol{{ $key }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
                <label for="ndSearch" class="visually-hidden">Search drives</label>
                <div class="input-group nd-search">
                    <span class="input-group-text bg-white" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="ndSearch" class="form-control" placeholder="Search" autocomplete="off">
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="ndDrivesTable">
                <caption class="visually-hidden">Election drives, one per course</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col">S.No.</th><th scope="col">Election Drive</th><th scope="col">Course</th>
                        <th scope="col" data-col="schedule">Schedule Status</th><th scope="col" data-col="bodies">Houses / Societies</th><th scope="col" data-col="nominations">Nominations</th>
                        <th scope="col">Randomisation</th><th scope="col" class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($drives as $d)
                        @php
                            $view   = $d->copied ? route('master.office.bearer.course', ['course' => $d->coursePk]) : route('master.election.draw.index', ['course' => $d->coursePk]);
                            $result = $d->copied ? $view : ($d->orderReady ? route('master.election.draw.order.show', ['course' => $d->coursePk]) : null);
                        @endphp
                        <tr class="nd-row" data-course="{{ $d->coursePk }}">
                            <td class="nd-sno">{{ $loop->iteration }}</td>
                            <td><a href="{{ $view }}">{{ $d->drive }}</a></td>
                            <td>{{ $d->course }}@if ($d->year) <span class="nd-sub">{{ $d->year }}</span>@endif</td>
                            <td data-col="schedule">{{ $d->schedule }}</td>
                            <td data-col="bodies">{{ $d->bodies }}</td>
                            <td data-col="nominations">{{ $d->nominations ?? '—' }}</td>
                            <td><span class="nd-chip nd-chip-{{ $d->state }}">{{ $d->label }}</span></td>
                            <td class="text-center text-nowrap">
                                <a class="nd-action" href="{{ $view }}" aria-label="View {{ $d->drive }}"><i class="bi bi-eye" aria-hidden="true"></i>View</a>
                                @if ($result)
                                    <a class="nd-action" href="{{ $result }}" aria-label="{{ $d->copied ? 'View result of' : 'Appointment order of' }} {{ $d->drive }}"><i class="bi bi-list-ol" aria-hidden="true"></i>{{ $d->copied ? 'View Result' : 'Appointment Order' }}</a>
                                @else
                                    <span class="nd-action disabled" aria-disabled="true" title="Available after Stage 2"><i class="bi bi-list-ol" aria-hidden="true"></i>Appointment Order</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="nd-sub text-center py-4">No course has Election Rules yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var table = document.getElementById('ndDrivesTable');
        if (!table) { return; }
        var rows = Array.prototype.slice.call(table.querySelectorAll('tr.nd-row'));
        var course = document.getElementById('ndCourseFilter');
        var search = document.getElementById('ndSearch');

        function apply() {
            var c = course.value, q = search.value.toLowerCase().trim(), n = 0;
            rows.forEach(function (tr) {
                var show = (c === '' || tr.dataset.course === c) && (q === '' || tr.textContent.toLowerCase().indexOf(q) !== -1);
                tr.style.display = show ? '' : 'none';
                if (show) { tr.querySelector('.nd-sno').textContent = ++n; }
            });
        }
        course.addEventListener('change', apply);
        search.addEventListener('input', apply);
        document.getElementById('ndRemoveFilter').addEventListener('click', function () { course.value = ''; search.value = ''; apply(); });

        document.querySelectorAll('.nd-col-toggle').forEach(function (box) {
            box.addEventListener('change', function () {
                table.querySelectorAll('[data-col="' + box.dataset.col + '"]').forEach(function (el) { el.classList.toggle('nd-hide', !box.checked); });
            });
        });

        // Download: the server export, narrowed to the course filter and the visible columns.
        function syncDownloads() {
            var cols = ['sno', 'drive', 'course', 'schedule', 'bodies', 'nominations', 'state'].filter(function (key) {
                var box = document.getElementById('ndCol' + key);
                return !box || box.checked;
            });
            ['ndXlsx', 'ndPdf'].forEach(function (id) {
                var link = document.getElementById(id);
                var url = new URL(link.href);
                url.searchParams.set('cols', cols.join(','));
                if (course.value) { url.searchParams.set('course', course.value); } else { url.searchParams.delete('course'); }
                link.href = url.toString();
            });
        }
        course.addEventListener('change', syncDownloads);
        document.getElementById('ndRemoveFilter').addEventListener('click', syncDownloads);
        document.querySelectorAll('.nd-col-toggle').forEach(function (box) { box.addEventListener('change', syncDownloads); });
        syncDownloads();
    })();
</script>
@endpush
