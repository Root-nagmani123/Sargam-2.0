@extends('admin.layouts.master')

@section('title', 'Faculty')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($expertise) ? 'Edit Faculty Expertise' : 'Add Faculty Expertise' }}" />
    <x-session_message />

    <form action="{{ route('master.faculty.expertise.store') }}" method="POST" id="facultyForm">
        @csrf
        @if(!empty($expertise))
            <input type="hidden" name="id" value="{{ encrypt($expertise->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Expertise Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="expertise_name" class="mst-form-label d-block">
                            Expertise Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="expertise_name" id="expertise_name"
                               class="form-control mst-control @error('expertise_name') is-invalid @enderror"
                               value="{{ old('expertise_name', $expertise->expertise_name ?? '') }}"
                               placeholder="Expertise Name" required aria-required="true"
                               @error('expertise_name') aria-describedby="expertise_name_error" @enderror>
                        @error('expertise_name')
                            <div id="expertise_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.faculty.expertise.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveFacultyForm">
                        Save
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
