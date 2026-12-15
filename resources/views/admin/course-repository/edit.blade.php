@extends('admin.layouts.master')

@section('title', 'Course Repositories Edit | Lal Bahadur')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Edit Category" />

    <form action="{{ route('course-repository.update', $repository->pk) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Category details</h2>
            <div class="row g-3">
                <div class="col-lg-8">
                    <label for="course_repository_name" class="ds-form-label">Category Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" class="form-control ds-control @error('course_repository_name') is-invalid @enderror"
                           id="course_repository_name" name="course_repository_name"
                           value="{{ old('course_repository_name', $repository->course_repository_name) }}" required aria-required="true"
                           @error('course_repository_name') aria-describedby="course_repository_name_error" @enderror>
                    @error('course_repository_name')
                        <div id="course_repository_name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-lg-8">
                    <label for="course_repository_details" class="ds-form-label">Details</label>
                    <textarea class="form-control ds-control @error('course_repository_details') is-invalid @enderror"
                              id="course_repository_details" name="course_repository_details"
                              rows="3"
                              @error('course_repository_details') aria-describedby="course_repository_details_error" @enderror>{{ old('course_repository_details', $repository->course_repository_details) }}</textarea>
                    @error('course_repository_details')
                        <div id="course_repository_details_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-lg-8">
                    <label for="category_image" class="ds-form-label">Category Image</label>

                    @if(filled($repository->category_image) && \Storage::disk('public')->exists($repository->category_image))
                        <div class="mb-2">
                            <p class="ds-form-help mt-0 mb-1">Current image:</p>
                            <img src="{{ asset('storage/' . $repository->category_image) }}" alt="Current Image"
                                 style="max-width: 150px;" class="img-thumbnail">
                        </div>
                    @endif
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
            <a href="{{ route('course-repository.show', $repository->pk) }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Save</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Image preview for edit form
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
