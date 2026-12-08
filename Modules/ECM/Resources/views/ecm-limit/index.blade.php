@extends('admin.layouts.master')

@section('title', 'Manage Activity Limit')

@push('styles')
<style>
    /* Group(s) picker: a .form-select-looking button that opens a checkbox list. */
    .ecm-group-picker .ecm-group-toggle {
        display: flex;
        align-items: center;
        text-align: left;
        width: 100%;
        background-color: var(--bs-body-bg, #fff);
    }
    .ecm-group-picker .ecm-group-toggle:disabled { background-color: var(--bs-secondary-bg, #e9ecef); cursor: not-allowed; }
    .ecm-group-picker .ecm-group-toggle-text { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ecm-group-picker .ecm-group-toggle-text.is-placeholder { color: var(--bs-secondary-color, #6c757d); }
    .ecm-group-picker .ecm-group-count {
        flex: 0 0 auto;
        margin-left: .5rem;
        margin-right: 1.25rem; /* clear the .form-select caret */
    }
    .ecm-group-picker .dropdown-menu {
        /* At least as wide as the box, a little wider for long course names, never huge. */
        min-width: 100%;
        width: 22rem;
        max-width: min(28rem, 90vw);
        padding: 0;
        border-radius: var(--bs-border-radius-lg, .75rem);
        box-shadow: 0 .5rem 1.5rem rgba(16, 24, 40, .12);
        overflow: hidden;
    }
    .ecm-group-picker .ecm-group-tools { padding: .75rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
    .ecm-group-picker .ecm-group-list { max-height: 18rem; overflow-y: auto; padding: .25rem 0; }
    .ecm-group-picker .ecm-group-course {
        position: sticky;
        top: 0;
        z-index: 1;
        padding: .4rem .9rem;
        font-size: .75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .02em;
        color: var(--bs-secondary-color, #6c757d);
        background: var(--bs-tertiary-bg, #f8f9fa);
    }
    .ecm-group-picker .ecm-group-option {
        display: flex;
        align-items: center;
        gap: .6rem;
        margin: 0;
        padding: .45rem .9rem;
        cursor: pointer;
    }
    .ecm-group-picker .ecm-group-option:hover { background: var(--bs-tertiary-bg, #f8f9fa); }
    .ecm-group-picker .ecm-group-option .form-check-input { margin: 0; flex: 0 0 auto; }
    .ecm-group-picker .ecm-group-empty { padding: .75rem .9rem; color: var(--bs-secondary-color, #6c757d); }
    .ecm-group-picker .ecm-group-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: .5rem .75rem;
        border-top: 1px solid var(--bs-border-color, #dee2e6);
        font-size: .875rem;
    }
</style>
@endpush

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Manage Activity Limit" :showBack="false" />

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    {{-- No overflow-hidden on this card: the Group(s) list opens below its edge. --}}
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label for="ecmCourse" class="form-label fw-semibold">
                        Course <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select id="ecmCourse" class="form-select" aria-describedby="ecmCourseHelp">
                        <option value="">Select Course</option>
                        @foreach ($courseOptions as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text" id="ecmCourseHelp">The limits are saved under this course.</div>
                    <div class="invalid-feedback" id="ecmCourseError"></div>
                </div>

                <div class="col-md-4">
                    <label for="ecmGroupType" class="form-label fw-semibold">
                        Group Type <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select id="ecmGroupType" class="form-select"
                            data-groups-url="{{ route('ecm.limit.groups') }}"
                            data-ecms-url="{{ route('ecm.limit.ecms') }}">
                        <option value="">Select Group Type</option>
                        @foreach ($groupTypeOptions as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">
                        @if ($groupTypeOptions->isEmpty())
                            No group type has an active activity yet. Add activities in
                            <a href="{{ route('ecm.master.index') }}">Activity Master</a> first.
                        @else
                            Group types that have active activities in Activity Master.
                        @endif
                    </div>
                </div>

                <div class="col-md-4 ecm-group-picker">
                    <label for="ecmGroupToggle" class="form-label fw-semibold">
                        Group(s) <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <div class="dropdown">
                        <button type="button" id="ecmGroupToggle" class="form-select ecm-group-toggle"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" disabled>
                            <span class="ecm-group-toggle-text is-placeholder" id="ecmGroupText">Select a course and group type first</span>
                            <span class="badge rounded-pill bg-primary ecm-group-count d-none" id="ecmGroupCount"></span>
                        </button>
                        <div class="dropdown-menu" aria-labelledby="ecmGroupToggle">
                            <div class="ecm-group-tools">
                                <input type="search" id="ecmGroupSearch" class="form-control form-control-sm"
                                       placeholder="Search group or course" autocomplete="off" aria-label="Search groups">
                            </div>
                            <label class="ecm-group-option border-bottom fw-semibold">
                                <input type="checkbox" class="form-check-input" id="ecmGroupAll">
                                <span>Select all <span class="text-muted fw-normal" id="ecmGroupAllHint"></span></span>
                            </label>
                            <div class="ecm-group-list" id="ecmGroupList" role="group" aria-label="Groups"></div>
                            <div class="ecm-group-footer">
                                <a href="#" id="ecmGroupClear">Clear</a>
                                <button type="button" class="btn btn-sm btn-primary px-3" id="ecmGroupDone">Done</button>
                            </div>
                        </div>
                    </div>
                    <div class="form-text" id="ecmGroupStatus">Select a course and group type to load groups.</div>
                </div>
            </div>

            <div id="ecmLimitPanel" aria-live="polite">
                <p class="text-muted mb-0">Select a course, a group type and one or more groups to set activity limits.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        const $course = $('#ecmCourse');
        const $type = $('#ecmGroupType');
        const $toggle = $('#ecmGroupToggle');
        const $text = $('#ecmGroupText');
        const $count = $('#ecmGroupCount');
        const $list = $('#ecmGroupList');
        const $search = $('#ecmGroupSearch');
        const $all = $('#ecmGroupAll');
        const $status = $('#ecmGroupStatus');
        const $panel = $('#ecmLimitPanel');
        const panelPlaceholder = $panel.html();
        const dropdown = bootstrap.Dropdown.getOrCreateInstance($toggle[0]);
        let groups = [];          // [{id, label, course}]
        let selected = new Set(); // group ids (strings)
        let groupsRequest = 0;
        let ecmsRequest = 0;
        let ecmsTimer = null;

        const esc = s => $('<div>').text(s).html();

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        /* ---------- Group(s) picker ---------- */

        function renderList() {
            const q = $search.val().trim().toLowerCase();
            const shown = groups.filter(g => !q || g.label.toLowerCase().includes(q) || g.course.toLowerCase().includes(q));
            let html = '';
            let course = null;

            shown.forEach(g => {
                if (g.course !== course) {
                    course = g.course;
                    html += '<div class="ecm-group-course">' + esc(course || 'No course') + '</div>';
                }
                html += '<label class="ecm-group-option">'
                    + '<input type="checkbox" class="form-check-input js-group" value="' + g.id + '"'
                    + (selected.has(String(g.id)) ? ' checked' : '') + '>'
                    + '<span>' + esc(g.label) + '</span></label>';
            });

            $list.html(html || '<div class="ecm-group-empty">No group matches “' + esc(q) + '”.</div>');
            syncAll(shown);
        }

        // "Select all" works on the groups the search currently shows.
        function visibleIds() {
            return $list.find('.js-group').map((i, el) => el.value).get();
        }

        function syncAll(shown) {
            const ids = shown ? shown.map(g => String(g.id)) : visibleIds();
            const picked = ids.filter(id => selected.has(id)).length;
            $all.prop('checked', ids.length > 0 && picked === ids.length)
                .prop('indeterminate', picked > 0 && picked < ids.length)
                .prop('disabled', ids.length === 0);
            $('#ecmGroupAllHint').text($search.val().trim() ? '(' + ids.length + ' shown)' : '(' + ids.length + ')');
        }

        function renderToggle() {
            const n = selected.size;
            if (n === 0) {
                $text.addClass('is-placeholder').text(groups.length ? 'Select one or more groups' : 'Select a course and group type first');
                $count.addClass('d-none');
                return;
            }
            const names = groups.filter(g => selected.has(String(g.id))).map(g => g.label + (g.course ? ' (' + g.course + ')' : ''));
            $text.removeClass('is-placeholder').text(names.join(', '));
            $count.toggleClass('d-none', n < 2).text(n + ' selected');
        }

        function selectionChanged() {
            renderToggle();
            syncAll();
            clearTimeout(ecmsTimer);
            ecmsTimer = setTimeout(loadEcms, 300); // several quick ticks load the form once
        }

        $list.on('change', '.js-group', function () {
            this.checked ? selected.add(this.value) : selected.delete(this.value);
            selectionChanged();
        });

        $all.on('change', function () {
            const on = this.checked;
            visibleIds().forEach(id => on ? selected.add(id) : selected.delete(id));
            $list.find('.js-group').prop('checked', on);
            selectionChanged();
        });

        $('#ecmGroupClear').on('click', function (e) {
            e.preventDefault();
            selected.clear();
            $list.find('.js-group').prop('checked', false);
            selectionChanged();
        });

        $('#ecmGroupDone').on('click', () => dropdown.hide());
        $search.on('input', renderList);
        $toggle.on('shown.bs.dropdown', () => $search.trigger('focus'));

        /* ---------- Loading ---------- */

        function loadGroups() {
            const courseId = $course.val();
            const typeId = $type.val();
            const requestId = ++groupsRequest;
            ++ecmsRequest; // drop any ECM list still loading for the old selection
            clearTimeout(ecmsTimer);
            $('#ecmAlert').empty();

            groups = [];
            selected = new Set();
            $search.val('');
            dropdown.hide();
            $toggle.prop('disabled', true);
            $list.empty();
            renderToggle();
            $panel.html(panelPlaceholder);

            if (!courseId || !typeId) {
                $status.text('Select a course and group type to load groups.');
                return;
            }

            $status.text('Loading groups…');
            $.getJSON($type.data('groups-url'), { course: courseId, group_type: typeId })
                .done(data => {
                    if (requestId !== groupsRequest) return;
                    groups = data.groups || [];
                    renderList();
                    renderToggle();
                    $toggle.prop('disabled', groups.length === 0);
                    $status.text(groups.length
                        ? groups.length + ' active group' + (groups.length === 1 ? '' : 's') + ' of this type in this course. Select one, or several to give them the same limits.'
                        : 'No active groups of this type in this course.');
                })
                .fail(() => {
                    if (requestId === groupsRequest) $status.text('Unable to load groups. Please try again.');
                });
        }

        function loadEcms() {
            const groupIds = Array.from(selected);
            const requestId = ++ecmsRequest;
            $('#ecmAlert').empty();

            if (!groupIds.length) {
                $panel.html(panelPlaceholder);
                return;
            }

            $panel.html('<p class="text-muted mb-0">Loading activities…</p>');
            $.get($type.data('ecms-url'), { groups: groupIds })
                .done(html => { if (requestId === ecmsRequest) $panel.html(html); })
                .fail(() => {
                    if (requestId === ecmsRequest) {
                        $panel.html('<div class="alert alert-danger mb-0">Unable to load activities. Please reselect the groups and try again.</div>');
                    }
                });
        }

        $type.on('change', loadGroups);
        $course.on('change', () => { $course.removeClass('is-invalid'); $('#ecmCourseError').text(''); loadGroups(); });

        /* ---------- Limits form ---------- */

        // A "different limits" box counts as changed once typed in or set to unlimited.
        $panel.on('input', 'input[data-mixed]', function () {
            $(this).attr('data-touched', '1');
        });
        $panel.on('click', '.js-set-unlimited', function (e) {
            e.preventDefault();
            const $input = $(this).closest('td').find('input[data-mixed]');
            $input.val('').attr('data-touched', '1').attr('placeholder', 'Unlimited');
            $(this).closest('.js-mixed-note').text('Will be set to unlimited for every selected group.');
        });

        $panel.on('submit', '#ecmLimitForm', function (e) {
            e.preventDefault();
            const $form = $(this);
            const $submit = $form.find('#ecmLimitSubmit');

            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('[data-error-for]').text('');
            $course.removeClass('is-invalid');
            $('#ecmCourseError').text('');

            if (!$course.val()) {
                $course.addClass('is-invalid').trigger('focus');
                $('#ecmCourseError').text('Please select the course.');
                return;
            }

            $submit.prop('disabled', true);

            // Untouched "different limits" boxes are left out, so each group keeps its own limit.
            const data = $form.find(':input').not('input[data-mixed]:not([data-touched])').serialize()
                + '&' + $.param({ course_master_pk: $course.val() });

            $.ajax({ url: $form.attr('action'), type: 'POST', data: data, headers: { Accept: 'application/json' } })
                .done(response => {
                    showAlert(response.message, 'success');
                    loadEcms();
                })
                .fail(xhr => {
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        $.each(xhr.responseJSON.errors, function (key, messages) {
                            // "limits.5" -> input "limits[5]"
                            if (key === 'course_master_pk') {
                                $course.addClass('is-invalid');
                                $('#ecmCourseError').text(messages[0]);
                                return;
                            }
                            const name = key.replace(/\.(\d+)$/, '[$1]');
                            $form.find('[name="' + name + '"]').addClass('is-invalid');
                            $form.find('[data-error-for="' + key + '"]').text(messages[0]);
                        });
                        return;
                    }
                    showAlert('Something went wrong. Please try again.', 'danger');
                })
                .always(() => $submit.prop('disabled', false));
        });
    });
</script>
@endpush
