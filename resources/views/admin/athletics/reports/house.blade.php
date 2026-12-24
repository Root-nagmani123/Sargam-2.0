@extends('admin.layouts.master')

@section('title', $house->name.' House Champion')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum :title="$house->name.' House Champion'" :showBack="true" />

    <x-session_message />

    @include('admin.athletics.partials.report_bar', [
        'export' => 'admin.athletics.reports.houses.show.export', 'exportParams' => ['house' => $house->id], 'prefix' => 'amHouseYear',
    ])

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            @include('admin.athletics.reports._medal_table', [
                'lead' => 'Year', 'rows' => $rows, 'totals' => $totals, 'noun' => 'year',
                'medalLink' => fn ($row, $medal) => route('admin.athletics.reports.houses.list', [$house->id, $row->label, 'medal' => $medal]),
            ])
        </div>
    </div>
</div>
@endsection
