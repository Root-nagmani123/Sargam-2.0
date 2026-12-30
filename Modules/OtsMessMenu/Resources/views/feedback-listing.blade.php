@extends('admin.layouts.master')

@section('title', 'Mess Menu Feedback')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Mess Menu Feedback" :showBack="false">
        <a href="{{ route('mess-menu.feedback.average') }}" class="btn btn-outline-primary"><i class="bi bi-bar-chart me-1"></i>Average report</a>&emsp;
        @can('mess-menu.manage_daily_menus')
        <a href="{{ route('mess-menu.listing') }}" class="btn btn-outline-secondary"><i class="bi bi-list-ul me-1"></i>Menu listings</a>
        @endcan
    </x-breadcrum>
    <div class="card rounded-3 mb-3">
        <div class="card-body p-3">
            <div class="row g-3 align-items-end">
                <div class="col-md-4"><label for="messFeedbackCourse" class="form-label fw-semibold small mb-1">Course</label><select id="messFeedbackCourse" class="form-select"><option value="">All courses</option>@foreach($courses as $group => $groupCourses)<optgroup label="{{ $group }}">@foreach($groupCourses as $course)<option value="{{ $course->pk }}">{{ $course->course_name }}</option>@endforeach</optgroup>@endforeach</select></div>
                <div class="col-md-3"><label for="messFeedbackDateFrom" class="form-label fw-semibold small mb-1">Menu date from</label><input type="date" id="messFeedbackDateFrom" class="form-control"></div>
                <div class="col-md-3"><label for="messFeedbackDateTo" class="form-label fw-semibold small mb-1">Menu date to</label><input type="date" id="messFeedbackDateTo" class="form-control"></div>
                <div class="col-md-2 d-grid"><button type="button" class="btn btn-outline-secondary" id="messFeedbackFilterReset"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset</button></div>
            </div>
        </div>
    </div>
    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="dropdown">
                    <button type="button" class="btn programme-dt-btn-columns dropdown-toggle border-0 text-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Reports</button>
                    <ul class="dropdown-menu shadow-sm border-0 rounded-1 py-2">
                        <li><a class="dropdown-item js-feedback-export" href="{{ route('mess-menu.feedback.export', 'pdf') }}"><i class="bi bi-filetype-pdf text-danger me-2"></i>Download PDF</a></li>
                        <li><a class="dropdown-item js-feedback-export" href="{{ route('mess-menu.feedback.export', 'excel') }}"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Download Excel</a></li>
                    </ul>
                </div>
                <div class="programme-dt-search" data-dt-search-for="mess-menu-feedback-table"></div>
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
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = () => window.LaravelDataTables && window.LaravelDataTables['mess-menu-feedback-table'];
    const reload = () => { if (table()) table().ajax.reload(); };
    ['messFeedbackCourse', 'messFeedbackDateFrom', 'messFeedbackDateTo'].forEach(id => document.getElementById(id).addEventListener('change', reload));
    document.getElementById('messFeedbackFilterReset').addEventListener('click', function () {
        document.getElementById('messFeedbackCourse').value = '';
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
        window.location.href = this.href + (params.toString() ? '?' + params.toString() : '');
    }));
});
</script>
@endpush
