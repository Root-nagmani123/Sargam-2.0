<?php

namespace Modules\OtsMessMenu\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** Rows it adds are rolled back. */
class ReportsAndCardsTest extends TestCase
{
    use DatabaseTransactions;

    private function actAsMessUser(): void
    {
        Gate::before(fn ($user, $ability) => str_starts_with($ability, 'mess-menu.') ? true : null);
        $this->actingAs(User::where('user_category', '!=', 'S')->orderBy('pk')->firstOrFail());
    }

    public function test_the_average_report_names_the_course(): void
    {
        $this->actAsMessUser();
        $course = DB::table('course_master')->orderBy('pk')->first(['pk', 'course_name']);

        $this->get(route('mess-menu.feedback.average', ['course' => $course->pk, 'date_from' => '2026-12-01', 'date_to' => '2026-12-30']))
            ->assertOk()->assertViewHas('courseName', $course->course_name)
            ->assertSee(e($course->course_name).' · 2026-12-01 to 2026-12-30', false);
    }

    public function test_an_invalid_report_url_redirects_to_a_page_that_opens(): void
    {
        $this->actAsMessUser();
        $urls = [
            route('mess-menu.feedback.average', ['course' => 1]) => route('mess-menu.feedback.average'),
            route('mess-menu.feedback.average.export', 'pdf') => route('mess-menu.feedback.average'),
            route('mess-menu.feedback.export', ['format' => 'pdf', 'date_from' => 'x']) => route('mess-menu.feedback.listing'),
            route('mess-menu.export', ['format' => 'pdf', 'date_from' => 'x']) => route('mess-menu.listing'),
            route('mess-menu.restaurant-pdf') => route('mess-menu.listing'),
        ];

        foreach ($urls as $url => $page) {
            // The second request is a refresh, which used to redirect to itself
            $this->get($url)->assertRedirect($page);
            $this->get($url)->assertRedirect($page);
            $this->get($page)->assertOk();
        }
    }

    /** Sidebar links carry ?menu=<id>, which is not a filter. */
    public function test_reports_open_without_errors_from_the_sidebar(): void
    {
        $this->actAsMessUser();

        foreach (['mess-menu.feedback.average', 'mess-menu.recipe-report'] as $report) {
            $this->get(route($report, ['menu' => 1]))->assertOk()->assertSessionHasNoErrors();
            $this->get(route($report, ['menu' => 1, 'course' => '']))
                ->assertRedirect(route($report))->assertSessionHasErrors('course');
        }
    }

    public function test_exports_carry_only_the_columns_shown_in_the_grid(): void
    {
        $this->actAsMessUser();
        $this->travelTo(now()->startOfSecond());
        Excel::fake();
        $exports = ['mess-menu.export' => ['MessDailyMenu', 'Lunch'], 'mess-menu.feedback.export' => ['MessMenuFeedback', 'Rating']];

        foreach ($exports as $route => [$file, $hidden]) {
            $name = $file.'_'.now()->format('YmdHis').'.xlsx';

            $this->get(route($route, ['format' => 'excel', 'cols' => 'DT_RowIndex,menu_date,course_name']))->assertOk();
            Excel::assertDownloaded($name, function ($export) use ($hidden) {
                $headings = collect($export->headings())->flatten();

                return $headings->contains('Course') && ! $headings->contains($hidden);
            });

            $this->get(route($route, 'excel'))->assertOk();
            Excel::assertDownloaded($name, fn ($export) => collect($export->headings())->flatten()->contains($hidden));
        }
    }

    public function test_the_card_migration_adds_missing_cards_and_keeps_existing_ones(): void
    {
        $migration = require __DIR__.'/../../Database/Migrations/2026_12_30_000001_add_today_mess_menu_dashboard_cards.php';
        $keys = ['today_mess_menu', 'today_mess_menus'];
        $cards = fn () => DB::table('dashboard_cards')->whereIn('key', $keys)->orderBy('key')->get();

        $migration->up();
        $this->assertSame($keys, $cards()->pluck('key')->all());

        DB::table('dashboard_cards')->where('key', 'today_mess_menu')->update(['label' => 'Renamed by an admin']);
        $before = $cards();
        $migration->up();
        $this->assertEquals($before, $cards());
    }
}
