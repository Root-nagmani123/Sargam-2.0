<?php

namespace Modules\OtsMessMenu\DataTables;

use Illuminate\Database\Query\Builder;
use Modules\OtsMessMenu\Support\MealSlots;
use Modules\OtsMessMenu\Support\RecipeNames;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\QueryDataTable;
use Yajra\DataTables\Services\DataTable;

class MessDailyMenuDataTable extends DataTable
{
    private const MEALS = MealSlots::ALL;

    public function dataTable(Builder $query): QueryDataTable
    {
        $table = (new QueryDataTable($query))
            ->filterColumn('course_name', fn ($q, $keyword) => $q->where('c.course_name', 'like', '%' . $keyword . '%'))
            ->filterColumn('menu_date', fn ($q, $keyword) => $q->whereRaw("DATE_FORMAT(m.menu_date, '%d-%m-%Y') LIKE ?", ['%' . $keyword . '%']))
            ->orderColumn('course_name', 'c.course_name $1')
            ->orderColumn('menu_date', 'm.menu_date $1')
            ->addIndexColumn()
            ->editColumn('menu_date', fn ($row) => date('d-m-Y', strtotime($row->menu_date)));

        foreach (self::MEALS as $meal) {
            $key = strtolower($meal);
            $table->editColumn($key, function ($row) use ($key) {
                $names = collect(explode('||', (string) $row->{$key}))
                    ->flatMap(fn ($value) => RecipeNames::parse($value))->filter();
                if ($names->isEmpty()) {
                    return '<span class="text-muted">—</span>';
                }
                return '<div class="d-flex flex-wrap gap-1">' . $names->map(fn ($name) =>
                    '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">' . e($name) . '</span>'
                )->implode(' ') . '</div>';
            });
        }
        $table->addColumn('actions', fn ($row) => view('otsmessmenu::partials.menu-actions', ['row' => $row])->render());

        return $table->rawColumns(array_merge(array_map('strtolower', self::MEALS), ['actions']));
    }

    public function query(): Builder
    {
        return self::baseQuery(request()->only(['course', 'date_from', 'date_to']))
            ->when(empty(request('order')), fn (Builder $query) => $query->orderByDesc('m.menu_date')->orderBy('c.course_name'));
    }

    public static function baseQuery(array $filters = []): Builder
    {
        // MySQL cuts GROUP_CONCAT off at 1,024 bytes by default.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('SET SESSION group_concat_max_len = 65535');
        }

        return DB::table('mess_daily_menus as m')
            ->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->leftJoin('mess_daily_menu_recipes as mr', 'mr.mess_daily_menu_pk', '=', 'm.pk')
            ->leftJoin('mess_recipe_master as r', 'r.pk', '=', 'mr.mess_recipe_master_pk')
            ->when(! empty($filters['course']), fn ($query) => $query->where('m.course_master_pk', $filters['course']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('m.menu_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('m.menu_date', '<=', $filters['date_to']))
            ->select('m.pk', 'm.menu_date', 'c.course_name')
            ->selectRaw('EXISTS (SELECT 1 FROM mess_menu_feedback mf WHERE mf.mess_daily_menu_pk = m.pk) as has_feedback')
            ->selectRaw("GROUP_CONCAT(CASE WHEN mr.meal_slot = 'Breakfast' THEN r.recipe_name END ORDER BY mr.position SEPARATOR '||') as breakfast")
            ->selectRaw("GROUP_CONCAT(CASE WHEN mr.meal_slot = 'Morning' THEN r.recipe_name END ORDER BY mr.position SEPARATOR '||') as morning")
            ->selectRaw("GROUP_CONCAT(CASE WHEN mr.meal_slot = 'Lunch' THEN r.recipe_name END ORDER BY mr.position SEPARATOR '||') as lunch")
            ->selectRaw("GROUP_CONCAT(CASE WHEN mr.meal_slot = 'Evening' THEN r.recipe_name END ORDER BY mr.position SEPARATOR '||') as evening")
            ->selectRaw("GROUP_CONCAT(CASE WHEN mr.meal_slot = 'Dinner' THEN r.recipe_name END ORDER BY mr.position SEPARATOR '||') as dinner")
            ->groupBy('m.pk', 'm.menu_date', 'c.course_name');
    }

    public function html()
    {
        return $this->builder()->setTableId('mess-daily-menu-table')
            ->columns($this->getColumns())
            ->minifiedAjax('', 'data.course = $("#messMenuCourse").val();'
                . ' data.date_from = $("#messMenuDateFrom").val();'
                . ' data.date_to = $("#messMenuDateTo").val();')
            ->pageLength(10)
            ->parameters(['sargamServerOrder' => true, 'order' => []]);
    }

    protected function getColumns(): array
    {
        $columns = [
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-nowrap')->width('4rem'),
            Column::make('menu_date')->title('Date')->addClass('text-nowrap'),
            Column::make('course_name')->title('Course'),
        ];
        foreach (self::MEALS as $meal) {
            $columns[] = Column::make(strtolower($meal))->title($meal)->searchable(false)->orderable(false);
        }
        $columns[] = Column::computed('actions')->title('Actions')->searchable(false)->orderable(false)->addClass('text-nowrap');
        return $columns;
    }
}
