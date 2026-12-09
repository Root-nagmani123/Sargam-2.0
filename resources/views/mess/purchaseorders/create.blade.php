@extends('admin.layouts.master')
@section('title', 'Create Purchase Order')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Create Purchase Order" />

    <form method="POST" action="{{ route('admin.mess.purchaseorders.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-light border-0 py-2">
                        <h6 class="mb-0 fw-semibold text-primary">Order Details</h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label for="poc_po_number" class="ds-form-label">PO Number <span class="ds-req" aria-hidden="true">*</span></label>
                                <input type="text" name="po_number" id="poc_po_number" class="form-control ds-control @error('po_number') is-invalid @enderror" value="{{ $po_number }}" readonly required aria-required="true" @error('po_number') aria-invalid="true" aria-describedby="poc_po_number_error" @enderror>
                                @error('po_number')<div id="poc_po_number_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label for="poc_po_date" class="ds-form-label">PO Date <span class="ds-req" aria-hidden="true">*</span></label>
                                <input type="date" name="po_date" id="poc_po_date" class="form-control ds-control @error('po_date') is-invalid @enderror" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required aria-required="true" @error('po_date') aria-invalid="true" aria-describedby="poc_po_date_error" @enderror>
                                @error('po_date')<div id="poc_po_date_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label for="poc_delivery_date" class="ds-form-label">Delivery Date</label>
                                <input type="date" name="delivery_date" id="poc_delivery_date" class="form-control ds-control @error('delivery_date') is-invalid @enderror" @error('delivery_date') aria-invalid="true" aria-describedby="poc_delivery_date_error" @enderror>
                                @error('delivery_date')<div id="poc_delivery_date_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label for="poc_vendor_id" class="ds-form-label">Vendor <span class="ds-req" aria-hidden="true">*</span></label>
                                <select name="vendor_id" id="poc_vendor_id" class="form-select ds-control @error('vendor_id') is-invalid @enderror" required aria-required="true" @error('vendor_id') aria-invalid="true" aria-describedby="poc_vendor_id_error" @enderror>
                                    <option value="">Select Vendor</option>
                                    @foreach($vendors as $vendor)
                                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                                    @endforeach
                                </select>
                                @error('vendor_id')<div id="poc_vendor_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="poc_store_id" class="ds-form-label">Store <span class="ds-req" aria-hidden="true">*</span></label>
                                <select name="store_id" id="poc_store_id" class="form-select ds-control @error('store_id') is-invalid @enderror" required aria-required="true" @error('store_id') aria-invalid="true" aria-describedby="poc_store_id_error" @enderror>
                                    <option value="">Select Store</option>
                                    @foreach($stores as $store)
                                        <option value="{{ $store->id }}">{{ $store->store_name }}</option>
                                    @endforeach
                                </select>
                                @error('store_id')<div id="poc_store_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="poc_remarks" class="ds-form-label">Remarks</label>
                                <textarea name="remarks" id="poc_remarks" class="form-control ds-control" rows="2" placeholder="Optional remarks about this order"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 mb-3 h-100">
                    <div class="card-header bg-light border-0 py-2">
                        <h6 class="mb-0 fw-semibold text-primary">Upload Bill (PDF / Image)</h6>
                    </div>
                    <div class="card-body">
                        <label for="poc_bill_file" class="ds-form-label">Bill / Attachment <span class="fw-normal text-body-secondary">(Optional)</span></label>
                        <input type="file" name="bill_file" id="poc_bill_file" class="form-control ds-control @error('bill_file') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png,.webp" aria-describedby="poc_bill_file_help @error('bill_file') poc_bill_file_error @enderror">
                        <div id="poc_bill_file_help" class="ds-form-help">PDF, JPG, JPEG, PNG or WEBP. Max 5 MB.</div>
                        @error('bill_file')<div id="poc_bill_file_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-light border-0 py-2 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-semibold text-primary">Items</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addItem">Add Item</button>
            </div>
            <div class="card-body">
        <div id="itemsContainer">
                <div class="row g-2 align-items-end mb-2 item-row">
                    <div class="col-md-4">
                        <label class="form-label form-label-sm">Item</label>
                        <select name="items[0][item_subcategory_id]" class="form-select form-select-sm" required>
                            <option value="">Select Item</option>
                            @foreach($itemSubcategories as $inv)
                                <option value="{{ $inv->id }}">{{ $inv->item_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm">Quantity</label>
                        <input type="number" name="items[0][quantity]" class="form-control form-control-sm" placeholder="Quantity" step="0.01" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm">Unit</label>
                        <input type="text" name="items[0][unit]" class="form-control form-control-sm" placeholder="Unit">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm">Unit Price</label>
                        <input type="number" name="items[0][unit_price]" class="form-control form-control-sm" placeholder="Unit Price" step="0.01" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-danger btn-sm remove-item w-100" disabled>Remove</button>
                    </div>
                </div>
        </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.purchaseorders.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Create PO</button>
        </div>
    </form>
</div>

<script>
let itemIndex = 1;
const itemSubcategories = @json($itemSubcategories);

document.getElementById('addItem').addEventListener('click', function() {
    const container = document.getElementById('itemsContainer');
    const template = `
        <div class="row mb-2 item-row">
            <div class="col-md-4">
                <select name="items[${itemIndex}][item_subcategory_id]" class="form-control" required>
                    <option value="">Select Item</option>
                    ${itemSubcategories.map(inv => `<option value="${inv.id}">${inv.item_name}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" name="items[${itemIndex}][quantity]" class="form-control" placeholder="Quantity" step="0.01" required>
            </div>
            <div class="col-md-2">
                <input type="text" name="items[${itemIndex}][unit]" class="form-control" placeholder="Unit">
            </div>
            <div class="col-md-2">
                <input type="number" name="items[${itemIndex}][unit_price]" class="form-control" placeholder="Unit Price" step="0.01" required>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-danger btn-sm remove-item">Remove</button>
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', template);
    itemIndex++;
});

document.getElementById('itemsContainer').addEventListener('click', function(e) {
    if (e.target.classList.contains('remove-item')) {
        if (document.querySelectorAll('.item-row').length > 1) {
            e.target.closest('.item-row').remove();
        }
    }
});
</script>
@endsection
