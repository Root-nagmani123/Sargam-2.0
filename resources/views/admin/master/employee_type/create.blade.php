@extends('admin.layouts.master')

@section('title', 'Employee Type Master')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">
    <x-breadcrum title="{{ !empty($employeeTypeMaster) ? 'Edit Employee Type' : 'Add Employee Type' }}" />
    <x-session_message />

    <form action="{{ route('master.employee.type.store') }}" method="POST" id="employeeTypeForm">
        @csrf
        @if(!empty($employeeTypeMaster))
            <input type="hidden" name="pk" value="{{ encrypt($employeeTypeMaster->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Employee Type Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="employee_type_name" class="mst-form-label d-block">
                            Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="employee_type_name" id="employee_type_name"
                               class="form-control mst-control @error('employee_type_name') is-invalid @enderror"
                               value="{{ old('employee_type_name', $employeeTypeMaster->category_type_name ?? '') }}"
                               placeholder="Name" required aria-required="true"
                               @error('employee_type_name') aria-describedby="employee_type_name_error" @enderror>
                        @error('employee_type_name')
                            <div id="employee_type_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.employee.type.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4" id="saveClassSessionForm">
                        {{ !empty($employeeTypeMaster) ? 'Update' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
