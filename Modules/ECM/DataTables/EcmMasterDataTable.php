<?php

namespace Modules\ECM\DataTables;

use Illuminate\Database\Eloquent\Builder;
use Modules\ECM\Entities\EcmMaster;
use Modules\ECM\Repositories\EcmMasterRepository;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class EcmMasterDataTable extends DataTable
{
    public function __construct(protected EcmMasterRepository $repository)
    {
        parent::__construct();
    }

    public function dataTable(Builder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->editColumn('type_name', fn (EcmMaster $row) => $row->type_name
                ? e($row->type_name)
                : '<span class="badge bg-warning text-dark">Not set</span>')
            ->filterColumn('ecm_name', fn ($q, $kw) => $q->where('ecm_masters.ecm_name', 'like', "%{$kw}%"))
            ->filterColumn('type_name', fn ($q, $kw) => $q->where('t.type_name', 'like', "%{$kw}%"))
            ->orderColumn('ecm_name', 'ecm_masters.ecm_name $1')
            ->orderColumn('type_name', 't.type_name $1')
            ->addColumn('status_badge', fn (EcmMaster $row) => view('ecm::partials.status-badge', ['record' => $row])->render())
            ->orderColumn('status_badge', 'ecm_masters.status $1')
            ->addColumn('actions', fn (EcmMaster $row) => view('ecm::partials.edit-button', [
                'record' => $row,
                'name' => $row->ecm_name,
                'groupType' => $row->group_type_pk,
                'url' => route('ecm.master.update', $row),
            ])->render())
            ->rawColumns(['type_name', 'status_badge', 'actions']);
    }

    public function query(): Builder
    {
        return $this->repository->listQuery()
            // Newest first until a column header is clicked
            ->when(empty(request('order')), fn (Builder $q) => $q->latest('ecm_masters.id'));
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('ecm-master-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->pageLength(10)
            ->parameters([
                'sargamServerOrder' => true,
                'order' => [],
            ]);
    }

    protected function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-nowrap')->width('5.5rem'),
            Column::make('ecm_name')->title('Activity Name'),
            Column::make('type_name')->title('Group Type'),
            Column::computed('status_badge')->title('Status')->orderable(true)->addClass('text-nowrap')->width('8rem'),
            Column::computed('actions')->title('Action')->addClass('text-nowrap')->width('8rem'),
        ];
    }
}
