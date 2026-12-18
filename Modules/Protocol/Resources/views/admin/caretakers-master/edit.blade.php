@extends('admin.layouts.master')
@section('title', 'Edit Caretaker')
@section('page_title', 'Caretaker Master')
@section('page_subtitle', 'Update caretaker details')
@section('setup_content')
  @include('protocol::admin.caretakers-master.form', [
    'heading' => 'Edit Caretaker',
    'action' => route('protocol.caretaker-master.update', $caretaker),
    'method' => 'PUT',
  ])
@endsection
