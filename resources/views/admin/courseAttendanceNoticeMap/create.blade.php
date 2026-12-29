@extends('admin.layouts.master')

@section('title', 'Create Memo Management')

@section('setup_content')
<link rel="stylesheet" href="{{asset('admin_assets/css/dual-listbox.css')}}">
<style>
    /* Dual list "Move" buttons: library default is white on #ddd (unreadable). */
    .memo-form-page .dual-listbox .dual-listbox__button {
        background-color: var(--ds-primary);
        border-radius: var(--ds-radius-1);
    }
</style>
<div class="container-fluid memo-form-page">
    <x-breadcrum title="Create Memo/Notice Management" />
    <x-session_message />
    <form action="{{ route('memo.notice.management.store_memo_notice') }}" method="POST">
        @csrf
        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Notice details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="courseSelect" class="ds-form-label">Course <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="course_master_pk" class="form-select ds-control @error('course_master_pk') is-invalid @enderror" id="courseSelect"
                        required aria-required="true" @error('course_master_pk') aria-describedby="course_master_pk_error" @enderror>
                        <option value="">Select Course</option>
                        @foreach ($activeCourses as $course)
                            <option value="{{ $course->pk }}" >{{ $course->course_name }}</option>
                        @endforeach
                    </select>
                    @error('course_master_pk')
                        <div id="course_master_pk_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="date_memo_notice" class="ds-form-label">Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" class="form-control ds-control @error('date_memo_notice') is-invalid @enderror" id="date_memo_notice" name="date_memo_notice"
                        required aria-required="true" @error('date_memo_notice') aria-describedby="date_memo_notice_error" @enderror>
                    @error('date_memo_notice')
                        <div id="date_memo_notice_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="subject_master_id" class="ds-form-label">Subject <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="subject_master_id" class="form-select ds-control @error('subject_master_id') is-invalid @enderror" id="subject_master_id"
                        required aria-required="true" @error('subject_master_id') aria-describedby="subject_master_id_error" @enderror>
                        <option value="">Select Subject</option>
                        <!-- Options will be populated dynamically -->
                    </select>
                    @error('subject_master_id')
                        <div id="subject_master_id_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="topic_id" class="ds-form-label">Topic <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="topic_id" class="form-select ds-control @error('topic_id') is-invalid @enderror" id="topic_id"
                        required aria-required="true" @error('topic_id') aria-describedby="topic_id_error" @enderror>
                        <option value="">Select Topic</option>
                        <!-- Options will be populated dynamically -->
                    </select>
                    @error('topic_id')
                        <div id="topic_id_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Session details</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="venue_name" class="ds-form-label">Venue</label>
                    <input type="text" id="venue_name" class="form-control ds-control" readonly aria-describedby="session_details_help">
                    <input type="hidden" id="venue_id" name="venue_id">
                    @error('venue_id')
                        <div class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4">
                    <label for="session_name" class="ds-form-label">Session</label>
                    <input type="text" id="session_name" class="form-control ds-control" readonly aria-describedby="session_details_help">
                    <input type="hidden" id="class_session_master_pk" name="class_session_master_pk">
                    @error('session_name')
                        <div class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4">
                    <label for="faculty_name" class="ds-form-label">Faculty Name</label>
                    <input type="text" id="faculty_name" class="form-control ds-control" readonly aria-describedby="session_details_help">
                    <input type="hidden" id="faculty_master_pk" name="faculty_master_pk">
                    @error('faculty_name')
                        <div class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12">
                    <div id="session_details_help" class="ds-form-help mt-0">Filled in from the selected topic.</div>
                </div>
            </div>
        </section>

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Students</h2>
            <div class="row g-3">
                <div class="col-12">
                    <label for="select_memo_student" class="ds-form-label">Select Students <span class="ds-req" aria-hidden="true">*</span></label>
                    <select id="select_memo_student" class="select1 form-control" name="selected_student_list[]" multiple>

                    </select>
                    @error('selected_student_list')
                        <div class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12">
                    <label for="textarea" class="ds-form-label">Message (If Any)</label>
                    <textarea class="form-control ds-control @error('Remark') is-invalid @enderror" id="textarea" rows="3" placeholder="Enter remarks..."
                        name="Remark" @error('Remark') aria-describedby="Remark_error" @enderror></textarea>
                    @error('Remark')
                        <div id="Remark_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('memo.notice.management.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit" name="submission_type" value="1">Notice</button>
        </div>
    </form>
    <div id="template-preview-wrapper" style="display:none;">
    <div class="bg-white p-4 rounded shadow-sm">
        <h5 class="text-center fw-bold mb-3" id="tpl_course_name"></h5>
        <p class="text-center mb-0">Lal Bahadur Shastri National Academy of Administration, Mussoorie</p>
        <hr>
        <p><strong>Date:</strong> <span id="tpl_date"></span></p>
        <div id="tpl_content" class="mb-3"></div>
        <p class="text-end">
            <strong id="tpl_director_name"></strong><br>
            <span id="tpl_director_designation"></span>
        </p>
    </div>
    </div>
    <div id="template-not-found" class="alert alert-warning mt-3" style="display:none;">
        No active template found for the selected course and type.
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
    const today = new Date().toISOString().split('T')[0];
    const dateInput = document.getElementById('date_memo_notice');
    dateInput.value = today;
    dateInput.max = today;
    // If course is already selected (e.g. old() repopulate), load subjects for today
    var courseId = document.getElementById('courseSelect').value;
    if (courseId) {
        loadSubjectsByDate();
    }
});

    function loadSubjectsByDate() {
        var courseId = $('#courseSelect').val();
        var date     = $('#date_memo_notice').val();

        if (courseId && date) {
            $.ajax({
                url: "{{ route('memo.notice.management.getSubjectByCourse') }}",
                type: "GET",
                data: { course_id: courseId, date: date },
                success: function (response) {
                    $('#subject_master_id').html(response);
                    $('#topic_id').html('<option value="">Select Topic</option>');
                    $('#venue_name, #session_name, #faculty_name').val('');
                    $('#venue_id, #faculty_master_pk, #class_session_master_pk').val('');
                },
                error: function () {
                    $('#subject_master_id').html('<option>Error loading subjects</option>');
                }
            });
        } else if (courseId) {
            // Fallback: load all subjects for course when no date is set yet
            $.ajax({
                url: "{{ route('memo.notice.management.getSubjectByCourse') }}",
                type: "GET",
                data: { course_id: courseId },
                success: function (response) {
                    $('#subject_master_id').html(response);
                    $('#topic_id').html('<option value="">Select Topic</option>');
                },
                error: function () {
                    $('#subject_master_id').html('<option>Error loading subjects</option>');
                }
            });
        } else {
            $('#subject_master_id').html('<option value="">Select Subject</option>');
            $('#topic_id').html('<option value="">Select Topic</option>');
        }
    }

    $('#courseSelect').on('change', function() {
        var courseId = $(this).val();
        loadSubjectsByDate();
        // Reset template preview when course changes
        $('#template-preview-wrapper, #template-not-found').hide();
        if (courseId) {
            loadTemplatePreview(courseId, 'Notice');
        }
    });

    // Re-load subjects when date changes (if course already selected)
    $('#date_memo_notice').on('change', function() {
        loadSubjectsByDate();
    });

    function loadTemplatePreview(courseId, type) {
        if (!courseId || !type) return;
        $.ajax({
            url: "{{ route('memo.notice.management.getTemplateByCourse') }}",
            type: "GET",
            data: { course_id: courseId, type: type },
            success: function(tpl) {
                if (tpl) {
                    var courseName = $('#courseSelect option:selected').text();
                    var today = new Date().toLocaleDateString('en-GB');
                    $('#tpl_course_name').text(courseName);
                    $('#tpl_date').text(today);
                    $('#tpl_content').html(tpl.content);
                    $('#tpl_director_name').text(tpl.director_name || '');
                    $('#tpl_director_designation').text(tpl.director_designation || '');
                    $('#template-not-found').hide();
                    $('#template-preview-wrapper').show();
                } else {
                    $('#template-preview-wrapper').hide();
                    $('#template-not-found').show();
                }
            },
            error: function() {
                $('#template-preview-wrapper').hide();
                $('#template-not-found').show();
            }
        });
    }

    // Show template preview when Notice button clicked (in case course was pre-selected)
    $('button[name="submission_type"]').on('click', function(e) {
        var courseId = $('#courseSelect').val();
        var type = ($(this).val() == '1') ? 'Notice' : 'Memo';
        if (!courseId) {
            e.preventDefault();
            alert('Please select a course first.');
            return;
        }
        loadTemplatePreview(courseId, type);
    });
   $('#subject_master_id').on('change', function() {
    var subject_master_id = $(this).val();
    var courseId = $('#courseSelect').val();
    var date     = $('#date_memo_notice').val();

    if (subject_master_id && courseId) {
        $.ajax({
            url: "{{ route('memo.notice.management.getTopicBysubject') }}",
            type: "GET",
            data: {
                subject_master_id: subject_master_id,
                course_id: courseId,
                date: date
            },
            success: function (response) {
                $('#topic_id').html(response);
            },
            error: function () {
                $('#topic_id').html('<option>Error loading topics</option>');
            }
        });
    } else {
        $('#topic_id').html('<option value="">Select Topic</option>');
    }
    });
     $('#topic_id').on('change', function() {
    var topic_id = $(this).val();
   
    if (topic_id) {
        // Fetch timetable details (venue, session, faculty)
        $.ajax({
            url: "{{ route('memo.notice.management.gettimetableDetailsBytopic') }}",
            type: "GET",
            data: {
                topic_id: topic_id,
            },
            success: function (response) {
                console.log(response);
                if (response) {
                    $('#venue_name').val(response.venue_name);
                    $('#session_name').val(response.shift_name);
                    $('#faculty_name').val(response.faculty_name);
                     $('#faculty_master_pk').val(response.faculty_master);
                        $('#venue_id').val(response.venue_id);
                        $('#class_session_master_pk').val(response.shift_name);
                } else {
                    $('#venue_name, #session_name, #faculty_name ,#faculty_master_pk,#venue_id,#class_session_master_pk').val('');
                }
            },
            error: function () {
                alert('Error fetching timetable details.');
            }
        });

        // Fetch defaulter students for this topic
        $.ajax({
            url: "{{ route('memo.notice.management.getStudentAttendanceBytopic') }}",
            type: "POST",
            data: {
                topic_id: topic_id,
                _token: "{{ csrf_token() }}"
            },
            success: function(response) {
                var select = $('#select_memo_student');
                select.empty();
                if (response.status && response.students && response.students.length > 0) {
                    $.each(response.students, function(i, student) {
                        var label = $.trim(student.display_name || '') + (student.generated_OT_code ? ' (' + student.generated_OT_code + ')' : '');
                        select.append($('<option>').val(student.pk).text(label));
                    });
                } else {
                    select.append('<option value="" disabled>No defaulter students found</option>');
                }
            },
            error: function() {
                $('#select_memo_student').empty().append('<option value="" disabled>Error loading students</option>');
            }
        });
    } else {
        $('#venue_name, #session_name, #faculty_name').val('');
        $('#select_memo_student').empty();
    }
    });

</script>

@endsection
 