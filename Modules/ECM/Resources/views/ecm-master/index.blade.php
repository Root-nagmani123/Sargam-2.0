@extends('admin.layouts.master')

@section('title', 'Activity Master')

@section('setup_content')
    @include('ecm::partials.list-page', [
        'title' => 'Activity Master',
        'entity' => 'Activity',
        'nameField' => 'ecm_name',
        'nameLabel' => 'Activity Name',
        'storeUrl' => route('ecm.master.store'),
        'tableId' => 'ecm-master-table',
        'groupTypes' => $groupTypes,
    ])
@endsection
