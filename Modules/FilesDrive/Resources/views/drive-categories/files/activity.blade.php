@extends('admin.layouts.master')

@section('title', 'File Activity - ' . $driveCategory->drive_name)
@section('page_title', 'File Activity')
@section('page_subtitle', $driveCategory->drive_name)

@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="File Activity" :items="['Home', 'Files Drive', 'Drive Category Master', $driveCategory->drive_name, 'File Activity']">
            <a href="{{ route('file-drive.drive-categories.files.index', $driveCategory) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to files
            </a>
        </x-breadcrum>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="mb-1">Upload and deletion history</h5>
                <small class="text-muted">Activity for {{ $driveCategory->drive_name }}</small>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <x-data-table.table
                        :columns="[
                            ['title' => 'No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                            ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
                            ['title' => 'File name', 'data' => 'file_name'],
                            ['title' => 'Size', 'data' => 'file_size', 'orderable' => false, 'searchable' => false],
                            ['title' => 'Employee', 'data' => 'employee_name', 'orderable' => false, 'searchable' => true],
                            ['title' => 'Date and time', 'data' => 'created_at', 'searchable' => false],
                        ]"
                        :filters="[]"
                        :ajax-route="route('file-drive.drive-categories.files.activity', $driveCategory)"
                        id="drive-category-file-activity-table"
                    />
                </div>
            </div>
        </div>
    </div>
@endsection
