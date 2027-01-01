<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\OtsMessMenu\Providers\OtsMessMenuServiceProvider;
use Tests\TestCase;

/** /mess-menu/today/all shows every course's menu for today and needs only its own permission. Reads only. */
class MessMenuTodayAllTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('mess-menu.today.all')) {
            $this->app->register(OtsMessMenuServiceProvider::class);
        }
    }

    private function actAsUserWithOnly(string $permission): void
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('database unreachable: ' . $e->getMessage());
        }
        // Real grants are checked before the test's own gate, so the login must hold none of these permissions
        $user = Schema::hasTable('mess_daily_menus')
            ? User::where('user_category', '!=', 'S')->orderBy('pk')->limit(50)->get()
                ->first(fn (User $user) => ! $user->getAllPermissions()->contains(fn ($p) => str_starts_with($p->name, 'mess-menu.')))
            : null;
        if (! $user) {
            $this->markTestSkipped('needs the mess menu tables and a non-student login without mess menu permissions');
        }
        Gate::before(fn ($actor, $ability) => str_starts_with($ability, 'mess-menu.') ? $ability === $permission : null);
        $this->actingAs($user);
    }

    public function test_the_permission_shows_every_course_menu_to_a_user_with_no_course(): void
    {
        $this->actAsUserWithOnly('mess-menu.view_all_daily_menus');
        // Use a day that has menus, preferring one with several courses
        $date = DB::table('mess_daily_menus as m')->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->groupBy('m.menu_date')->orderByRaw('COUNT(*) DESC')->value('m.menu_date');
        if (! $date) {
            $this->markTestSkipped('needs at least one saved menu');
        }
        $this->travelTo(\Illuminate\Support\Carbon::parse($date)->setTime(12, 0));
        $courses = DB::table('mess_daily_menus as m')->join('course_master as c', 'c.pk', '=', 'm.course_master_pk')
            ->whereDate('m.menu_date', $date)->orderBy('c.course_name')->pluck('c.course_name')->all();

        $response = $this->get(route('mess-menu.today.all'))->assertOk()->assertDontSee('js-feedback-form');
        $this->assertSame($courses, $response->viewData('menus')->pluck('course_name')->all());
        $response->assertSeeInOrder($courses);
    }

    public function test_the_student_permission_does_not_open_it(): void
    {
        $this->actAsUserWithOnly('mess-menu.view_daily_menus');

        $this->get(route('mess-menu.today.all'))->assertForbidden();
    }
}
