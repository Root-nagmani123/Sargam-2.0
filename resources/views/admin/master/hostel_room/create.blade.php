@extends('admin.layouts.master')

@section('title', 'Hostel Room')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($hostelRoomMaster) ? 'Edit Hostel Room' : 'Add Hostel Room' }}" />
    <x-session_message />

    <form action="{{ route('master.hostel.room.store') }}" method="POST" id="hostelRoomForm">
        @csrf
        @if(!empty($hostelRoomMaster))
            <input type="hidden" name="pk" value="{{ encrypt($hostelRoomMaster->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Room Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="hostel_room_name" class="mst-form-label d-block">
                            Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="hostel_room_name" id="hostel_room_name"
                               class="form-control mst-control @error('hostel_room_name') is-invalid @enderror"
                               value="{{ old('hostel_room_name', $hostelRoomMaster->hostel_room_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('hostel_room_name') aria-describedby="hostel_room_name_error" @enderror>
                        @error('hostel_room_name')
                            <div id="hostel_room_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="capacity" class="mst-form-label d-block">
                            Capacity <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="capacity" id="capacity"
                               class="form-control mst-control @error('capacity') is-invalid @enderror"
                               value="{{ old('capacity', $hostelRoomMaster->capacity ?? '') }}"
                               placeholder="Capacity" required aria-required="true"
                               @error('capacity') aria-describedby="capacity_error" @enderror>
                        @error('capacity')
                            <div id="capacity_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.hostel.room.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($hostelRoomMaster) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
