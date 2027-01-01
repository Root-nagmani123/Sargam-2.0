<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\OtsMessMenu\Providers\OtsMessMenuServiceProvider;
use Tests\TestCase;

/** Feedback reports and exports need mess-menu.view_feedback; managing menus does not include them. Reads only. */
class MessMenuFeedbackPermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The module may be switched off in modules_statuses.json; its access rules are checked either way
        if (! Route::has('mess-menu.listing')) {
            $this->app->register(OtsMessMenuServiceProvider::class);
        }
    }

    private function userWithOnly(string $permission): User
    {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('database unreachable: ' . $e->getMessage());
        }
        if (! Schema::hasTable('mess_menu_feedback') || ! ($user = $this->userWithoutMessMenuAccess())) {
            $this->markTestSkipped('needs the mess menu tables and a non-student login without mess menu permissions');
        }
        Gate::before(fn ($actor, $ability) => str_starts_with($ability, 'mess-menu.') ? $ability === $permission : null);

        return $user;
    }

    /** Real grants are checked before the test's own gate, so the login must hold none of these permissions */
    private function userWithoutMessMenuAccess(): ?User
    {
        return User::where('user_category', '!=', 'S')->orderBy('pk')->limit(50)->get()
            ->first(fn (User $user) => ! $user->getAllPermissions()->contains(fn ($permission) => str_starts_with($permission->name, 'mess-menu.')));
    }

    private function reportUrls(): array
    {
        return [
            route('mess-menu.feedback.listing'),
            route('mess-menu.feedback.average'),
            route('mess-menu.feedback.export', 'excel'),
            route('mess-menu.feedback.export', 'pdf'),
            route('mess-menu.feedback.average.export', 'excel'),
            route('mess-menu.feedback.average.export', 'pdf'),
        ];
    }

    public function test_managing_menus_does_not_open_or_link_to_feedback_reports(): void
    {
        $this->actingAs($this->userWithOnly('mess-menu.manage_daily_menus'));

        foreach ($this->reportUrls() as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('mess-menu.listing'))->assertOk()
            ->assertDontSee(route('mess-menu.feedback.listing'))
            ->assertDontSee(route('mess-menu.feedback.average'));
    }

    public function test_the_feedback_permission_opens_the_reports_but_not_menu_management(): void
    {
        $this->actingAs($this->userWithOnly('mess-menu.view_feedback'));

        $this->get(route('mess-menu.feedback.listing'))->assertOk()
            ->assertSee(route('mess-menu.feedback.export', 'excel'))
            ->assertDontSee(route('mess-menu.listing'));
        $this->get(route('mess-menu.feedback.average'))->assertOk();
        $this->get(route('mess-menu.feedback.export', 'excel'))->assertOk();
        // Past the gate: stopped only by the required course and dates
        $this->get(route('mess-menu.feedback.average.export', 'excel'))->assertSessionHasErrors('course');
        $this->get(route('mess-menu.listing'))->assertForbidden();
    }
}
