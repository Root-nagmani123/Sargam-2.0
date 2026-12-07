@extends('admin.layouts.master')

@section('title', 'ECM Master')

@section('setup_content')
    @include('ecm::partials.list-page', [
        'title' => 'ECM Master',
        'entity' => 'ECM',
        'nameField' => 'ecm_name',
        'nameLabel' => 'ECM Name',
        'storeUrl' => route('ecm.master.store'),
        'tableId' => 'ecm-master-table',
    ])
@endsection
