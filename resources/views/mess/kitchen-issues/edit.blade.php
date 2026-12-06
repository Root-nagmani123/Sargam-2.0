@extends('admin.layouts.master')
@section('title', 'Edit Material Management')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Material Management #{{ $kitchenIssue->pk }}" />

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.mess.material-management.update', $kitchenIssue->pk) }}" method="POST">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Issue details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="kie_store" class="ds-form-label">Transfer From Store <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="inve_store_master_pk" id="kie_store" class="form-select ds-control @error('inve_store_master_pk') is-invalid @enderror" required aria-required="true" @error('inve_store_master_pk') aria-invalid="true" aria-describedby="kie_store_error" @enderror>
                        <option value="">Select Store</option>
                        @foreach($stores as $store)
                            <option value="{{ $store['id'] }}" {{ (old('inve_store_master_pk', $kitchenIssue->inve_store_master_pk) == $store['id']) ? 'selected' : '' }}>
                                {{ $store['store_name'] }}
                            </option>
                        @endforeach
                    </select>
                    @error('inve_store_master_pk')<div id="kie_store_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="kie_item" class="ds-form-label">Item <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="inve_item_master_pk" id="kie_item" class="form-select ds-control @error('inve_item_master_pk') is-invalid @enderror" required aria-required="true" @error('inve_item_master_pk') aria-invalid="true" aria-describedby="kie_item_error" @enderror>
                        <option value="">Select Item</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}" {{ (old('inve_item_master_pk', $kitchenIssue->inve_item_master_pk) == $item->id) ? 'selected' : '' }}>
                                {{ $item->item_name }}
                            </option>
                        @endforeach
                    </select>
                    @error('inve_item_master_pk')<div id="kie_item_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="kie_quantity" class="ds-form-label">Quantity <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" step="0.01" name="quantity" id="kie_quantity" class="form-control ds-control @error('quantity') is-invalid @enderror" value="{{ old('quantity', $kitchenIssue->quantity) }}" required aria-required="true" @error('quantity') aria-invalid="true" aria-describedby="kie_quantity_error" @enderror>
                    @error('quantity')<div id="kie_quantity_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="kie_unit_price" class="ds-form-label">Unit Price <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" step="0.01" name="unit_price" id="kie_unit_price" class="form-control ds-control @error('unit_price') is-invalid @enderror" value="{{ old('unit_price', $kitchenIssue->unit_price) }}" required aria-required="true" @error('unit_price') aria-invalid="true" aria-describedby="kie_unit_price_error" @enderror>
                    @error('unit_price')<div id="kie_unit_price_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4">
                    <label for="kie_request_date" class="ds-form-label">Request Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="request_date" id="kie_request_date" class="form-control ds-control @error('request_date') is-invalid @enderror" value="{{ old('request_date', $kitchenIssue->request_date ? \Carbon\Carbon::parse($kitchenIssue->request_date)->format('Y-m-d') : '') }}" required aria-required="true" @error('request_date') aria-invalid="true" aria-describedby="kie_request_date_error" @enderror>
                    @error('request_date')<div id="kie_request_date_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="kie_requested_store" class="ds-form-label">Requested Store</label>
                    <select name="requested_store_id" id="kie_requested_store" class="form-select ds-control">
                        <option value="">Select Requested Store</option>
                        @foreach($stores as $store)
                            <option value="{{ $store['id'] }}" {{ (old('requested_store_id', $kitchenIssue->requested_store_id) == $store['id']) ? 'selected' : '' }}>
                                {{ $store['store_name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-6">
                    <label for="kie_payment_type" class="ds-form-label">Payment Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="payment_type" id="kie_payment_type" class="form-select ds-control @error('payment_type') is-invalid @enderror" required aria-required="true" @error('payment_type') aria-invalid="true" aria-describedby="kie_payment_type_error" @enderror>
                        <option value="0" {{ old('payment_type', $kitchenIssue->payment_type) == '0' ? 'selected' : '' }}>Unpaid</option>
                        <option value="1" {{ old('payment_type', $kitchenIssue->payment_type) == '1' ? 'selected' : '' }}>Paid</option>
                    </select>
                    @error('payment_type')<div id="kie_payment_type_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="kie_client_type" class="ds-form-label">Client Type</label>
                    <select name="client_type" id="kie_client_type" class="form-select ds-control">
                        <option value="">Select Client Type</option>
                        <option value="2" {{ old('client_type', $kitchenIssue->client_type) == '2' ? 'selected' : '' }}>Student</option>
                        <option value="5" {{ old('client_type', $kitchenIssue->client_type) == '5' ? 'selected' : '' }}>Employee</option>
                    </select>
                </div>

                <div class="col-12">
                    <label for="kie_remarks" class="ds-form-label">Remarks</label>
                    <textarea name="remarks" id="kie_remarks" class="form-control ds-control" rows="3">{{ old('remarks', $kitchenIssue->remarks) }}</textarea>
                </div>
            </div>
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.mess.material-management.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update Material Management</button>
        </div>
    </form>
</div>
@endsection
