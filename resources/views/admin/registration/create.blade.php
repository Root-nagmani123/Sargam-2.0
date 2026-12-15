@extends('admin.layouts.master')

@section('title', 'Create Form')

@section('setup_content')
    @include('admin.partials.choices-bootstrap5')

    <div class="container-fluid choices-bs-scope">
        <x-breadcrum title="Create Form" />

        <form action="{{ route('forms.store') }}" method="POST" id="createForm">
            @csrf
            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Form details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="ds-form-label">Course Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control ds-control @error('name') is-invalid @enderror" id="name" name="name"
                            value="{{ old('name') }}" placeholder="Enter Form Name" required aria-required="true"
                            @error('name') aria-invalid="true" aria-describedby="name_error" @enderror>
                        @error('name')<div id="name_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label for="shortname" class="ds-form-label">Form Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control ds-control @error('shortname') is-invalid @enderror" id="shortname" name="shortname"
                            value="{{ old('shortname') }}" placeholder="Enter Short Name" required aria-required="true"
                            @error('shortname') aria-invalid="true" aria-describedby="shortname_error" @enderror>
                        @error('shortname')<div id="shortname_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <label for="description" class="ds-form-label">Description <span class="ds-req" aria-hidden="true">*</span></label>
                        <textarea class="form-control ds-control @error('description') is-invalid @enderror" id="description" name="description" rows="4"
                            placeholder="Enter Description" required aria-required="true"
                            @error('description') aria-invalid="true" aria-describedby="description_error" @enderror>{{ old('description') }}</textarea>
                        @error('description')<div id="description_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label for="parent_id" class="ds-form-label">Parent Form</label>
                        <select name="parent_id" id="parent_id" class="form-select ds-control @error('parent_id') is-invalid @enderror"
                            @error('parent_id') aria-invalid="true" aria-describedby="parent_id_error" @enderror>
                            <option value="">Choose Option</option>
                            @foreach ($forms as $item)
                                <option value="{{ $item->id }}"
                                    {{ old('parent_id') == $item->id ? 'selected' : '' }}>
                                    {{ $item->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('parent_id')<div id="parent_id_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="ds-form-section">
                <h2 class="ds-form-section-title">Course dates and visibility</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="course_sdate" class="ds-form-label">Course Start Date <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" class="form-control ds-control @error('course_sdate') is-invalid @enderror" id="course_sdate" name="course_sdate"
                            value="{{ old('course_sdate') }}" required aria-required="true"
                            @error('course_sdate') aria-invalid="true" aria-describedby="course_sdate_error" @enderror>
                        @error('course_sdate')<div id="course_sdate_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label for="course_edate" class="ds-form-label">Course End Date <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" class="form-control ds-control @error('course_edate') is-invalid @enderror" id="course_edate" name="course_edate"
                            value="{{ old('course_edate') }}" required aria-required="true"
                            @error('course_edate') aria-invalid="true" aria-describedby="course_edate_error" @enderror>
                        @error('course_edate')<div id="course_edate_error" class="ds-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="visible" name="visible" {{ old('visible') ? 'checked' : '' }}>
                            <label class="form-check-label" for="visible">Visible</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ds-form-footer">
                <a href="{{ route('forms.index') }}" class="btn ds-btn-cancel">Cancel</a>
                <button class="btn ds-btn-submit" type="submit">Submit</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var startDateInput = document.getElementById('course_sdate');
        var endDateInput = document.getElementById('course_edate');
        var form = document.getElementById('createForm');
        if (!startDateInput || !endDateInput || !form) return;

        var today = new Date().toISOString().split('T')[0];
        startDateInput.setAttribute('min', today);
        endDateInput.setAttribute('min', today);

        form.addEventListener('submit', function (e) {
            var startDate = new Date(startDateInput.value);
            var endDate = new Date(endDateInput.value);
            if (startDate > endDate) {
                e.preventDefault();
                alert('Course Start Date cannot be later than Course End Date.');
            }
        });

        startDateInput.addEventListener('change', function () {
            endDateInput.setAttribute('min', this.value);
        });
    });
</script>
@endpush
