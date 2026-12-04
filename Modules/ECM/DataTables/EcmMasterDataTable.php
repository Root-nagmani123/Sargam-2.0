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
            ->addColumn('status_badge', fn (EcmMaster $row) => view('ecm::partials.status-badge', ['record' => $row])->render())
            ->orderColumn('status_badge', 'status $1')
            ->addColumn('actions', fn (EcmMaster $row) => view('ecm::partials.edit-button', [
                'record' => $row,
                'name' => $row->ecm_name,
                'url' => route('ecm.master.update', $row),
            ])->render())
            ->rawColumns(['status_badge', 'actions']);
    }

    public function query(): Builder
    {
        return $this->repository->listQuery()
            // Newest first until a column header is clicked
            ->when(empty(request('order')), fn (Builder $q) => $q->latest('id'));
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
            Column::make('ecm_name')->title('ECM Name'),
            Column::computed('status_badge')->title('Status')->orderable(true)->addClass('text-nowrap')->width('8rem'),
            Column::computed('actions')->title('Action')->addClass('text-nowrap')->width('8rem'),
        ];
    }
}
