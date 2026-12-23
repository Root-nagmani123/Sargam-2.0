<?php

namespace Modules\FilesDrive\DataTables;

use Modules\FilesDrive\Entities\DriveCategory;
use Modules\FilesDrive\Entities\DriveCategoryFile;
use Yajra\DataTables\Facades\DataTables;

class DriveCategoryFileDataTable
{
    public function make(DriveCategory $category)
    {
        $canManage = request()->user()->can('file-drive.manage_files');
        $query = DriveCategoryFile::query()
            ->leftJoin('employee_master as uploader', 'uploader.pk', '=', 'drive_category_files.uploaded_by')
            ->where('drive_category_files.drive_category_id', $category->getKey())
            ->select([
                'drive_category_files.id',
                'drive_category_files.drive_category_id',
                'drive_category_files.file_name',
                'drive_category_files.mime_type',
                'drive_category_files.file_size',
                'drive_category_files.uploaded_by',
                'drive_category_files.created_at',
            ])
            ->selectRaw(
                "TRIM(CONCAT_WS(' ', NULLIF(TRIM(uploader.first_name), ''), NULLIF(TRIM(uploader.middle_name), ''), NULLIF(TRIM(uploader.last_name), ''))) as uploader_name"
            );

        $orderedColumn = request()->input('order.0.column');
        if ($orderedColumn === null || (int) $orderedColumn === 0) {
            $query->orderByDesc('drive_category_files.created_at');
        }

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('selection', fn (DriveCategoryFile $file) => ! $canManage ? '' : '<input type="checkbox" class="form-check-input js-drive-file-select" data-file-id="'.(int) $file->getKey().'" aria-label="Select '.e($file->file_name).'">')
            ->filterColumn('uploader_name', function ($query, $keyword) {
                $query->whereRaw(
                    "TRIM(CONCAT_WS(' ', NULLIF(TRIM(uploader.first_name), ''), NULLIF(TRIM(uploader.middle_name), ''), NULLIF(TRIM(uploader.last_name), ''))) LIKE ?",
                    ['%' . $keyword . '%']
                );
            })
            ->orderColumn('created_at', function ($query, $order) {
                $query->orderBy('drive_category_files.created_at', $order);
            })
            ->editColumn('file_size', fn (DriveCategoryFile $file) => $this->formatSize($file->file_size))
            ->editColumn('uploader_name', fn (DriveCategoryFile $file) => $file->uploader_name ?: 'Unknown employee')
            ->editColumn('created_at', fn (DriveCategoryFile $file) => $file->created_at?->format('d M Y, h:i A'))
            ->addColumn('action', function (DriveCategoryFile $file) use ($category, $canManage) {
                $viewUrl = e(route('file-drive.drive-categories.files.view', [$category, $file]));
                $downloadUrl = e(route('file-drive.drive-categories.files.download', [$category, $file]));
                $deleteUrl = e(route('file-drive.drive-categories.files.destroy', [$category, $file]));
                $fileName = e($file->file_name);

                $deleteForm = ! $canManage ? '' : '<form method="POST" action="' . $deleteUrl . '" class="js-confirm-delete"'
                    . ' data-confirm-title="Delete file"'
                    . ' data-confirm-message="Delete ' . $fileName . '? This action cannot be undone.">'
                    . csrf_field() . method_field('DELETE')
                    . '<button type="submit" class="btn btn-sm btn-outline-danger"'
                    . ' title="Delete file" aria-label="Delete ' . $fileName . '">'
                    . '<i class="bi bi-trash" aria-hidden="true"></i></button>'
                    . '</form>';

                return '<div class="d-flex justify-content-end gap-1">'
                    . '<a href="' . $viewUrl . '" target="_blank" rel="noopener"'
                    . ' class="btn btn-sm btn-outline-primary" title="View file" aria-label="View ' . $fileName . '">'
                    . '<i class="bi bi-eye" aria-hidden="true"></i></a>'
                    . '<a href="' . $downloadUrl . '" class="btn btn-sm btn-outline-secondary"'
                    . ' title="Download file" aria-label="Download ' . $fileName . '">'
                    . '<i class="bi bi-download" aria-hidden="true"></i></a>'
                    . $deleteForm
                    . '</div>';
            })
            ->rawColumns(['selection', 'action'])
            ->make(true);
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }

        return number_format($bytes / 1024, 1) . ' KB';
    }
}
