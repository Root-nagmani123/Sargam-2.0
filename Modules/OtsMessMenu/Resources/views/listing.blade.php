@extends('admin.layouts.master')

@section('title', 'Daily Menu Listings')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Daily Menu Listings" :showBack="false">
        @can('mess-menu.view_feedback')
        <a class="btn btn-outline-primary" href="{{ route('mess-menu.feedback.average') }}"><i class="bi bi-bar-chart me-1"></i>Feedback average report</a>&emsp;
        <a class="btn btn-outline-secondary" href="{{ route('mess-menu.feedback.listing') }}"><i class="bi bi-chat-square-text me-1"></i>Feedback</a>&emsp;
        @endcan
        @can('mess-menu.view_recipe_report')
        <a class="btn btn-outline-primary" href="{{ route('mess-menu.recipe-report') }}"><i class="bi bi-list-ol me-1"></i>Recipe report</a>&emsp;
        @endcan
        <a class="btn btn-success" href="{{ route('mess-menu.index') }}"><i class="bi bi-plus-lg me-1"></i>Add daily menu</a>
    </x-breadcrum>
    <x-session_message />
    <div class="card rounded-3 mb-3">
        <div class="card-body p-3">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="messMenuCourse" class="form-label fw-semibold small mb-1">Course</label>
                    <select id="messMenuCourse" class="form-select"><option value="">All courses</option>@foreach($courses as $group => $groupCourses)<optgroup label="{{ $group }}">@foreach($groupCourses as $course)<option value="{{ $course->pk }}">{{ $course->course_name }}</option>@endforeach</optgroup>@endforeach</select>
                </div>
                <div class="col-md-3"><label for="messMenuDateFrom" class="form-label fw-semibold small mb-1">From date</label><input type="date" id="messMenuDateFrom" class="form-control"></div>
                <div class="col-md-3"><label for="messMenuDateTo" class="form-label fw-semibold small mb-1">To date</label><input type="date" id="messMenuDateTo" class="form-control"></div>
                <div class="col-md-2 d-grid"><button type="button" class="btn btn-outline-secondary" id="messMenuFilterReset"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset</button></div>
            </div>
        </div>
    </div>
    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-success" id="restaurantMenuPdf" disabled title="Select a course and both dates to generate this PDF"><i class="bi bi-file-earmark-richtext me-1"></i>Restaurant menu PDF</button>
                    <div class="dropdown">
                        <button type="button" class="btn programme-dt-btn-columns dropdown-toggle border-0 text-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Reports</button>
                        <ul class="dropdown-menu shadow-sm border-0 rounded-1 py-2">
                            <li><a class="dropdown-item js-menu-export" data-format="pdf" href="{{ route('mess-menu.export', 'pdf') }}"><i class="bi bi-filetype-pdf text-danger me-2"></i>Download PDF</a></li>
                            <li><a class="dropdown-item js-menu-export" data-format="excel" href="{{ route('mess-menu.export', 'excel') }}"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Download Excel</a></li>
                        </ul>
                    </div>
                </div>
                <div class="programme-dt-search" data-dt-search-for="mess-daily-menu-table"></div>
            </div>
            <div class="programme-dt-panel">
                <div class="table-responsive">{!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}</div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="mess-daily-menu-table"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = () => window.LaravelDataTables && window.LaravelDataTables['mess-daily-menu-table'];
    const reload = () => { if (table()) table().ajax.reload(); };
    const updateRestaurantButton = function () {
        const course = document.getElementById('messMenuCourse').value;
        const from = document.getElementById('messMenuDateFrom').value;
        const to = document.getElementById('messMenuDateTo').value;
        const valid = !!course && !!from && !!to && from <= to && (Date.parse(to) - Date.parse(from)) / 86400000 <= 30;
        const button = document.getElementById('restaurantMenuPdf');
        button.disabled = !valid;
        button.title = valid ? 'Generate a restaurant-style menu for this course and date range' : 'Select a course and a date range of up to 31 days';
    };
    ['messMenuCourse', 'messMenuDateFrom', 'messMenuDateTo'].forEach(id => document.getElementById(id).addEventListener('change', function () { reload(); updateRestaurantButton(); }));
    updateRestaurantButton();
    document.getElementById('restaurantMenuPdf').addEventListener('click', function () {
        if (this.disabled) return;
        const params = new URLSearchParams({
            course: document.getElementById('messMenuCourse').value,
            date_from: document.getElementById('messMenuDateFrom').value,
            date_to: document.getElementById('messMenuDateTo').value
        });
        window.location.href = @json(route('mess-menu.restaurant-pdf')) + '?' + params.toString();
    });
    document.getElementById('messMenuFilterReset').addEventListener('click', function () {
        document.getElementById('messMenuCourse').value = '';
        document.getElementById('messMenuDateFrom').value = '';
        document.getElementById('messMenuDateTo').value = '';
        reload();
        updateRestaurantButton();
    });
    document.querySelectorAll('.js-menu-export').forEach(link => link.addEventListener('click', function (event) {
        event.preventDefault();
        const params = new URLSearchParams();
        const course = document.getElementById('messMenuCourse').value;
        const from = document.getElementById('messMenuDateFrom').value;
        const to = document.getElementById('messMenuDateTo').value;
        if (course) params.set('course', course);
        if (from) params.set('date_from', from);
        if (to) params.set('date_to', to);
        window.location.href = this.href + (params.toString() ? '?' + params.toString() : '');
    }));
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('.js-menu-delete-form');
        if (!form) return;
        event.preventDefault();
        if (!window.Swal) return;
        window.Swal.fire({
            title: 'Delete this menu?',
            text: 'This will permanently remove the menu and its recipes.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete menu',
            cancelButtonText: 'Keep menu',
            confirmButtonColor: '#dc3545',
            reverseButtons: true
        }).then(result => {
            if (result.isConfirmed) HTMLFormElement.prototype.submit.call(form);
        });
    });
});
</script>
@endpush
