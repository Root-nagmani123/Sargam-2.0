@extends('admin.layouts.master')
@section('title', 'Employee Bill Report')
@section('page_title', 'Employee Bill Report')
@section('page_subtitle', 'Generate a date-wise report of protocol bills')
@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
      title="Employee Bill Report"
      :items="[
        'Home',
        ['label' => 'Protocol', 'url' => route('protocol.dashboard')],
        ['label' => 'All Requests', 'url' => route('protocol.requests.all')],
        'Employee Bill Report',
      ]"
    />

    <x-session_message />
    @if ($errors->any())
      <div class="alert alert-danger" role="alert">
        <div class="fw-semibold mb-1">Please correct the following:</div>
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    @endif

    <div class="card">
      <div class="card-body">
        <p class="section-sub mb-4">
          Select a bill generation date range, optionally filter by requester and bill type, then generate one combined PDF or a ZIP containing a separate PDF for each bill. Ticket requests are not included because bills are not generated for that request type.
        </p>
        <form method="POST" action="{{ route('protocol.employee-bill-report.pdf') }}" target="_blank">
          @csrf
          <div class="row g-3 align-items-end">
            <div class="col-md-6 col-lg-3">
              <label for="employeeId" class="form-label">Requester</label>
              <select id="employeeId" name="employee_id" class="form-select" data-searchable="true" data-placeholder="All requesters">
                <option value="">All requesters</option>
                @foreach ($employees as $employee)
                  @php
                    $employeeName = collect([$employee->first_name, $employee->middle_name, $employee->last_name])
                    ->filter(fn ($part) => trim((string) $part) !== '')
                    ->implode(' ');
                    $employeeId = trim((string) $employee->emp_id);
                  @endphp
                  <option value="{{ $employee->pk }}" @selected((string) old('employee_id') === (string) $employee->pk)>
                    {{ trim($employeeName) }} ({{ $employeeId !== '' ? $employeeId : '—' }}){{ $employee->department?->department_name ? ' (' . $employee->department->department_name . ')' : '' }}
                  </option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6 col-lg-2">
              <label for="requestType" class="form-label">Request type</label>
              <select id="requestType" name="request_type" class="form-select">
                <option value="">All bill types</option>
                <option value="guesthouse" @selected(old('request_type') === 'guesthouse')>Guest House</option>
                <option value="vehicle" @selected(old('request_type') === 'vehicle')>Vehicle</option>
              </select>
            </div>
            <div class="col-md-6 col-lg-2">
              <label for="startDate" class="form-label">Bill generated from <span class="text-danger">*</span></label>
              <input id="startDate" name="start_date" type="date" required value="{{ old('start_date') }}" class="form-control">
            </div>
            <div class="col-md-6 col-lg-2">
              <label for="endDate" class="form-label">Bill generated to <span class="text-danger">*</span></label>
              <input id="endDate" name="end_date" type="date" required value="{{ old('end_date') }}" class="form-control">
            </div>
            <div class="col-md-12 col-lg-3">
              <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">
                  <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> Generate PDF
                </button>
                <button type="submit" formaction="{{ route('protocol.employee-bill-report.zip') }}" class="btn btn-outline-primary flex-grow-1">
                  <i class="bi bi-file-zip me-1" aria-hidden="true"></i> Download ZIP
                </button>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
@endsection
