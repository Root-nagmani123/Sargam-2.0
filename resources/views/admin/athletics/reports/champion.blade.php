@php use App\Http\Controllers\Admin\Athletics\ReportController; @endphp
@extends('admin.layouts.master')

@section('title', 'Overall Champion')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Overall Champion" :showBack="false" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'route' => 'admin.athletics.reports.champion.index', 'tab' => $filters['tab'],
        'params' => \Illuminate\Support\Arr::except($filters, 'tab'),
        'export' => 'admin.athletics.reports.champion.export', 'exportParams' => $filters, 'prefix' => 'amChamp',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <form method="GET" class="d-flex flex-wrap align-items-center gap-3" id="amChampFilters">
                    <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="course" class="form-select" data-searchable="true" data-placeholder="All courses" aria-label="Course">
                            <option value="">All courses</option>
                            @foreach ($courses as $pk => $label)
                                <option value="{{ $pk }}" @selected($filters['course'] === (int) $pk)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="years" class="form-select" data-searchable="true" aria-label="Year range">
                            @foreach ([1 => 'Last 1 year', 3 => 'Last 3 years', 5 => 'Last 5 years', 10 => 'Last 10 years'] as $n => $label)
                                <option value="{{ $n }}" @selected($filters['years'] === $n)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="end_year" class="form-select" data-searchable="true" aria-label="End year">
                            @for ($y = now()->year; $y >= now()->year - 15; $y--)
                                <option value="{{ $y }}" @selected($filters['end_year'] === $y)>End year: {{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <a href="{{ route('admin.athletics.reports.champion.index', ['tab' => $filters['tab']]) }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                @include('admin.athletics.partials.grid_tools', ['table' => 'amChampTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amChampTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Year</th>
                                <th scope="col">Course</th>
                                <th scope="col">Overall Champion</th>
                                <th scope="col">House</th>
                                <th scope="col">Category</th>
                                <th scope="col">Events Won</th>
                                <th scope="col" class="text-center">Medals (G/S/B)</th>
                                <th scope="col" class="text-center">Total Points</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row->year }}</td>
                                    <td>{{ $row->course }}</td>
                                    <td data-search="{{ $row->label }}">
                                        <div class="fw-medium">{{ $row->name }}</div>
                                        @if (filled($row->ot_code))
                                            <div class="am-fact__label">OT Code: {{ $row->ot_code }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $row->house }}</td>
                                    <td>{{ $row->category }}</td>
                                    <td class="am-col-wrap">{{ $row->events_won }}</td>
                                    <td class="text-center" data-order="{{ $row->gold * 10000 + $row->silver * 100 + $row->bronze }}">{{ $row->gold }} / {{ $row->silver }} / {{ $row->bronze }}</td>
                                    <td class="text-center fw-semibold" data-order="{{ $row->points }}">{{ rtrim(rtrim(number_format($row->points, 2, '.', ''), '0'), '.') }}</td>
                                    <td>
                                        <a class="am-count-link" href="{{ route('admin.athletics.reports.champion.show', [$row->course_pk, $row->student_pk]) }}">View report</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amChampTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amChampTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amChampTable',
        key: 'amChampGrid:hidden:v2',
        serial: 0,
        noSort: [0, 9],
        exportKeys: ['sno', 'year', 'course', 'champion', 'house', 'category', 'events', 'medals', 'points', ''],
        links: ['amChampCsv', 'amChampExcel', 'amChampPdf', 'amChampPrint'],
        colvisGrid: '#amChampTableColvisGrid'
    });
    $('#amChampFilters select').on('change', function () { this.form.submit(); });
});
</script>
@endpush
