@extends('admin.layouts.master')

@section('title', 'Employee Group Master')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($employeeGroupMaster) ? 'Edit Employee Group' : 'Add Employee Group' }}" />
    <x-session_message />

    <form action="{{ route('master.employee.group.store') }}" method="POST" id="employeeGroupForm">
        @csrf
        @if(!empty($employeeGroupMaster))
            <input type="hidden" name="pk" value="{{ encrypt($employeeGroupMaster->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Employee Group Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="emp_group_name" class="mst-form-label d-block">
                            Group Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="emp_group_name" id="emp_group_name"
                               class="form-control mst-control @error('emp_group_name') is-invalid @enderror"
                               value="{{ old('emp_group_name', $employeeGroupMaster->emp_group_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('emp_group_name') aria-describedby="emp_group_name_error" @enderror>
                        @error('emp_group_name')
                            <div id="emp_group_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.employee.group.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($employeeGroupMaster) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
