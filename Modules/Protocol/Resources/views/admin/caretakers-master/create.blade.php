@extends('admin.layouts.master')
@section('title', 'Add Caretaker')
@section('page_title', 'Caretaker Master')
@section('page_subtitle', 'Add a guest house caretaker')
@section('setup_content')
  @include('protocol::admin.caretakers-master.form', [
    'heading' => 'Add Caretaker',
    'action' => route('protocol.caretaker-master.store'),
    'method' => 'POST',
  ])
@endsection
