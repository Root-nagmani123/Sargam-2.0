<?php

namespace Modules\OtsMessMenu\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsBrandedGrid;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\OtsMessMenu\DataTables\MessDailyMenuDataTable;
use Modules\OtsMessMenu\Http\Requests\ReportFilterRequest;
use Modules\OtsMessMenu\Http\Requests\SaveMenuRequest;
use Modules\OtsMessMenu\Support\MealSlots;
use Modules\OtsMessMenu\Support\RecipeMaster;
use Modules\OtsMessMenu\Support\RecipeNames;

class MenuController extends Controller
{
    use ExportsBrandedGrid;

    public function index()
    {
        $today = now()->toDateString();
        $courses = DB::table('course_master')
            ->where(function ($query) use ($today) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
            })
            ->orderBy('course_name')
            ->get(['pk', 'course_name']);

        $meals = MealSlots::ALL;
        $menu = null;
        $recipesByMeal = [];
        $isEditing = false;
        $isCopy = false;
        $selectedCoursePk = null;
        $copiedFromDate = null;
        $copyCourseEnded = false;
        return view('otsmessmenu::index', compact('courses', 'today', 'meals', 'menu', 'recipesByMeal', 'isEditing', 'isCopy', 'selectedCoursePk', 'copiedFromDate', 'copyCourseEnded'));
    }

    public function store(SaveMenuRequest $request)
    {
        $data = $request->validated();
        $recipesByMeal = $this->mealRecipes($data);
        $this->saveUniqueMenu($data, $recipesByMeal);

        return redirect()->route('mess-menu.listing')->with('success', 'Daily menu saved. New recipe names were added to the recipe master.');
    }

    public function edit(int $menuId)
    {
        $menu = DB::table('mess_daily_menus')->where('pk', $menuId)->first();
        abort_if(! $menu, 404);
        if ($this->menuHasFeedback($menuId)) {
            return redirect()->route('mess-menu.listing')->with('error', 'This menu has feedback and can no longer be edited.');
        }

        $today = now()->toDateString();
        if ($menu->menu_date < $today) {
            return redirect()->route('mess-menu.listing')->with('error', 'Menus from previous dates cannot be edited.');
        }
        $courses = DB::table('course_master')
            ->where(function ($query) use ($today, $menu) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today)->orWhere('pk', $menu->course_master_pk);
            })->orderBy('course_name')->get(['pk', 'course_name']);
        $recipesByMeal = $this->recipesForMenu($menuId);
        $meals = MealSlots::ALL;
        $isEditing = true;
        $isCopy = false;
        $selectedCoursePk = $menu->course_master_pk;
        $copiedFromDate = null;
        $copyCourseEnded = false;
        return view('otsmessmenu::index', compact('courses', 'today', 'meals', 'menu', 'recipesByMeal', 'isEditing', 'isCopy', 'selectedCoursePk', 'copiedFromDate', 'copyCourseEnded'));
    }

    public function copy(int $menuId)
    {
        $source = DB::table('mess_daily_menus as m')
            ->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->where('m.pk', $menuId)->first(['m.course_master_pk', 'm.menu_date', 'c.end_date']);
        abort_if(! $source, 404);

        $today = now()->toDateString();
        $courses = $this->coursesNotEnded()->get(['pk', 'course_name']);
        $copyCourseEnded = $source->end_date !== null && $source->end_date < $today;
        $selectedCoursePk = $copyCourseEnded ? null : $source->course_master_pk;
        $recipesByMeal = $this->recipesForMenu($menuId);
        $meals = MealSlots::ALL;
        $menu = null;
        $isEditing = false;
        $isCopy = true;
        $copiedFromDate = $source->menu_date;
        return view('otsmessmenu::index', compact('courses', 'today', 'meals', 'menu', 'recipesByMeal', 'isEditing', 'isCopy', 'selectedCoursePk', 'copiedFromDate', 'copyCourseEnded'));
    }

    public function update(SaveMenuRequest $request, int $menuId)
    {
        $data = $request->validated();
        $recipesByMeal = $this->mealRecipes($data);

        return DB::transaction(function () use ($data, $recipesByMeal, $menuId) {
            // The row lock keeps feedback from arriving between the check and the write.
            $menu = $this->lockMenu($menuId);
            if ($this->menuHasFeedback($menuId)) {
                return redirect()->route('mess-menu.listing')->with('error', 'This menu has feedback and can no longer be edited.');
            }
            if ($menu->menu_date < now()->toDateString()) {
                return redirect()->route('mess-menu.listing')->with('error', 'Menus from previous dates cannot be edited.');
            }
            $this->saveUniqueMenu($data, $recipesByMeal, $menuId);

            return redirect()->route('mess-menu.listing')->with('success', 'Daily menu updated.');
        });
    }

    public function destroy(int $menuId)
    {
        return DB::transaction(function () use ($menuId) {
            $menu = $this->lockMenu($menuId);
            if ($this->menuHasFeedback($menuId)) {
                return redirect()->route('mess-menu.listing')->with('error', 'This menu has feedback and cannot be deleted. Please contact an administrator if deletion is required.');
            }
            abort_unless($menu->menu_date >= now()->toDateString(), 403, 'Menus from previous dates cannot be deleted.');
            DB::table('mess_daily_menus')->where('pk', $menuId)->delete();

            return redirect()->route('mess-menu.listing')->with('success', 'Daily menu deleted.');
        });
    }

    public function listing(MessDailyMenuDataTable $dataTable)
    {
        $courses = $this->allCourses();
        return $dataTable->render('otsmessmenu::listing', compact('courses'));
    }

    public function export(ReportFilterRequest $request, string $format)
    {
        $filters = $request->validated();
        $rows = MessDailyMenuDataTable::baseQuery($filters)->orderByDesc('m.menu_date')->orderBy('c.course_name')->get();
        $columns = [
            'date' => ['heading' => 'Date', 'class' => 'col-date', 'value' => fn ($row) => date('d-m-Y', strtotime($row->menu_date))],
            'course' => ['heading' => 'Course', 'class' => 'col-course', 'value' => fn ($row) => (string) $row->course_name],
        ];
        foreach (MealSlots::ALL as $meal) {
            $key = strtolower($meal);
            $columns[$key] = ['heading' => $meal, 'class' => 'col-meal', 'value' => fn ($row) => self::aggregatedRecipeNames((string) $row->{$key}) ?: '—'];
        }
        $parts = [];
        if (! empty($filters['course'])) {
            $parts[] = 'Course: ' . DB::table('course_master')->where('pk', $filters['course'])->value('course_name');
        }
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $parts[] = 'Date: ' . ($filters['date_from'] ?? 'Any') . ' to ' . ($filters['date_to'] ?? 'Any');
        }

        return $this->brandedGridResponse(
            $format,
            'Mess Daily Menu Report',
            'MessDailyMenu',
            $rows,
            $columns,
            $parts ? implode('  |  ', $parts) : null,
            ['emptyText' => 'No daily menus found for the selected filters', 'pdfEngine' => 'mpdf', 'columnStyles' => '.col-date { width: 10%; } .col-course { width: 17%; } .col-meal { width: 14.6%; }']
        );
    }

    public function restaurantPdf(ReportFilterRequest $request)
    {
        $filters = $request->validated();

        if (\Illuminate\Support\Carbon::parse($filters['date_from'])->startOfDay()->addDays(30)->lt(\Illuminate\Support\Carbon::parse($filters['date_to'])->startOfDay())) {
            throw ValidationException::withMessages(['date_to' => 'Choose a range of 31 days or fewer.']);
        }

        $courseName = DB::table('course_master')->where('pk', $filters['course'])->value('course_name');
        $menus = DB::table('mess_daily_menus as m')->where('m.course_master_pk', $filters['course'])
            ->whereDate('m.menu_date', '>=', $filters['date_from'])->whereDate('m.menu_date', '<=', $filters['date_to'])
            ->orderBy('m.menu_date')->get(['m.pk', 'm.menu_date']);
        $items = DB::table('mess_daily_menu_recipes as mr')
            ->join('mess_recipe_master as r', 'r.pk', '=', 'mr.mess_recipe_master_pk')
            ->whereIn('mr.mess_daily_menu_pk', $menus->pluck('pk'))
            ->orderBy('mr.position')->get(['mr.mess_daily_menu_pk', 'mr.meal_slot', 'r.recipe_name', 'r.image_path'])
            ->groupBy('mess_daily_menu_pk');

        $images = [];
        foreach ($menus as $menu) {
            $byMeal = $items->get($menu->pk, collect())->groupBy('meal_slot');
            $menu->meals = collect(MealSlots::ALL)->mapWithKeys(function ($meal) use ($byMeal, &$images) {
                $recipes = $byMeal->get($meal, collect())->flatMap(function ($item) use (&$images) {
                    $path = (string) $item->image_path;
                    if (! array_key_exists($path, $images)) {
                        $images[$path] = self::recipeImageDataUri($path);
                    }
                    $image = $images[$path];
                    return RecipeNames::parse($item->recipe_name)->map(fn ($name) => [
                        'name' => $name,
                        'image' => $image,
                    ]);
                })->values();
                return [$meal => $recipes];
            });
        }

        $pdf = Pdf::loadView('otsmessmenu::reports.restaurant-menu-pdf', [
            'menus' => $menus,
            'courseName' => $courseName,
            'dateFrom' => $filters['date_from'],
            'dateTo' => $filters['date_to'],
            'logo' => self::publicImageDataUri(public_path('images/lbsnaa_logo.jpg')),
        ])->setPaper('a4', 'portrait')->setOptions([
            'defaultFont' => 'DejaVu Sans', 'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false, 'isPhpEnabled' => false,
        ]);

        return $pdf->download('MessMenu_' . Str::slug($courseName) . '_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.pdf');
    }

    private function recipesForMenu(int $menuId): array
    {
        return DB::table('mess_daily_menu_recipes as mr')
            ->join('mess_recipe_master as r', 'r.pk', '=', 'mr.mess_recipe_master_pk')
            ->where('mr.mess_daily_menu_pk', $menuId)->orderBy('mr.position')
            ->get(['mr.meal_slot', 'r.recipe_name'])->groupBy('meal_slot')
            ->map(fn ($items) => $items->flatMap(fn ($item) => RecipeNames::parse($item->recipe_name))->implode(', '))->all();
    }

    private function menuHasFeedback(int $menuId): bool
    {
        return DB::table('mess_menu_feedback')->where('mess_daily_menu_pk', $menuId)->exists();
    }

    private function mealRecipes(array $data): array
    {
        $result = [];
        foreach (MealSlots::ALL as $meal) {
            $names = RecipeNames::parse($data['recipes'][$meal])
                ->map(fn ($name) => trim($name))->filter()
                ->unique(fn ($name) => mb_strtolower($name))->values();
            if ($names->isEmpty()) {
                throw ValidationException::withMessages(['recipes.' . $meal => 'Please add at least one recipe for ' . $meal . '.']);
            }
            foreach ($names as $name) {
                if (mb_strlen($name) > 150) {
                    throw ValidationException::withMessages(['recipes.' . $meal => 'Each recipe name must be 150 characters or fewer.']);
                }
            }
            $result[$meal] = $names;
        }
        return $result;
    }

    private function saveMenu(array $data, array $recipesByMeal, ?int $menuId = null): int
    {
        return DB::transaction(function () use ($data, $recipesByMeal, $menuId) {
            $now = now();
            if ($menuId) {
                DB::table('mess_daily_menus')->where('pk', $menuId)->update([
                    'course_master_pk' => $data['course_master_pk'], 'menu_date' => $data['menu_date'], 'updated_at' => $now,
                ]);
            } else {
                $menuId = DB::table('mess_daily_menus')->insertGetId([
                    'course_master_pk' => $data['course_master_pk'], 'menu_date' => $data['menu_date'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            DB::table('mess_daily_menu_recipes')->where('mess_daily_menu_pk', $menuId)->delete();
            foreach ($recipesByMeal as $meal => $names) {
                $usedIds = [];
                foreach ($names as $position => $name) {
                    $recipeId = RecipeMaster::findPk($name);
                    if (! $recipeId) {
                        $recipeId = DB::table('mess_recipe_master')->insertGetId([
                            'recipe_name' => $name, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                    if (isset($usedIds[$recipeId])) {
                        continue;
                    }
                    $usedIds[$recipeId] = true;
                    DB::table('mess_daily_menu_recipes')->insert([
                        'mess_daily_menu_pk' => $menuId, 'mess_recipe_master_pk' => $recipeId,
                        'meal_slot' => $meal, 'position' => $position, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            return (int) $menuId;
        });
    }

    private static function aggregatedRecipeNames(string $value): string
    {
        return collect(explode('||', $value))->flatMap(fn ($item) => RecipeNames::parse($item))->implode(', ');
    }

    private static function recipeImageDataUri(?string $relativePath): ?string
    {
        if (! $relativePath) return null;
        $root = realpath(public_path('storage'));
        $relativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
        $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $relativePath) : false;
        if (! $root || ! $path || ! str_starts_with(strtolower($path), strtolower($root . DIRECTORY_SEPARATOR)) || ! is_file($path) || filesize($path) > 600 * 1024) return null;

        $mime = mime_content_type($path);
        if (! $mime || ! str_starts_with(strtolower($mime), 'image/')) return null;

        // Convert uploads to JPEG for DomPDF so formats such as AVIF still render in reports.
        $source = @imagecreatefromstring(file_get_contents($path));
        if (! $source) return null;
        // JPEG has no transparency, so flatten onto white first.
        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        ob_start();
        $encoded = imagejpeg($canvas, null, 82);
        $jpeg = ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);
        return $encoded && $jpeg !== false ? 'data:image/jpeg;base64,' . base64_encode($jpeg) : null;
    }

    private static function publicImageDataUri(string $path, int $maxBytes = 2 * 1024 * 1024): ?string
    {
        $root = realpath(public_path());
        $realPath = realpath($path);
        if (! $root || ! $realPath || ! str_starts_with(strtolower($realPath), strtolower($root . DIRECTORY_SEPARATOR)) || ! is_file($realPath) || filesize($realPath) > $maxBytes) return null;
        $mime = mime_content_type($realPath);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return null;
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($realPath));
    }

    private function lockMenu(int $menuId): object
    {
        $menu = DB::table('mess_daily_menus')->where('pk', $menuId)->lockForUpdate()->first();
        abort_if(! $menu, 404);

        return $menu;
    }

    private function saveUniqueMenu(array $data, array $recipesByMeal, ?int $menuId = null): void
    {
        $duplicate = fn () => DB::table('mess_daily_menus')->where('course_master_pk', $data['course_master_pk'])
            ->whereDate('menu_date', $data['menu_date'])
            ->when($menuId, fn ($query) => $query->where('pk', '!=', $menuId))->exists();
        $error = ['menu_date' => 'A menu already exists for this course and date. Please edit it from Menu Listings.'];
        if ($duplicate()) {
            throw ValidationException::withMessages($error);
        }
        try {
            $this->saveMenu($data, $recipesByMeal, $menuId);
        } catch (QueryException $exception) {
            // Another request may have inserted the same course and date first.
            if ((string) $exception->getCode() === '23000' && $duplicate()) {
                throw ValidationException::withMessages($error);
            }
            throw $exception;
        }
    }

    private function coursesNotEnded()
    {
        $today = now()->toDateString();
        return DB::table('course_master')
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->orderBy('course_name');
    }

    private function allCourses()
    {
        $today = now()->toDateString();
        $all = DB::table('course_master')->orderBy('course_name')->get(['pk', 'course_name', 'end_date']);

        return [
            'Active' => $all->filter(fn ($course) => $course->end_date === null || $course->end_date >= $today),
            'Archive courses' => $all->filter(fn ($course) => $course->end_date !== null && $course->end_date < $today),
        ];
    }
}
