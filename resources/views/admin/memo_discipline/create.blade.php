@extends('admin.layouts.master')

@section('title', 'Discipline mark record')

@section('setup_content')
<link rel="stylesheet" href="{{asset('admin_assets/css/dual-listbox.css')}}">
<style>
    /* Dual list "Move" buttons: brand colour instead of the library's white-on-grey. */
    .memo-form-page .dual-listbox .dual-listbox__button {
        background-color: var(--ds-primary);
        border-radius: var(--ds-radius-1);
    }
</style>
<div class="container-fluid memo-form-page">
    <x-breadcrum title="Discipline mark record" />
    <x-session_message />
    <form action="{{ route('memo.discipline.discipline_generate_memo_store') }}" method="POST">
        @csrf
        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Discipline details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="courseSelectTogetStudent" class="ds-form-label">Course <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="course_master_pk" class="form-select ds-control @error('course_master_pk') is-invalid @enderror" id="courseSelectTogetStudent"
                        required aria-required="true" @error('course_master_pk') aria-describedby="course_master_pk_error" @enderror>
                        <option value="">Select Course</option>
                        @foreach ($activeCourses as $course)
                        <option value="{{ $course->pk }}"
                            {{ old('course_master_pk') == $course->pk ? 'selected' : '' }}>
                            {{ $course->course_name }}</option>
                        @endforeach
                    </select>
                    @error('course_master_pk')
                    <div id="course_master_pk_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="date_of_memo" class="ds-form-label">Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" class="form-control ds-control @error('date_of_memo') is-invalid @enderror" id="date_of_memo" name="date_of_memo"
                        value="{{ old('date_of_memo') }}"
                        required aria-required="true" @error('date_of_memo') aria-describedby="date_of_memo_error" @enderror>
                    @error('date_of_memo')
                    <div id="date_of_memo_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="discipline_pk" class="ds-form-label">Discipline <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="discipline_master_pk" class="form-select ds-control @error('discipline_master_pk') is-invalid @enderror" id="discipline_pk"
                        required aria-required="true" @error('discipline_master_pk') aria-describedby="discipline_master_pk_error" @enderror>
                        <option value="">Select Discipline</option>

                    </select>
                    @error('discipline_master_pk')
                    <div id="discipline_master_pk_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label for="discipline_marks" class="ds-form-label">Discipline marks <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="number" class="form-control ds-control @error('discipline_marks') is-invalid @enderror" name="discipline_marks" id="discipline_marks"
                        required aria-required="true" @error('discipline_marks') aria-describedby="discipline_marks_error" @enderror>
                    @error('discipline_marks')
                    <div id="discipline_marks_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Students</h2>
            <div class="row g-3">
                <div class="col-12">
                    <label for="select_memo_student" class="ds-form-label">Select Students <span class="ds-req" aria-hidden="true">*</span></label>
                    <select id="select_memo_student" class="select1 form-control" name="selected_student_list[]"
                        multiple>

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
            <a href="{{ route('memo.discipline.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit" name="submission_type" value="1">Save</button>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const today = new Date().toISOString().split('T')[0];
    const dateInput = document.getElementById('date_of_memo');
    if (dateInput) {
        if (!dateInput.value) {
            dateInput.value = today; // Default to today
        }
        dateInput.max = today; // Prevent future dates
    }
});

$('#courseSelectTogetStudent').on('change', function() {
    var courseId = $(this).val();

    if (courseId) {
        $('#select_memo_student').empty().append('<option>Select...</option>');

         $('#discipline_pk').empty().append('<option>Select...</option>');
        $.ajax({
            url: "{{ route('memo.discipline.getStudentByCourse') }}",

            type: "GET",
            data: {
                course_id: courseId
            },
            success: function(response) {
                if (response.status) {
                    const currentSelected = $('#select_memo_student').val() || [];
                    $('#select_memo_student').empty();

                    // Append new options (even if empty array)
                    if (response.students && response.students.length > 0) {
                        response.students.forEach(student => {
                            const isSelected = currentSelected.includes(student.pk
                            .toString());
                            $('#select_memo_student').append(
                                $('<option>', {
                                    value: student.pk,
                                    text: student.display_name + ' (' + student
                                        .generated_OT_code + ')',
                                    selected: isSelected
                                })
                            );
                        });
                    } else {
                        // Show message if no defaulters found, but don't prevent UI update
                        console.log('No defaulter students found for this topic.');
                    }
                     if (response.discipline_master_data && response.discipline_master_data.length > 0) {
                        response.discipline_master_data.forEach(discipline => {
                            const isSelected = currentSelected.includes(discipline.pk
                            .toString());
                            $('#discipline_pk').append(
                                $('<option>', {
                                    value: discipline.pk,
                                    text: discipline.discipline_name,
                                    selected: isSelected
                                })
                            );
                        });
                    } else {
                        // Show message if no defaulters found, but don't prevent UI update
                        console.log('No defaulter students found for this topic.');
                    }

                    // Destroy the old dual listbox wrapper
                    if (typeof dualListbox !== 'undefined' && dualListbox) {
                        try {
                            dualListbox.destroy();
                        } catch (e) {
                            console.log('Error destroying dual listbox:', e);
                        }
                    }
                    $('.dual-listbox').remove();

                    // Reinitialize the DualListbox
                    dualListbox = new DualListbox("#select_memo_student", {
                        addEvent: function(value) {},
                        removeEvent: function(value) {},
                        availableTitle: "Defaulter Students",
                        selectedTitle: "Selected Students",
                        addButtonText: "Move Right",
                        removeButtonText: "Move Left",
                        addAllButtonText: "Move All Right",
                        removeAllButtonText: "Move All Left",
                        draggable: true
                    });

                } else {
                    alert(response.message || 'Error fetching student list.');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', error);
                console.error('Response:', xhr.responseText);
                alert('Error fetching defaulter students. Please check the console for details.');
            }
        });
    } else {
        $('#subject_master_id').html('<option value="">Select Subject</option>');
    }
});
$('#discipline_pk').on('change', function() {
    var discipline_pk = $(this).val();
    var courseId = $('#courseSelectTogetStudent').val(); // Fix: use selector, not variable

    if (discipline_pk && courseId) {
        $.ajax({
            url: "{{ route('memo.discipline.getMarkDeduction') }}",
            type: "GET",
            data: {
                discipline_master_pk: discipline_pk,
                course_id: courseId
            },
            success: function(response) {
                $('#discipline_marks').val(response);
            },
            error: function() {
                $('#discipline_marks').val('Error loading topics');
            }
        });
    } else {
        $('#discipline_marks').val('');

    }
});
</script>

@endsection