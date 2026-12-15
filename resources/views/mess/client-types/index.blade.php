@extends('admin.layouts.master')
@section('title', 'Client Types Master')
@section('content')
@php
    $clientTypeOptions = \App\Models\Mess\ClientType::clientTypes();
@endphp
<div class="container-fluid">
    <x-breadcrum title="Client Types Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#createClientTypeModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Client Type</span>
        </button>
    </x-breadcrum>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-4 programme-dt-toolbar">
                <div data-mess-cols-for="clientTypesTable"></div>
                <div class="programme-dt-search" data-dt-search-for="clientTypesTable"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="clientTypesTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>Client Types</th>
                                <th>Client Name</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3" data-dt-footer-for="clientTypesTable"></div>
        </div>
    </div>
</div>

{{-- Create Client Type Modal --}}
<div class="modal fade" id="createClientTypeModal" tabindex="-1" aria-labelledby="createClientTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <form method="POST" action="{{ route('admin.mess.client-types.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="createClientTypeModalLabel">Add Client Type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="create_client_type" class="ds-form-label">Client Types <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="client_type" id="create_client_type" class="form-select ds-control @error('client_type') is-invalid @enderror" required aria-required="true" @error('client_type') aria-invalid="true" aria-describedby="create_client_type_error" @enderror>
                                <option value="">Select</option>
                                @foreach($clientTypeOptions as $value => $label)
                                    <option value="{{ $value }}" {{ old('client_type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('client_type')<div id="create_client_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="create_client_name" class="ds-form-label">Client Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="client_name" id="create_client_name" class="form-control ds-control @error('client_name') is-invalid @enderror" required aria-required="true" value="{{ old('client_name') }}" @error('client_name') aria-invalid="true" aria-describedby="create_client_name_error" @enderror>
                            @error('client_name')<div id="create_client_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="create_status" class="ds-form-label">Status</label>
                            <select name="status" id="create_status" class="form-select ds-control @error('status') is-invalid @enderror" aria-describedby="create_status_help @error('status') create_status_error @enderror">
                                <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>Active</option>
                                <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                            </select>
                            <div id="create_status_help" class="ds-form-help">Default is Active.</div>
                            @error('status')<div id="create_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer ds-form-footer mt-0">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Client Type Modal --}}
<div class="modal fade" id="editClientTypeModal" tabindex="-1" aria-labelledby="editClientTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <form id="editClientTypeForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="editClientTypeModalLabel">Edit Client Type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_client_type" class="ds-form-label">Client Types <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="client_type" id="edit_client_type" class="form-select ds-control" required aria-required="true">
                                <option value="">Select</option>
                                @foreach($clientTypeOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="edit_client_name" class="ds-form-label">Client Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="client_name" id="edit_client_name" class="form-control ds-control" required aria-required="true">
                        </div>
                        <div class="col-12">
                            <label for="edit_status" class="ds-form-label">Status</label>
                            <select name="status" id="edit_status" class="form-select ds-control">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer ds-form-footer mt-0">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('components.mess-master-datatables', [
    'tableId' => 'clientTypesTable',
    'searchPlaceholder' => 'Search client types...',
    'orderColumn' => 0,
    'actionColumnIndex' => 3,
    'infoLabel' => 'client types',
    'serverSide' => true,
    'ajaxUrlBase' => route('admin.mess.client-types.index'),
])
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    {{-- Edit posts carry _method=PUT; reopening Create with them would turn a failed update into a new record. --}}
    @if($errors->isNotEmpty() && old('_method') !== 'PUT')
    new bootstrap.Modal(document.getElementById('createClientTypeModal')).show();
    @endif
    document.addEventListener('mousedown', function(e) {
        var btn = e.target.closest('.btn-edit-clienttype');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        document.getElementById('editClientTypeForm').action = '{{ url("admin/mess/client-types") }}/' + btn.getAttribute('data-id');
        document.getElementById('edit_client_type').value = btn.getAttribute('data-client-type') || '';
        document.getElementById('edit_client_name').value = btn.getAttribute('data-client-name') || '';
        document.getElementById('edit_status').value = btn.getAttribute('data-status') || 'active';
        new bootstrap.Modal(document.getElementById('editClientTypeModal')).show();
    }, true);
});
</script>
@include('mess.partials.dt-columns-button', ['tableId' => 'clientTypesTable'])
@endpush
@endsection
