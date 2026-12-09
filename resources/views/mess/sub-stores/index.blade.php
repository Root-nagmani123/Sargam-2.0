@extends('admin.layouts.master')
@section('title', 'Sub Store Master')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Sub Store Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#createSubStoreModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Sub Store</span>
        </button>
    </x-breadcrum>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-4 programme-dt-toolbar">
                <div data-mess-cols-for="subStoresTable"></div>
                <div class="programme-dt-search" data-dt-search-for="subStoresTable"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="subStoresTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>Sub Store Name</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3" data-dt-footer-for="subStoresTable"></div>
        </div>
    </div>
</div>

{{-- Create Sub Store Modal --}}
<div class="modal fade" id="createSubStoreModal" tabindex="-1" aria-labelledby="createSubStoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content ds-modal border-0 shadow">
            <form method="POST" action="{{ route('admin.mess.sub-stores.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="createSubStoreModalLabel">Add Sub Store</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="create_sub_store_name" class="ds-form-label">Sub Store Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="sub_store_name" id="create_sub_store_name" class="form-control ds-control @error('sub_store_name') is-invalid @enderror" required aria-required="true" value="{{ old('sub_store_name') }}" @error('sub_store_name') aria-invalid="true" aria-describedby="create_sub_store_name_error" @enderror>
                            @error('sub_store_name')<div id="create_sub_store_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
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

{{-- Edit Sub Store Modal --}}
<div class="modal fade" id="editSubStoreModal" tabindex="-1" aria-labelledby="editSubStoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content ds-modal border-0 shadow">
            <form id="editSubStoreForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="editSubStoreModalLabel">Edit Sub Store</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_sub_store_name" class="ds-form-label">Sub Store Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="sub_store_name" id="edit_sub_store_name" class="form-control ds-control" required aria-required="true">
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
    'tableId' => 'subStoresTable',
    'searchPlaceholder' => 'Search sub stores...',
    'orderColumn' => 0,
    'actionColumnIndex' => 2,
    'infoLabel' => 'sub stores',
    'serverSide' => true,
    'ajaxUrlBase' => route('admin.mess.sub-stores.index'),
])
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    {{-- Edit posts carry _method=PUT; reopening Create with them would turn a failed update into a new record. --}}
    @if($errors->isNotEmpty() && old('_method') !== 'PUT')
    new bootstrap.Modal(document.getElementById('createSubStoreModal')).show();
    @endif
    document.addEventListener('mousedown', function(e) {
        var btn = e.target.closest('.btn-edit-substore');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        document.getElementById('editSubStoreForm').action = '{{ url("admin/mess/sub-stores") }}/' + btn.getAttribute('data-id');
        document.getElementById('edit_sub_store_name').value = btn.getAttribute('data-sub-store-name') || '';
        document.getElementById('edit_status').value = btn.getAttribute('data-status') || 'active';
        new bootstrap.Modal(document.getElementById('editSubStoreModal')).show();
    }, true);
});
</script>
@include('mess.partials.dt-columns-button', ['tableId' => 'subStoresTable'])
@endpush
@endsection
