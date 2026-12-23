@extends('admin.layouts.master')

@section('title', 'Files - ' . $driveCategory->drive_name)
@section('page_title', 'Category Files')
@section('page_subtitle', $driveCategory->drive_name)

@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="Category Files" :items="['Home', 'Files Drive', 'Drive Category Master', $driveCategory->drive_name]">
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('file-drive.drive-categories.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to categories
                </a>
                <a href="{{ route('file-drive.drive-categories.files.activity', $driveCategory) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Activity
                </a>
                @if ($driveCategory->status === \Modules\FilesDrive\Entities\DriveCategory::STATUS_ACTIVE && auth()->user()->can('file-drive.upload_files'))
                    <a href="{{ route('file-drive.drive-categories.files.create', $driveCategory) }}" class="btn btn-primary">
                        <i class="bi bi-upload me-1" aria-hidden="true"></i>Add Files
                    </a>
                @endif
            </div>
        </x-breadcrum>

        <x-session_message />
        <div id="drive-action-feedback" class="alert d-none" role="alert"></div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <div>
                    <h5 class="mb-1">Files</h5>
                    <small class="text-muted">Browse, preview, or download files in this category.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @can('file-drive.manage_files')
                    <form id="drive-bulk-delete-form" method="POST"
                        action="{{ route('file-drive.drive-categories.files.destroy-bulk', $driveCategory) }}"
                        class="js-confirm-delete d-flex align-items-center gap-2"
                        data-confirm-title="Delete selected files"
                        data-confirm-message="Delete the selected files? This action cannot be undone.">
                        @csrf
                        @method('DELETE')
                        <div id="drive-bulk-delete-ids"></div>
                        <button type="submit" class="btn btn-outline-danger btn-sm" id="drive-bulk-delete-button" disabled>
                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete selected (<span id="drive-selected-count">0</span>)
                        </button>
                    </form>
                    @endcan
                    <span class="badge text-bg-light border">{{ $driveCategory->drive_name }}</span>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <x-data-table.table
                        :columns="[
                            ['title' => auth()->user()->can('file-drive.manage_files') ? 'Select' : '', 'data' => 'selection', 'orderable' => false, 'searchable' => false, 'className' => 'text-center'],
                            ['title' => 'No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                            ['title' => 'File name', 'data' => 'file_name'],
                            ['title' => 'Type', 'data' => 'mime_type', 'orderable' => false, 'searchable' => true],
                            ['title' => 'Size', 'data' => 'file_size', 'orderable' => false, 'searchable' => false],
                            ['title' => 'Uploaded by', 'data' => 'uploader_name', 'orderable' => false, 'searchable' => true],
                            ['title' => 'Uploaded at', 'data' => 'created_at', 'searchable' => false],
                            ['title' => 'Actions', 'data' => 'action', 'orderable' => false, 'searchable' => false, 'className' => 'text-end'],
                        ]"
                        :filters="[]"
                        :ajax-route="route('file-drive.drive-categories.files.index', $driveCategory)"
                        id="drive-category-files-table"
                    />
                </div>
            </div>
        </div>
    </div>

    @can('file-drive.manage_files')
    @include('filesdrive::drive-categories.partials.delete-confirmation')
    @endcan
@endsection

@can('file-drive.manage_files')
@push('scripts')
    <script>
        (function () {
            var tableSelector = '#drive-category-files-table';
            var selectedIds = new Set();
            var initializationAttempts = 0;

            function updateBulkDeleteForm() {
                var form = document.getElementById('drive-bulk-delete-form');
                var idsContainer = document.getElementById('drive-bulk-delete-ids');
                var button = document.getElementById('drive-bulk-delete-button');
                var count = document.getElementById('drive-selected-count');
                if (!form || !idsContainer || !button || !count) return;

                idsContainer.replaceChildren();
                selectedIds.forEach(function (id) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'file_ids[]';
                    input.value = id;
                    idsContainer.appendChild(input);
                });
                count.textContent = selectedIds.size;
                button.disabled = selectedIds.size === 0;
                form.dataset.confirmMessage = 'Delete ' + selectedIds.size + ' selected file(s)? This action cannot be undone.';
            }

            function syncVisibleSelection() {
                var checkboxes = document.querySelectorAll(tableSelector + ' .js-drive-file-select');
                var selectedOnPage = 0;
                checkboxes.forEach(function (checkbox) {
                    checkbox.checked = selectedIds.has(checkbox.dataset.fileId);
                    if (checkbox.checked) selectedOnPage++;
                });

                var selectPage = document.getElementById('drive-files-select-page');
                if (selectPage) {
                    selectPage.checked = checkboxes.length > 0 && selectedOnPage === checkboxes.length;
                    selectPage.indeterminate = selectedOnPage > 0 && selectedOnPage < checkboxes.length;
                }
                updateBulkDeleteForm();
            }

            function selectPageHeader() {
                var firstHeader = document.querySelector(tableSelector + ' thead th');
                if (firstHeader && !document.getElementById('drive-files-select-page')) {
                    firstHeader.innerHTML = '<input type="checkbox" class="form-check-input" id="drive-files-select-page" aria-label="Select files on this page">';
                }
            }

            function initializeBulkSelection() {
                selectPageHeader();
                updateBulkDeleteForm();
                if (!window.jQuery || !jQuery.fn.DataTable || !jQuery.fn.dataTable.isDataTable(tableSelector)) {
                    if (initializationAttempts++ < 40) window.setTimeout(initializeBulkSelection, 250);
                    return;
                }

                var table = jQuery(tableSelector).DataTable();
                table.off('draw.driveFileBulkSelection').on('draw.driveFileBulkSelection', function () {
                    selectPageHeader();
                    syncVisibleSelection();
                });
                syncVisibleSelection();
            }

            document.addEventListener('change', function (event) {
                if (!event.target || !event.target.matches) return;
                if (event.target.id === 'drive-files-select-page') {
                    document.querySelectorAll(tableSelector + ' tbody .js-drive-file-select').forEach(function (checkbox) {
                        if (event.target.checked) selectedIds.add(checkbox.dataset.fileId);
                        else selectedIds.delete(checkbox.dataset.fileId);
                        checkbox.checked = event.target.checked;
                    });
                    updateBulkDeleteForm();
                    return;
                }

                if (!event.target.matches(tableSelector + ' .js-drive-file-select')) return;
                if (event.target.checked) selectedIds.add(event.target.dataset.fileId);
                else selectedIds.delete(event.target.dataset.fileId);
                syncVisibleSelection();
            });

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeBulkSelection);
            } else {
                initializeBulkSelection();
            }
        })();
    </script>
@endpush
@endcan
