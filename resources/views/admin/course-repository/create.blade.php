@extends('admin.layouts.master')

@section('title', 'Course Repositories Create | Lal Bahadur')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Create New Category" />

    @if ($parentRepository)
        <div class="alert alert-info d-flex align-items-center gap-2" role="status">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span><strong>Parent:</strong> {{ $parentRepository->course_repository_name }}</span>
        </div>
    @endif

    <form action="{{ route('course-repository.store') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Category details</h2>
            <div class="row g-3">
                <div class="col-lg-8">
                    <label for="course_repository_name" class="ds-form-label">Category Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('course_repository_name') is-invalid @enderror"
                           id="course_repository_name" name="course_repository_name"
                           value="{{ old('course_repository_name') }}" required aria-required="true" placeholder="Enter category name"
                           @error('course_repository_name') aria-describedby="course_repository_name_error" @enderror>
                    @error('course_repository_name')
                        <div id="course_repository_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-lg-8">
                    <label for="course_repository_details" class="ds-form-label">Details</label>
                    <textarea class="form-control ds-control @error('course_repository_details') is-invalid @enderror"
                              id="course_repository_details" name="course_repository_details"
                              rows="3" placeholder="Enter description (optional)"
                              @error('course_repository_details') aria-describedby="course_repository_details_error" @enderror>{{ old('course_repository_details') }}</textarea>
                    @error('course_repository_details')
                        <div id="course_repository_details_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-lg-8">
                    <label for="category_image" class="ds-form-label">Category Image</label>
                    <input type="file" class="form-control ds-control @error('category_image') is-invalid @enderror"
                           id="category_image" name="category_image"
                           accept="image/jpeg,image/png,image/jpg,image/gif"
                           aria-describedby="category_image_help @error('category_image') category_image_error @enderror">
                    <div id="category_image_help" class="ds-form-help">Supported formats: JPEG, PNG, JPG, GIF (Max 2MB)</div>
                    @error('category_image')
                        <div id="category_image_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                    <img id="preview_image" src="" alt="Preview" style="max-width: 150px; margin-top: 0.5rem; display: none;" class="img-thumbnail">
                </div>
            </div>
        </section>

        <div class="ds-form-footer">
            @if ($parentRepository)
                <a href="{{ route('course-repository.show', $parentRepository->pk) }}" class="btn ds-btn-cancel">Cancel</a>
            @else
                <a href="{{ route('course-repository.index') }}" class="btn ds-btn-cancel">Cancel</a>
            @endif
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Image preview for create form
    document.getElementById('category_image')?.addEventListener('change', function(e) {
        const preview = document.getElementById('preview_image');
        const file = e.target.files[0];
        
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(file);
        } else {
            preview.style.display = 'none';
        }
    });
});
</script>
@include('admin.course-repository.partials.single-click-links')
@endsection
