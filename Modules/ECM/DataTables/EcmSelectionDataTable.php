<?php

namespace Modules\ECM\DataTables;

use Illuminate\Database\Query\Builder;
use Modules\ECM\Repositories\EcmSelectionRepository;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\QueryDataTable;
use Yajra\DataTables\Services\DataTable;

class EcmSelectionDataTable extends DataTable
{
    private const STUDENT_NAME_SQL = "COALESCE(NULLIF(TRIM(st.display_name), ''), TRIM(CONCAT_WS(' ', st.first_name, st.middle_name, st.last_name)))";

    public function __construct(protected EcmSelectionRepository $repository)
    {
        parent::__construct();
    }

    public function dataTable(Builder $query): QueryDataTable
    {
        return (new QueryDataTable($query))
            ->addIndexColumn()
            ->filterColumn('student_name', fn ($q, $keyword) => $q->whereRaw(self::STUDENT_NAME_SQL . ' LIKE ?', ["%{$keyword}%"]))
            ->orderColumn('student_name', self::STUDENT_NAME_SQL . ' $1')
            ->editColumn('student_name', fn ($row) => $row->student_name ?: '—')
            ->editColumn('group_name', fn ($row) => $row->group_name ?: '—')
            ->editColumn('updated_at', fn ($row) => $row->updated_at ? date('d-m-Y h:i A', strtotime($row->updated_at)) : '—')
            ->addColumn('actions', fn ($row) => view('ecm::ecm-selection.partials.change-button', ['row' => $row])->render())
            ->rawColumns(['actions']);
    }

    public function query(): Builder
    {
        return $this->repository->listQuery()
            ->when(empty(request('order')), fn (Builder $q) => $q->orderByDesc('sel.updated_at'));
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('ecm-selection-table')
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
            Column::make('student_name')->title('Name'),
            Column::make('email')->name('st.email')->title('Email'),
            Column::make('contact_no')->name('st.contact_no')->title('Contact No.'),
            Column::make('course_name')->name('c.course_name')->title('Course'),
            Column::make('group_name')->name('g.group_name')->title('Group'),
            Column::make('ecm_name')->name('e.ecm_name')->title('ECM'),
            Column::make('updated_at')->name('sel.updated_at')->title('Last Updated')->searchable(false)->addClass('text-nowrap'),
            Column::computed('actions')->title('Action')->addClass('text-nowrap'),
        ];
    }
}
