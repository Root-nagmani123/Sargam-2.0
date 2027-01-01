{{-- Fields shared by the Add and Edit Reflection Field modals, so the two cannot
     drift apart (docs/new-design-index-page.md §3c).

     Props:
       $prefix   unique id prefix for this instance ("prfAdd" / "prfEdit")
       $courses  pk => course_name for the Course Name select

     ORDER: Course -> Event -> Group. The mockup lays Group out above Event, but a
     group belongs to an event, so the dropdowns are dependent in this direction —
     rendering Group first would mean picking from an empty list until the user
     scrolled past it to choose an Event. Event and Group are filled by AJAX
     (PeerReflectionFieldController::options) whenever the level above changes.

     All three scope levels are REQUIRED. They used to be optional, and a blank
     select stored NULL, which the OT form reads as "not restricted at that
     level" - so the quickest way through this modal (type a label, Save) built
     a field that appeared on EVERY evaluation form. A scope that broad has to
     be asked for, not arrived at by leaving a dropdown alone.

     All three carry js-prf-select2 so the page script skins them with Select2
     (dropdownParent = the modal, or the search box can't take focus). --}}

{{-- Split into Active / Archived under their own headings, the same shape
     Manage Events and Manage Evaluation Columns use. The list is not narrowed by
     the grid's status pill - a field can be added to a finished course - so
     without the split the two are indistinguishable here.

     Each option keeps its own pill too: the heading only exists inside the open
     list, so once a course is picked the pill is what the closed control shows. --}}
@php
    $courseGroups = collect($courses)->groupBy('status');
@endphp

<div class="row g-3 mb-3">
<div class="pe-field col-12 col-md-4">
    <label class="pe-form-label" for="{{ $prefix }}CourseId">Course Name<span class="pe-req">*</span></label>
    <select class="form-select pe-control js-prf-select2 js-prf-course-status"
            id="{{ $prefix }}CourseId" name="course_id" required>
        <option value="">Select Course</option>
        @foreach (['active' => 'Active', 'archive' => 'Archived'] as $statusKey => $statusLabel)
            @if ($courseGroups->has($statusKey))
                <optgroup label="{{ $statusLabel }}">
                    @foreach ($courseGroups[$statusKey] as $course)
                        <option value="{{ $course['id'] }}" data-status="{{ $course['status'] }}">{{ $course['name'] }}</option>
                    @endforeach
                </optgroup>
            @endif
        @endforeach
    </select>
    <div class="pe-error"></div>
</div>

<div class="pe-field col-12 col-md-4">
    <label class="pe-form-label" for="{{ $prefix }}EventId">Event Name<span class="pe-req">*</span></label>
    <select class="form-select pe-control js-prf-select2" id="{{ $prefix }}EventId" name="event_id" required>
        <option value="">Select Event</option>
    </select>
    <div class="pe-error"></div>
</div>

{{-- Add takes MANY groups, Edit takes one.

     The same reflection questions normally have to go on every group of an
     event, and one group at a time is this modal filled N times over - the same
     reason Manage Evaluation Columns takes a list of groups. Edit stays single:
     a stored field IS one row, scoped to one group.

     No empty placeholder <option> on the multi-select - it would be offered as a
     pickable value - so the placeholder travels in data-placeholder, which the
     page script hands to Select2. --}}
@if ($multiple ?? false)
    <div class="pe-field col-12 col-md-4">
        <label class="pe-form-label" for="{{ $prefix }}GroupId">Group Name<span class="pe-req">*</span></label>
        <select class="form-select pe-control js-prf-select2" id="{{ $prefix }}GroupId"
                name="group_ids[]" data-placeholder="Select Groups" multiple required>
        </select>
        <div class="pe-form-hint">Pick one or more groups. Every field below is added to each of them.</div>
        <div class="pe-error"></div>
    </div>
@else
    <div class="pe-field col-12 col-md-4">
        <label class="pe-form-label" for="{{ $prefix }}GroupId">Group Name<span class="pe-req">*</span></label>
        <select class="form-select pe-control js-prf-select2" id="{{ $prefix }}GroupId" name="group_id" required>
            <option value="">Select Group</option>
        </select>
        <div class="pe-error"></div>
    </div>
@endif
</div>

{{-- Add takes MANY fields, Edit takes one. Both use the same card, so a setting
     can never exist on one modal and not the other. --}}
@if ($multiple ?? false)
    <div class="prf-note mb-3">
        Add one or more fields. Each field can be an open text box, a single choice (radio buttons) or
        multiple choice (checkboxes). OTs see the fields in this order in the Reflection &amp; Feedback part of the form.
    </div>

    <div id="prfFieldsContainer">
        @include('admin.forms.peer_evaluation.reflection_fields._field_card', ['repeat' => true])
    </div>
    <div class="pe-error" id="prfFieldsError"></div>
    <button type="button" class="btn btn-outline-primary w-100 mt-2" id="prfAddCard">+ Add another field</button>
@else
    @include('admin.forms.peer_evaluation.reflection_fields._field_card', ['repeat' => false])
@endif
