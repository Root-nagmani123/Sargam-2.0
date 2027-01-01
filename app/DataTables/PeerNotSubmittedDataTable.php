<?php

namespace App\DataTables;

use App\Support\PeerNotSubmitted;
use Illuminate\Support\Collection;
use Yajra\DataTables\CollectionDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

/** Peer Evaluation -> Not Submitted OTs. Rows come ready-made from PeerNotSubmitted. */
class PeerNotSubmittedDataTable extends DataTable
{
    /** Rows before the search, so an empty search is not taken for an empty list. */
    private ?int $total = null;

    /** The name $query matters: the package injects the rows by it. */
    public function dataTable(Collection $query): CollectionDataTable
    {
        return (new CollectionDataTable($query))
            ->setTotalRecords($this->total ?? $query->count())
            ->addIndexColumn()
            ->addColumn('select', fn ($row) => '<input type="checkbox" class="form-check-input m-0 pns-select" value="' . $row->id . '"'
                . ' data-name="' . e($row->name . ' (' . $row->ot_code . ')') . '" aria-label="Select ' . e($row->name) . '">')
            ->editColumn('pending', fn ($row) => '<span class="pns-pending">' . $row->pending . '</span>')
            ->editColumn('status', fn ($row) => '<span class="pns-status pns-status--' . $row->status . '">'
                . e(PeerNotSubmitted::LABELS[$row->status]) . '</span>')
            ->editColumn('activity_at', fn ($row) => $row->activity)
            ->addColumn('action', fn ($row) => '<button type="button" class="btn btn-link p-0 pns-remind" data-id="' . $row->id . '"'
                . ' data-name="' . e($row->name . ' (' . $row->ot_code . ')') . '">'
                . '<i class="bi bi-bell" aria-hidden="true"></i> Remind</button>')
            // Contact details are for sending reminders, not for the browser.
            ->removeColumn('email', 'mobile', 'member_pk', 'activity')
            // Done in query(): the package would search and sort the rendered HTML.
            ->filter(fn () => null)
            ->order(fn () => null)
            ->rawColumns(['select', 'pending', 'status', 'action'])
            ->setRowId('id');
    }

    public function query(): Collection
    {
        $rows = PeerNotSubmitted::pending(
            PeerNotSubmitted::filter(PeerNotSubmitted::members(), request()->only(['course', 'event', 'group'])),
            is_string(request('status')) ? request('status') : null
        );

        $this->total = $rows->count();

        $term = request()->input('search.value');
        $rows = PeerNotSubmitted::search($rows, is_string($term) ? $term : '');

        $column = request()->input('columns.' . (int) request()->input('order.0.column', -1) . '.data');
        $sortable = ['name', 'ot_code', 'course_name', 'event_name', 'group_name', 'peers', 'rated', 'pending', 'status', 'activity_at'];

        return in_array($column, $sortable, true)
            ? $rows->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, request()->input('order.0.dir') === 'desc')->values()
            : $rows;
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('peerNotSubmittedTable')
            ->columns($this->getColumns())
            // '' keeps the page's own query string, which holds the filters.
            ->minifiedAjax()
            ->parameters([
                'responsive' => false,
                'scrollX' => false,
                'autoWidth' => false,
                'ordering' => true,
                'sargamServerOrder' => true,
                'searching' => true,
                'lengthChange' => true,
                'pageLength' => 10,
                'lengthMenu' => [[10, 25, 50, 100, 200], [10, 25, 50, 100, 200]],
                'order' => [],
                'language' => [
                    'search' => '',
                    'searchPlaceholder' => 'Search',
                    'paginate' => ['previous' => "\u{2039}", 'next' => "\u{203A}"],
                    'lengthMenu' => 'Showing _MENU_',
                    'info' => 'of _TOTAL_ items',
                    'infoEmpty' => 'of 0 items',
                    'infoFiltered' => 'of _MAX_ items',
                    'emptyTable' => 'Everyone has submitted, or no peer evaluation is open right now',
                    'zeroRecords' => 'No OTs match your search',
                ],
            ]);
    }

    public function getColumns(): array
    {
        return [
            Column::computed('select')->title('<input type="checkbox" class="form-check-input m-0" id="pnsSelectPage" aria-label="Select all on this page">'),
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-center'),
            Column::make('name')->title('OT Name'),
            Column::make('ot_code')->title('OT Code'),
            Column::make('course_name')->title('Course'),
            Column::make('event_name')->title('Event'),
            Column::make('group_name')->title('Group'),
            Column::make('peers')->title('Peers to rate')->addClass('text-center'),
            Column::make('rated')->title('Rated')->addClass('text-center'),
            Column::make('pending')->title('Pending')->addClass('text-center'),
            Column::make('status')->title('Status'),
            Column::make('activity_at')->title('Last activity'),
            Column::computed('action')->title('Action'),
        ];
    }

    protected function filename(): string
    {
        return 'PeerNotSubmitted_' . date('YmdHis');
    }
}
