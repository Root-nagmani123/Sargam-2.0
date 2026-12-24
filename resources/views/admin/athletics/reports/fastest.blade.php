@php
    use App\Models\Athletics\AthleticsEvent;
    use App\Http\Controllers\Admin\Athletics\ReportController;
@endphp
@extends('admin.layouts.master')

@section('title', 'Fastest Participant')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Fastest Participant" :showBack="false" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'route' => 'admin.athletics.reports.fastest.index', 'tab' => $filters['tab'],
        'params' => \Illuminate\Support\Arr::except($filters, 'tab'),
        'export' => 'admin.athletics.reports.fastest.export', 'exportParams' => $filters, 'prefix' => 'amFast',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <form method="GET" class="d-flex flex-wrap align-items-center gap-3" id="amFastFilters">
                    <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="gender" class="form-select" data-searchable="true" data-placeholder="Gender" aria-label="Gender">
                            <option value="">Gender</option>
                            @foreach (AthleticsEvent::GENDERS as $key => $label)
                                <option value="{{ $key }}" @selected($filters['gender'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-filter-select">
                        <select name="house" class="form-select" data-searchable="true" data-placeholder="House" aria-label="House">
                            <option value="">House</option>
                            @foreach ($houses as $h)
                                <option value="{{ $h->id }}" @selected($filters['house'] === $h->id)>{{ $h->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <a href="{{ route('admin.athletics.reports.fastest.index', ['tab' => $filters['tab']]) }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                @include('admin.athletics.partials.grid_tools', ['table' => 'amFastTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amFastTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">OT Name</th>
                                <th scope="col">Course</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Year</th>
                                <th scope="col">Race</th>
                                <th scope="col">Running Time</th>
                                <th scope="col">Average Running Time</th>
                                <th scope="col">Gender</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>{{ $row->label }}</td>
                                    <td>{{ $row->course }}</td>
                                    <td>{{ $row->batch }}</td>
                                    <td>{{ $row->year }}</td>
                                    <td>{{ $row->event_name }}</td>
                                    <td data-order="{{ $row->best }}">{{ ReportController::seconds($row->best) }}</td>
                                    <td data-order="{{ $row->average }}">{{ ReportController::seconds($row->average) }}</td>
                                    <td>{{ $row->gender }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amFastTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amFastTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amFastTable',
        key: 'amFastGrid:hidden:v1',
        exportKeys: ['ot', 'course', 'batch', 'year', 'race', 'time', 'avg', 'gender'],
        links: ['amFastCsv', 'amFastExcel', 'amFastPdf', 'amFastPrint'],
        colvisGrid: '#amFastTableColvisGrid'
    });
    $('#amFastFilters select').on('change', function () { this.form.submit(); });
});
</script>
@endpush
