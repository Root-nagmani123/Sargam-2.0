@extends('admin.layouts.master')
@section('title', 'Category Item Master')
@section('content')
@php
    $categoryTypes = \App\Models\Mess\ItemCategory::categoryTypes();
    $selectedCategoryType = $categoryTypeFilter ?? request('category_type', '');
@endphp
<div class="container-fluid">
    <x-breadcrum title="Category Item Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#createItemCategoryModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Category Item</span>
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

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <form method="GET" action="{{ route('admin.mess.itemcategories.index') }}" class="d-flex flex-wrap align-items-center gap-3 mb-0">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <label for="filter_category_type" class="visually-hidden">Category type</label>
                        <select name="category_type" id="filter_category_type" class="form-select">
                            <option value="">All category types</option>
                            @foreach($categoryTypes as $value => $label)
                                <option value="{{ $value }}" {{ (string) $selectedCategoryType === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary rounded-1 px-3">Filter</button>
                    <a href="{{ route('admin.mess.itemcategories.index') }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Reset Filters</a>
                </form>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <div data-mess-cols-for="itemCategoriesTable"></div>
                    <div class="programme-dt-search" data-dt-search-for="itemCategoriesTable"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="itemCategoriesTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>Category Name</th>
                                <th>Category Type</th>
                                <th>Item Category Description</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3" data-dt-footer-for="itemCategoriesTable"></div>
        </div>
    </div>
</div>

{{-- Create Category Item Modal --}}
<div class="modal fade" id="createItemCategoryModal" tabindex="-1" aria-labelledby="createItemCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <form method="POST" action="{{ route('admin.mess.itemcategories.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="createItemCategoryModalLabel">Add Category Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="create_category_name" class="ds-form-label">Category Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="category_name" id="create_category_name" class="form-control ds-control @error('category_name') is-invalid @enderror" required aria-required="true" value="{{ old('category_name') }}" @error('category_name') aria-invalid="true" aria-describedby="create_category_name_error" @enderror>
                            @error('category_name')<div id="create_category_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="create_category_type" class="ds-form-label">Category Type <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="category_type" id="create_category_type" class="form-select ds-control @error('category_type') is-invalid @enderror" required aria-required="true" @error('category_type') aria-invalid="true" aria-describedby="create_category_type_error" @enderror>
                                <option value="">Select</option>
                                @foreach($categoryTypes as $value => $label)
                                    <option value="{{ $value }}" {{ old('category_type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('category_type')<div id="create_category_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="create_description" class="ds-form-label">Item Category Description</label>
                            <textarea name="description" id="create_description" class="form-control ds-control @error('description') is-invalid @enderror" rows="3" @error('description') aria-invalid="true" aria-describedby="create_description_error" @enderror>{{ old('description') }}</textarea>
                            @error('description')<div id="create_description_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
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

{{-- Edit Category Item Modal --}}
<div class="modal fade" id="editItemCategoryModal" tabindex="-1" aria-labelledby="editItemCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <form id="editItemCategoryForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="editItemCategoryModalLabel">Edit Category Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="edit_category_name" class="ds-form-label">Category Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="category_name" id="edit_category_name" class="form-control ds-control" required aria-required="true">
                        </div>
                        <div class="col-12">
                            <label for="edit_category_type" class="ds-form-label">Category Type <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="category_type" id="edit_category_type" class="form-select ds-control" required aria-required="true">
                                <option value="">Select</option>
                                @foreach($categoryTypes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="edit_description" class="ds-form-label">Item Category Description</label>
                            <textarea name="description" id="edit_description" class="form-control ds-control" rows="3"></textarea>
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
    'tableId' => 'itemCategoriesTable',
    'searchPlaceholder' => 'Search category items...',
    'orderColumn' => 0,
    'actionColumnIndex' => 4,
    'infoLabel' => 'category items',
    'serverSide' => true,
    'ajaxUrlBase' => route('admin.mess.itemcategories.index'),
])
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    {{-- Edit posts carry _method=PUT; reopening Create with them would turn a failed update into a new record. --}}
    @if($errors->isNotEmpty() && old('_method') !== 'PUT')
    new bootstrap.Modal(document.getElementById('createItemCategoryModal')).show();
    @endif
    document.addEventListener('mousedown', function(e) {
        var btn = e.target.closest('.btn-edit-itemcategory');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        document.getElementById('editItemCategoryForm').action = '{{ url("admin/mess/itemcategories") }}/' + btn.getAttribute('data-id');
        document.getElementById('edit_category_name').value = btn.getAttribute('data-category-name') || '';
        document.getElementById('edit_category_type').value = btn.getAttribute('data-category-type') || '';
        document.getElementById('edit_description').value = btn.getAttribute('data-description') || '';
        document.getElementById('edit_status').value = btn.getAttribute('data-status') || 'active';
        new bootstrap.Modal(document.getElementById('editItemCategoryModal')).show();
    }, true);
});
</script>
@include('mess.partials.dt-columns-button', ['tableId' => 'itemCategoriesTable'])
@endpush
@endsection
