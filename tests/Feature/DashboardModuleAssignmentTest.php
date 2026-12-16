<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Dashboard cards are assigned per role AND per header module: the dashboard
 * for a module (/dashboard?category=<id>) shows only that module's cards, and a
 * header tab whose module has cards for the viewer lands on its dashboard.
 */
class DashboardModuleAssignmentTest extends TestCase
{
    // Aliased: a plain setUp() here would shadow the trait's and skip its
    // transaction, committing every write below to the application database.
    use RollsBackAgainstAppDatabase {
        setUp as rollbackSetUp;
    }

    private int $homeId;

    private int $setupId;

    private int $roleId;

    private int $cardId;

    protected function setUp(): void
    {
        $this->rollbackSetUp();

        $this->homeId = (int) DB::table('sidebar_categories')->where('slug', 'home')->value('id');
        $this->setupId = (int) DB::table('sidebar_categories')->where('slug', 'setup')->where('is_active', '1')->whereNull('deleted_at')->value('id');
        $this->cardId = (int) DB::table('dashboard_cards')->where('key', 'upcoming_events')->value('id');
        if (! $this->homeId || ! $this->setupId || ! $this->cardId) {
            $this->markTestSkipped('needs the home and setup modules and the upcoming_events card');
        }

        $this->roleId = DB::table('roles')->insertGetId([
            'name' => 'Module dashboard test role '.uniqid(),
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A non-trainee login holding only the test role. */
    private function viewer(): User
    {
        $pk = DB::table('user_credentials')->where('user_category', '!=', 'S')
            ->whereNotNull('user_id')->orderBy('pk')->value('pk');
        if (! $pk) {
            $this->markTestSkipped('no non-trainee login');
        }
        DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $pk)->delete();
        DB::table('model_has_roles')->insert(['role_id' => $this->roleId, 'model_type' => User::class, 'model_id' => $pk]);

        return User::findOrFail($pk);
    }

    private function assign(int $moduleId): void
    {
        DB::table('role_dashboard_cards')->insert([
            'role_id' => $this->roleId, 'dashboard_card_id' => $this->cardId, 'sidebar_category_id' => $moduleId,
        ]);
    }

    private function renderedKeys(User $user, array $query): array
    {
        $response = $this->as($user, [])->get(route('admin.dashboard', $query));
        $response->assertOk();

        return collect($response->viewData('cardsToRender'))->pluck('key')->all();
    }

    public function test_a_card_shows_only_on_the_module_it_is_assigned_to(): void
    {
        $this->assign($this->setupId);
        $user = $this->viewer();

        $this->assertContains('upcoming_events', $this->renderedKeys($user, ['category' => $this->setupId]));
        $this->assertNotContains('upcoming_events', $this->renderedKeys($user, []), 'Home must not show a Setup-only card');
    }

    public function test_no_or_an_unknown_module_is_home(): void
    {
        $this->assign($this->homeId);
        $user = $this->viewer();

        $this->assertContains('upcoming_events', $this->renderedKeys($user, []));
        $this->assertContains('upcoming_events', $this->renderedKeys($user, ['category' => 999999]));
        $this->assertNotContains('upcoming_events', $this->renderedKeys($user, ['category' => $this->setupId]));
    }

    public function test_an_assignment_that_omits_the_module_means_home(): void
    {
        DB::table('role_dashboard_cards')->insert(['role_id' => $this->roleId, 'dashboard_card_id' => $this->cardId]);

        $this->assertSame($this->homeId, (int) DB::table('role_dashboard_cards')
            ->where('role_id', $this->roleId)->value('sidebar_category_id'));
    }

    public function test_the_header_tab_lands_on_the_module_dashboard_only_when_it_has_cards(): void
    {
        // The header lists only modules the login has menus in, so this needs a
        // login that sees Setup; the test role is added on top of its own.
        $user = $this->staffWithRole('Super Admin');
        DB::table('model_has_roles')->insert(['role_id' => $this->roleId, 'model_type' => User::class, 'model_id' => $user->pk]);
        $landing = json_encode(route('admin.dashboard', ['category' => $this->setupId]));
        // Start from "no Setup cards" whatever the live data holds (rolled back). Module cards
        // (Setup's sidebar groups) also make a landing (DashboardModuleCardsTest), so switch them off.
        DB::table('menu_groups')->where('category_id', $this->setupId)->update(['is_active' => '0']); // enum('1','0')
        DB::table('role_dashboard_cards')->where('sidebar_category_id', $this->setupId)
            ->whereIn('role_id', DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $user->pk)->pluck('role_id'))
            ->delete();

        $this->as($user, [])->get(route('admin.dashboard'))->assertOk()->assertDontSee($landing, false);

        $this->assign($this->setupId);
        $this->as($user, [])->get(route('admin.dashboard'))->assertOk()->assertSee($landing, false);
    }

    public function test_assign_dashboard_toggles_one_module_and_refuses_an_unknown_one(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->homeId);
        $url = route('assign.roles.dashboard', $this->roleId);
        $rows = fn () => DB::table('role_dashboard_cards')->where('role_id', $this->roleId)
            ->orderBy('sidebar_category_id')->pluck('sidebar_category_id')->map(fn ($v) => (int) $v)->all();

        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => $this->setupId, 'status' => 1])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame([$this->homeId, $this->setupId], $rows());

        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => $this->setupId, 'status' => 0])
            ->assertOk();
        $this->assertSame([$this->homeId], $rows(), 'disabling on Setup must leave Home alone');

        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => 999999, 'status' => 1])
            ->assertStatus(422);
        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => ['x'], 'status' => 1])
            ->assertStatus(422);
        $this->assertSame([$this->homeId], $rows());
    }

    public function test_assign_dashboard_page_shows_the_selected_modules_assignment(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->setupId);

        $setup = $this->as($admin, ['Super Admin'])->get(route('roles.dashboard', ['id' => $this->roleId, 'module' => $this->setupId]));
        $setup->assertOk();
        $this->assertSame([$this->cardId], array_map('intval', $setup->viewData('assignedCardIds')));

        $home = $this->as($admin, ['Super Admin'])->get(route('roles.dashboard', ['id' => $this->roleId, 'module' => $this->homeId]));
        $home->assertOk();
        $this->assertSame([], $home->viewData('assignedCardIds'));
        $this->assertSame($this->homeId, (int) $home->viewData('module')->id);

        // No module (or ?module=all) is All dashboards: Active means on any tab.
        foreach ([[], ['module' => 'all']] as $q) {
            $all = $this->as($admin, ['Super Admin'])->get(route('roles.dashboard', ['id' => $this->roleId] + $q));
            $all->assertOk()->assertSee('All dashboards');
            $this->assertNull($all->viewData('module'));
            $this->assertSame([$this->cardId], array_map('intval', $all->viewData('assignedCardIds')));
        }
    }

    public function test_deactivating_from_all_dashboards_takes_the_card_off_every_tab(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->homeId);
        $this->assign($this->setupId);
        $url = route('assign.roles.dashboard', $this->roleId);

        // Activate needs a tab: 'all' only ever deactivates.
        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => 'all', 'status' => 1])->assertStatus(422);
        $this->assertSame([$this->homeId, $this->setupId], $this->tabsOf($this->roleId, $this->cardId));

        $this->as($admin, ['Super Admin'])->post($url, ['card_id' => $this->cardId, 'module' => 'all', 'status' => 0])
            ->assertOk()->assertJson(['success' => true, 'tabs' => '-']);
        $this->assertSame([], $this->tabsOf($this->roleId, $this->cardId));
    }

    public function test_exports_are_for_the_selected_module(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->setupId);
        $setupName = (string) DB::table('sidebar_categories')->where('id', $this->setupId)->value('name');

        $print = $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard.export', ['id' => $this->roleId, 'module' => $this->setupId, 'format' => 'print', 'status' => 'enabled']));
        $print->assertOk()->assertSee('— '.$setupName, false);
        $this->assertSame(['upcoming_events'], array_map(
            fn ($r) => DB::table('dashboard_cards')->where('id', $r['id'])->value('key'),
            $print->viewData('rows')
        ));

        $homePrint = $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard.export', ['id' => $this->roleId, 'module' => $this->homeId, 'format' => 'print', 'status' => 'enabled']));
        $homePrint->assertOk();
        $this->assertSame([], $homePrint->viewData('rows'), 'Home has nothing enabled for this role');

        $allPrint = $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard.export', ['id' => $this->roleId, 'format' => 'print', 'status' => 'enabled']));
        $allPrint->assertOk()->assertSee('Module:</strong> All tabs', false);
        $this->assertSame([[$this->cardId, $setupName]], array_map(fn ($r) => [(int) $r['id'], $r['tabs']], $allPrint->viewData('rows')));

        $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard.export', ['id' => $this->roleId, 'module' => $this->setupId, 'format' => 'csv']))
            ->assertOk();
    }

    private function cardForm(array $extra = []): array
    {
        return array_merge([
            'label' => 'Module tab test card '.uniqid(),
            'icon' => 'star',
            'color_class' => 'stat-icon-blue',
            'sort_order' => 99,
        ], $extra);
    }

    /** sidebar_category_id of every row $roleId has for $cardId, ascending. */
    private function tabsOf(int $roleId, int $cardId): array
    {
        return DB::table('role_dashboard_cards')->where('role_id', $roleId)->where('dashboard_card_id', $cardId)
            ->orderBy('sidebar_category_id')->pluck('sidebar_category_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_adding_a_card_enables_it_on_the_chosen_tab_for_the_role(): void
    {
        $admin = $this->staffWithRole('Super Admin');

        $response = $this->as($admin, ['Super Admin'])->post(route('dashboard.cards.store'),
            $this->cardForm(['role_id' => $this->roleId, 'module' => $this->setupId]));

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame([$this->setupId], $this->tabsOf($this->roleId, (int) $response->json('card.id')));
    }

    public function test_adding_a_card_with_an_unknown_tab_creates_nothing(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $before = DB::table('dashboard_cards')->count();

        foreach ([999999, ['x'], ''] as $bad) {
            $this->as($admin, ['Super Admin'])->post(route('dashboard.cards.store'),
                $this->cardForm(['role_id' => $this->roleId, 'module' => $bad]))->assertStatus(422);
        }
        $this->as($admin, ['Super Admin'])->post(route('dashboard.cards.store'),
            $this->cardForm(['role_id' => 999999999, 'module' => $this->setupId]))->assertStatus(302);

        $this->assertSame($before, DB::table('dashboard_cards')->count());
    }

    public function test_editing_a_card_to_another_tab_moves_only_this_roles_assignment(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $otherRole = DB::table('roles')->insertGetId([
            'name' => 'Module dashboard test role '.uniqid(), 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assign($this->homeId);
        DB::table('role_dashboard_cards')->insert(['role_id' => $otherRole, 'dashboard_card_id' => $this->cardId, 'sidebar_category_id' => $this->homeId]);
        $label = DB::table('dashboard_cards')->where('id', $this->cardId)->value('label');

        $this->as($admin, ['Super Admin'])->put(route('dashboard.cards.update', $this->cardId),
            $this->cardForm(['label' => $label, 'role_id' => $this->roleId, 'module' => $this->setupId, 'from_module' => $this->homeId]))
            ->assertOk()->assertJson(['success' => true, 'moved' => true]);

        $this->assertSame([$this->setupId], $this->tabsOf($this->roleId, $this->cardId));
        $this->assertSame([$this->homeId], $this->tabsOf($otherRole, $this->cardId), 'another role keeps its tab');
    }

    public function test_editing_a_card_without_switching_tab_leaves_assignments_alone(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->homeId);
        $label = DB::table('dashboard_cards')->where('id', $this->cardId)->value('label');

        $this->as($admin, ['Super Admin'])->put(route('dashboard.cards.update', $this->cardId),
            $this->cardForm(['label' => $label, 'role_id' => $this->roleId, 'module' => $this->homeId, 'from_module' => $this->homeId]))
            ->assertOk()->assertJson(['success' => true, 'moved' => false]);
        $this->assertSame([$this->homeId], $this->tabsOf($this->roleId, $this->cardId));

        // An unknown destination is refused and nothing changes, the card's label included.
        $this->as($admin, ['Super Admin'])->put(route('dashboard.cards.update', $this->cardId),
            $this->cardForm(['label' => 'Renamed', 'role_id' => $this->roleId, 'module' => 999999, 'from_module' => $this->homeId]))
            ->assertStatus(422);
        $this->assertSame([$this->homeId], $this->tabsOf($this->roleId, $this->cardId));
        $this->assertSame($label, DB::table('dashboard_cards')->where('id', $this->cardId)->value('label'));
    }

    /** Product owner decision, Option B (PR #353 comment 6857559080). */
    public function test_editing_a_disabled_card_onto_another_tab_enables_it_there(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $label = DB::table('dashboard_cards')->where('id', $this->cardId)->value('label');
        $setupName = DB::table('sidebar_categories')->where('id', $this->setupId)->value('name');
        $this->assertSame([], $this->tabsOf($this->roleId, $this->cardId), 'the card starts Disabled for the role');

        // Twice: the second edit must not duplicate the assignment.
        foreach ([1, 2] as $_) {
            $this->as($admin, ['Super Admin'])->put(route('dashboard.cards.update', $this->cardId),
                $this->cardForm(['label' => $label, 'role_id' => $this->roleId, 'module' => $this->setupId, 'from_module' => $this->homeId]))
                ->assertOk()
                ->assertJson(['success' => true, 'moved' => false])
                ->assertJsonPath('message', 'Card updated. It is now on the '.$setupName.' dashboard for this role.');

            $this->assertSame([$this->setupId], $this->tabsOf($this->roleId, $this->cardId), 'enabled on the picked tab only');
        }
    }

    public function test_the_card_forms_status_field_sets_the_role_state_on_the_picked_tab(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $label = DB::table('dashboard_cards')->where('id', $this->cardId)->value('label');
        $edit = fn (int $module, string $status) => $this->as($admin, ['Super Admin'])->put(route('dashboard.cards.update', $this->cardId),
            $this->cardForm(['label' => $label, 'role_id' => $this->roleId, 'module' => $module, 'from_module' => $this->homeId, 'status' => $status]))
            ->assertOk()->assertJson(['success' => true]);

        $edit($this->homeId, '1');
        $this->assertSame([$this->homeId], $this->tabsOf($this->roleId, $this->cardId), 'same tab, Enabled');
        $edit($this->homeId, '0');
        $this->assertSame([], $this->tabsOf($this->roleId, $this->cardId), 'same tab, Disabled');

        $this->assign($this->homeId);
        $edit($this->setupId, '0');
        $this->assertSame([], $this->tabsOf($this->roleId, $this->cardId), 'moved off Home and left Disabled on Setup');
        $edit($this->homeId, '1');
        $edit($this->setupId, '1')->assertJson(['moved' => true]);
        $this->assertSame([$this->setupId], $this->tabsOf($this->roleId, $this->cardId), 'moved and Enabled');

        // Add form: Disabled creates the card without switching it on.
        $created = $this->as($admin, ['Super Admin'])->post(route('dashboard.cards.store'),
            $this->cardForm(['role_id' => $this->roleId, 'module' => $this->setupId, 'status' => '0']))->assertOk();
        $this->assertSame([], $this->tabsOf($this->roleId, (int) $created->json('card.id')));
    }

    public function test_a_tab_lists_its_own_cards_and_unassigned_ones_but_not_another_tabs(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $label = DB::table('dashboard_cards')->where('id', $this->cardId)->value('label');
        $list = fn (int $module) => $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard', ['id' => $this->roleId, 'module' => $module]))->assertOk();
        $csv = fn (int $module) => $this->as($admin, ['Super Admin'])
            ->get(route('roles.dashboard.export', ['id' => $this->roleId, 'module' => $module, 'format' => 'csv']))->assertOk()->streamedContent();

        // On no tab yet: listed everywhere, so it can be switched on.
        $list($this->homeId)->assertSee($label);
        $list($this->setupId)->assertSee($label);

        $this->assign($this->homeId);
        $list($this->homeId)->assertSee($label);
        $list($this->setupId)->assertDontSee($label);
        $this->assertStringContainsString($label, $csv($this->homeId));
        $this->assertStringNotContainsString($label, $csv($this->setupId));
    }

    public function test_the_card_list_and_export_name_every_tab_the_role_has_the_card_on(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $this->assign($this->homeId);
        $this->assign($this->setupId);
        $names = DB::table('sidebar_categories')->whereIn('id', [$this->homeId, $this->setupId])->orderBy('order')->pluck('name')->implode(', ');

        $this->as($admin, ['Super Admin'])->get(route('roles.dashboard', ['id' => $this->roleId, 'module' => $this->homeId]))
            ->assertOk()->assertSee('Dashboard Tab')->assertSee($names);

        $csv = $this->as($admin, ['Super Admin'])->get(route('roles.dashboard.export', ['id' => $this->roleId, 'module' => $this->homeId, 'format' => 'csv']))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Dashboard Tab', $csv);
        $this->assertStringContainsString($names, $csv);
    }

    public function test_a_module_whose_only_cards_are_gated_from_the_viewer_is_not_a_landing(): void
    {
        $gatedId = (int) DB::table('dashboard_cards')->where('key', 'my_groups')->value('id');
        if (! $gatedId) {
            $this->markTestSkipped('needs the my_groups card');
        }
        // A staff login: my_groups is for Student-OT logins only.
        $user = $this->staffWithRole('Super Admin');
        DB::table('model_has_roles')->insert(['role_id' => $this->roleId, 'model_type' => User::class, 'model_id' => $user->pk]);
        DB::table('role_dashboard_cards')->where('sidebar_category_id', $this->setupId)
            ->whereIn('role_id', DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $user->pk)->pluck('role_id'))
            ->delete();
        DB::table('role_dashboard_cards')->insert([
            'role_id' => $this->roleId, 'dashboard_card_id' => $gatedId, 'sidebar_category_id' => $this->setupId,
        ]);
        $landing = json_encode(route('admin.dashboard', ['category' => $this->setupId]));
        // Module cards (Setup's sidebar groups) would make it a landing on their own: switch them off.
        DB::table('menu_groups')->where('category_id', $this->setupId)->update(['is_active' => '0']); // enum('1','0')

        $this->assertSame([], $this->renderedKeys($user, ['category' => $this->setupId]), 'the gated card is filtered from the dashboard');
        $this->as($user, [])->get(route('admin.dashboard'))->assertOk()->assertDontSee($landing, false);

        // One card the viewer can see makes it a landing again.
        $this->assign($this->setupId);
        $this->as($user, [])->get(route('admin.dashboard'))->assertOk()->assertSee($landing, false);
    }
}
