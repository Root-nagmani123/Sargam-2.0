<?php

namespace App\DataTables;

use App\Models\IssueReport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class IssueReportDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('date', fn ($row) => $row->created_at
                ? Carbon::parse($row->created_at)->format('d-m-Y')
                : '')
            ->addColumn('dept_name', fn ($row) => e($row->module_name))
            ->addColumn('sub_module_name', fn ($row) => $row->sub_module
                ? e($row->sub_module)
                : '<span class="text-body-secondary">—</span>')
            ->addColumn('reporter', function ($row) {
                $name = trim(($row->reporter_first ?? '') . ' ' . ($row->reporter_last ?? ''));
                $name = $name !== '' ? $name : ($row->reporter_username ?? ('User #' . $row->reported_by));
                return e($row->reporter_ot_code ? $name . ' (' . $row->reporter_ot_code . ')' : $name);
            })
            ->addColumn('description', function ($row) {
                $full = (string) $row->description;
                return '<span title="' . e($full) . '">' . e(Str::limit($full, 70)) . '</span>';
            })
            ->addColumn('attachment', function ($row) {
                if ($row->attachment) {
                    $url = route('issue-reports.attachment', $row->id);
                    return '<a href="' . e($url) . '" target="_blank" rel="noopener" class="ir-attachment">View</a>';
                }
                return '<span class="text-body-secondary">—</span>';
            })
            ->addColumn('status', fn ($row) => $this->statusBadge((int) $row->status))
            ->addColumn('action', function ($row) {
                $isActive      = in_array((int) $row->status, [IssueReport::STATUS_OPEN, IssueReport::STATUS_IN_PROGRESS]);
                $markFixUrl    = route('admin.issue-reports.status', ['id' => $row->id]);
                $deleteUrl     = route('admin.issue-reports.destroy', ['id' => $row->id]);

                // Icon-over-caption stacks of equal width — docs/new-design-index-page.md §3b.
                $html = '<div class="ir-act-group" role="group" aria-label="Row actions">';

                if ($isActive) {
                    $html .= '<button type="button" class="ir-act ir-act--fix ir-mark-fix-btn"'
                        . ' data-url="' . $markFixUrl . '" data-id="' . $row->id . '"'
                        . ' aria-label="Mark issue #' . $row->id . ' as fixed">'
                        . '<span class="ir-act__icon"><i class="bi bi-check-lg" aria-hidden="true"></i></span>'
                        . '<span class="ir-act__label">Mark fix</span>'
                        . '</button>';
                }

                $html .= '<button type="button" class="ir-act ir-act--del ir-delete-btn"'
                    . ' data-url="' . $deleteUrl . '" data-id="' . $row->id . '"'
                    . ' aria-label="Delete issue #' . $row->id . '">'
                    . '<span class="ir-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>'
                    . '<span class="ir-act__label">Delete</span>'
                    . '</button>';

                $html .= '</div>';

                return $html;
            })
            ->filter(function ($query) {
                $search = request()->input('search.value');
                if (!empty($search)) {
                    $like = "%{$search}%";
                    $query->where(function ($q) use ($like) {
                        $q->where('issue_reports.module_name', 'like', $like)
                            ->orWhere('issue_reports.sub_module', 'like', $like)
                            ->orWhere('issue_reports.description', 'like', $like)
                            ->orWhere('uc.first_name', 'like', $like)
                            ->orWhere('uc.last_name', 'like', $like)
                            ->orWhere('uc.user_name', 'like', $like);
                    });
                }
            }, true)
            ->orderColumn('date', 'issue_reports.created_at $1')
            ->orderColumn('dept_name', 'issue_reports.module_name $1')
            ->orderColumn('sub_module_name', 'issue_reports.sub_module $1')
            ->orderColumn('reporter', 'uc.first_name $1')
            ->orderColumn('description', 'issue_reports.description $1')
            ->orderColumn('status', 'issue_reports.status $1')
            ->rawColumns(['sub_module_name', 'description', 'attachment', 'status', 'action'])
            ->setRowId('id');
    }

    public function query(IssueReport $model): QueryBuilder
    {
        $query = $model->newQuery()
            ->leftJoin('user_credentials as uc', 'uc.user_id', '=', 'issue_reports.reported_by')
            // A trainee reporter's OT code: only a category-S login's user_id is a student_master pk.
            ->leftJoin('student_master as rsm', function ($join) {
                $join->on('rsm.pk', '=', 'uc.user_id')->where('uc.user_category', '=', 'S');
            })
            ->select([
                'issue_reports.*',
                'uc.first_name as reporter_first',
                'uc.last_name  as reporter_last',
                'uc.user_name  as reporter_username',
                'rsm.generated_OT_code as reporter_ot_code',
            ]);

        $statusFilter = request('status_filter');
        if ($statusFilter === 'active') {
            $query->whereIn('issue_reports.status', [IssueReport::STATUS_OPEN, IssueReport::STATUS_IN_PROGRESS]);
        } elseif ($statusFilter === 'fixed') {
            $query->whereIn('issue_reports.status', [IssueReport::STATUS_RESOLVED, IssueReport::STATUS_CLOSED]);
        }

        $dept = request('dept_filter');
        if ($dept !== null && $dept !== '') {
            $query->where('issue_reports.module_name', $dept);
        }

        $sub = request('submodule_filter');
        if ($sub !== null && $sub !== '') {
            $query->where('issue_reports.sub_module', $sub);
        }

        $from = request('date_from');
        if ($from !== null && $from !== '') {
            $query->where('issue_reports.created_at', '>=', $from . ' 00:00:00');
        }

        $to = request('date_to');
        if ($to !== null && $to !== '') {
            $query->where('issue_reports.created_at', '<=', $to . ' 23:59:59');
        }

        if (empty(request('order'))) {
            $query->orderBy('issue_reports.id', 'desc');
        }

        return $query;
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('issue-reports-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->responsive(false)
            ->parameters([
                'responsive'   => false,
                'scrollX'      => false,
                'autoWidth'    => false,
                'ordering'     => true,
                'searching'    => true,
                'lengthChange' => true,
                'pageLength'   => 10,
                'lengthMenu'   => [[10, 25, 50, 100, 200], [10, 25, 50, 100, 200]],
                'order'        => [],
                'language'     => [
                    'search'            => '',
                    'searchPlaceholder' => 'Search…',
                    'paginate'          => ['previous' => '‹', 'next' => '›'],
                    'lengthMenu'        => 'Showing _MENU_',
                    'info'              => 'of _TOTAL_ items',
                    'infoEmpty'         => 'of 0 items',
                    'infoFiltered'      => 'of _MAX_ items',
                ],
            ]);
    }

    public function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->searchable(false)->orderable(false)->width(60)->addClass('text-center'),
            Column::computed('date')->title('Date')->searchable(false)->orderable(true)->width(110)->addClass('text-center'),
            Column::make('dept_name')->title('Department Name')->orderable(true)->searchable(true),
            Column::make('sub_module_name')->title('Sub-Module Name')->orderable(true)->searchable(true),
            Column::make('reporter')->title('Issue Raised By')->orderable(true)->searchable(true),
            Column::make('description')->title('Issue Description')->orderable(false)->searchable(true)->addClass('ir-col-wrap'),
            Column::computed('attachment')->title('Attachment')->orderable(false)->searchable(false)->width(100)->addClass('text-center'),
            Column::computed('status')->title('Status')->orderable(true)->searchable(false)->width(120)->addClass('text-center'),
            Column::computed('action')->title('Action')->orderable(false)->searchable(false)->width(160)->addClass('text-center'),
        ];
    }

    private function statusBadge(int $status): string
    {
        if (in_array($status, [IssueReport::STATUS_OPEN, IssueReport::STATUS_IN_PROGRESS])) {
            return '<span class="ir-status ir-status--active">Active</span>';
        }
        return '<span class="ir-status ir-status--fixed">Fixed Issue</span>';
    }

    protected function filename(): string
    {
        return 'IssueReports_' . date('YmdHis');
    }
}
