<?php

namespace App\DataTables;

use App\Models\LeaveNatureMaster;
use Illuminate\Database\Eloquent\Builder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Services\DataTable;
use Yajra\DataTables\Html\Column;

class LeaveNatureMasterDataTable extends DataTable
{
    public function dataTable(Builder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()

            ->editColumn('leave_type', fn ($row) => $row->leave_type_label)

            ->editColumn('nature_name', fn ($row) => $row->nature_name ?? 'N/A')

            // Status: display-only badge; the switch lives in the Actions column
            // (docs/new-design-index-page.md §3b).
            ->addColumn('status', fn ($row) => view('admin.master.partials.grid-status', [
                'active' => $row->active_inactive == 1,
            ])->render())

            // Actions: Edit · status switch (own guarded route) · Delete.
            ->addColumn('actions', function ($row) {
                $isActive = $row->active_inactive == 1;

                return view('admin.master.partials.grid-actions', [
                    'name'   => $row->nature_name ?? '',
                    'edit'   => ['href' => route('master.leave-nature.edit', encrypt($row->pk))],
                    'toggle' => [
                        'active' => $isActive,
                        'id'     => $row->pk,
                        'class'  => 'status-toggle-own-route',
                        'attrs'  => ['data-url' => route('master.leave-nature.status', encrypt($row->pk))],
                    ],
                    // Active records were never deletable from this grid — keep that rule.
                    'delete' => $isActive
                        ? ['disabled' => true, 'reason' => 'Cannot delete active record']
                        : ['action' => route('master.leave-nature.delete', encrypt($row->pk))],
                ])->render();
            })

            ->rawColumns(['status', 'actions']);
    }

    public function query(LeaveNatureMaster $model): Builder
    {
        return $model->newQuery()->orderBy('leave_type')->orderBy('display_order');
    }

    public function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S.No'),
            Column::make('leave_type')->title('Leave Type'),
            Column::make('nature_name')->title('Nature Name'),
            Column::computed('status')->title('Status'),
            Column::computed('actions')->title('Actions'),
        ];
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('leave-nature-master-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->pageLength(10);
    }

    protected function filename(): string
    {
        return 'LeaveNatureMaster_'.date('YmdHis');
    }
}
