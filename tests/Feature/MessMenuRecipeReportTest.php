<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\OtsMessMenu\Providers\OtsMessMenuServiceProvider;
use Modules\OtsMessMenu\Support\RecipeCounts;
use Tests\TestCase;

/** /mess-menu/recipe-report counts how often each recipe was cooked for one course. Any rows it adds are rolled back. */
class MessMenuRecipeReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('mess-menu.recipe-report')) {
            $this->app->register(OtsMessMenuServiceProvider::class);
        }
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('database unreachable: ' . $e->getMessage());
        }
        if (! Schema::hasTable('mess_daily_menu_recipes')) {
            $this->markTestSkipped('needs the mess menu tables');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function actAsUserWithOnly(string $permission): void
    {
        // Real grants are checked before the test's own gate, so the login must hold none of these permissions
        $user = User::where('user_category', '!=', 'S')->orderBy('pk')->limit(50)->get()
            ->first(fn (User $user) => ! $user->getAllPermissions()->contains(fn ($p) => str_starts_with($p->name, 'mess-menu.')));
        if (! $user) {
            $this->markTestSkipped('needs a non-student login without mess menu permissions');
        }
        Gate::before(fn ($actor, $ability) => str_starts_with($ability, 'mess-menu.') ? $ability === $permission : null);
        $this->actingAs($user);
    }

    /** Dal: lunch on both past days and dinner on one. Rice: lunch once. Tomorrow's menu is not cooked yet. */
    private function courseWithMenus(): int
    {
        $course = DB::table('course_master')->whereNotIn('pk', DB::table('mess_daily_menus')->select('course_master_pk'))->value('pk');
        if (! $course) {
            $this->markTestSkipped('needs a course without menus');
        }
        $recipe = fn ($name) => DB::table('mess_recipe_master')->insertGetId(['recipe_name' => $name], 'pk');
        $dal = $recipe('Zz Test Dal');
        $rice = $recipe('Zz Test Rice');
        $menus = [
            [now()->subDay(), ['Lunch' => [$dal, $rice], 'Dinner' => [$dal]]],
            [now(), ['Lunch' => [$dal]]],
            [now()->addDay(), ['Lunch' => [$dal, $rice]]],
        ];
        foreach ($menus as [$date, $meals]) {
            $menu = DB::table('mess_daily_menus')->insertGetId(['course_master_pk' => $course, 'menu_date' => $date->toDateString()], 'pk');
            foreach ($meals as $meal => $recipes) {
                foreach ($recipes as $pk) {
                    DB::table('mess_daily_menu_recipes')->insert(['mess_daily_menu_pk' => $menu, 'mess_recipe_master_pk' => $pk, 'meal_slot' => $meal]);
                }
            }
        }

        return (int) $course;
    }

    public function test_recipes_are_counted_per_meal_up_to_today(): void
    {
        $course = $this->courseWithMenus();
        $rows = fn ($report) => $report['rows']->map(fn ($row) => [$row->meal_slot, $row->recipe, $row->times])->all();

        $all = RecipeCounts::forCourse($course);
        $this->assertSame(2, $all['days']);
        $this->assertSame([['Lunch', 'Zz Test Dal', 2], ['Lunch', 'Zz Test Rice', 1], ['Dinner', 'Zz Test Dal', 1]], $rows($all));
        $this->assertSame([['Dinner', 'Zz Test Dal', 1]], $rows(RecipeCounts::forCourse($course, 'Dinner')));
    }

    public function test_the_permission_opens_the_report_and_its_exports(): void
    {
        $this->actAsUserWithOnly('mess-menu.view_recipe_report');
        $course = $this->courseWithMenus();
        $page = route('mess-menu.recipe-report');

        $this->get($page)->assertOk()->assertDontSee('Download PDF');
        $this->get(route('mess-menu.recipe-report', ['course' => $course, 'meal' => '']))->assertOk()
            ->assertSee('Number of menu days')->assertSeeInOrder(['Zz Test Dal', 'Zz Test Rice']);
        $this->get(route('mess-menu.recipe-report', ['course' => $course, 'meal' => 'Dinner']))->assertOk()->assertDontSee('Zz Test Rice');
        $pdf = $this->get(route('mess-menu.recipe-report.export', ['format' => 'pdf', 'course' => $course]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('mess-menu.recipe-report.export', ['format' => 'excel', 'course' => $course]))->assertOk();
        // A course is required, and an invalid request returns to the clean page
        $this->get(route('mess-menu.recipe-report', ['meal' => 'Lunch']))->assertRedirect($page)->assertSessionHasErrors('course');
        $this->get(route('mess-menu.recipe-report.export', 'pdf'))->assertRedirect($page)->assertSessionHasErrors('course');
    }

    public function test_managing_menus_does_not_open_it(): void
    {
        $this->actAsUserWithOnly('mess-menu.manage_daily_menus');

        $this->get(route('mess-menu.recipe-report'))->assertForbidden();
        $this->get(route('mess-menu.recipe-report.export', 'excel'))->assertForbidden();
        $this->get(route('mess-menu.listing'))->assertOk()->assertDontSee(route('mess-menu.recipe-report'));
    }
}
