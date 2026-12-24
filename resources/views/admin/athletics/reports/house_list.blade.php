@php use App\Http\Controllers\Admin\Athletics\ReportController; @endphp
@extends('admin.layouts.master')

@section('title', $house->name.' '.$year.' Champion List')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum :title="$house->name.' '.$year.' Champion List'" :showBack="true" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'export' => 'admin.athletics.reports.houses.list.export',
        'exportParams' => ['house' => $house->id, 'year' => $year, 'medal' => $medal], 'prefix' => 'amHouseList',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Medal">
                @foreach ([null => 'All medals', 'gold' => 'Gold', 'silver' => 'Silver', 'bronze' => 'Bronze'] as $key => $label)
                    <a href="{{ route('admin.athletics.reports.houses.list', array_filter([$house->id, $year, 'medal' => $key ?: null])) }}"
                       class="{{ ($medal ?? '') === (string) $key ? 'ux4g-btn-primary' : 'ux4g-btn-outline-primary' }} ux4g-btn-s"
                       @if (($medal ?? '') === (string) $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 am-report-table am-total-table">
                    <thead>
                        <tr>
                            <th scope="col" style="width:20%">Event Code</th>
                            <th scope="col">Event Name</th>
                            <th scope="col" style="width:25%">Medal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ ReportController::eventCode($row->event_id) }}</td>
                                <td>{{ $row->event_name }}</td>
                                <td>{{ $row->medal_label }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center am-fact__label py-4">No medals for this selection.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($rows->isNotEmpty())
                        @php $events = $rows->unique('event_id')->count(); @endphp
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <th>{{ $events }} winning {{ \Illuminate\Support\Str::plural('event', $events) }}</th>
                                <th>{{ $rows->count() }} {{ $medal ? $medal.' ' : '' }}{{ \Illuminate\Support\Str::plural('medal', $rows->count()) }}</th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
