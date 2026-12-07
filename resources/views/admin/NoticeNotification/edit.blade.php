@extends('admin.layouts.master')

@section('title', 'Edit Notice notification')

@push('styles')
<link href="https://cdnjs.cloudflare.com/ajax/libs/summernote/0.8.18/summernote-lite.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js@11.2.4/public/assets/styles/choices.min.css" integrity="sha384-uLFsUvpIOC9MdzZeDr7vuIUG6LgTaguBn469csIwzNIG9N9TFVoYgM4Ov5PG1V1l" crossorigin="anonymous" />
@include('admin.NoticeNotification.partials.audience_styles')
<style>
    /* Summernote frame: same border and radius as the .ds-control fields around it. */
    .notice-form-page .note-editor.note-frame {
        border-color: var(--bs-border-color);
        border-radius: var(--ds-radius-1);
        overflow: hidden;
    }

    .notice-form-page .note-toolbar {
        background: var(--ds-surface-2);
        border-bottom-color: var(--ds-line);
    }

    .notice-form-page .note-editing-area {
        min-height: 180px;
    }

    .notice-form-page .ds-control:disabled {
        cursor: not-allowed;
    }
    .notice-form-current-doc {
        font-size: 0.8125rem;
    }
</style>
@endpush

@section('content')
<div class="container-fluid notice-form-page">
    <x-breadcrum title="Edit Notice Notification" />
    {{-- No <x-session_message /> here: it renders every validation error as its
         own dismissible pill, which duplicated the grouped list below — one
         mistake showed up twice. Flash success/error land on the index page. --}}

    @if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
            <div>
                <strong class="d-block mb-1">Please correct the following:</strong>
                <ul class="mb-0 ps-3 small">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <form method="POST" action="{{ route('admin.notice.update', $encId) }}" enctype="multipart/form-data" class="notice-form">
        @csrf
        @method('PUT')

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Notice details</h2>
            <div class="row g-3">
                <div class="col-md-6 col-lg-4">
                    <label class="ds-form-label" for="notice_title">Notice Title <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="notice_title" id="notice_title"
                        class="form-control ds-control @error('notice_title') is-invalid @enderror"
                        value="{{ old('notice_title', $notice->notice_title) }}" placeholder="eg. Notice 01"
                        required aria-required="true" @error('notice_title') aria-describedby="notice_title_error" @enderror>
                    @error('notice_title')
                    <div id="notice_title_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="ds-form-label" for="notice_type">Notice Type <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="notice_type" id="notice_type"
                        class="form-select ds-control @error('notice_type') is-invalid @enderror"
                        required aria-required="true" @error('notice_type') aria-describedby="notice_type_error" @enderror>
                        <option value="">Select the notice type</option>
                        @foreach($types as $t)
                        <option value="{{ $t }}" {{ old('notice_type', $notice->notice_type) == $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                    @error('notice_type')
                    <div id="notice_type_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="ds-form-label" for="noticeSubType">Notice Sub Type</label>
                    <select id="noticeSubType" class="form-select ds-control" disabled>
                        <option value="">Select the sub type</option>
                    </select>
                </div>

                {{-- Rich text: summernote hides the textarea, so no `required` here —
                     a hidden required field blocks submit with no visible message. --}}
                <div class="col-12">
                    <label class="ds-form-label" for="editor">Description <span class="ds-req" aria-hidden="true">*</span></label>
                    <textarea id="editor" name="description" class="form-control ds-control @error('description') is-invalid @enderror"
                        aria-required="true" @error('description') aria-describedby="description_error" @enderror>{{ old('description', notice_safe_html($notice->description)) }}</textarea>
                    @error('description')
                    <div id="description_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Schedule &amp; attachment</h2>
            <div class="row g-3">
                <div class="col-md-6 col-lg-4">
                    <label class="ds-form-label" for="display_date">Display Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="display_date" id="display_date"
                        class="form-control ds-control @error('display_date') is-invalid @enderror"
                        value="{{ old('display_date', $notice->display_date) }}"
                        required aria-required="true" @error('display_date') aria-describedby="display_date_error" @enderror>
                    @error('display_date')
                    <div id="display_date_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="ds-form-label" for="expiry_date">Expiry Date <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="date" name="expiry_date" id="expiry_date"
                        class="form-control ds-control @error('expiry_date') is-invalid @enderror"
                        value="{{ old('expiry_date', $notice->expiry_date) }}"
                        required aria-required="true" @error('expiry_date') aria-describedby="expiry_date_error" @enderror>
                    @error('expiry_date')
                    <div id="expiry_date_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-12 col-lg-4">
                    <label class="ds-form-label" for="document">Document</label>
                    <input type="file" name="document" id="document"
                        class="form-control ds-control @error('document') is-invalid @enderror"
                        aria-describedby="document_help @error('document') document_error @enderror">
                    <div id="document_help" class="ds-form-help">Optional — JPG, PNG, or PDF (max 5 MB).</div>
                    @if($notice->document)
                    <div class="notice-form-current-doc mt-2">
                        <i class="bi bi-paperclip me-1 text-primary" aria-hidden="true"></i>
                        <a href="{{ route('admin.notice.attachment', $notice->pk) }}" target="_blank" rel="noopener noreferrer" class="link-primary">
                            View current document
                        </a>
                    </div>
                    @endif
                    @error('document')
                    <div id="document_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>

        <section class="ds-form-section">
            <h2 class="ds-form-section-title">Target audience</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="ds-form-label" for="targetAudience">Target Audience <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="target_audience" id="targetAudience"
                        class="form-select ds-control @error('target_audience') is-invalid @enderror"
                        required aria-required="true" @error('target_audience') aria-describedby="target_audience_error" @enderror>
                        <option value="">Select the target audience</option>
                        @foreach($target as $t)
                        <option value="{{ $t }}" {{ old('target_audience', $notice->target_audience) == $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                    @error('target_audience')
                    <div id="target_audience_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                {{-- Conditional: hierarchical audience cascade --}}
                @include('admin.NoticeNotification.partials.audience_fields')
            </div>
        </section>

        <div class="ds-form-footer">
            <a href="{{ route('admin.notice.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/summernote/0.8.18/summernote-lite.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/choices.js@11.2.4/public/assets/scripts/choices.min.js" integrity="sha384-0dGX4oSRqvcKtSNa5YGzTI3pkW4p3uoor1Izx0R5/7emRjiR619oCIBVnvM9k3tj" crossorigin="anonymous"></script>

<script>
$(document).ready(function() {
    var noticeSubTypesMap = {
        'Office order': ['General Order', 'Circular', 'Directive', 'Memorandum'],
        'Office notice': ['General Notice', 'Administrative Notice', 'Holiday Notice'],
        'Course notice': ['Academic Notice', 'Schedule Notice', 'Examination Notice'],
        'Personal': ['Individual', 'Confidential'],
        'Service related': ['Transfer', 'Posting', 'Promotion', 'Retirement']
    };

    function refreshNoticeSubType() {
        var type = $('#notice_type').val();
        var $sub = $('#noticeSubType');
        $sub.empty().append('<option value="">Select the sub type</option>');
        if (type && noticeSubTypesMap[type]) {
            noticeSubTypesMap[type].forEach(function(label) {
                $sub.append($('<option></option>').val(label).text(label));
            });
            $sub.prop('disabled', false);
        } else {
            $sub.prop('disabled', true);
        }
    }

    $('#notice_type').on('change', refreshNoticeSubType);
    refreshNoticeSubType();

    $('#editor').summernote({
        height: 200,
        // Name the editable area after its label (the hidden textarea keeps the <label for>).
        callbacks: { onInit: function () { $('#editor').next('.note-editor').find('.note-editable').attr({ 'aria-label': 'Description', 'aria-multiline': 'true' }); } },
        placeholder: 'Write here...',
        toolbar: [
            ['style', ['style']],
            ['font', ['bold', 'italic', 'underline', 'clear']],
            ['font2', ['strikethrough', 'superscript', 'subscript']],
            ['fontsize', ['fontsize']],
            ['color', ['color']],
            ['para', ['ul', 'ol', 'paragraph']],
            ['height', ['height']],
            ['table', ['table']],
            ['insert', ['link', 'picture', 'video', 'hr', 'pdfUpload']],
            ['view', ['fullscreen', 'codeview', 'help']]
        ],
        buttons: {
            pdfUpload: function(context) {
                var ui = $.summernote.ui;
                var button = ui.button({
                    contents: '<i class="note-icon-paperclip"></i> PDF',
                    tooltip: 'Upload PDF',
                    click: function() {
                        let fileInput = $('<input type="file" accept="application/pdf">');
                        fileInput.trigger('click');
                        fileInput.on('change', function() {
                            let file = this.files[0];
                            let formData = new FormData();
                            formData.append("file", file);
                            $.ajax({
                                url: "{{ route('admin.summernote.upload') }}",
                                type: "POST",
                                data: formData,
                                processData: false,
                                contentType: false,
                                headers: {
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                success: function(data) {
                                    context.invoke('editor.insertText', data.location);
                                },
                                error: function(xhr) {
                                    alert("PDF Upload Failed: " + xhr.responseJSON.error);
                                }
                            });
                        });
                    }
                });
                return button.render();
            }
        }
    });

});
</script>

@php
// The cascade's starting state: old() wins after a failed validation, otherwise
// the saved notice's audience rows. audience_mode maps straight onto the scope
// dropdown on both sides (the staff side has no Group option, so it falls back
// to All).
$savedMode = $notice->audience_mode ?: \App\Models\NoticeNotification::MODE_ALL;

$audiencePreset = [
    'target_audience'       => old('target_audience', $notice->target_audience),
    'course_master_pks'     => old('course_master_pks', $selectedCourses),
    'ot_scope'              => old('ot_scope', $savedMode),
    'group_type_map_pks'    => old('group_type_map_pks', $selectedGroups),
    'student_pks'           => old('student_pks', $selectedStudents),
    'department_master_pks' => old('department_master_pks', $selectedDepartments),
    'staff_scope'           => old('staff_scope', $savedMode === \App\Models\NoticeNotification::MODE_INDIVIDUAL
        ? \App\Models\NoticeNotification::MODE_INDIVIDUAL
        : \App\Models\NoticeNotification::MODE_ALL),
    'employee_pks'          => old('employee_pks', $selectedEmployees),
];
@endphp

@include('admin.NoticeNotification.partials.audience_scripts')
@endsection
