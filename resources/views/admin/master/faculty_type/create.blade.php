@extends('admin.layouts.master')

@section('title', 'Faculty Type')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($facultyType) ? 'Edit Faculty Type' : 'Add Faculty Type' }}" />
    <x-session_message />

    <form action="{{ route('master.faculty.type.master.store') }}" method="POST" id="facultyForm">
        @csrf
        @if(!empty($facultyType))
            <input type="hidden" name="pk" value="{{ encrypt($facultyType->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Faculty Type Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="faculty_type_name" class="mst-form-label d-block">
                            Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="faculty_type_name" id="faculty_type_name"
                               class="form-control mst-control @error('faculty_type_name') is-invalid @enderror"
                               value="{{ old('faculty_type_name', $facultyType->faculty_type_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('faculty_type_name') aria-describedby="faculty_type_name_error" @enderror>
                        @error('faculty_type_name')
                            <div id="faculty_type_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="shot_faculty_type_name" class="mst-form-label d-block">
                            Short Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="shot_faculty_type_name" id="shot_faculty_type_name"
                               class="form-control mst-control @error('shot_faculty_type_name') is-invalid @enderror"
                               value="{{ old('shot_faculty_type_name', $facultyType->shot_faculty_type_name ?? '') }}"
                               placeholder="Short Name" required aria-required="true"
                               @error('shot_faculty_type_name') aria-describedby="shot_faculty_type_name_error" @enderror>
                        @error('shot_faculty_type_name')
                            <div id="shot_faculty_type_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.faculty.type.master.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveFacultyForm">
                        {{ !empty($facultyType) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
