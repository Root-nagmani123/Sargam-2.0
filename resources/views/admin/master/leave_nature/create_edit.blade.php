@extends('admin.layouts.master')

@section('title', isset($leaveNature) ? 'Edit Leave Nature' : 'Add Leave Nature')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">

    <x-breadcrum title="{{ isset($leaveNature) ? 'Edit Leave Nature' : 'Add Leave Nature' }}" />
    <x-session_message />

    <form method="POST" action="{{ route('master.leave-nature.store') }}">
        @csrf

        @if(isset($leaveNature))
            <input type="hidden" name="id" value="{{ encrypt($leaveNature->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Leave Nature Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="leave_type" class="mst-form-label d-block">
                            Leave Type <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <select name="leave_type" id="leave_type"
                                class="form-select mst-control @error('leave_type') is-invalid @enderror"
                                required aria-required="true"
                                @error('leave_type') aria-describedby="leave_type_error" @enderror>
                            <option value="">Select Leave Type</option>
                            @foreach($leaveTypes as $value => $label)
                                <option value="{{ $value }}"
                                    {{ old('leave_type', $leaveNature->leave_type ?? '') === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('leave_type')
                            <div id="leave_type_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="nature_name" class="mst-form-label d-block">
                            Nature Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="nature_name" id="nature_name"
                               class="form-control mst-control @error('nature_name') is-invalid @enderror"
                               value="{{ old('nature_name', $leaveNature->nature_name ?? '') }}"
                               placeholder="Enter nature name (e.g. Medical, Injury)"
                               maxlength="150" required aria-required="true"
                               @error('nature_name') aria-describedby="nature_name_error" @enderror>
                        @error('nature_name')
                            <div id="nature_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="active_inactive" class="mst-form-label d-block">
                            Status <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <select name="active_inactive" id="active_inactive"
                                class="form-select mst-control @error('active_inactive') is-invalid @enderror"
                                required aria-required="true"
                                @error('active_inactive') aria-describedby="active_inactive_error" @enderror>
                            <option value="1"
                                {{ old('active_inactive', $leaveNature->active_inactive ?? 1) == 1 ? 'selected' : '' }}>
                                Active
                            </option>
                            <option value="2"
                                {{ old('active_inactive', $leaveNature->active_inactive ?? 1) == 2 ? 'selected' : '' }}>
                                Inactive
                            </option>
                        </select>
                        @error('active_inactive')
                            <div id="active_inactive_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.leave-nature.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4">
                        {{ isset($leaveNature) ? 'Update' : 'Submit' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
