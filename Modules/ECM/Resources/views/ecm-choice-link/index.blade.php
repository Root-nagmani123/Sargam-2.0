@extends('admin.layouts.master')

@section('title', 'Activity Choice Links')

@section('setup_content')
@php
    use Modules\ECM\Entities\EcmChoiceLink;
    $tableId = 'ecm-choice-link-table';
    $defaultIcon = asset('images/dashboard/drive/ecm-trophy.svg');
@endphp
<div class="container-fluid">
    <x-breadcrum title="Activity Choice Links" :showBack="false">
        <button type="button" id="ecmLinkAddBtn"
                class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold shadow-sm">
            <i class="material-icons material-symbols-rounded" style="font-size:18px;" aria-hidden="true">add</i>
            <span>Add Choice Link</span>
        </button>
    </x-breadcrum>

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    <div class="alert alert-info small">
        An <strong>active</strong> link shows the activity slide on the OT dashboard for OTs in a group of its type
        (and course, if one is chosen). <strong>Choose Activities</strong> opens
        <code>{{ url('group-selection') }}/&lt;slug&gt;</code>. Set the link to Inactive to close the drive.
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex justify-content-end mb-4 programme-dt-toolbar">
                <div class="programme-dt-search" data-dt-search-for="{{ $tableId }}"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="{{ $tableId }}"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ecmLinkModal" tabindex="-1" aria-labelledby="ecmLinkModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form id="ecmLinkForm" class="modal-content rounded-3 border-0 shadow" enctype="multipart/form-data" novalidate>
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="remove_icon" id="ecmLinkRemoveIcon" value="0">

            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="ecmLinkModalTitle">Add Choice Link</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="ecmLinkName" class="form-label fw-semibold">
                            Name <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="name" id="ecmLinkName" class="form-control" maxlength="150" required
                               placeholder="e.g. Phase 1 Activity Drive – 2026">
                        <div class="form-text">For administrators only (lists, filters and exports). OTs do not see it.</div>
                        <div class="invalid-feedback" data-error-for="name"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkSlug" class="form-label fw-semibold">
                            Slug <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="slug" id="ecmLinkSlug" class="form-control" maxlength="150" required
                               pattern="[A-Za-z0-9_-]+" placeholder="e.g. choose-ecm">
                        <div class="form-text">The OT link: {{ url('group-selection') }}/<span id="ecmLinkSlugPreview">&lt;slug&gt;</span></div>
                        <div class="invalid-feedback" data-error-for="slug"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkStatus" class="form-label fw-semibold">
                            Status <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="status" id="ecmLinkStatus" class="form-select" required>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="status"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkCourse" class="form-label fw-semibold">Course</label>
                        <select name="course_pk" id="ecmLinkCourse" class="form-select">
                            <option value="">All active courses</option>
                            @foreach ($courses as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="course_pk"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkGroupType" class="form-label fw-semibold">
                            Group Type <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="group_type_pk" id="ecmLinkGroupType" class="form-select" required>
                            <option value="">Select group type</option>
                            @foreach ($groupTypes as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="group_type_pk"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkCanUpdate" class="form-label fw-semibold">
                            Can Update <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="can_update" id="ecmLinkCanUpdate" class="form-select" required>
                            @foreach (EcmChoiceLink::CAN_UPDATE_OPTIONS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Yes: OTs can change their choice while the link is active. No: they choose once.</div>
                        <div class="invalid-feedback" data-error-for="can_update"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkSelectionMode" class="form-label fw-semibold">
                            Can Select <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="selection_mode" id="ecmLinkSelectionMode" class="form-select" required>
                            @foreach (EcmChoiceLink::MODES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Single: one activity per course. Multiple: one or more activities per course.</div>
                        <div class="invalid-feedback" data-error-for="selection_mode"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="ecmLinkAllowRepeat" class="form-label fw-semibold">
                            Previously Chosen Activities <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="allow_repeat" id="ecmLinkAllowRepeat" class="form-select" required>
                            @foreach (EcmChoiceLink::ALLOW_REPEAT_OPTIONS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">
                            For an OT who chose through an earlier link of the same group type and course.
                            Enable: they can choose those activities again. Disable: those activities are not shown to them.
                        </div>
                        <div class="invalid-feedback" data-error-for="allow_repeat"></div>
                    </div>

                    <div class="col-12">
                        <label for="ecmLinkAlertTitle" class="form-label fw-semibold">Alert Title</label>
                        <input type="text" name="alert_title" id="ecmLinkAlertTitle" class="form-control" maxlength="100"
                               placeholder="{{ EcmChoiceLink::DEFAULT_ALERT_TITLE }}">
                        <div class="form-text">The badge on the slide. Empty = “{{ EcmChoiceLink::DEFAULT_ALERT_TITLE }}”.</div>
                        <div class="invalid-feedback" data-error-for="alert_title"></div>
                    </div>

                    <div class="col-12">
                        <label for="ecmLinkTitle" class="form-label fw-semibold">Title</label>
                        <input type="text" name="title" id="ecmLinkTitle" class="form-control" maxlength="150"
                               placeholder="{{ EcmChoiceLink::DEFAULT_TITLE }}">
                        <div class="invalid-feedback" data-error-for="title"></div>
                    </div>

                    <div class="col-12">
                        <label for="ecmLinkSubtitle" class="form-label fw-semibold">Subtitle</label>
                        <textarea name="subtitle" id="ecmLinkSubtitle" class="form-control" rows="2" maxlength="255"
                                  placeholder="{{ EcmChoiceLink::DEFAULT_SUBTITLE }}"></textarea>
                        <div class="invalid-feedback" data-error-for="subtitle"></div>
                    </div>

                    <div class="col-12">
                        <label for="ecmLinkIcon" class="form-label fw-semibold">Icon</label>
                        <div class="d-flex align-items-center gap-3">
                            <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
                                  style="width:56px;height:56px;background:#0f6b63;">
                                <img id="ecmLinkIconPreview" src="{{ $defaultIcon }}" alt="Icon preview" width="32" height="32" style="object-fit:contain;">
                            </span>
                            <div class="flex-grow-1">
                                <input type="file" name="icon" id="ecmLinkIcon" class="form-control" accept=".png,.jpg,.jpeg,.webp">
                                <div class="form-text">PNG, JPG or WEBP, up to 1 MB. A square image on a transparent background works best. Empty = the default trophy.</div>
                                <div class="invalid-feedback" data-error-for="icon"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="ecmLinkIconRemove">Remove</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="ecmLinkSubmit">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
    $(function () {
        const storeUrl = @json(route('ecm.choice-link.store'));
        const defaultStatus = @json((string) array_key_first($statuses));
        const defaultIcon = @json($defaultIcon);
        const $modal = $('#ecmLinkModal');
        const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
        const $form = $('#ecmLinkForm');
        const $submit = $('#ecmLinkSubmit');
        const $icon = $('#ecmLinkIcon');
        const $preview = $('#ecmLinkIconPreview');
        const $remove = $('#ecmLinkIconRemove');
        let savedIcon = null;

        function clearErrors() {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('[data-error-for]').text('');
        }

        function showIcon(src, removable) {
            $preview.attr('src', src || defaultIcon);
            $remove.toggleClass('d-none', !removable);
        }

        function openModal(data) {
            const isEdit = !!data;
            clearErrors();
            $form[0].reset();
            $form.attr('action', isEdit ? data.url : storeUrl);
            $form.find('[name="_method"]').val(isEdit ? 'PUT' : 'POST');
            $('#ecmLinkRemoveIcon').val('0');
            $('#ecmLinkName').val(isEdit ? (data.name || '') : '');
            editingId = isEdit ? data.id : null;
            slugTaken = false;
            $('#ecmLinkSlug').val(isEdit ? data.slug : '').trigger('input');
            $('#ecmLinkGroupType').val(isEdit ? String(data.groupType) : '');
            // A course taken off the Activity Courses list stays selectable on the link
            // that uses it, so editing the link doesn't silently switch it to all courses.
            const $course = $('#ecmLinkCourse');
            $course.find('option.js-kept-course').remove();
            if (isEdit && data.course && !$course.find('option[value="' + data.course + '"]').length) {
                $('<option class="js-kept-course">').val(data.course).text(data.courseName || ('Course #' + data.course)).appendTo($course);
            }
            $course.val(isEdit && data.course ? String(data.course) : '');
            $('#ecmLinkAlertTitle').val(isEdit ? data.alertTitle : '');
            $('#ecmLinkTitle').val(isEdit ? data.title : '');
            $('#ecmLinkSubtitle').val(isEdit ? data.subtitle : '');
            $('#ecmLinkStatus').val(isEdit ? String(data.status) : defaultStatus);
            $('#ecmLinkCanUpdate').val(isEdit ? String(data.canUpdate) : '0');
            $('#ecmLinkSelectionMode').val(isEdit && data.selectionMode ? data.selectionMode : @json(EcmChoiceLink::MODE_SINGLE));
            $('#ecmLinkAllowRepeat').val(isEdit && data.allowRepeat !== undefined ? String(data.allowRepeat) : '1');
            savedIcon = isEdit ? (data.icon || null) : null;
            showIcon(savedIcon, !!savedIcon);
            $('#ecmLinkModalTitle').text(isEdit ? 'Edit Choice Link' : 'Add Choice Link');
            $submit.text(isEdit ? 'Update' : 'Save');
            modal.show();
        }

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        /* ---- Slug must be unique: checked while typing, and again on save ---- */
        const slugCheckUrl = @json(route('ecm.choice-link.slug-check'));
        const $slug = $('#ecmLinkSlug');
        const $slugError = $form.find('[data-error-for="slug"]');
        const SLUG_TAKEN = 'This slug already exists.';
        let editingId = null;
        let slugTaken = false;
        let slugTimer = null;
        let slugRequest = 0;

        function markSlug(taken) {
            slugTaken = taken;
            $slug.toggleClass('is-invalid', taken);
            if (taken) {
                $slugError.text(SLUG_TAKEN);
            } else if ($slugError.text() === SLUG_TAKEN) {
                $slugError.text('');
            }
        }

        $slug.on('input', function () {
            const value = this.value.trim();
            $('#ecmLinkSlugPreview').text(value || '<slug>');

            clearTimeout(slugTimer);
            const requestId = ++slugRequest;
            if (!value) {
                markSlug(false);
                return;
            }
            slugTimer = setTimeout(() => {
                $.getJSON(slugCheckUrl, { slug: value, ignore: editingId || '' })
                    .done(data => { if (requestId === slugRequest) markSlug(!data.available); });
                // A failed check blocks nothing: the server checks again on save.
            }, 350);
        });

        $icon.on('change', function () {
            const file = this.files[0];
            if (!file) {
                showIcon(savedIcon, !!savedIcon);
                return;
            }
            $('#ecmLinkRemoveIcon').val('0');
            const reader = new FileReader();
            reader.onload = e => showIcon(e.target.result, true);
            reader.readAsDataURL(file);
        });

        $remove.on('click', function () {
            $icon.val('');
            savedIcon = null;
            $('#ecmLinkRemoveIcon').val('1');
            showIcon(null, false);
        });

        $('#ecmLinkAddBtn').on('click', () => openModal(null));

        $(document).on('click', '.js-ecm-link-edit', function () {
            const $btn = $(this);
            openModal({
                url: $btn.data('url'),
                id: $btn.attr('data-id'),
                name: $btn.attr('data-name'),
                slug: $btn.attr('data-slug'),
                groupType: $btn.data('groupType'),
                course: $btn.attr('data-course'),
                courseName: $btn.attr('data-course-name'),
                alertTitle: $btn.attr('data-alert-title'),
                title: $btn.attr('data-title'),
                subtitle: $btn.attr('data-subtitle'),
                icon: $btn.attr('data-icon'),
                canUpdate: $btn.attr('data-can-update'),
                selectionMode: $btn.attr('data-selection-mode'),
                allowRepeat: $btn.attr('data-allow-repeat'),
                status: $btn.data('status'),
            });
        });

        $modal.on('shown.bs.modal', () => $('#ecmLinkName').trigger('focus'));

        $form.on('submit', function (e) {
            e.preventDefault();
            clearErrors();

            if (slugTaken) {
                markSlug(true);
                $slug.trigger('focus');
                return;
            }

            $submit.prop('disabled', true);

            $.ajax({
                url: $form.attr('action'),
                type: 'POST',
                data: new FormData($form[0]),
                processData: false,
                contentType: false,
                headers: { Accept: 'application/json' },
            })
                .done(function (response) {
                    modal.hide();
                    showAlert(response.message, 'success');
                    $('#ecm-choice-link-table').DataTable().ajax.reload(null, false);
                })
                .fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        $.each(xhr.responseJSON.errors, function (field, messages) {
                            $form.find('[name="' + field + '"]').addClass('is-invalid');
                            $form.find('[data-error-for="' + field + '"]').text(messages[0]);
                        });
                        return;
                    }
                    modal.hide();
                    showAlert('Something went wrong. Please try again.', 'danger');
                })
                .always(() => $submit.prop('disabled', false));
        });
    });
</script>
@endpush
