<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DailyMenus
{
    /** Menus for a date with their recipes by meal, ordered by course. Null $coursePks means every course. */
    public static function forDate(string $date, ?Collection $coursePks = null): Collection
    {
        $menus = DB::table('mess_daily_menus as m')
            ->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->where('m.menu_date', $date)
            ->when($coursePks !== null, fn ($query) => $query->whereIn('m.course_master_pk', $coursePks))
            ->orderBy('c.course_name')
            ->get(['m.pk', 'm.menu_date', 'c.course_name']);
        $recipes = DB::table('mess_daily_menu_recipes as mr')
            ->join('mess_recipe_master as r', 'r.pk', '=', 'mr.mess_recipe_master_pk')
            ->whereIn('mr.mess_daily_menu_pk', $menus->pluck('pk'))
            ->orderBy('mr.position')->get(['mr.mess_daily_menu_pk', 'mr.meal_slot', 'r.recipe_name'])
            ->groupBy('mess_daily_menu_pk');
        foreach ($menus as $menu) {
            $items = $recipes->get($menu->pk, collect())->groupBy('meal_slot');
            $menu->meals = collect(MealSlots::ALL)->mapWithKeys(fn ($meal) => [
                $meal => $items->get($meal, collect())->map(fn ($item) => RecipeNames::parse($item->recipe_name))->flatten()->filter()->values(),
            ]);
        }

        return $menus;
    }
}
