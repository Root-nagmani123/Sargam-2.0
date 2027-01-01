@extends('admin.layouts.master')
@section('title', 'Import Members - ' . $group->group_name)

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-import-page .pe-section-title { font-size: 0.95rem; font-weight: 700; color: var(--ds-ink); margin: 0; }

    .pe-import-page .pe-drop {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: var(--ds-space-2);
        padding: var(--ds-space-5) var(--ds-space-3);
        border: 2px dashed #d0d5dd;
        border-radius: var(--ds-radius-2);
        background: var(--ds-surface-2);
        text-align: center;
        color: var(--ds-ink-muted);
        cursor: pointer;
        transition: border-color .15s ease, background-color .15s ease;
    }
    .pe-import-page .pe-drop:hover,
    .pe-import-page .pe-drop:focus-visible,
    .pe-import-page .pe-drop.is-dragover {
        border-color: var(--ds-primary);
        background: rgba(var(--bs-primary-rgb, 0, 67, 132), 0.04);
        outline: none;
    }
    .pe-import-page .pe-drop .bi { font-size: 2rem; color: var(--ds-primary); }
    .pe-import-page .pe-drop strong { color: var(--ds-ink); }

    .pe-import-page .pe-file {
        display: none;
        align-items: center;
        gap: var(--ds-space-2);
        margin-top: var(--ds-space-3);
        padding: var(--ds-space-2) var(--ds-space-3);
        border: 1px solid var(--ds-line);
        border-radius: var(--ds-radius-1);
    }
    .pe-import-page .pe-file.is-shown { display: flex; }
    .pe-import-page .pe-file .bi-file-earmark-spreadsheet { font-size: 1.5rem; color: #12805c; }

    .pe-import-page .pe-cols { list-style: none; padding: 0; margin: 0 0 var(--ds-space-3); }
    .pe-import-page .pe-cols li { padding: var(--ds-space-1) 0; color: var(--ds-ink); }
    .pe-import-page .pe-cols .bi { color: #12805c; margin-right: var(--ds-space-2); }
</style>
@endpush

@section('setup_content')
<div class="container-fluid pe-page pe-import-page">
    <x-breadcrum :title="'Import Members: ' . $group->group_name"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'Peer Evaluation', 'url' => null],
                     ['label' => 'Manage Groups', 'url' => route('admin.peer.index')],
                     ['label' => 'Group Members', 'url' => route('admin.peer.group.members', $group->id)],
                     ['label' => 'Import', 'url' => null],
                 ]" />

    @foreach (['success' => ['alert-success', 'bi-check-circle-fill'], 'error' => ['alert-danger', 'bi-exclamation-octagon-fill']] as $key => [$class, $icon])
        @if (session($key))
            <div class="alert {{ $class }} alert-dismissible fade show d-flex gap-2 rounded-1 mb-3" role="alert">
                <i class="bi {{ $icon }}" aria-hidden="true"></i>
                <div class="flex-grow-1">{{ session($key) }}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
    @endforeach

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pe-secondary-actions">
        <div class="d-flex flex-wrap gap-2">
            <span class="ds-status ds-status--info">Course: {{ $group->course->course_name ?? '-' }}</span>
            <span class="ds-status ds-status--info">Event: {{ $group->event->event_name ?? '-' }}</span>
        </div>
        <a href="{{ route('admin.peer.group.members', $group->id) }}" class="btn pe-export-btn">
            <i class="bi bi-arrow-left" aria-hidden="true"></i><span>Back to Members</span>
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card overflow-hidden rounded-3 h-100">
                <div class="card-body p-3 p-md-4">
                    <h2 class="pe-section-title mb-3">Import from Excel</h2>
                    <form method="POST" action="{{ route('admin.peer.group.import-excel', $group->id) }}"
                          enctype="multipart/form-data" id="importForm">
                        @csrf
                        <label class="pe-drop" id="fileUploadArea" for="excel_file" tabindex="0">
                            <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                            <strong>Drag &amp; drop your file here, or click to browse</strong>
                            <span class="small">Supported: .xlsx, .xls, .csv - up to 10 MB</span>
                        </label>
                        <input type="file" class="visually-hidden" id="excel_file" name="excel_file"
                               accept=".xlsx,.xls,.csv" required aria-describedby="fileHelp">
                        <div id="fileHelp" class="ds-form-help">Use the template on the right so the columns line up.</div>

                        <div class="pe-file" id="filePreview">
                            <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold text-truncate" id="fileName"></div>
                                <div class="small text-body-secondary" id="fileSize"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-1" id="removeFile" aria-label="Remove file">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="ds-form-footer">
                            <button type="submit" class="btn ds-btn-submit" id="submitBtn" disabled>Import File</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card overflow-hidden rounded-3 h-100">
                <div class="card-body p-3 p-md-4 d-flex flex-column">
                    <h2 class="pe-section-title mb-3">Excel Template</h2>
                    <p class="text-body-secondary">The file needs these columns, in the template's format:</p>
                    <ul class="pe-cols">
                        @foreach (['Course Name', 'Event Name', 'User ID', 'User Name', 'OT Code'] as $col)
                            <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>{{ $col }}</li>
                        @endforeach
                    </ul>
                    <ol class="small text-body-secondary ps-3 mb-0">
                        <li>Download the template.</li>
                        <li>Fill in one row per member.</li>
                        <li>Upload it here and import.</li>
                    </ol>
                    <div class="mt-auto pt-3">
                        <a href="{{ route('admin.peer.download-template') }}"
                           class="btn btn-outline-primary rounded-1 w-100 d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-download" aria-hidden="true"></i> Download Template
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const fileInput = document.getElementById('excel_file');
    const area = $('#fileUploadArea');
    const preview = $('#filePreview');
    const submitBtn = $('#submitBtn');
    const MAX = 10 * 1024 * 1024;

    const formatSize = (bytes) => {
        if (!bytes) return '0 Bytes';
        const i = Math.floor(Math.log(bytes) / Math.log(1024));
        return Math.round(bytes / Math.pow(1024, i) * 100) / 100 + ' ' + ['Bytes', 'KB', 'MB', 'GB'][i];
    };

    // Returns an error message, or null when the file is acceptable.
    const problemWith = (file) => {
        if (!['xlsx', 'xls', 'csv'].includes(file.name.split('.').pop().toLowerCase())) {
            return 'Please select a valid Excel file (.xlsx, .xls, or .csv)';
        }
        return file.size > MAX ? 'File size must be less than 10MB' : null;
    };

    const clear = () => {
        fileInput.value = '';
        preview.removeClass('is-shown');
        submitBtn.prop('disabled', true);
    };

    const accept = (file) => {
        const problem = problemWith(file);
        if (problem) {
            clear();
            Swal.fire('Invalid file', problem, 'warning');
            return;
        }
        $('#fileName').text(file.name);
        $('#fileSize').text(formatSize(file.size));
        preview.addClass('is-shown');
        submitBtn.prop('disabled', false);
    };

    fileInput.addEventListener('change', () => fileInput.files[0] ? accept(fileInput.files[0]) : clear());

    area.on('dragover', function (e) { e.preventDefault(); $(this).addClass('is-dragover'); });
    area.on('dragleave drop', function (e) { e.preventDefault(); $(this).removeClass('is-dragover'); });
    area.on('drop', function (e) {
        const file = e.originalEvent.dataTransfer.files[0];
        if (!file) return;
        const dt = new DataTransfer();
        dt.items.add(file);
        fileInput.files = dt.files;
        accept(file);
    });
    // A <label> opens the picker on click already; give the keyboard the same.
    area.on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
    });

    $('#removeFile').on('click', clear);

    $('#importForm').on('submit', function () {
        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Importing...');
    });
});
</script>
@endpush
