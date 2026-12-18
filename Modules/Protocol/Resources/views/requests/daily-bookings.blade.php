@extends('admin.layouts.master')

@section('title', 'Daily Vehicle Bookings')
@section('page_title', 'Daily Vehicle Bookings')
@section('page_subtitle', 'Review and manage daily vehicle bookings')

@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
      title="Daily Vehicle Bookings"
      :items="['Home', ['label' => 'Protocol', 'url' => route('protocol.dashboard')], 'Daily Vehicle Bookings']"
      buttonText="New Daily Booking"
      :buttonUrl="route('protocol.daily-vehicle-booking')"
      buttonIcon="add"
    />
    <div class="card">
      <div class="card-body">
        @if (session('success'))
          <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
          <div class="section-sub">Daily Vehicle Booking requests</div>
          <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
            <select id="daily-booking-status-filter" class="form-select w-auto" aria-label="Filter by status">
              <option value="">All statuses</option>
              @foreach ($pageData['statuses'] as $status => $label)
                <option value="{{ $status }}">{{ $label }}</option>
              @endforeach
            </select>
            <div class="programme-dt-search" data-dt-search-for="daily-bookings-table"></div>
          </div>
        </div>
        <div class="programme-dt-panel">
          <div class="table-responsive">
            <x-data-table.table
              :columns="$pageData['columns']"
              :filters="[]"
              :initial-order="[]"
              ajax-route="{{ route('protocol.daily-vehicle-bookings.index') }}"
              id="daily-bookings-table"
            />
          </div>
        </div>
        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="daily-bookings-table"></div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  $(function () {
    const table = $('#daily-bookings-table').DataTable();
    table.on('preXhr.dt', function (event, settings, data) {
      data.status = $('#daily-booking-status-filter').val();
    });
    $('#daily-booking-status-filter').on('change', function () {
      table.draw();
    });
  });
</script>
@endpush
