<?php

namespace Modules\OtsMessMenu\DataTables;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\QueryDataTable;
use Yajra\DataTables\Services\DataTable;

class MessMenuFeedbackDataTable extends DataTable
{
    use ExportsSearchedRows;

    public function dataTable(Builder $query): QueryDataTable
    {
        return (new QueryDataTable($query))
            ->filterColumn('menu_date', fn ($q, $keyword) => $q->whereRaw("DATE_FORMAT(m.menu_date, '%d-%m-%Y') LIKE ?", ['%' . $keyword . '%']))
            ->filterColumn('course_name', fn ($q, $keyword) => $q->where('c.course_name', 'like', '%' . $keyword . '%'))
            ->orderColumn('menu_date', 'm.menu_date $1')
            ->orderColumn('course_name', 'c.course_name $1')
            ->orderColumn('meal_slot', 'f.meal_slot $1')
            ->orderColumn('rating', 'f.rating $1')
            ->orderColumn('submitted_at', 'f.created_at $1')
            ->addIndexColumn()
            ->editColumn('menu_date', fn ($row) => date('d-m-Y', strtotime($row->menu_date)))
            ->editColumn('meal_slot', fn ($row) => '<span class="ds-status">' . e($row->meal_slot ?: 'General') . '</span>')
            ->editColumn('rating', fn ($row) => $row->rating
                ? '<span class="text-warning" aria-label="' . (int) $row->rating . ' out of 5 stars">' . str_repeat('★', (int) $row->rating) . str_repeat('☆', 5 - (int) $row->rating) . '</span>'
                : '<span class="text-secondary">—</span>')
            ->editColumn('submitted_at', fn ($row) => date('d-m-Y h:i A', strtotime($row->submitted_at)))
            ->editColumn('feedback', fn ($row) => '<div class="mm-comment">' . (trim((string) $row->feedback) !== '' ? e($row->feedback) : '<span class="text-secondary">No comment</span>') . '</div>')
            ->rawColumns(['meal_slot', 'rating', 'feedback']);
    }

    public function query(): Builder
    {
        return self::baseQuery(request()->only(['course', 'date_from', 'date_to']))
            ->when(empty(request('order')), fn (Builder $query) => $query->orderByDesc('f.created_at'));
    }

    public static function baseQuery(array $filters = []): Builder
    {
        return DB::table('mess_menu_feedback as f')
            ->join('mess_daily_menus as m', 'm.pk', '=', 'f.mess_daily_menu_pk')
            ->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->when(! empty($filters['course']), fn ($query) => $query->where('m.course_master_pk', $filters['course']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('m.menu_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('m.menu_date', '<=', $filters['date_to']))
            ->select([
                'f.pk', 'f.meal_slot', 'f.rating', 'f.feedback', 'f.created_at as submitted_at',
                'm.menu_date', 'c.course_name',
            ]);
    }

    public function html()
    {
        return $this->builder()->setTableId('mess-menu-feedback-table')
            ->columns($this->getColumns())
            ->minifiedAjax('', 'data.course = $("#messFeedbackCourse").val();'
                . ' data.date_from = $("#messFeedbackDateFrom").val();'
                . ' data.date_to = $("#messFeedbackDateTo").val();')
            ->pageLength(10)
            ->parameters(['responsive' => false, 'sargamServerOrder' => true, 'order' => []]);
    }

    protected function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-nowrap')->width('4rem'),
            Column::make('menu_date')->title('Menu date')->addClass('text-nowrap'),
            Column::make('course_name')->title('Course')->addClass('mm-wrap'),
            Column::make('meal_slot')->title('Meal')->addClass('text-nowrap'),
            Column::make('rating')->title('Rating')->addClass('text-nowrap'),
            Column::make('feedback')->title('Feedback')->addClass('mm-wrap'),
            Column::make('submitted_at')->title('Submitted at')->searchable(false)->addClass('text-nowrap'),
        ];
    }
}
