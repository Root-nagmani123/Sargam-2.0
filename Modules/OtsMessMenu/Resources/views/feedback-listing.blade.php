@extends('admin.layouts.master')

@section('title', 'Mess Menu Feedback')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
<div class="container-fluid mess-menu-page">
    <x-breadcrum title="Mess Menu Feedback" :showBack="false" />
    <x-session_message />
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        @include('otsmessmenu::partials.tabs')
        <div class="d-flex flex-wrap gap-2 ms-auto">
            @include('otsmessmenu::partials.download', ['pdf' => route('mess-menu.feedback.export', 'pdf'), 'excel' => route('mess-menu.feedback.export', 'excel'), 'linkClass' => 'js-feedback-export'])
        </div>
    </div>
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select mm-filter-course">
                        <select id="messFeedbackCourse" class="form-select" data-searchable="true" data-placeholder="All courses" aria-label="Course"><option value="">All courses</option>@include('otsmessmenu::partials.course-options')</select>
                    </div>
                    <label class="mm-filter-date"><span>From</span><input type="date" id="messFeedbackDateFrom" class="form-control" aria-label="Menu date from"></label>
                    <label class="mm-filter-date"><span>To</span><input type="date" id="messFeedbackDateTo" class="form-control" aria-label="Menu date to"></label>
                    <button type="button" class="btn programme-dt-btn-reset" id="messFeedbackFilterReset">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <button type="button" class="btn programme-dt-btn-columns" data-bs-toggle="modal" data-bs-target="#messMenuColumnModal" title="Show / hide columns"><span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i></button>
                    <div class="programme-dt-search" data-dt-search-for="mess-menu-feedback-table"></div>
                </div>
            </div>
            <div class="programme-dt-panel">
                <div class="table-responsive">{!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}</div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="mess-menu-feedback-table"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
@include('otsmessmenu::partials.column-visibility', ['tableId' => 'mess-menu-feedback-table'])
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = () => window.LaravelDataTables && window.LaravelDataTables['mess-menu-feedback-table'];
    const reload = () => { if (table()) table().ajax.reload(); };
    // jQuery, because Select2 fires jQuery events only
    $('#messFeedbackCourse, #messFeedbackDateFrom, #messFeedbackDateTo').on('change', reload);
    document.getElementById('messFeedbackFilterReset').addEventListener('click', function () {
        $('#messFeedbackCourse').val('').trigger('change.select2');
        document.getElementById('messFeedbackDateFrom').value = '';
        document.getElementById('messFeedbackDateTo').value = '';
        reload();
    });
    document.querySelectorAll('.js-feedback-export').forEach(link => link.addEventListener('click', function (event) {
        event.preventDefault();
        const params = new URLSearchParams();
        const course = document.getElementById('messFeedbackCourse').value;
        const from = document.getElementById('messFeedbackDateFrom').value;
        const to = document.getElementById('messFeedbackDateTo').value;
        if (course) params.set('course', course);
        if (from) params.set('date_from', from);
        if (to) params.set('date_to', to);
        const search = table() ? table().search().trim() : '';
        if (search) params.set('search', search);
        const cols = window.messMenuVisibleColumns();
        if (cols) params.set('cols', cols);
        window.location.href = this.href + (params.toString() ? '?' + params.toString() : '');
    }));
});
</script>
@endpush
