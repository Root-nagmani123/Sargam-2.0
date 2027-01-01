<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Facades\DB;

class RecipeCounts
{
    /**
     * How many times each recipe was cooked for a course, per meal. Only menus up to today count:
     * later ones are planned, not cooked. A recipe counts once per meal per day.
     *
     * @return array{courseName: string, meal: string, days: int, rows: \Illuminate\Support\Collection}
     */
    public static function forCourse(int $coursePk, ?string $meal = null): array
    {
        $menuPks = DB::table('mess_daily_menus')->where('course_master_pk', $coursePk)
            ->where('menu_date', '<=', now()->toDateString())->pluck('pk');

        $rows = DB::table('mess_daily_menu_recipes as mr')
            ->join('mess_recipe_master as r', 'r.pk', '=', 'mr.mess_recipe_master_pk')
            ->whereIn('mr.mess_daily_menu_pk', $menuPks)
            ->when($meal, fn ($query) => $query->where('mr.meal_slot', $meal))
            ->get(['mr.mess_daily_menu_pk', 'mr.meal_slot', 'r.recipe_name'])
            ->flatMap(fn ($item) => RecipeNames::parse($item->recipe_name)->map(fn ($name) => (object) [
                'menu' => $item->mess_daily_menu_pk, 'meal_slot' => $item->meal_slot, 'recipe' => $name,
            ]))
            // Older rows may hold the same recipe under another spelling of upper and lower case
            ->groupBy(fn ($item) => $item->meal_slot . '|' . mb_strtolower($item->recipe))
            ->map(fn ($items) => (object) [
                'meal_slot' => $items[0]->meal_slot,
                'recipe' => $items[0]->recipe,
                'times' => $items->unique('menu')->count(),
            ])
            ->sort(fn ($a, $b) => [array_search($a->meal_slot, MealSlots::ALL, true), $b->times, mb_strtolower($a->recipe)]
                <=> [array_search($b->meal_slot, MealSlots::ALL, true), $a->times, mb_strtolower($b->recipe)])
            ->values();

        return [
            'courseName' => (string) DB::table('course_master')->where('pk', $coursePk)->value('course_name'),
            'meal' => $meal ?? 'All',
            // One menu per course per date, so menus are days
            'days' => $menuPks->count(),
            'rows' => $rows,
        ];
    }
}
