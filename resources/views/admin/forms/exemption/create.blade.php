@extends('admin.layouts.master')

@section('title', 'Exemption Master')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Create Exemption Master" />
    <x-session_message />

    <form action="{{ route('admin.fc_exemption.store') }}" method="POST">
        @csrf
        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Exemption details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="Exemption_name" class="ds-form-label">Exemption Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('Exemption_name') is-invalid @enderror" id="Exemption_name" name="Exemption_name"
                        value="{{ old('Exemption_name') }}" placeholder="Enter Exemption Name" required aria-required="true"
                        @error('Exemption_name') aria-invalid="true" aria-describedby="Exemption_name_error" @enderror>
                    @error('Exemption_name')<div id="Exemption_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="Exemption_short_name" class="ds-form-label">Exemption Short Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('Exemption_short_name') is-invalid @enderror" id="Exemption_short_name" name="Exemption_short_name"
                        value="{{ old('Exemption_short_name') }}" placeholder="Enter Short Name" required aria-required="true"
                        @error('Exemption_short_name') aria-invalid="true" aria-describedby="Exemption_short_name_error" @enderror>
                    @error('Exemption_short_name')<div id="Exemption_short_name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="ds-form-footer">
            <a href="{{ route('admin.fc_exemption.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button class="btn ds-btn-submit" type="submit">Submit</button>
        </div>
    </form>
</div>
@endsection