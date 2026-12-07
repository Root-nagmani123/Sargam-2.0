@extends('admin.layouts.master')
@section('title', 'Subcategory Item Master')
@section('content')
@php
    $selectedCategoryId = $categoryIdFilter ?? request('category_id', '');
    $canDeleteItemSubcategory = hasRole('Super Admin') || hasRole('Mess-Admin');
@endphp
<div class="container-fluid">
    <x-breadcrum title="Subcategory Item Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#createItemSubcategoryModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Subcategory Item</span>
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
                <form method="GET" action="{{ route('admin.mess.itemsubcategories.index') }}" class="itemsubcategories-filter-form d-flex flex-wrap align-items-center gap-3 mb-0">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        <label for="filter_category_id" class="visually-hidden">Category name</label>
                        <select name="category_id" id="filter_category_id" class="form-select js-choices" data-placeholder="All">
                            <option value="">All</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" {{ (string) $selectedCategoryId === (string) $cat->id ? 'selected' : '' }}>{{ $cat->category_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary rounded-1 px-3">Filter</button>
                    <a href="{{ route('admin.mess.itemsubcategories.index') }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Reset Filters</a>
                </form>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <div data-mess-cols-for="itemSubcategoriesTable"></div>
                    <div class="programme-dt-search" data-dt-search-for="itemSubcategoriesTable"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="itemSubcategoriesTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Item Name</th>
                                <th>Item Code</th>
                                <th>Unit Measurement</th>
                                <th>Alert Qty</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3" data-dt-footer-for="itemSubcategoriesTable"></div>
        </div>
    </div>
</div>

{{-- Tom Select CSS --}}
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">

{{-- Tom Select JS --}}
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>

{{-- Create Item Modal --}}
<div class="modal fade" id="createItemSubcategoryModal" tabindex="-1" aria-labelledby="createItemSubcategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable rounded-1">
        <div class="modal-content ds-modal border-0 shadow">
            <form method="POST" action="{{ route('admin.mess.itemsubcategories.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="createItemSubcategoryModalLabel">Add Subcategory Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="create_category_id" class="ds-form-label">Category <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="category_id" id="create_category_id" class="form-select ds-control js-choices @error('category_id') is-invalid @enderror" data-placeholder="Select Category" required aria-required="true" @error('category_id') aria-invalid="true" aria-describedby="create_category_id_error" @enderror>
                                <option value="">Select Category</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->category_name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')<div id="create_category_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="create_item_name" class="ds-form-label">Item Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="item_name" id="create_item_name" class="form-control ds-control @error('item_name') is-invalid @enderror" required aria-required="true"
                                   value="{{ old('item_name') }}" pattern="[a-zA-Z0-9\s\-]+" autocomplete="off" aria-describedby="create_item_name_error">
                            <div class="ds-field-error" id="create_item_name_error" role="alert">@error('item_name'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_item_code_display" class="ds-form-label">Item Code</label>
                            <input type="text" id="create_item_code_display" class="form-control ds-control" value="" readonly placeholder="Auto-generated on save" aria-describedby="create_item_code_help">
                            <div id="create_item_code_help" class="ds-form-help">Auto-generated on save.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_unit_measurement" class="ds-form-label">Unit Measurement <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="unit_measurement" id="create_unit_measurement" class="form-control ds-control @error('unit_measurement') is-invalid @enderror"
                                   value="{{ old('unit_measurement') }}" placeholder="e.g., kg, liter, piece" required aria-required="true"
                                   pattern="[a-zA-Z0-9\s\-\/\.]+" autocomplete="off" aria-describedby="create_unit_measurement_error">
                            <div class="ds-field-error" id="create_unit_measurement_error" role="alert">@error('unit_measurement'){{ $message }}@enderror</div>
                        </div>
                        <div class="col-md-6">
                            <label for="create_alert_quantity" class="ds-form-label">Alert Quantity (min. stock)</label>
                            <input type="number" name="alert_quantity" id="create_alert_quantity" class="form-control ds-control @error('alert_quantity') is-invalid @enderror" step="0.0001" min="0" value="{{ old('alert_quantity') }}" placeholder="Optional" aria-describedby="create_alert_quantity_help @error('alert_quantity') create_alert_quantity_error @enderror">
                            <div id="create_alert_quantity_help" class="ds-form-help">Low stock alert when remaining &le; this</div>
                            @error('alert_quantity')<div id="create_alert_quantity_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="create_status" class="ds-form-label">Status</label>
                            <select name="status" id="create_status" class="form-select ds-control js-choices @error('status') is-invalid @enderror" @error('status') aria-describedby="create_status_error" @enderror>
                                <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>Active</option>
                                <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                            </select>
                            @error('status')<div id="create_status_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="create_description" class="ds-form-label">Description</label>
                            <textarea name="description" id="create_description" class="form-control ds-control @error('description') is-invalid @enderror" rows="3" @error('description') aria-describedby="create_description_error" @enderror>{{ old('description') }}</textarea>
                            @error('description')<div id="create_description_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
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

{{-- Edit Subcategory Item Modal --}}
<div class="modal fade" id="editItemSubcategoryModal" tabindex="-1" aria-labelledby="editItemSubcategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content ds-modal border-0 shadow">
            <form id="editItemSubcategoryForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold" id="editItemSubcategoryModalLabel">Edit Subcategory Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="edit_category_id" class="ds-form-label">Category <span class="ds-req" aria-hidden="true">*</span></label>
                            <select name="category_id" id="edit_category_id" class="form-select ds-control" required aria-required="true">
                                <option value="">Select Category</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->category_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_item_name" class="ds-form-label">Item Name <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="item_name" id="edit_item_name" class="form-control ds-control" required aria-required="true"
                                   pattern="[a-zA-Z0-9\s\-]+" autocomplete="off" aria-describedby="edit_item_name_error">
                            <div class="ds-field-error" id="edit_item_name_error" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_item_code_display" class="ds-form-label">Item Code</label>
                            <input type="text" id="edit_item_code_display" class="form-control ds-control" readonly aria-describedby="edit_item_code_help">
                            <div id="edit_item_code_help" class="ds-form-help">Auto-generated; read-only.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_unit_measurement" class="ds-form-label">Unit Measurement <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="text" name="unit_measurement" id="edit_unit_measurement" class="form-control ds-control" required aria-required="true"
                                   pattern="[a-zA-Z0-9\s\-\/\.]+" autocomplete="off" aria-describedby="edit_unit_measurement_error">
                            <div class="ds-field-error" id="edit_unit_measurement_error" role="alert"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_alert_quantity" class="ds-form-label">Alert Quantity (min. stock)</label>
                            <input type="number" name="alert_quantity" id="edit_alert_quantity" class="form-control ds-control" step="0.0001" min="0" placeholder="Optional" aria-describedby="edit_alert_quantity_help">
                            <div id="edit_alert_quantity_help" class="ds-form-help">Low stock alert when remaining &le; this</div>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_status" class="ds-form-label">Status</label>
                            <select name="status" id="edit_status" class="form-select ds-control">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="edit_description" class="ds-form-label">Description</label>
                            <textarea name="description" id="edit_description" class="form-control ds-control" rows="3"></textarea>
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
    'tableId' => 'itemSubcategoriesTable',
    'searchPlaceholder' => 'Search items...',
    'orderColumn' => 1,
    'actionColumnIndex' => 6,
    'infoLabel' => 'subcategory items',
    'serverSide' => true,
    'ajaxUrlBase' => route('admin.mess.itemsubcategories.index'),
])
@push('scripts')
<script>
(function () {
function initItemSubcategoryScripts() {
    // Validation rules (must match ItemSubcategoryController)
    var itemNameRegex = /^[a-zA-Z0-9\s\-]+$/;
    var unitMeasurementRegex = /^[a-zA-Z0-9\s\-\/\.]+$/;
    var itemNameMessage = 'Item name may only contain letters, numbers, spaces and hyphens. Special characters are not allowed.';
    var unitMeasurementMessage = 'Unit measurement may only contain letters, numbers, spaces, hyphens, slashes and periods. Special characters are not allowed.';

    // Initialize Tom Select on all dropdowns (filter + create + edit)
    if (window.TomSelect) {
        var dropdowns = [
            // Filter dropdown: keep value on open
            { id: 'filter_category_id', placeholder: 'All categories', clearOnInit: false, clearOnOpen: false },
            // Create dropdowns: blank on init + every open
            { id: 'create_category_id', placeholder: 'Select category', clearOnInit: true, clearOnOpen: true },
            { id: 'create_status', placeholder: 'Select status', clearOnInit: true, clearOnOpen: true },
            // Edit dropdowns: show saved value initially, but clear when user opens to pick new
            { id: 'edit_category_id', placeholder: 'Select category', clearOnInit: false, clearOnOpen: true },
            { id: 'edit_status', placeholder: 'Select status', clearOnInit: false, clearOnOpen: true }
        ];

        dropdowns.forEach(function (cfg) {
            var el = document.getElementById(cfg.id);
            if (!el) return;
            if (el.tomselect) {
                el.tomselect.destroy();
            }
            try {
                var hadValue = !!el.value;
                var clearOnOpen = !!cfg.clearOnOpen;
                var ts = new TomSelect(el, {
                    allowEmptyOption: true,
                    create: false,
                    dropdownParent: 'body',
                    placeholder: cfg.placeholder,
                    maxOptions: null,
                    hideSelected: false,
                    highlight: false,
                    onInitialize: function () {
                        // Dont auto-highlight first option
                        this.activeOption = null;
                    },
                    onDropdownOpen: function (dropdown) {
                        // Search input cursor always at start
                        var input = this.control_input || dropdown.querySelector('input');
                        if (input) {
                            input.value = '';
                            setTimeout(function () {
                                input.focus();
                                try {
                                    input.setSelectionRange(0, 0);
                                } catch (e) {}
                                input.scrollLeft = 0;
                            }, 0);
                        }

                        // User ne dropdown open kiya hai: agar is config me clearOnOpen true hai
                        // to pehle se selected value hata do taaki fresh selection mile
                        if (clearOnOpen) {
                            this.clear(true);
                        }

                        // Remove visual active/selected option in dropdown list
                        setTimeout(function () {
                            var opts = dropdown.querySelectorAll('.option.active, .option.selected, .option[aria-selected="true"]');
                            opts.forEach(function (opt) {
                                opt.classList.remove('active');
                                opt.classList.remove('selected');
                                opt.setAttribute('aria-selected', 'false');
                            });
                        }, 0);
                    }
                });

                // Sirf jahan clearOnInit true ho aur koi value na ho, wahan hi init par clear karein
                if (cfg.clearOnInit && !hadValue) {
                    ts.clear(true);
                }
            } catch (e) {
                console.error('Tom Select init failed for', cfg.id, e);
            }
        });
    }

    function validateItemName(value) {
        if (typeof value !== 'string') return { valid: true };
        value = value.trim();
        if (value.length === 0) return { valid: false, message: 'Item name is required.' };
        return itemNameRegex.test(value) ? { valid: true } : { valid: false, message: itemNameMessage };
    }

    function validateUnitMeasurement(value) {
        if (typeof value !== 'string') return { valid: true };
        value = value.trim();
        if (value.length === 0) return { valid: false, message: 'Unit measurement is required.' };
        return unitMeasurementRegex.test(value) ? { valid: true } : { valid: false, message: unitMeasurementMessage };
    }

    function showLiveError(inputEl, errorEl, result) {
        if (!inputEl || !errorEl) return;
        if (result.valid) {
            inputEl.classList.remove('is-invalid');
            errorEl.textContent = '';
        } else {
            inputEl.classList.add('is-invalid');
            errorEl.textContent = result.message;
        }
    }

    function attachLiveValidation(inputId, errorId, validateFn) {
        var input = document.getElementById(inputId);
        var errorEl = document.getElementById(errorId);
        if (!input || !errorEl) return;
        function run() { showLiveError(input, errorEl, validateFn(input.value)); }
        input.addEventListener('input', run);
        input.addEventListener('blur', run);
    }

    // Create modal: real-time validation
    attachLiveValidation('create_item_name', 'create_item_name_error', validateItemName);
    attachLiveValidation('create_unit_measurement', 'create_unit_measurement_error', validateUnitMeasurement);

    // Edit modal: real-time validation
    attachLiveValidation('edit_item_name', 'edit_item_name_error', validateItemName);
    attachLiveValidation('edit_unit_measurement', 'edit_unit_measurement_error', validateUnitMeasurement);

    // Create form submit validation; prevent double submit
    var createForm = document.querySelector('#createItemSubcategoryModal form');
    if (createForm) {
        createForm.addEventListener('submit', function(e) {
            var r1 = validateItemName(document.getElementById('create_item_name').value);
            var r2 = validateUnitMeasurement(document.getElementById('create_unit_measurement').value);
            showLiveError(document.getElementById('create_item_name'), document.getElementById('create_item_name_error'), r1);
            showLiveError(document.getElementById('create_unit_measurement'), document.getElementById('create_unit_measurement_error'), r2);
            if (!r1.valid || !r2.valid) {
                e.preventDefault();
                return;
            }
            var btn = this.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.textContent = 'Saving...';
            }
        });
    }

    // Edit form submit validation; prevent double submit
    var editForm = document.getElementById('editItemSubcategoryForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            var r1 = validateItemName(document.getElementById('edit_item_name').value);
            var r2 = validateUnitMeasurement(document.getElementById('edit_unit_measurement').value);
            showLiveError(document.getElementById('edit_item_name'), document.getElementById('edit_item_name_error'), r1);
            showLiveError(document.getElementById('edit_unit_measurement'), document.getElementById('edit_unit_measurement_error'), r2);
            if (!r1.valid || !r2.valid) {
                e.preventDefault();
                return;
            }
            var btn = this.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.textContent = 'Updating...';
            }
        });
    }

    // Clear errors when modals are hidden
    var createModal = document.getElementById('createItemSubcategoryModal');
    if (createModal) {
        createModal.addEventListener('hidden.bs.modal', function() {
            ['create_item_name_error', 'create_unit_measurement_error'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.textContent = '';
            });
            ['create_item_name', 'create_unit_measurement'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('is-invalid');
            });
        });
    }

    var editModal = document.getElementById('editItemSubcategoryModal');
    if (editModal) {
        editModal.addEventListener('hidden.bs.modal', function() {
            ['edit_item_name_error', 'edit_unit_measurement_error'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.textContent = '';
            });
            ['edit_item_name', 'edit_unit_measurement'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.classList.remove('is-invalid');
            });
        });
    }

    {{-- Edit posts carry _method=PUT; reopening Create with them would turn a failed update into a new record. --}}
    @if($errors->isNotEmpty() && old('_method') !== 'PUT')
    new bootstrap.Modal(document.getElementById('createItemSubcategoryModal')).show();
    @endif

    document.addEventListener('mousedown', function(e) {
        var btn = e.target.closest('.btn-edit-itemsubcategory');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        document.getElementById('editItemSubcategoryForm').action = '{{ url("admin/mess/itemsubcategories") }}/' + btn.getAttribute('data-id');
        var categoryId = (btn.getAttribute('data-category-id') || '').toString().trim();
        var statusVal = (btn.getAttribute('data-status') || 'active').toString().trim();

        var editCategorySelect = document.getElementById('edit_category_id');
        var editStatusSelect = document.getElementById('edit_status');

        if (editCategorySelect) {
            editCategorySelect.value = categoryId;
            if (editCategorySelect.tomselect) {
                editCategorySelect.tomselect.setValue(categoryId || '', true);
            }
        }
        document.getElementById('edit_item_name').value = btn.getAttribute('data-item-name') || '';
        document.getElementById('edit_item_code_display').value = btn.getAttribute('data-item-code') || '-';
        document.getElementById('edit_unit_measurement').value = btn.getAttribute('data-unit-measurement') || '';
        document.getElementById('edit_alert_quantity').value = btn.getAttribute('data-alert-quantity') || '';
        document.getElementById('edit_description').value = btn.getAttribute('data-description') || '';

        if (editStatusSelect) {
            editStatusSelect.value = statusVal;
            if (editStatusSelect.tomselect) {
                editStatusSelect.tomselect.setValue(statusVal || '', true);
            }
        }
        new bootstrap.Modal(document.getElementById('editItemSubcategoryModal')).show();
    }, true);
}
// Run immediately if DOM is already ready, otherwise wait for DOMContentLoaded
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initItemSubcategoryScripts);
} else {
    initItemSubcategoryScripts();
}
})();
</script>
@include('mess.partials.dt-columns-button', ['tableId' => 'itemSubcategoriesTable'])
@endpush

<style>
/* Ensure Tom Select dropdowns appear above modals/backdrop */
.ts-dropdown {
    z-index: 10000 !important;
}
.ts-control {
    z-index: 1;
}
</style>
@endsection
