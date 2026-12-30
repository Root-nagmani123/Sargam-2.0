<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\OtsMessMenu\Http\Requests\SaveMenuRequest;
use Modules\OtsMessMenu\Providers\OtsMessMenuServiceProvider;
use Tests\TestCase;

/** Course dropdowns, and the save rule behind them, take courses that have started and not ended. */
class MessMenuActiveCoursesTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as startDatabaseTransaction;
    }

    public function beginDatabaseTransaction()
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('database unreachable: ' . $e->getMessage());
        }
        if (! Schema::hasTable('mess_daily_menus')) {
            $this->markTestSkipped('mess menu tables are not in this database');
        }
        $this->startDatabaseTransaction();
    }

    public function test_only_started_and_not_ended_courses_are_active(): void
    {
        if (! Route::has('mess-menu.index')) {
            $this->app->register(OtsMessMenuServiceProvider::class);
        }
        Gate::before(fn ($user, $ability) => str_starts_with($ability, 'mess-menu.') ? true : null);
        $this->actingAs(User::where('user_category', '!=', 'S')->orderBy('pk')->firstOrFail());

        $day = fn (int $offset) => now()->addDays($offset)->toDateString();
        $running = $this->course($day(-5), $day(5));
        $oneDay = $this->course($day(0), $day(0));
        $upcoming = $this->course($day(1), $day(9));
        $ended = $this->course($day(-9), $day(-1));
        $all = [$running, $oneDay, $upcoming, $ended];
        $among = fn ($courses) => collect($all)->intersect($courses->pluck('pk'))->values()->all();

        $this->assertSame([$running, $oneDay], $among($this->get(route('mess-menu.index'))->assertOk()->viewData('courses')));
        foreach (['mess-menu.feedback.listing', 'mess-menu.feedback.average', 'mess-menu.listing'] as $route) {
            $groups = $this->get(route($route))->assertOk()->viewData('courses');
            $this->assertSame([$running, $oneDay], $among($groups['Active']), $route);
            $this->assertSame([$ended], $among($groups['Archive courses']), $route);
        }

        $accepted = fn ($pk) => Validator::make(
            ['course_master_pk' => $pk],
            ['course_master_pk' => (new SaveMenuRequest())->setRouteResolver(fn () => null)->rules()['course_master_pk']]
        )->passes();
        $this->assertSame([true, true, false, false], array_map($accepted, $all));

        // A menu already planned for a course that has not started keeps its course on edit; a copy must pick another
        $menu = DB::table('mess_daily_menus')->insertGetId(['course_master_pk' => $upcoming, 'menu_date' => $day(2)]);
        $this->assertSame([$running, $oneDay, $upcoming], $among($this->get(route('mess-menu.edit', $menu))->assertOk()->viewData('courses')));
        $this->get(route('mess-menu.copy', $menu))->assertOk()->assertSee('The source course is not active.');
    }

    private function course(string $start, string $end): int
    {
        return (int) DB::table('course_master')->insertGetId([
            'course_name' => 'Test course ' . uniqid(), 'course_year' => now()->year,
            'start_year' => $start, 'end_date' => $end, 'active_inactive' => 1,
            'created_date' => now(), 'modified_date' => now(),
        ]);
    }
}
