@extends('admin.layouts.master')

@section('title', 'Caste Master')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($casteCategory) ? 'Edit Caste' : 'Add Caste' }}" />
    <x-session_message />

    <form action="{{ route('master.caste.category.store') }}" method="POST" id="employeeGroupForm">
        @csrf
        @if(!empty($casteCategory))
            <input type="hidden" name="pk" value="{{ encrypt($casteCategory->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Caste Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="Seat_name" class="mst-form-label d-block">
                            Seat Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="Seat_name" id="Seat_name"
                               class="form-control mst-control @error('Seat_name') is-invalid @enderror"
                               value="{{ old('Seat_name', $casteCategory->Seat_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('Seat_name') aria-describedby="Seat_name_error" @enderror>
                        @error('Seat_name')
                            <div id="Seat_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="Seat_name_hindi" class="mst-form-label d-block">
                            Seat Name (Hindi) <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="Seat_name_hindi" id="Seat_name_hindi"
                               class="form-control mst-control @error('Seat_name_hindi') is-invalid @enderror"
                               value="{{ old('Seat_name_hindi', $casteCategory->Seat_name_hindi ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('Seat_name_hindi') aria-describedby="Seat_name_hindi_error" @enderror>
                        @error('Seat_name_hindi')
                            <div id="Seat_name_hindi_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.caste.category.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($casteCategory) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
