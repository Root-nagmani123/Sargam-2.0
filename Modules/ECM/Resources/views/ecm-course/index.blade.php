@extends('admin.layouts.master')

@section('title', 'Activity Courses')

@push('styles')
<style>
    /* A .form-select-looking button that opens a checkbox list. */
    .ecm-course-picker .ecm-course-toggle { display: flex; align-items: center; text-align: left; width: 100%; background-color: var(--bs-body-bg, #fff); }
    .ecm-course-picker .ecm-course-toggle-text { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ecm-course-picker .ecm-course-toggle-text.is-placeholder { color: var(--bs-secondary-color, #6c757d); }
    .ecm-course-picker .ecm-course-count { flex: 0 0 auto; margin-left: .5rem; margin-right: 1.25rem; }
    .ecm-course-picker .dropdown-menu { width: 100%; padding: 0; border-radius: var(--bs-border-radius-lg, .75rem); box-shadow: 0 .5rem 1.5rem rgba(16, 24, 40, .12); overflow: hidden; }
    .ecm-course-picker .ecm-course-tools { padding: .75rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
    .ecm-course-picker .ecm-course-list { max-height: 20rem; overflow-y: auto; padding: .25rem 0; }
    .ecm-course-picker .ecm-course-option { display: flex; align-items: center; gap: .6rem; margin: 0; padding: .45rem .9rem; cursor: pointer; }
    .ecm-course-picker .ecm-course-option:hover { background: var(--bs-tertiary-bg, #f8f9fa); }
    .ecm-course-picker .ecm-course-option .form-check-input { margin: 0; flex: 0 0 auto; }
    /* Same height as the picker so the two line up. */
    .ecm-course-picker .ecm-course-toggle, .ecm-course-save { min-height: calc(1.5em + 1rem + 2px); }
    .ecm-course-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .4rem .3rem .75rem; border-radius: 999px;
        background: var(--bs-primary-bg-subtle, #e7f0fa); color: var(--bs-primary-text-emphasis, #003366);
        border: 1px solid var(--bs-primary-border-subtle, #b6d0ec); font-size: .8125rem; }
    .ecm-course-chip .btn-close { width: .5rem; height: .5rem; padding: .25rem; font-size: .6rem; }
    .ecm-course-picker .ecm-course-footer { display: flex; justify-content: space-between; align-items: center; padding: .5rem .75rem; border-top: 1px solid var(--bs-border-color, #dee2e6); font-size: .875rem; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Activity Courses" :showBack="false" />

    <x-session_message />

    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <form method="POST" action="{{ route('ecm.course.update') }}" id="ecmCourseForm">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <h6 class="fw-bold mb-1" id="ecmCourseLabel">Courses for Activity Pages</h6>
                    <p class="text-muted small mb-0">
                        Only these courses appear in the course dropdowns of the activity pages (choice links, limits, selections).
                        Select none to show every active course.
                    </p>
                </div>

                {{-- Picker and Save on one line; Save keeps its width, the picker takes the rest. --}}
                <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-start gap-2" style="max-width: 520px;">
                    <div class="flex-grow-1" style="min-width: 0;">
                        {{-- No overflow-hidden on the card: the list opens below its edge. --}}
                        <div class="dropdown ecm-course-picker">
                            <button type="button" class="form-select ecm-course-toggle @error('courses.*') is-invalid @enderror"
                                    data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                    aria-labelledby="ecmCourseLabel">
                                <span class="ecm-course-toggle-text" id="ecmCourseText"></span>
                                <span class="badge bg-primary ecm-course-count d-none" id="ecmCourseCount"></span>
                            </button>
                            <div class="dropdown-menu">
                                <div class="ecm-course-tools">
                                    <input type="search" class="form-control form-control-sm" id="ecmCourseSearch"
                                           placeholder="Search courses" aria-label="Search courses">
                                </div>
                                <div class="ecm-course-list">
                                    @forelse ($courses as $pk => $name)
                                        <label class="ecm-course-option" data-name="{{ mb_strtolower($name) }}">
                                            <input type="checkbox" class="form-check-input js-ecm-course" name="courses[]" value="{{ $pk }}"
                                                   data-label="{{ $name }}" @checked(in_array((int) $pk, old('courses', $selected)))>
                                            <span>{{ $name }}</span>
                                        </label>
                                    @empty
                                        <div class="px-3 py-2 text-muted">No active course.</div>
                                    @endforelse
                                    <div class="px-3 py-2 text-muted d-none" id="ecmCourseNoMatch">No course matches.</div>
                                </div>
                                <div class="ecm-course-footer">
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-link btn-sm p-0" id="ecmCourseAll">Select all</button>
                                        <span class="text-muted">·</span>
                                        <button type="button" class="btn btn-link btn-sm p-0" id="ecmCourseNone">Clear</button>
                                    </div>
                                    <span class="text-muted" id="ecmCourseFooterCount"></span>
                                </div>
                            </div>
                            @error('courses.*')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary px-5 ecm-course-save">Save</button>
                </div>

                {{-- The chosen courses at a glance; × unticks one. --}}
                <div class="mt-3" style="max-width: 56rem;">
                    <div class="small text-muted mb-2" id="ecmCourseChipsLabel"></div>
                    <div class="d-flex flex-wrap gap-2" id="ecmCourseChips"></div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        const $boxes = $('.js-ecm-course');

        function refresh() {
            const $checked = $boxes.filter(':checked');
            const n = $checked.length;
            const text = n === 0 ? 'All active courses'
                : n === 1 ? $checked.first().data('label')
                : $checked.first().data('label') + ' and ' + (n - 1) + ' more';
            $('#ecmCourseText').text(text).toggleClass('is-placeholder', n === 0);
            $('#ecmCourseCount').text(n).toggleClass('d-none', n === 0);
            $('#ecmCourseFooterCount').text(n + ' of ' + $boxes.length + ' selected');

            const $chips = $('#ecmCourseChips').empty();
            $('#ecmCourseChipsLabel').text(n === 0
                ? 'No course selected: every active course is shown.'
                : n + (n === 1 ? ' course selected' : ' courses selected'));
            $checked.each(function () {
                const box = this;
                $('<span class="ecm-course-chip">')
                    .append($('<span>').text($(box).data('label')))
                    .append($('<button type="button" class="btn-close">')
                        .attr('aria-label', 'Remove ' + $(box).data('label'))
                        .on('click', () => { box.checked = false; refresh(); }))
                    .appendTo($chips);
            });
        }

        $boxes.on('change', refresh);

        // Select all / Clear act on the courses the search shows.
        $('#ecmCourseAll').on('click', () => { $boxes.filter(':visible').prop('checked', true); refresh(); });
        $('#ecmCourseNone').on('click', () => { $boxes.filter(':visible').prop('checked', false); refresh(); });

        $('#ecmCourseSearch').on('input', function () {
            const term = this.value.trim().toLowerCase();
            let shown = 0;
            $('.ecm-course-option').each(function () {
                const match = !term || String($(this).data('name')).includes(term);
                $(this).toggleClass('d-none', !match);
                shown += match ? 1 : 0;
            });
            $('#ecmCourseNoMatch').toggleClass('d-none', shown > 0);
        });

        refresh();
    });
</script>
@endpush
