<?php

namespace App\DataTables;

use App\Models\OTHostelRoomDetails;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class OTHostelRoomDetailsDataTable extends DataTable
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
            ->addColumn('student_name', function ($row) {
                return $row->user_name;
            })
            ->addColumn('hostel_room_name', function ($row) {
                return $row->hostel_room_name;
            })
            ->addColumn('course_name', function ($row) {
                return optional($row->course)->course_name;
            })
            ->filterColumn('course_name', function ($query, $keyword) {
                $query->whereHas('course', function ($q) use ($keyword) {
                    $q->where('course_name', 'like', "%{$keyword}%");
                });
            })
            ->filterColumn('user_name', function ($query, $keyword) {
                $query->where('user_name', 'like', "%{$keyword}%");
            })
            ->filterColumn('ot_code', function ($query, $keyword) {
                $query->whereIn('user_name', OTHostelRoomDetails::otCodeSource('u.user_name')
                    ->where('s.generated_OT_code', 'like', "%{$keyword}%"));
            })
            ->filterColumn('hostel_room_name', function ($query, $keyword) {
                $query->where('hostel_room_name', 'like', "%{$keyword}%");
            })
            // Status: display-only soft badge. The switch lives in the Action stack.
            ->addColumn('status', fn ($row) => view('admin.master.partials.grid-status', [
                'active' => (int) $row->active_inactive === 1,
            ])->render())
            // Action: the status switch only — this grid never had Edit or Delete.
            ->addColumn('action', fn ($row) => view('admin.master.partials.grid-actions', [
                'name'   => $row->user_name ?? '',
                'toggle' => [
                    'active' => (int) $row->active_inactive === 1,
                    'table'  => 'ot_hostel_room_details',
                    'column' => 'active_inactive',
                    'id'     => $row->pk,
                ],
            ])->render())
            // Names come from an Excel import — let Yajra escape them; only the
            // partial-rendered cells are HTML.
            ->rawColumns(['status', 'action']);
    }

    /**
     * Get query source of dataTable.
     *
     * @param \App\Models\OTHostelRoomDetail $model
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function query(OTHostelRoomDetails $model): QueryBuilder
    {
        return $model->newQuery()->withOtCode();
    }

    /**
     * Optional method if you want to use html builder.
     *
     * @return \Yajra\DataTables\Html\Builder
     */
    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('othostelroomdetails-table')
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
                // 'initComplete' => 'function(settings, json) {
                //     var api = this.api();

                //     // Room types from PHP
                //     var roomTypes = ' . $roomTypes . ';

                //     // Filter HTML
                //     var filterHtml = `
                //         <div class="row mb-3">
                //             <div class="col-md-3">
                //                 <label class="form-label fw-bold">Filter by Course</label>
                //                 <select id="courseFilter" class="form-select form-select-sm">
                //                     <option value="">All Courses</option>
                //                 </select>
                //             </div>
                //             <div class="col-md-3">
                //                 <label class="form-label fw-bold">Filter by Hostel Room</label>
                //                 <select id="roomFilter" class="form-select form-select-sm">
                //                     <option value="">All Rooms</option>
                //                 </select>
                //             </div>
                //             <div class="col-md-3 d-flex align-items-end">
                //                 <button class="btn btn-secondary btn-sm" id="resetFilters">Reset Filters</button>
                //             </div>
                //         </div>
                //     `;

                //     $("#othostelroomdetails-table_wrapper").prepend(filterHtml);

                //     // Populate Course Filter dynamically
                //     $.ajax({
                //         url: "' . route('api.get.courses') . '",
                //         type: "GET",
                //         success: function(data) {
                //             $.each(data, function(i, item) {
                //                 $("#courseFilter").append("<option value=\'" + item.pk + "\'>" + item.course_name + "</option>");
                //             });
                //         }
                //     });

                //     // Populate Room Filter dynamically
                //     $.ajax({
                //         url: "' . route('api.get.rooms') . '",
                //         type: "GET",
                //         success: function(data) {
                //             $.each(data, function(i, item) {
                //                 $("#roomFilter").append("<option value=\'" + item.room_name + "\'>" + item.room_name + "</option>");
                //             });
                //         }
                //     });

                //     // Apply filters (reload server-side)
                //     $(document).on("change", "#courseFilter, #roomFilter", function() {
                //         api.ajax.reload();
                //     });

                //     // Reset filters
                //     $(document).on("click", "#resetFilters", function() {
                //         $("#courseFilter").val("");
                //         $("#roomFilter").val("");
                //         api.ajax.reload();
                //     });
                // }',


            ])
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
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-nowrap')->width('5.5rem')->orderable(false)->searchable(false),
            Column::make('course_name')->title('Course Name')->orderable(false),
            Column::make('ot_code')->title('OT Code')->orderable(false),
            Column::make('user_name')->title('User Name')->orderable(false),
            Column::make('hostel_room_name')->title('Hostel Room Name')->orderable(false),
            Column::computed('status')->title('Status')->addClass('text-nowrap')->width('8rem')->orderable(false)->searchable(false),
            Column::make('action')->title('Action')->addClass('text-nowrap')->width('6rem')->orderable(false)->searchable(false),
        ];
    }

    /**
     * Get filename for export.
     *
     * @return string
     */
    protected function filename(): string
    {
        return 'OTHostelRoomDetails_' . date('YmdHis');
    }
}
