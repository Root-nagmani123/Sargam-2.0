@extends('admin.layouts.master')

@section('title', 'Vehicle Types')
@section('page_title', 'Vehicle Types')
@section('page_subtitle', 'Manage vehicle type names and status')

@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
        title="Vehicle Types"
        :items="[
            'Home',
            ['label' => 'Protocol', 'url' => route('protocol.dashboard')],
            'Vehicle Types',
        ]"
    >
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-1" onclick="TypeModal()">
          <i class="bi bi-plus-lg" aria-hidden="true"></i> Add Vehicle Type
        </button>
      </div>
    </x-breadcrum>
    <x-session_message />
    @if ($errors->any())
      <div class="alert alert-danger" role="alert">
        <div class="fw-semibold mb-1">Please correct the following:</div>
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    @endif

    <div class="card">
      <div class="card-body">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
          <div class="section-sub">Set the vehicle type name and whether it is active.</div>
          <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
            <div class="programme-dt-search" data-dt-search-for="vehicle-types-table"></div>
          </div>
        </div>

        <div class="programme-dt-panel">
          <div class="table-responsive">
            <x-data-table.table
                :columns="$pageData['columns']"
                :filters="[]"
                ajax-route="{{ route('protocol.vehicle-types.index') }}"
                id="vehicle-types-table"
            />
          </div>
        </div>

        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="vehicle-types-table"></div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="typeModal" tabindex="-1" aria-labelledby="typeModalLabel" data-bs-backdrop="static" aria-modal="true" role="dialog">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content protocol-modal">
        <div class="modal-header">
          <h5 class="modal-title" id="typeModalLabel">Add Vehicle Type</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="typeForm" action="{{ route('protocol.vehicle-types.store') }}" method="POST">
          @csrf
          <input type="hidden" name="type_id" id="type_id" value="{{ old('type_id') }}">
          <div class="modal-body">
            <div class="">
              <label class="form-label" for="name">Name <span class="required-star">*</span></label>
              <input type="text" class="form-control" name="name" id="name" placeholder="Enter type name" value="{{ old('name') }}" required>
              <div class="mt-3">
                <label class="form-label" for="type_status">Status <span class="required-star">*</span></label>
              <select class="form-select" name="status" id="type_status" required>
                <option value="1" {{ old('status', '1') == '1' ? 'selected' : '' }}>Active</option>
                <option value="0" {{ old('status') === '0' ? 'selected' : '' }}>Inactive</option>
              </select>
              </div>

            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn pr-btn-submit" id="SubmitMenuGroupForm">Save</button>
          </div>
        </form>
      </div>
    </div>
  </div>
@endsection


@push('scripts')
    <script>
        function TypeModal(data = null) {
            // An earlier Edit leaves _method=PATCH behind; drop it so Add posts to store.
            $('#typeForm input[name="_method"]').remove();
            if (data) {
                $('#type_id').val(data.id);
                $('#name').val(data.name);
                $('#type_status').val(data.status ? '1' : '0');
                $('#typeForm').attr('action', '{{ route('protocol.vehicle-types.update',':id') }}'.replace(':id', data.id));
                $('#typeForm').append('<input type="hidden" name="_method" value="PATCH">');
                $('#typeModalLabel').text('Edit Vehicle Type');
            } else {
                $('#typeForm')[0].reset();
                $('#type_id').val('');
                $('#typeForm').attr('action', '{{ route('protocol.vehicle-types.store') }}');
                $('#typeModalLabel').text('Add Vehicle Type');
            }
            $('#typeModal').modal('show');
        }

        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-vehicle-type]');
            if (button) {
                TypeModal(JSON.parse(button.dataset.vehicleType));
            }
        });

        document.getElementById('typeForm').addEventListener('submit', function () {
            const btn = document.getElementById('SubmitMenuGroupForm');
            btn.disabled = true;
            btn.innerHTML = `
                <span class="spinner-border spinner-border-sm me-2"></span>
                Saving...
            `;
        });
        @if ($errors->any())
          // A failed edit must reopen as an edit, or saving again would create a second type
          @if (old('type_id'))
            TypeModal({ id: @json(old('type_id')), name: @json(old('name')), status: @json(old('status') === '1') });
          @else
            $('#typeModal').modal('show');
          @endif
        @endif
    </script>
@endpush
