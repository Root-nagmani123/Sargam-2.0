<?php

namespace App\DataTables\Master;

use App\Models\ClubSocietyMaster;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class ClubSocietyMasterDataTable extends DataTable
{
    /**
     * Build DataTable class.
     *
     * @param QueryBuilder $query Results from query() method.
     */
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('club_society_name', fn ($row) => e($row->club_society_name ?? '-'))
            ->addColumn('status', fn ($row) => self::statusBadge((int) $row->active_inactive === 1))
            ->addColumn('action', function ($row) {
                $encryptedPk = encrypt($row->pk);
                $isActive    = (int) $row->active_inactive === 1;

                // The shared .status-toggle handler (public/admin_assets/js/custom.js) confirms,
                // posts to data-url and reloads the grid; this page writes no toggle JS of its own.
                $toggle = '<label class="cs-action-btn cs-status-btn" title="' . ($isActive ? 'Deactivate' : 'Activate') . ' club/society">'
                    . '<input class="form-check-input status-toggle status-toggle-own-route m-0" type="checkbox" role="switch"'
                    . ' data-url="' . e(route('master.club.society.status', $encryptedPk)) . '"'
                    . ' aria-label="' . ($isActive ? 'Deactivate' : 'Activate') . ' ' . e($row->club_society_name) . '"'
                    . ($isActive ? ' checked' : '') . '>'
                    . '<span>' . ($isActive ? 'Deactivate' : 'Activate') . '</span>'
                    . '</label>';

                $editBtn = '<button type="button" class="cs-action-btn cs-edit-btn" aria-label="Edit club/society"'
                    . ' data-id="' . $encryptedPk . '"'
                    . ' data-name="' . e($row->club_society_name) . '"'
                    . ' data-status="' . (int) $row->active_inactive . '">'
                    . '<i class="bi bi-pencil" aria-hidden="true"></i>'
                    . '<span>Edit</span>'
                    . '</button>';

                $deleteBtn = '<button type="button" class="cs-action-btn cs-action-btn--danger cs-delete-btn" aria-label="Delete club/society"'
                    . ' data-id="' . $encryptedPk . '"'
                    . ' data-name="' . e($row->club_society_name) . '">'
                    . '<i class="bi bi-trash3" aria-hidden="true"></i>'
                    . '<span>Delete</span>'
                    . '</button>';

                return '<div class="d-inline-flex align-items-start justify-content-center cs-action-group" role="group" aria-label="Row actions">'
                    . $editBtn . $toggle . $deleteBtn
                    . '</div>';
            })
            ->setRowId('pk')
            ->filterColumn('club_society_name', function ($query, $keyword) {
                $query->where('club_society_name', 'like', "%{$keyword}%");
            })
            ->rawColumns(['club_society_name', 'status', 'action']);
    }

    public static function statusBadge(bool $isActive): string
    {
        return '<span class="badge rounded-1 ' . ($isActive ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger') . '">'
            . ($isActive ? 'Active' : 'Inactive') . '</span>';
    }

    /**
     * Get query source of dataTable.
     */
    public function query(ClubSocietyMaster $model): QueryBuilder
    {
        return $model->newQuery()->orderBy('pk');
    }

    /**
     * Optional method if you want to use html builder.
     */
    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('clubsocietymaster-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->selectStyleSingle()
            ->responsive(true)
            ->parameters([
                'responsive'   => true,
                'scrollX'      => false,
                'autoWidth'    => false,
                'ordering'     => false,
                'searching'    => true,
                'lengthChange' => true,
                'pageLength'   => 10,
                'lengthMenu'   => [[10, 25, 50, 100, 200], [10, 25, 50, 100, 200]],
                'order'        => [],
                'language'     => [
                    'search'            => '',
                    'searchPlaceholder' => 'Search',
                    'paginate'          => [
                        'previous' => '‹',
                        'next'     => '›',
                    ],
                    'lengthMenu'   => 'Showing _MENU_',
                    'info'         => 'of _TOTAL_ items',
                    'infoEmpty'    => 'of 0 items',
                    'infoFiltered' => 'of _MAX_ items',
                ],
            ]);
        // NOTE: no ->buttons([...]) on purpose. Button::make('reset')/('reload')
        // are not real button types; they throw during init and jQuery then skips
        // every later init.dt handler, so public/js/datatable-global-ui.js never
        // relocates the search box / pagination into the slots below.
    }

    /**
     * Get the dataTable columns definition.
     */
    public function getColumns(): array
    {
        return [
            // Order matters: the page maps these positions to export keys (sno, name, status)
            // and sends the visible ones as ?cols=, so Download and Print match the grid.
            Column::computed('DT_RowIndex')->title('S. No.')->searchable(false)->orderable(false),
            Column::make('club_society_name')->title('Club/Society/Association')->orderable(false),
            Column::computed('status')->title('Status')->searchable(false)->orderable(false)->addClass('text-center'),
            Column::make('action')->title('Action')->searchable(false)->orderable(false)->addClass('text-center'),
        ];
    }

    /**
     * Get filename for export.
     */
    protected function filename(): string
    {
        return 'ClubSocietyMaster_' . date('YmdHis');
    }
}
