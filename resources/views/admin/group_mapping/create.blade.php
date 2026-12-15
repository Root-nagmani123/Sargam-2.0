@extends('admin.layouts.master')

@section('title', 'Group Mapping')

@push('styles')
{{-- Select2 JS is global (footer); its CSS is per page. Theme must come second. --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}">
@endpush

@section('setup_content')

<div class="container-fluid">
    <x-breadcrum title="{{ !empty($groupMapping) ? 'Edit Group Mapping' : 'Add Group Mapping' }}" />
    <x-session_message />
    <form action="{{ route('group.mapping.store') }}" method="POST" id="classSessionForm">
        @csrf
        @if(!empty($groupMapping))
        <input type="hidden" name="pk" value="{{ encrypt($groupMapping->pk) }}">
        @endif
        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Group details</h2>
            <div class="row g-3">
                <div class="col-md-6 col-lg-3">
                    <label for="course_id" class="ds-form-label">Course Name <span class="ds-req" aria-hidden="true">*</span></label>
                    @php($selected = old('course_id', old('course_id', $groupMapping->course_name ?? '')))
                    <select id="course_id" name="course_id"
                        class="form-select ds-control select2 @error('course_id') is-invalid @enderror"
                        required aria-required="true"
                        @error('course_id') aria-describedby="course_id_error" @enderror>
                        <option value="">Course name</option>
                        @foreach($courses as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" {{ $selected == $optionValue ? 'selected' : '' }}>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                    @error('course_id')
                        <div id="course_id_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-3">
                    <label for="type_id" class="ds-form-label">Group Type <span class="ds-req" aria-hidden="true">*</span></label>
                    @php($selected = old('type_id', old('type_name', $groupMapping->type_name ?? '')))
                    <select id="type_id" name="type_id"
                        class="form-select ds-control select2 @error('type_id') is-invalid @enderror"
                        required aria-required="true"
                        @error('type_id') aria-describedby="type_id_error" @enderror>
                        <option value="">Group Type</option>
                        @foreach($courseGroupTypeMaster as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" {{ $selected == $optionValue ? 'selected' : '' }}>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                    @error('type_id')
                        <div id="type_id_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-3">
                    <label for="group_name" class="ds-form-label">Group Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" id="group_name" name="group_name" placeholder="Group Name"
                        value="{{ old('group_name', $groupMapping->group_name ?? '') }}"
                        class="form-control ds-control @error('group_name') is-invalid @enderror"
                        required aria-required="true"
                        @error('group_name') aria-describedby="group_name_error" @enderror>
                    @error('group_name')
                        <div id="group_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-3">
                    <label for="facility_id" class="ds-form-label">Faculty (Optional)</label>
                    @php($selected = old('facility_id', old('facility_id', $groupMapping->facility_id ?? '')))
                    <select id="facility_id" name="facility_id"
                        class="form-select ds-control select2 @error('facility_id') is-invalid @enderror"
                        @error('facility_id') aria-describedby="facility_id_error" @enderror>
                        <option value="">Select Faculty</option>
                        @foreach(($facilities ?? []) as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" {{ $selected == $optionValue ? 'selected' : '' }}>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                    @error('facility_id')
                        <div id="facility_id_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>
        <div class="ds-form-footer">
            <a href="{{ route('group.mapping.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button class="btn ds-btn-submit" type="submit" id="saveClassSessionForm">Save</button>
        </div>
    </form>
</div>

@endsection