<?php

namespace App\DataTables\Master;

use App\Models\HostelRoomMaster;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class HostelRoomMasterDataTable extends DataTable
{
    /**
     * Build DataTable class.
     *
     * @param QueryBuilder $query Results from query() method.
     * @return \Yajra\DataTables\EloquentDataTable
     */
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('hostel_room_name', fn($row) => e($row->hostel_room_name ?? '-'))
            ->addColumn('capacity', fn($row) => $row->capacity ?? '-')
            // Action: Edit · status switch (docs/new-design-index-page.md §3b).
            ->addColumn('action', function ($row) {
                return view('admin.master.partials.grid-actions', [
                    'name'   => $row->hostel_room_name ?? '',
                    'edit'   => ['href' => route('master.hostel.room.edit', ['id' => encrypt($row->pk)])],
                    'toggle' => [
                        'active' => (int) $row->active_inactive === 1,
                        'table'  => 'hostel_room_master',
                        'column' => 'active_inactive',
                        'id'     => $row->pk,
                    ],
                ])->render();
            })
            // Status: display-only badge; the switch lives in the Action column.
            ->addColumn('status', fn ($row) => view('admin.master.partials.grid-status', [
                'active' => (int) $row->active_inactive === 1,
            ])->render())

            ->setRowId('pk')
            ->setRowClass('text-center')
            ->filterColumn('hostel_room_name', function ($query, $keyword) {
                $query->where('hostel_room_name', 'like', "%{$keyword}%");
            })
            ->rawColumns(['hostel_room_name', 'action', 'status']);
    }

    /**
     * Get query source of dataTable.
     *
     * @param \App\Models\HostelRoomMaster $model
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function query(HostelRoomMaster $model): QueryBuilder
    {
        return $model->newQuery();
    }

    /**
     * Optional method if you want to use html builder.
     *
     * @return \Yajra\DataTables\Html\Builder
     */
    public function html(): HtmlBuilder
    {
        return $this->builder()
                    ->setTableId('hostelroommaster-table')
                    ->columns($this->getColumns())
                    ->minifiedAjax()
                    //->dom('Bfrtip')
                    // ->orderBy(1)
                    ->parameters([
                        'order' => [],
                    ])
                    ->selectStyleSingle()
                    ->buttons([
                        Button::make('excel'),
                        Button::make('csv'),
                        Button::make('pdf'),
                        Button::make('print'),
                        Button::make('reset'),
                        Button::make('reload')
                    ]);
    }

    /**
     * Get the dataTable columns definition.
     *
     * @return array
     */
    public function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S.No.')->searchable(false)->orderable(false)->addClass('text-center'),
            Column::make('hostel_room_name')->title('Hostel Room Name')->orderable(false)->addClass('text-center'),
            Column::make('capacity')->title('Capacity')->orderable(false)->addClass('text-center'),
            Column::make('action')->title('Action')->searchable(false)->orderable(false)->addClass('text-center'),
            Column::computed('status')->title('Status')->searchable(false)->orderable(false)->addClass('text-center')
        ];
    }

    /**
     * Get filename for export.
     *
     * @return string
     */
    protected function filename(): string
    {
        return 'HostelRoomMaster_' . date('YmdHis');
    }
}
