@extends('admin.layouts.master')
@section('title', 'Caretaker Master')
@section('page_title', 'Caretaker Master')
@section('page_subtitle', 'Manage guest house caretakers')
@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
      title="Caretaker Master"
      :items="[
        'Home',
        ['label' => 'Protocol', 'url' => route('protocol.dashboard')],
        'Caretaker Master',
      ]"
      buttonText="Add Caretaker"
      :buttonUrl="route('protocol.caretaker-master.create')"
      buttonIcon="add"
    />
    <div class="card">
      <div class="card-body">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
          <div class="section-sub">Manage guest house caretakers</div>
          <div class="programme-dt-search" data-dt-search-for="caretaker-master-table"></div>
        </div>

        <div class="programme-dt-panel">
          <div class="table-responsive">
            <x-data-table.table
              :columns="$pageData['columns']"
              :filters="[]"
              ajax-route="{{ route('protocol.caretaker-master.index') }}"
              id="caretaker-master-table"
            />
          </div>
        </div>

        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="caretaker-master-table"></div>
      </div>
    </div>
  </div>
@endsection
