<?php

namespace Modules\FilesDrive\DataTables;

use Modules\FilesDrive\Entities\DriveCategory;
use Yajra\DataTables\Facades\DataTables;

class DriveCategoryDataTable
{
    public function make()
    {
        $canUpload = request()->user()->can('file-drive.upload_files');
        $canManage = request()->user()->can('file-drive.manage_files');
        $query = DriveCategory::query()->withCount('files');
        $orderedColumn = request()->input('order.0.column');
        if ($orderedColumn === null || (int) $orderedColumn !== 1) {
            $query->orderByDesc('id');
        }

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('status_label', function (DriveCategory $category) {
                $status = DriveCategory::STATUSES[$category->status] ?? $category->status;
                $badgeClass = $category->status === DriveCategory::STATUS_ACTIVE ? 'success' : 'secondary';

                return '<span class="badge bg-' . $badgeClass . '">' . e($status) . '</span>';
            })
            ->addColumn('action', function (DriveCategory $category) use ($canUpload, $canManage) {
                $editUrl = e(route('file-drive.drive-categories.update', $category));
                $deleteUrl = e(route('file-drive.drive-categories.destroy', $category));
                $addFilesUrl = e(route('file-drive.drive-categories.files.create', $category));
                $viewFilesUrl = e(route('file-drive.drive-categories.files.index', $category));
                $hasFiles = (int) $category->files_count > 0;
                $deleteMessage = $hasFiles
                    ? 'This category contains files. Please contact an administrator to delete this category.'
                    : 'Delete "' . $category->drive_name . '"? This action cannot be undone.';

                $manageButtons = ! $canManage ? '' : '<button type="button" class="btn btn-sm btn-outline-primary js-edit-drive-category"'
                    . ' data-update-url="' . $editUrl . '"'
                    . ' data-drive-name="' . e($category->drive_name) . '"'
                    . ' data-status="' . e($category->status) . '">Edit</button>'
                    . '<form method="POST" action="' . $deleteUrl . '" class="js-confirm-delete"'
                    . ' data-confirm-title="Delete drive category"'
                    . ' data-confirm-message="' . e($deleteMessage) . '"'
                    . ' data-confirm-blocked="' . ($hasFiles ? 'true' : 'false') . '">'
                    . csrf_field() . method_field('DELETE')
                    . '<button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>'
                    . '</form>';
                $uploadButton = ! $canUpload ? '' : ($category->status === DriveCategory::STATUS_ACTIVE
                        ? '<a href="' . $addFilesUrl . '" class="btn btn-sm btn-outline-primary">'
                            . '<i class="bi bi-upload me-1" aria-hidden="true"></i>Add Files</a>'
                        : '<button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Activate this category before uploading files">'
                            . '<i class="bi bi-upload me-1" aria-hidden="true"></i>Add Files</button>');

                return '<div class="d-flex flex-wrap gap-2">'
                    . $manageButtons
                    . $uploadButton
                    . '<a href="' . $viewFilesUrl . '" class="btn btn-sm btn-outline-secondary">'
                    . '<i class="bi bi-folder2-open me-1" aria-hidden="true"></i>View Files</a>'
                    . '</div>';
            })
            ->rawColumns(['status_label', 'action'])
            ->make(true);
    }
}
