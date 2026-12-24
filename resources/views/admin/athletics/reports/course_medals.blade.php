@extends('admin.layouts.master')

@section('title', 'Course wise Medal')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Course wise Medal" :showBack="false" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'route' => 'admin.athletics.reports.course-medals.index', 'tab' => $filters['tab'],
        'params' => \Illuminate\Support\Arr::except($filters, 'tab'),
        'export' => 'admin.athletics.reports.course-medals.export', 'exportParams' => $filters, 'prefix' => 'amCourseMed',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <form method="GET" class="d-flex flex-wrap align-items-center gap-3" id="amCourseMedFilters">
                    <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="course" class="form-select" data-searchable="true" data-placeholder="Course" aria-label="Course">
                            <option value="">Course</option>
                            @foreach ($courses as $pk => $label)
                                <option value="{{ $pk }}" @selected($filters['course'] === (int) $pk)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <a href="{{ route('admin.athletics.reports.course-medals.index', ['tab' => $filters['tab']]) }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                @include('admin.athletics.partials.grid_tools', ['table' => 'amCourseMedTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amCourseMedTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table am-total-table">
                        <thead>
                            <tr>
                                <th scope="col">Course</th>
                                <th scope="col">Year</th>
                                <th scope="col" class="text-center">Gold</th>
                                <th scope="col" class="text-center">Silver</th>
                                <th scope="col" class="text-center">Bronze</th>
                                <th scope="col" class="text-center">Total Medals</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>{{ $row->label }}</td>
                                    <td>{{ $row->year ?: '—' }}</td>
                                    @include('admin.athletics.partials.medal_cells', ['row' => $row])
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($rows->isNotEmpty())
                            <tfoot>
                                <tr>
                                    <th scope="row">All {{ $rows->count() }} {{ \Illuminate\Support\Str::plural('course', $rows->count()) }}</th>
                                    <th></th>
                                    <th class="text-center">{{ $totals->gold }}</th>
                                    <th class="text-center">{{ $totals->silver }}</th>
                                    <th class="text-center">{{ $totals->bronze }}</th>
                                    <th class="text-center">{{ $totals->total }}</th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amCourseMedTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amCourseMedTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amCourseMedTable',
        key: 'amCourseMedGrid:hidden:v1',
        exportKeys: ['course', 'year', 'gold', 'silver', 'bronze', 'total'],
        links: ['amCourseMedCsv', 'amCourseMedExcel', 'amCourseMedPdf', 'amCourseMedPrint'],
        colvisGrid: '#amCourseMedTableColvisGrid'
    });
    $('#amCourseMedFilters select').on('change', function () { this.form.submit(); });
});
</script>
@endpush
