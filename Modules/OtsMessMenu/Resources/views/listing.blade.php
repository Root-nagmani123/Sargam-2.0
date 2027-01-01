@extends('admin.layouts.master')

@section('title', 'Daily Menu Listings')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
<div class="container-fluid mess-menu-page">
    <x-breadcrum title="Daily Menu Listings" :showBack="false">
        <a class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" href="{{ route('mess-menu.index') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Add daily menu</a>
    </x-breadcrum>
    <x-session_message />
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        @include('otsmessmenu::partials.tabs')
        <div class="d-flex flex-wrap gap-2 ms-auto">
            <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" id="restaurantMenuPdf" disabled><i class="bi bi-file-earmark-richtext" aria-hidden="true"></i><span>Restaurant menu PDF</span></button>
            @include('otsmessmenu::partials.download', ['pdf' => route('mess-menu.export', 'pdf'), 'excel' => route('mess-menu.export', 'excel'), 'linkClass' => 'js-menu-export'])
        </div>
    </div>
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select mm-filter-course">
                        <select id="messMenuCourse" class="form-select" data-searchable="true" data-placeholder="All courses" aria-label="Course"><option value="">All courses</option>@include('otsmessmenu::partials.course-options')</select>
                    </div>
                    <label class="mm-filter-date"><span>From</span><input type="date" id="messMenuDateFrom" class="form-control" aria-label="Menu date from"></label>
                    <label class="mm-filter-date"><span>To</span><input type="date" id="messMenuDateTo" class="form-control" aria-label="Menu date to"></label>
                    <button type="button" class="btn programme-dt-btn-reset" id="messMenuFilterReset">Reset Filters</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <button type="button" class="btn programme-dt-btn-columns" data-bs-toggle="modal" data-bs-target="#messMenuColumnModal" title="Show / hide columns"><span>Columns</span><i class="bi bi-layout-three-columns" aria-hidden="true"></i></button>
                    <div class="programme-dt-search" data-dt-search-for="mess-daily-menu-table"></div>
                </div>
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
@include('otsmessmenu::partials.column-visibility', ['tableId' => 'mess-daily-menu-table'])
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
    // jQuery, because Select2 fires jQuery events only
    $('#messMenuCourse, #messMenuDateFrom, #messMenuDateTo').on('change', function () { reload(); updateRestaurantButton(); });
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
        $('#messMenuCourse').val('').trigger('change.select2');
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
        const search = table() ? table().search().trim() : '';
        if (search) params.set('search', search);
        const cols = window.messMenuVisibleColumns();
        if (cols) params.set('cols', cols);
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
