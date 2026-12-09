@extends('admin.layouts.master')

@section('title', 'Add Column')

@section('setup_content')

<div class="container-fluid">
    <x-breadcrum title="Add New Column to Table" />
{{--
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif --}}

    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <form action="{{ route('admin.column.add') }}" method="POST">
        @csrf
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Column definition</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="tablename" class="ds-form-label">Table Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('tablename') is-invalid @enderror" id="tablename" name="tablename" value="{{ old('tablename') }}" placeholder="Enter Table Name"
                        required aria-required="true" @error('tablename') aria-invalid="true" aria-describedby="tablename_error" @enderror>
                    @error('tablename')<div id="tablename_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="columnname" class="ds-form-label">Column Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('columnname') is-invalid @enderror" id="columnname" name="columnname" value="{{ old('columnname') }}" placeholder="Enter Column Name"
                        required aria-required="true" @error('columnname') aria-invalid="true" aria-describedby="columnname_error" @enderror>
                    @error('columnname')<div id="columnname_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="datatype" class="ds-form-label">Data Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select class="form-select ds-control @error('datatype') is-invalid @enderror" id="datatype" name="datatype"
                        required aria-required="true" @error('datatype') aria-invalid="true" aria-describedby="datatype_error" @enderror>
                        <option value="">Select Data Type</option>
                        @foreach(['VARCHAR', 'TEXT', 'DATE'] as $type)
                            <option value="{{ $type }}" {{ old('datatype') == $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('datatype')<div id="datatype_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="length" class="ds-form-label">Length</label>
                    <input type="text" class="form-control ds-control @error('length') is-invalid @enderror" id="length" name="length" value="{{ old('length') }}" placeholder="Optional Length"
                        aria-describedby="length_help @error('length') length_error @enderror" @error('length') aria-invalid="true" @enderror>
                    <div id="length_help" class="ds-form-help">For INT / VARCHAR columns.</div>
                    @error('length')<div id="length_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <label for="defaultvalue" class="ds-form-label">Default Value</label>
                    <input type="text" class="form-control ds-control @error('defaultvalue') is-invalid @enderror" id="defaultvalue" name="defaultvalue" value="{{ old('defaultvalue') }}" placeholder="Optional Default Value"
                        @error('defaultvalue') aria-invalid="true" aria-describedby="defaultvalue_error" @enderror>
                    @error('defaultvalue')<div id="defaultvalue_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6">
                    <span class="ds-form-label">Nullable</span>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="nullable" name="nullable" {{ old('nullable') ? 'checked' : '' }}>
                        <label class="form-check-label" for="nullable">Allow NULL values</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.column.form') }}" class="btn ds-btn-cancel">Cancel</a>
            <button class="btn ds-btn-submit" type="submit">Add Column</button>
        </div>
    </form>
</div>

@endsection
