@extends('admin.layouts.master')

@section('title', 'Academy Fare Master')
@section('page_title', 'Academy Fare Master')
@section('page_subtitle', 'Manage academy destination distances and one way fares')

@section('setup_content')
  @include('protocol::partials.style')
  <div class="container-fluid protocol-page">
    <x-breadcrum
      title="Academy Fare Master"
      :items="['Home', ['label' => 'Protocol', 'url' => route('protocol.dashboard')], 'Academy Fare Master']"
    >
      <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-1" onclick="academyFareModal()">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> Add Academy Fare
      </button>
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
          <div class="section-sub">Academy destinations and their current one way fares</div>
          <div class="programme-dt-search" data-dt-search-for="academy-fare-master-table"></div>
        </div>
        <div class="programme-dt-panel">
          <div class="table-responsive">
            <x-data-table.table
              :columns="$pageData['columns']"
              :filters="[]"
              ajax-route="{{ route('protocol.academy-fare-master.index') }}"
              id="academy-fare-master-table"
            />
          </div>
        </div>
        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3" data-dt-footer-for="academy-fare-master-table"></div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="academyFareModal" tabindex="-1" aria-labelledby="academyFareModalLabel" data-bs-backdrop="static" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content protocol-modal">
        <div class="modal-header">
          <h5 class="modal-title" id="academyFareModalLabel">Add Academy Fare</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="academyFareForm" action="{{ route('protocol.academy-fare-master.store') }}" method="POST">
          @csrf
          <input type="hidden" name="fare_id" id="fare_id" value="{{ old('fare_id') }}">
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label" for="fare_place">Place <span class="required-star">*</span></label>
              <input type="text" class="form-control" name="place" id="fare_place" maxlength="150" value="{{ old('place') }}" required>
            </div>
            <div class="mb-3">
              <label class="form-label" for="fare_distance">Distance (km) <span class="required-star">*</span></label>
              <input type="number" class="form-control" name="distance" id="fare_distance" min="0.01" step="0.01" value="{{ old('distance') }}" required>
            </div>
            <div>
              <label class="form-label" for="fare_price">Total Fare <span class="required-star">*</span></label>
              <input type="number" class="form-control" name="one_way_price" id="fare_price" min="0" step="0.01" value="{{ old('one_way_price') }}" required>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn pr-btn-submit">Save Fare</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="modal fade" id="deleteAcademyFareModal" tabindex="-1" aria-labelledby="deleteAcademyFareLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content protocol-modal">
        <div class="modal-header">
          <h5 class="modal-title" id="deleteAcademyFareLabel">Delete Academy Fare</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">Delete the fare for <strong id="deleteAcademyFarePlace"></strong>?</div>
        <div class="modal-footer">
          <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Cancel</button>
          <form id="deleteAcademyFareForm" method="POST">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Delete fare</button>
          </form>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('styles')
<style>
  .protocol-page .pr-act-group { align-items: center; gap: .5rem; }
  .protocol-page .pr-act { flex-direction: row; align-items: center; justify-content: center; gap: .35rem; min-width: 0; padding: .35rem .5rem; }
  .protocol-page .pr-act__icon { height: auto; }
</style>
@endpush

@push('scripts')
<script>
    function academyFareModal(data = null) {
        const form = document.getElementById('academyFareForm');
        form.querySelector('input[name="_method"]')?.remove();
        form.reset();
        if (data) {
            document.getElementById('fare_id').value = data.id;
            document.getElementById('fare_place').value = data.place;
            document.getElementById('fare_distance').value = data.distance;
            document.getElementById('fare_price').value = data.one_way_price;
            form.action = @json(route('protocol.academy-fare-master.update', '__ID__')).replace('__ID__', data.id);
            form.insertAdjacentHTML('beforeend', '<input type="hidden" name="_method" value="PUT">');
            document.getElementById('academyFareModalLabel').textContent = 'Edit Academy Fare';
        } else {
            document.getElementById('fare_id').value = '';
            form.action = @json(route('protocol.academy-fare-master.store'));
            document.getElementById('academyFareModalLabel').textContent = 'Add Academy Fare';
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('academyFareModal')).show();
    }

    document.addEventListener('click', function (event) {
        const editButton = event.target.closest('[data-academy-fare]');
        if (editButton) {
            academyFareModal(JSON.parse(editButton.dataset.academyFare));
            return;
        }
        const deleteButton = event.target.closest('[data-academy-fare-delete]');
        if (deleteButton) {
            document.getElementById('deleteAcademyFareForm').action = deleteButton.dataset.academyFareDelete;
            document.getElementById('deleteAcademyFarePlace').textContent = deleteButton.dataset.place;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteAcademyFareModal')).show();
        }
    });

    @if ($errors->any())
    document.addEventListener('DOMContentLoaded', function () {
        const fareId = @json(old('fare_id'));
        if (fareId) {
            document.getElementById('academyFareModalLabel').textContent = 'Edit Academy Fare';
            document.getElementById('academyFareForm').action = @json(route('protocol.academy-fare-master.update', '__ID__')).replace('__ID__', fareId);
            document.getElementById('academyFareForm').insertAdjacentHTML('beforeend', '<input type="hidden" name="_method" value="PUT">');
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('academyFareModal')).show();
    });
    @endif
</script>
@endpush
