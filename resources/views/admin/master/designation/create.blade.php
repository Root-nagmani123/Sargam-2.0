@extends('admin.layouts.master')

@section('title', 'Designation Master')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($designationMaster) ? 'Edit Designation' : 'Add Designation' }}" />
    <x-session_message />

    <form action="{{ route('master.designation.store') }}" method="POST" id="designationForm">
        @csrf
        @if(!empty($designationMaster))
            <input type="hidden" name="pk" value="{{ encrypt($designationMaster->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Designation Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="designation_name" class="mst-form-label d-block">
                            Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="designation_name" id="designation_name"
                               class="form-control mst-control @error('designation_name') is-invalid @enderror"
                               value="{{ old('designation_name', $designationMaster->designation_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('designation_name') aria-describedby="designation_name_error" @enderror>
                        @error('designation_name')
                            <div id="designation_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.designation.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($designationMaster) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
