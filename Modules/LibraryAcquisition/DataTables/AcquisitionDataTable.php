<?php

namespace Modules\LibraryAcquisition\DataTables;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\LibraryAcquisition\Entities\Acquisition;
use Yajra\DataTables\Facades\DataTables;

class AcquisitionDataTable
{
    public function employeeRequests(Request $request)
    {
        $query = Acquisition::query()
            ->select(['id', 'book_name', 'author', 'publish_year', 'status'])
            ->where('user_id', Auth::id());

        return $this->build($query, false, $request);
    }

    public function allRequests(Request $request)
    {
        $query = Acquisition::query()
            ->leftJoin('user_credentials as uc', 'uc.pk', '=', 'library_acquisitions.created_by_user_id')
            ->leftJoin('employee_master as e', 'e.pk', '=', 'uc.user_id')
            ->leftJoin('department_master as d', 'd.pk', '=', 'e.department_master_pk')
            ->select(['library_acquisitions.id', 'book_name', 'author', 'publish_year', 'library_acquisitions.status'])
            ->selectRaw(
                "COALESCE(NULLIF(CONCAT_WS(' ', NULLIF(TRIM(e.first_name), ''), NULLIF(TRIM(e.middle_name), ''), NULLIF(TRIM(e.last_name), '')), ''), '-') as employee_name"
            )
            ->selectRaw("COALESCE(d.department_name, '-') as department_name");

        return $this->build($query, true, $request, Acquisition::STATUS_IN_PROGRESS);
    }

    private function build($query, bool $isLibrarian, Request $request, ?string $defaultStatus = null)
    {
        $status = $request->input('status', $defaultStatus);
        if (is_string($status) && array_key_exists($status, Acquisition::statuses())) {
            $query->where('library_acquisitions.status', $status);
        }

        if ($request->input('order.0.column') === null) {
            $query->orderByDesc('library_acquisitions.created_at')
                ->orderByDesc('library_acquisitions.id');
        }

        $dataTable = DataTables::eloquent($query);

        if ($isLibrarian) {
            $dataTable->filter(function ($filteredQuery) use ($request) {
                $keyword = $request->input('search.value');
                if (! is_string($keyword) || trim($keyword) === '') {
                    return;
                }

                $like = '%' . trim($keyword) . '%';
                $filteredQuery->where(function ($searchQuery) use ($like) {
                    $searchQuery
                        ->where('book_name', 'like', $like)
                        ->orWhere('author', 'like', $like)
                        ->orWhere('publish_year', 'like', $like)
                        ->orWhere('library_acquisitions.status', 'like', $like)
                        ->orWhereExists(function ($requesterQuery) use ($like) {
                            $requesterQuery->selectRaw('1')
                                ->from('user_credentials as uc')
                                ->join('employee_master as e', 'e.pk', '=', 'uc.user_id')
                                ->leftJoin('department_master as d', 'd.pk', '=', 'e.department_master_pk')
                                ->whereColumn('uc.pk', 'library_acquisitions.created_by_user_id')
                                ->where(function ($requesterSearch) use ($like) {
                                    $requesterSearch
                                        ->whereRaw(
                                            "CONCAT_WS(' ', NULLIF(TRIM(e.first_name), ''), NULLIF(TRIM(e.middle_name), ''), NULLIF(TRIM(e.last_name), '')) LIKE ?",
                                            [$like]
                                        )
                                        ->orWhere('d.department_name', 'like', $like);
                                });
                        });
                });
            }, false);
        }

        return $dataTable
            ->editColumn('status', function (Acquisition $acquisition) {
                $status = $acquisition->status;

                return '<span class="badge bg-' . e(Acquisition::statusBadgeClass($status)) . '">'
                    . e(Acquisition::statuses()[$status] ?? $status) . '</span>';
            })
            ->addColumn('action', function (Acquisition $acquisition) use ($isLibrarian) {
                $viewButton = $this->viewButton($acquisition, $isLibrarian);

                if ($isLibrarian) {
                    if ($acquisition->status !== Acquisition::STATUS_IN_PROGRESS) {
                        return $viewButton;
                    }

                    $updateButton = '<button type="button" class="btn btn-sm btn-primary js-update-acquisition-status"'
                        . ' data-acquisition-id="' . e($acquisition->getKey()) . '"'
                        . ' data-status-url="' . e(route('library-acquisition.manage.status', $acquisition)) . '">Update</button>';

                    return '<div class="d-flex flex-wrap gap-2">' . $viewButton . $updateButton . '</div>';
                }

                if ($acquisition->status !== Acquisition::STATUS_IN_PROGRESS) {
                    return $viewButton;
                }

                $editButton = '<button type="button" class="btn btn-sm btn-outline-primary js-edit-acquisition"'
                    . ' data-acquisition-id="' . e($acquisition->getKey()) . '"'
                    . ' data-update-url="' . e(route('library-acquisition.requests.update', $acquisition)) . '"'
                    . ' data-details-url="' . e(route('library-acquisition.requests.show', $acquisition)) . '">Edit</button>';

                return '<div class="d-flex flex-wrap gap-2">' . $viewButton . $editButton
                    . '<form method="POST" class="js-acquisition-delete-form" action="'
                    . e(route('library-acquisition.requests.destroy', $acquisition)) . '">'
                    . csrf_field() . method_field('DELETE')
                    . '<button type="submit" class="btn btn-sm btn-outline-danger js-acquisition-delete-button">Delete</button></form></div>';
            })
            ->rawColumns(['status', 'action'])
            ->addIndexColumn()
            ->make(true);
    }

    private function viewButton(Acquisition $acquisition, bool $isLibrarian): string
    {
        $detailsUrl = $isLibrarian
            ? route('library-acquisition.manage.details', $acquisition)
            : route('library-acquisition.requests.show', $acquisition);

        return '<button type="button" class="btn btn-sm btn-outline-secondary js-view-acquisition"'
            . ' data-details-url="' . e($detailsUrl) . '">View</button>';
    }
}
