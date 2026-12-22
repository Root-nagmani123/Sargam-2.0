{{-- COE → Question Paper Management → Question Paper / Answer Key View, 2026-12-22.
     The papers the faculty ticked this person for ("Who can see your answer Key"), frozen and
     approved by the CC; View opens the View Question Paper page (paper + answer key).
     KeyViewQuestionPaperController / KeyViewPaperService. --}}
@extends('admin.layouts.master')

@section('title', 'Question Paper / Answer Key View')

@push('styles')
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid coe-page">
    <x-breadcrum title="Question Paper / Answer Key View" :showBack="false"
                 :items="['Setup', 'COE', 'Question Paper Management', 'Question Paper / Answer Key View']" />

    <x-session_message />

    <p class="coe-muted mb-3">
        Question papers and answer keys the faculty selected you to see, after the Course Coordinator approved them.
    </p>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar coe-toolbar coe-toolbar--compact">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="programme-dt-filters-label">Filter</span>

                    <div class="programme-dt-filter-select">
                        <select id="kvqFilterCourse" class="form-select" data-placeholder="Course" aria-label="Course">
                            <option value="">Course</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course }}">{{ $course }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="kvqFilterDrive" class="form-select" data-placeholder="Drive Name" aria-label="Drive Name">
                            <option value="">Drive Name</option>
                            @foreach ($drives as $drive)
                                <option value="{{ $drive }}">{{ $drive }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="button" id="kvqResetFilters" class="btn programme-dt-btn-reset">Remove Filter</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <div id="kvqDtSearch" class="programme-dt-search d-none" data-dt-search-for="kvqTable"></div>
                    <button type="button" id="kvqSearchToggle" class="coe-search-toggle"
                            aria-controls="kvqDtSearch" aria-expanded="false" title="Search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search</span>
                    </button>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="kvqTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Question paper Code</th>
                                <th scope="col">Question Paper Name</th>
                                <th scope="col">Course</th>
                                <th scope="col">Drive</th>
                                <th scope="col">Faculty</th>
                                <th scope="col">Approved On</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($papers as $paper)
                                <tr data-coe-paper="{{ $paper['paper_id'] }}">
                                    <td></td>
                                    <td>{{ $paper['code'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['name'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['course'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['drive'] }}</td>
                                    <td class="coe-col-wrap">{{ $paper['faculty'] }}</td>
                                    <td data-order="{{ $paper['approved_at']?->timestamp ?? 0 }}">{{ $paper['approved_at']?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <div class="coe-act-group" role="group" aria-label="Row actions">
                                            <button type="button" class="coe-act coe-act--view" data-coe-view="original">
                                                <span class="coe-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                <span class="coe-act__label">View Original Paper</span>
                                            </button>
                                            @if ($paper['has_translation'])
                                                <button type="button" class="coe-act coe-act--view" data-coe-view="translated">
                                                    <span class="coe-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                    <span class="coe-act__label">View Translated Paper</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="kvqTable"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/coe-grid.js') }}?v={{ @filemtime(public_path('js/coe-grid.js')) ?: time() }}"></script>
<script>
$(function () {
    'use strict';

    /* Column indexes — keep in step with the <thead>. */
    var COL = { sno: 0, course: 3, drive: 4, approved: 6, action: 7 };

    CoeGrid.init({
        table: '#kvqTable',
        title: 'Question Paper / Answer Key View',
        order: [[COL.approved, 'desc']],
        noSort: [COL.sno, COL.action],
        exclude: [COL.action],
        filters: {
            '#kvqFilterCourse': COL.course,
            '#kvqFilterDrive': COL.drive
        },
        reset: '#kvqResetFilters',
        searchToggle: '#kvqSearchToggle',
        searchSlot: '#kvqDtSearch',
        empty: {
            title: 'No Question Papers',
            zeroTitle: 'No Question Papers Found',
            text: 'No question paper has been shared with you yet. A paper shows here once its faculty selects you and the Course Coordinator approves it.'
        }
    });

    var VIEW = @json(route('admin.coe.key-view-question-paper.view', ['paper' => '__PAPER__', 'which' => '__WHICH__']));

    // View Original / Translated Paper: the View Question Paper page (paper + answer key).
    $('#kvqTable').on('click', '[data-coe-view]', function (e) {
        e.preventDefault();
        window.location.href = VIEW.replace('__PAPER__', $(this).closest('tr').attr('data-coe-paper'))
            .replace('__WHICH__', $(this).attr('data-coe-view'));
    });
});
</script>
@endpush
