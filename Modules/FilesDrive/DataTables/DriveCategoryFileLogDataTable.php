<?php

namespace Modules\FilesDrive\DataTables;

use Modules\FilesDrive\Entities\DriveCategory;
use Modules\FilesDrive\Entities\DriveCategoryFileLog;
use Yajra\DataTables\Facades\DataTables;

class DriveCategoryFileLogDataTable
{
    public function make(DriveCategory $category)
    {
        $query = DriveCategoryFileLog::query()
            ->leftJoin('employee_master as employee', 'employee.pk', '=', 'drive_category_file_logs.employee_id')
            ->where('drive_category_file_logs.drive_category_id', $category->getKey())
            ->select([
                'drive_category_file_logs.id',
                'drive_category_file_logs.file_name',
                'drive_category_file_logs.file_size',
                'drive_category_file_logs.action',
                'drive_category_file_logs.employee_id',
                'drive_category_file_logs.created_at',
            ])
            ->selectRaw(
                "TRIM(CONCAT_WS(' ', NULLIF(TRIM(employee.first_name), ''), NULLIF(TRIM(employee.middle_name), ''), NULLIF(TRIM(employee.last_name), ''))) as employee_name"
            );

        $orderedColumn = request()->input('order.0.column');
        if ($orderedColumn === null || (int) $orderedColumn === 0) {
            $query->orderByDesc('drive_category_file_logs.created_at');
        }

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filterColumn('employee_name', function ($query, $keyword) {
                $query->whereRaw(
                    "TRIM(CONCAT_WS(' ', NULLIF(TRIM(employee.first_name), ''), NULLIF(TRIM(employee.middle_name), ''), NULLIF(TRIM(employee.last_name), ''))) LIKE ?",
                    ['%' . $keyword . '%']
                );
            })
            ->orderColumn('created_at', function ($query, $order) {
                $query->orderBy('drive_category_file_logs.created_at', $order);
            })
            ->editColumn('action', function (DriveCategoryFileLog $activity) {
                $label = $activity->action === DriveCategoryFileLog::ACTION_UPLOADED ? 'Uploaded' : 'Deleted';
                $class = $activity->action === DriveCategoryFileLog::ACTION_UPLOADED ? 'success' : 'danger';

                return '<span class="badge text-bg-' . $class . '">' . $label . '</span>';
            })
            ->editColumn('employee_name', fn (DriveCategoryFileLog $activity) => $activity->employee_name ?: 'Unknown employee')
            ->editColumn('file_size', fn (DriveCategoryFileLog $activity) => $this->formatSize($activity->file_size))
            ->editColumn('created_at', fn (DriveCategoryFileLog $activity) => $activity->created_at?->format('d M Y, h:i A'))
            ->rawColumns(['action'])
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
