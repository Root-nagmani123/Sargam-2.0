@extends('admin.layouts.master')

@section('title', 'My Requests')
@section('page_title', 'My Requests')
@section('page_subtitle', 'Track the status of requests you have raised')

@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
        title="My Requests"
        :items="[
            'Home',
            ['label' => 'Protocol', 'url' => route('protocol.dashboard')],
            'My Requests',
        ]"
        buttonText="Add New Request"
        :buttonUrl="route('protocol.requests.create')"
        buttonIcon="add"
    />

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
      @include('protocol::partials.type-tabs', ['tabs' => $pageData['tabs']])
    </div>

    <div class="card">
      <div class="card-body">
        @if (session('success'))
          <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
          <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
            <select id="my-requests-status-filter" class="form-select w-auto" aria-label="Filter by status">
              <option value="">All statuses</option>
              @foreach (config('protocol.statuses', []) as $status => $label)
                <option value="{{ $status }}">{{ $label }}</option>
              @endforeach
            </select>
            <div class="programme-dt-search" data-dt-search-for="my-requests-table"></div>
          </div>
        </div>

        <div class="programme-dt-panel">
          <div class="table-responsive">
            <x-data-table.table
                :columns="$pageData['columns']"
                :filters="[]"
                :initial-order="[]"
                ajax-route="{{ route('protocol.requests.my') }}"
                id="my-requests-table"
            />
          </div>
        </div>

        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="my-requests-table"></div>
      </div>
    </div>

    @include('protocol::partials.protocol-bill-modal', ['editable' => false])
    @include('protocol::partials.ticket-files-modal')
  </div>
@endsection

@push('scripts')
  <script>
    $(function () {
      var table = $('#my-requests-table').DataTable();

      table.on('preXhr.dt', function (event, settings, data) {
        data.status = $('#my-requests-status-filter').val();
      });

      $('#my-requests-status-filter').on('change', function () {
        table.draw();
      });

    });
  </script>
@endpush
