@php use App\Models\Athletics\AthleticsEvent; @endphp
@extends('admin.layouts.master')

@section('title', 'Nomination for Individual Event')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Nomination for Individual Event" :showBack="false" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'route' => 'admin.athletics.reports.nominations.index', 'tab' => $filters['tab'],
        'params' => \Illuminate\Support\Arr::except($filters, 'tab'),
        'export' => 'admin.athletics.reports.nominations.export', 'exportParams' => $filters, 'prefix' => 'amNomRep',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <form method="GET" class="d-flex flex-wrap align-items-center gap-3" id="amNomRepFilters">
                    <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <span class="programme-dt-filters-label">Filter</span>
                    <div class="programme-dt-filter-select">
                        <select name="event" class="form-select" data-searchable="true" data-placeholder="Event" aria-label="Event">
                            <option value="">Event</option>
                            @foreach ($events as $e)
                                <option value="{{ $e->id }}" @selected($filters['event'] === $e->id)>{{ $e->name }}</option>
                            @endforeach
                        </select>
                    </div>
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
                    <a href="{{ route('admin.athletics.reports.nominations.index', ['tab' => $filters['tab']]) }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Remove Filter</a>
                </form>
                @include('admin.athletics.partials.grid_tools', ['table' => 'amNomRepTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amNomRepTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">OT Participant</th>
                                <th scope="col">Course</th>
                                <th scope="col">House</th>
                                <th scope="col">Event</th>
                                <th scope="col">Gender</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ \App\Http\Controllers\Admin\Athletics\AthleticsController::otLabel($row) }}</td>
                                    <td>{{ $row->course }}</td>
                                    <td>{{ $row->house_name ?? '—' }}</td>
                                    <td>{{ $row->event_name }}</td>
                                    <td>{{ AthleticsEvent::GENDERS[$row->event_gender] ?? $row->event_gender }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amNomRepTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amNomRepTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amNomRepTable',
        key: 'amNomRepGrid:hidden:v1',
        serial: 0,
        noSort: [0],
        exportKeys: ['sno', 'ot', 'course', 'house', 'event', 'gender'],
        links: ['amNomRepCsv', 'amNomRepExcel', 'amNomRepPdf', 'amNomRepPrint'],
        colvisGrid: '#amNomRepTableColvisGrid'
    });
    $('#amNomRepFilters select').on('change', function () { this.form.submit(); });
});
</script>
@endpush
