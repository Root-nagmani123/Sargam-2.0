@extends('admin.layouts.master')

@section('title', 'Manage ECM Limit')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Manage ECM Limit" :showBack="false" />

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="ecmCourse" class="form-label fw-semibold">
                        Course <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select id="ecmCourse" class="form-select"
                            data-groups-url="{{ route('ecm.limit.groups', ['course' => '__ID__']) }}">
                        <option value="">Select Course</option>
                        @foreach ($courseOptions as $pk => $name)
                            <option value="{{ $pk }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-6">
                    <label for="ecmGroup" class="form-label fw-semibold">
                        Group <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select id="ecmGroup" class="form-select" disabled
                            data-ecms-url="{{ route('ecm.limit.ecms', ['group' => '__ID__']) }}">
                        <option value="">Select Group</option>
                    </select>
                    <div class="form-text" id="ecmGroupStatus">Select a course to load its groups.</div>
                </div>
            </div>

            <div id="ecmLimitPanel" aria-live="polite">
                <p class="text-muted mb-0">Select a course and group to set ECM limits.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        const $course = $('#ecmCourse');
        const $group = $('#ecmGroup');
        const $groupStatus = $('#ecmGroupStatus');
        const $panel = $('#ecmLimitPanel');
        const panelPlaceholder = $panel.html();
        let groupsRequest = 0;
        let ecmsRequest = 0;

        const urlFor = ($el, key, id) => $el.data(key).replace('__ID__', encodeURIComponent(id));

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        function resetGroups(statusText) {
            $group.html('<option value="">Select Group</option>').prop('disabled', true).trigger('change.select2');
            $groupStatus.text(statusText);
            $panel.html(panelPlaceholder);
        }

        function loadGroups() {
            const courseId = $course.val();
            const requestId = ++groupsRequest;
            ++ecmsRequest; // drop any ECM list still loading for the old course
            $('#ecmAlert').empty();

            if (!courseId) {
                resetGroups('Select a course to load its groups.');
                return;
            }

            resetGroups('Loading groups…');
            $.getJSON(urlFor($course, 'groups-url', courseId))
                .done(data => {
                    if (requestId !== groupsRequest) return;
                    const groups = data.groups || [];
                    groups.forEach(g => $group.append($('<option>').val(g.id).text(g.label)));
                    $group.prop('disabled', groups.length === 0).trigger('change.select2');
                    $groupStatus.text(groups.length ? 'Select a group.' : 'No active groups for this course.');
                })
                .fail(() => {
                    if (requestId === groupsRequest) $groupStatus.text('Unable to load groups. Please try again.');
                });
        }

        function loadEcms() {
            const groupId = $group.val();
            const requestId = ++ecmsRequest;
            $('#ecmAlert').empty();

            if (!groupId) {
                $panel.html(panelPlaceholder);
                return;
            }

            $panel.html('<p class="text-muted mb-0">Loading ECMs…</p>');
            $.get(urlFor($group, 'ecms-url', groupId))
                .done(html => { if (requestId === ecmsRequest) $panel.html(html); })
                .fail(() => {
                    if (requestId === ecmsRequest) {
                        $panel.html('<div class="alert alert-danger mb-0">Unable to load ECMs. Please try again.</div>');
                    }
                });
        }

        // Bound through jQuery so a Select2 "change" is caught as well
        $course.on('change', loadGroups);
        $group.on('change', loadEcms);

        $panel.on('submit', '#ecmLimitForm', function (e) {
            e.preventDefault();
            const $form = $(this);
            const $submit = $form.find('#ecmLimitSubmit');

            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('[data-error-for]').text('');
            $submit.prop('disabled', true);

            $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), headers: { Accept: 'application/json' } })
                .done(response => {
                    showAlert(response.message, 'success');
                    loadEcms();
                })
                .fail(xhr => {
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        $.each(xhr.responseJSON.errors, function (key, messages) {
                            // "limits.5" -> input "limits[5]"
                            const name = key.replace(/\.(\d+)$/, '[$1]');
                            $form.find('[name="' + name + '"]').addClass('is-invalid');
                            $form.find('[data-error-for="' + key + '"]').text(messages[0]);
                        });
                        return;
                    }
                    showAlert(xhr.status === 404
                        ? 'This group is no longer active. Please select another.'
                        : 'Something went wrong. Please try again.', 'danger');
                })
                .always(() => $submit.prop('disabled', false));
        });
    });
</script>
@endpush
