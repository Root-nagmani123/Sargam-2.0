@extends('admin.layouts.master')

@section('title', 'Course Group Type')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($courseGroupTypeMaster) ? 'Edit Course Group Type' : 'Add Course Group Type' }}" />
    <x-session_message />

    <form action="{{ route('master.course.group.type.store') }}" method="POST" id="classSessionForm">
        @csrf
        @if(!empty($courseGroupTypeMaster))
            <input type="hidden" name="id" value="{{ encrypt($courseGroupTypeMaster->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Course Group Type Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="type_name" class="mst-form-label d-block">
                            Type Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="type_name" id="type_name"
                               class="form-control mst-control @error('type_name') is-invalid @enderror"
                               value="{{ old('type_name', $courseGroupTypeMaster->type_name ?? '') }}"
                               placeholder="Type Name" required aria-required="true"
                               @error('type_name') aria-describedby="type_name_error" @enderror>
                        @error('type_name')
                            <div id="type_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.course.group.type.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($courseGroupTypeMaster) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
