@extends('admin.layouts.master')
@section('title', 'Manage Groups')

{{-- Manage Groups, in the module's new design (see events/index.blade.php).

     jQuery, DataTables and Font Awesome used to be pulled from CDNs ABOVE
     @extends, which printed them before <!DOCTYPE> and loaded a second jQuery
     over the layout's. The layout already provides jQuery, DataTables,
     datatable-global-ui.js and SweetAlert, so nothing is loaded here. --}}
@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-groups-page .pe-section-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--ds-ink);
        margin: 0;
    }
    .pe-groups-page .pe-course-list .accordion-item {
        border: 1px solid var(--ds-line);
        border-radius: var(--ds-radius-1);
        overflow: hidden;
    }
    .pe-groups-page .pe-course-list .accordion-item + .accordion-item { margin-top: var(--ds-space-2); }
    .pe-groups-page .pe-course-list .accordion-button {
        padding: var(--ds-space-2) var(--ds-space-3);
        font-weight: 600;
        font-size: 0.875rem;
        color: var(--ds-ink);
        background: var(--ds-surface);
        box-shadow: none;
    }
    .pe-groups-page .pe-course-list .accordion-button:not(.collapsed) { background: var(--ds-surface-2); }
    .pe-groups-page .pe-course-list .accordion-body { padding: var(--ds-space-3); }
    .pe-groups-page .pe-event-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--ds-space-2);
        padding: var(--ds-space-2) var(--ds-space-3);
        border: 1px solid var(--ds-line);
        border-radius: var(--ds-radius-1);
    }
    .pe-groups-page .pe-event-row + .pe-event-row { margin-top: var(--ds-space-2); }
    .pe-groups-page .pe-event-input { max-width: 360px; }
    .pe-groups-page .pe-marks-input { width: 90px; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid pe-page pe-groups-page">
    <x-breadcrum :title="'Manage Groups'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'Setup', 'url' => null],
                     ['label' => 'FC Forms', 'url' => null],
                     ['label' => 'Peer Evaluation', 'url' => null],
                     ['label' => 'Manage Groups', 'url' => null],
                 ]" />

    {{-- Add Group --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <h2 class="pe-section-title mb-3">Add Group</h2>
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="ds-form-label" for="group_course_id">Course <span class="ds-req" aria-hidden="true">*</span></label>
                    <select class="form-select ds-control" id="group_course_id">
                        <option value="">Select Course</option>
                        @foreach ($courses as $course)
                            <option value="{{ $course->pk }}">{{ $course->course_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="ds-form-label" for="group_event_id">Event <span class="ds-req" aria-hidden="true">*</span></label>
                    <select class="form-select ds-control" id="group_event_id" disabled>
                        <option value="">Select Event</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="ds-form-label" for="group_name">Group Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" id="group_name" class="form-control ds-control" placeholder="Group Name">
                </div>
                <div class="col-md-2">
                    <label class="ds-form-label" for="max_marks">Max Marks <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" id="max_marks" class="form-control ds-control" placeholder="Max Marks" value="10"
                           step="0.01" min="1" max="100">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn ds-btn-submit w-100" id="addGroupBtn">Add Group</button>
                </div>
            </div>
            <p class="ds-form-help mb-0 mt-3">
                Events, evaluation columns and reflection fields each have their own screen under Peer Evaluation.
                OTs see the evaluation form on My Peer Evaluation.
            </p>
        </div>
    </div>

    {{-- Groups --}}
    <div class="card overflow-hidden rounded-3 mb-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <h2 class="pe-section-title">Groups</h2>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    {{-- datatable-global-ui.js moves DataTables' own filter in here. --}}
                    <div class="programme-dt-search" data-dt-search-for="peGroupsTable"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="peGroupsTable">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Group Name</th>
                                <th scope="col">Course</th>
                                <th scope="col">Event</th>
                                <th scope="col">Max Marks</th>
                                <th scope="col">Form Status</th>
                                <th scope="col" class="text-center">Members</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($groups as $group)
                                <tr>
                                    <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td>{{ $group->group_name }}</td>
                                    <td>{{ $group->course->course_name ?? '-' }}</td>
                                    <td>{{ $group->event->event_name ?? '-' }}</td>
                                    <td data-order="{{ $group->max_marks ?? 10 }}">
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="number" id="maxMarks{{ $group->id }}"
                                                   class="form-control ds-control pe-marks-input max-marks-input"
                                                   data-id="{{ $group->id }}" value="{{ $group->max_marks ?? 10 }}"
                                                   step="0.01" min="1" max="100"
                                                   aria-label="Max marks for {{ $group->group_name }}">
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-1 update-marks"
                                                    data-id="{{ $group->id }}" title="Save max marks"
                                                    aria-label="Save max marks for {{ $group->group_name }}">
                                                <i class="bi bi-floppy" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td data-order="{{ $group->is_form_active ? 1 : 0 }}">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="form-check form-switch m-0">
                                                <input type="checkbox" role="switch"
                                                       class="form-check-input toggle-form"
                                                       id="toggleForm{{ $group->id }}"
                                                       data-id="{{ $group->id }}"
                                                       {{ $group->is_form_active ? 'checked' : '' }}
                                                       aria-label="Form open for {{ $group->group_name }}">
                                            </div>
                                            <span class="ds-status js-form-status {{ $group->is_form_active ? 'ds-status--success' : 'ds-status--danger' }}">
                                                {{ $group->is_form_active ? 'Active' : 'Inactive' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-center">{{ $group->members_count }}</td>
                                    <td>
                                        <div class="pe-act-group">
                                            <a href="{{ route('admin.peer.group.members', $group->id) }}" class="pe-act pe-act--view">
                                                <span class="pe-act__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                                                <span class="pe-act__label">Members</span>
                                            </a>
                                            <a href="{{ route('admin.peer.group.import', $group->id) }}" class="pe-act pe-act--edit">
                                                <span class="pe-act__icon"><i class="bi bi-upload" aria-hidden="true"></i></span>
                                                <span class="pe-act__label">Import</span>
                                            </a>
                                            <a href="{{ route('admin.peer.group.submissions', $group->id) }}" class="pe-act pe-act--preview">
                                                <span class="pe-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                <span class="pe-act__label">Submissions</span>
                                            </a>
                                            <button type="button" class="pe-act pe-act--del delete-group"
                                                    data-id="{{ $group->id }}" data-name="{{ $group->group_name }}">
                                                <span class="pe-act__icon"><i class="bi bi-trash3" aria-hidden="true"></i></span>
                                                <span class="pe-act__label">Delete</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                 data-dt-footer-for="peGroupsTable"></div>
        </div>
    </div>

    {{-- Courses that already carry peer content.
         Courses are course_master rows and are created in Course Master -
         peer_courses was retired by 2026_08_24_000002_point_peer_evaluation_at_course_master.
         Use Manage Events to attach an event to a course that isn't listed. --}}
    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="pe-section-title">Courses</h2>
                <a href="{{ route('admin.peer.events.index') }}" class="btn btn-sm btn-outline-primary rounded-1">Manage Events</a>
            </div>

            @if ($courses->isEmpty())
                <div class="ds-empty-state">No course has peer evaluation content yet.</div>
            @else
                <div class="accordion pe-course-list" id="coursesAccordion">
                    @foreach ($courses as $course)
                        <div class="accordion-item">
                            <h3 class="accordion-header" id="heading{{ $course->pk }}">
                                <button class="accordion-button collapsed gap-2" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#collapse{{ $course->pk }}"
                                        aria-expanded="false" aria-controls="collapse{{ $course->pk }}">
                                    <span class="flex-grow-1">{{ $course->course_name }}</span>
                                    <span class="ds-status ds-status--info">{{ $course->events_count }} Events</span>
                                    <span class="ds-status ds-status--info me-2">{{ $course->groups_count }} Groups</span>
                                </button>
                            </h3>
                            <div id="collapse{{ $course->pk }}" class="accordion-collapse collapse"
                                 aria-labelledby="heading{{ $course->pk }}" data-bs-parent="#coursesAccordion">
                                <div class="accordion-body">
                                    <div class="input-group mb-3 pe-event-input">
                                        <input type="text" class="form-control ds-control event-input"
                                               placeholder="Add event to {{ $course->course_name }}"
                                               aria-label="New event name for {{ $course->course_name }}"
                                               data-course-id="{{ $course->pk }}">
                                        <button type="button" class="btn btn-outline-primary add-event-btn"
                                                data-course-id="{{ $course->pk }}">Add Event</button>
                                    </div>

                                    @forelse ($course->peerEvents as $event)
                                        <div class="pe-event-row">
                                            <span class="fw-semibold">{{ $event->event_name }}</span>
                                            <span class="ds-status ds-status--info">{{ $event->groups->count() }} Groups</span>
                                        </div>
                                    @empty
                                        <p class="text-body-secondary mb-0">No events yet.</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 d-flex justify-content-center">
                    {{ $courses->onEachSide(1)->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const csrf = '{{ csrf_token() }}';
    const fail = (xhr, fallback) => Swal.fire('Error', (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback, 'error');

    $('#peGroupsTable').DataTable({
        // The layout defaults every table to Responsive, which folds trailing
        // columns (actions, reflections) into a hidden child row. .table-responsive scrolls instead.
        responsive: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [],
        columnDefs: [{ targets: [0, 7], orderable: false }],
    });

    // Events for the picked course. new Option() sets text, not HTML, so an
    // event name can't inject markup into the page.
    $('#group_course_id').on('change', function () {
        const courseId = $(this).val();
        const eventSelect = $('#group_event_id');
        eventSelect.empty().append(new Option('Select Event', '')).prop('disabled', true);
        if (!courseId) return;

        $.get('/admin/peer/events/' + courseId, function (events) {
            events.forEach(event => eventSelect.append(new Option(event.event_name, event.id)));
            eventSelect.prop('disabled', false);
        }).fail(xhr => fail(xhr, 'Error loading events'));
    });

    // Add Event (inline, per course)
    $(document).on('click', '.add-event-btn', function () {
        const courseId = $(this).data('course-id');
        const eventName = $(`.event-input[data-course-id="${courseId}"]`).val().trim();

        if (!eventName) {
            Swal.fire('Validation Error', 'Please enter event name', 'warning');
            return;
        }

        $.post('{{ route('admin.peer.event.add') }}', { _token: csrf, event_name: eventName, course_id: courseId }, function (response) {
            if (response.success) {
                Swal.fire({ icon: 'success', title: 'Success', text: 'Event added successfully', timer: 1500, showConfirmButton: false })
                    .then(() => location.reload());
            } else {
                Swal.fire('Error', response.message, 'error');
            }
        }).fail(xhr => fail(xhr, 'Error adding event'));
    });

    // Add Group
    $('#addGroupBtn').on('click', function () {
        const courseId = $('#group_course_id').val();
        const eventId = $('#group_event_id').val();
        const groupName = $('#group_name').val().trim();
        const maxMarks = $('#max_marks').val();

        if (!courseId || !eventId || !groupName) {
            Swal.fire('Warning', 'Please select course, event and enter group name', 'warning');
            return;
        }
        if (!maxMarks || maxMarks <= 0) {
            Swal.fire('Warning', 'Please enter valid max marks', 'warning');
            return;
        }

        $.post('{{ route('admin.peer.group.add') }}', {
            _token: csrf, course_id: courseId, event_id: eventId, group_name: groupName, max_marks: maxMarks
        }, function (response) {
            if (response.success) {
                Swal.fire({ icon: 'success', title: 'Saved', text: 'Group added successfully', timer: 1500, showConfirmButton: false })
                    .then(() => location.reload());
            } else {
                Swal.fire('Error', response.message, 'error');
            }
        }).fail(xhr => fail(xhr, 'Error adding group'));
    });

    // Update Max Marks. Delegated: DataTables re-renders rows on paging.
    $(document).on('click', '.update-marks', function () {
        const groupId = $(this).data('id');
        const input = $(`.max-marks-input[data-id="${groupId}"]`);
        const maxMarks = input.val();

        if (!maxMarks || maxMarks <= 0) {
            Swal.fire('Warning', 'Please enter valid max marks', 'warning');
            return;
        }

        $.post('{{ route('admin.peer.groups.update-marks') }}', {
            _token: csrf, group_id: groupId, max_marks: parseFloat(maxMarks)
        }, function (response) {
            if (response.success) {
                input.val(parseFloat(maxMarks));
                Swal.fire({ icon: 'success', title: 'Saved', text: 'Max marks updated', timer: 1500, showConfirmButton: false });
            } else {
                Swal.fire('Error', response.message, 'error');
            }
        }).fail(xhr => fail(xhr, 'Error updating max marks'));
    });

    // Open / close the group's form.
    $(document).on('change', '.toggle-form', function () {
        const checkbox = $(this);
        const isChecked = checkbox.is(':checked') ? 1 : 0;
        const badge = checkbox.closest('td').find('.js-form-status');
        checkbox.prop('disabled', true);

        $.post('{{ route('admin.peer.group.toggleForm', ['id' => '__ID__']) }}'.replace('__ID__', checkbox.data('id')), {
            _token: csrf, is_form_active: isChecked
        }).done(function (response) {
            if (response.status === 'success') {
                badge.toggleClass('ds-status--success', !!isChecked)
                     .toggleClass('ds-status--danger', !isChecked)
                     .text(isChecked ? 'Active' : 'Inactive');
            } else {
                checkbox.prop('checked', !isChecked);
                Swal.fire('Error', response.message || 'Error updating form status', 'error');
            }
        }).fail(function (xhr) {
            checkbox.prop('checked', !isChecked);
            fail(xhr, 'Error updating form status');
        }).always(() => checkbox.prop('disabled', false));
    });

    // Delete Group
    $(document).on('click', '.delete-group', function () {
        const button = $(this);

        Swal.fire({
            icon: 'warning',
            title: 'Delete this group?',
            text: `"${button.data('name')}" will be deleted.`,
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            confirmButtonColor: '#dc2626',
        }).then(result => {
            if (!result.isConfirmed) return;
            button.prop('disabled', true);

            $.post('/admin/peer/group/delete/' + button.data('id'), { _token: csrf })
                .done(function (response) {
                    if (response.success) {
                        Swal.fire({ icon: 'success', title: 'Deleted', text: response.message || 'Group deleted', timer: 1500, showConfirmButton: false })
                            .then(() => location.reload());
                    } else {
                        Swal.fire('Error', response.message, 'error');
                        button.prop('disabled', false);
                    }
                })
                .fail(xhr => { fail(xhr, 'Error deleting group'); button.prop('disabled', false); });
        });
    });
});
</script>
@endpush
