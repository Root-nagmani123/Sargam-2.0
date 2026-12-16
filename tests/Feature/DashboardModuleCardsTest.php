<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordRecentMenu;
use App\Models\SidebarMenu\SidebarCategory;
use App\Models\User;
use App\Services\SidebarMenu\MenuRouteMatcher;
use App\Services\SidebarMenu\SidebarMenuTree;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Dashboard module cards are the sidebar's groups for the dashboard's header tab:
 * same rows, same permission rules, same links. Fixtures are inserted inside a
 * transaction that is rolled back.
 */
class DashboardModuleCardsTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as rollbackSetUp;
    }

    private int $setupId;

    protected function setUp(): void
    {
        $this->rollbackSetUp();
        config(['cache.default' => 'array']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->setupId = (int) DB::table('sidebar_categories')->where('slug', 'setup')->where('is_active', 1)->value('id');
        if (! $this->setupId) {
            $this->markTestSkipped('needs the setup module');
        }
    }

    /** The links the sidebar itself renders for a group, decoded. */
    private function sidebarHrefs(int $groupId): array
    {
        $html = $this->get(route('sidebar.menu', ['group_id' => $groupId]))->assertOk()->getContent();
        preg_match_all('#<a class="sidebar-link(?: active)?" href="([^"]*)"#', $html, $m);

        return array_map('html_entity_decode', $m[1]);
    }

    private function cards(?int $categoryId = null)
    {
        $category = SidebarCategory::find($categoryId ?? $this->setupId);

        return app(SidebarMenuTree::class)->moduleCards($category);
    }

    /**
     * A Setup group with: a menu with no path, a plain link, an empty container,
     * and a parent with one active and one inactive sub-menu. Returns menu ids.
     */
    private function fixtureGroup(): array
    {
        $g = DB::table('menu_groups')->insertGetId([
            'category_id' => $this->setupId, 'name' => 'Card Test Group', 'icon' => '', 'is_active' => '1', 'order' => 9999, // enum('1','0')
        ]);
        $menu = fn (array $row) => DB::table('menus')->insertGetId($row + [
            'group_id' => $g, 'category_id' => $this->setupId, 'is_active' => 1, 'is_container' => 0, 'exclude_from_admin' => 0,
        ]);

        $ids = ['group' => $g];
        $ids['broken'] = $menu(['name' => 'Broken', 'route' => null, 'permission_name' => 'card_test_broken', 'order' => 1]);
        $ids['target'] = $menu(['name' => 'Target', 'route' => 'card-test/target', 'permission_name' => 'card_test_target', 'order' => 2]);
        $ids['box'] = $menu(['name' => 'Empty box', 'route' => null, 'is_container' => 1, 'permission_name' => 'card_test_box', 'order' => 3]);
        $ids['parent'] = $menu(['name' => 'Parent', 'route' => null, 'permission_name' => 'card_test_parent', 'order' => 4]);
        $ids['child'] = $menu(['name' => 'Child one', 'route' => 'card-test/child', 'parent_id' => $ids['parent'], 'permission_name' => 'card_test_child', 'order' => 1]);
        $ids['hidden'] = $menu(['name' => 'Hidden child', 'route' => 'card-test/hidden', 'parent_id' => $ids['parent'], 'is_active' => 0, 'permission_name' => 'card_test_hidden', 'order' => 2]);
        // As the menu screens do after a change: the nav resolver's cached menu map must see these rows.
        SidebarNavResolver::clearCache();

        return $ids;
    }

    /** A staff login whose only role holds only $permissions. */
    private function restrictedUser(array $permissions): User
    {
        $user = $this->staffWithRole('Super Admin');
        DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $user->pk)->delete();
        DB::table('model_has_permissions')->where('model_type', User::class)->where('model_id', $user->pk)->delete();

        $role = Role::create(['name' => 'Card test role '.uniqid(), 'guard_name' => 'web']);
        foreach ($permissions as $name) {
            $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        DB::table('model_has_roles')->insert(['role_id' => $role->id, 'model_type' => User::class, 'model_id' => $user->pk]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = $user->fresh();
        $this->as($user, [$role->name]);

        return $user;
    }

    public function test_every_card_opens_exactly_what_the_sidebar_shows_for_its_group(): void
    {
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
        $dashboard = app(MenuRouteMatcher::class)->normalizePath(route('admin.dashboard'));

        $categories = DB::table('sidebar_categories')->where('is_active', 1)->whereNull('deleted_at')->pluck('id');
        $checked = 0;
        foreach ($categories as $categoryId) {
            $cards = $this->cards($categoryId)->keyBy('group_id');
            $groups = DB::table('menu_groups')->where('category_id', $categoryId)->where('is_active', 1)->whereNull('deleted_at')->pluck('id');

            foreach ($groups as $groupId) {
                $sidebar = array_values(array_filter(
                    $this->sidebarHrefs($groupId),
                    fn ($href) => app(MenuRouteMatcher::class)->normalizePath($href) !== $dashboard
                ));
                $card = $cards->get($groupId);

                if ($sidebar === []) {
                    $this->assertNull($card, "group $groupId has no sidebar link, so no card");
                } else {
                    $this->assertNotNull($card, "group $groupId has sidebar links, so a card");
                    $this->assertSame($sidebar, $card['links']->pluck('href')->all(), "group $groupId card links = sidebar links");
                    $this->assertSame(count($sidebar), $card['count']);
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(0, $checked, 'compared at least one group');
    }

    public function test_a_new_group_appears_with_only_its_live_visible_links_and_opens_the_first_real_one(): void
    {
        $ids = $this->fixtureGroup();
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);

        $card = $this->cards()->firstWhere('group_id', $ids['group']);

        $this->assertNotNull($card);
        $this->assertSame('Card Test Group', $card['title']);
        $this->assertSame('label', $card['icon'], 'no icon: the sidebar fallback');
        // The empty container and the inactive sub-menu are dropped; the parent counts as its child.
        $this->assertSame(['Broken', 'Target', 'Child one'], $card['links']->pluck('name')->all());
        $this->assertSame(3, $card['count']);
        $this->assertSame('Broken, Target, Child one', $card['description']);
        // "Broken" has no path (navigation-error page), so the card opens the next link.
        $this->assertStringEndsWith('card-test/target', parse_url($card['href'], PHP_URL_PATH));
        $this->assertSame($this->sidebarHrefs($ids['group']), $card['links']->pluck('href')->all());

        DB::table('menu_groups')->where('id', $ids['group'])->update(['is_active' => '0']);
        $this->assertNull($this->cards()->firstWhere('group_id', $ids['group']), 'disabled group: no card');
    }

    public function test_per_menu_level_makes_one_card_per_top_level_menu(): void
    {
        $ids = $this->fixtureGroup();
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
        config(['dashboard_menu_cards.level' => 'menu']);

        $cards = $this->cards()->where('group_id', $ids['group'])->values();

        $this->assertSame(['Broken', 'Target', 'Parent'], $cards->pluck('title')->all());
        $parent = $cards->firstWhere('title', 'Parent');
        $this->assertSame(1, $parent['count']);
        $this->assertStringEndsWith('card-test/child', parse_url($parent['href'], PHP_URL_PATH), 'a parent opens its first visible child');
    }

    public function test_a_restricted_user_sees_only_the_card_their_permission_opens(): void
    {
        $ids = $this->fixtureGroup();
        $this->restrictedUser(['card_test_child']);

        $cards = $this->cards();

        $this->assertCount(1, $cards, 'no other Setup group is visible to this role');
        $this->assertSame(['Child one'], $cards->first()['links']->pluck('name')->all());
        $this->assertStringEndsWith('card-test/child', parse_url($cards->first()['href'], PHP_URL_PATH));
        $this->assertSame($this->sidebarHrefs($ids['group']), $cards->first()['links']->pluck('href')->all());

        foreach (DB::table('sidebar_categories')->where('id', '!=', $this->setupId)->where('is_active', 1)->pluck('id') as $other) {
            $this->assertCount(0, $this->cards($other), "category $other: nothing permitted");
        }

        $html = $this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="card module-card'));
        $this->assertStringContainsString('Card Test Group', $html);
        $this->assertStringNotContainsString('id="dashboardModuleSearch"', $html, 'one card: no search box');
        $this->assertStringNotContainsString('Nothing on this dashboard yet', $html);

        // Disable the one menu it could open: the card goes, and the empty state shows.
        DB::table('menus')->where('id', $ids['child'])->update(['is_active' => 0]);
        $html = $this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent();
        $this->assertSame(0, substr_count($html, 'class="card module-card'));
        $this->assertStringContainsString('Nothing on this dashboard yet', $html);
    }

    public function test_super_admin_cards_skip_admin_excluded_menus_and_the_dashboard_itself(): void
    {
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
        $matcher = app(MenuRouteMatcher::class);
        $dashboard = $matcher->normalizePath(route('admin.dashboard'));

        $links = collect(DB::table('sidebar_categories')->where('is_active', 1)->pluck('id'))
            ->flatMap(fn ($c) => $this->cards($c))
            ->each(fn ($card) => $this->assertGreaterThan(0, $card['count']))
            ->flatMap(fn ($card) => $card['links']->pluck('href'));

        $this->assertNotEmpty($links);
        $this->assertFalse($links->contains(fn ($h) => $matcher->normalizePath($h) === $dashboard), 'no card opens the dashboard itself');

        $excluded = DB::table('menus')->where('exclude_from_admin', 1)->where('is_active', 1)->whereNull('deleted_at')->pluck('id');
        if ($excluded->isEmpty()) {
            $this->markTestSkipped('no exclude_from_admin menu to check');
        }
        foreach ($excluded as $id) {
            $this->assertFalse($links->contains(fn ($h) => preg_match('/[?&]menu='.$id.'(&|$)/', $h) === 1), "excluded menu $id has no card link");
        }
    }

    public function test_the_header_knows_every_tab_with_cards_from_one_pass(): void
    {
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);

        $expected = DB::table('sidebar_categories')->where('is_active', 1)->whereNull('deleted_at')->pluck('id')
            ->filter(fn ($id) => $this->cards((int) $id)->isNotEmpty())
            ->map(fn ($id) => (int) $id)->sort()->values()->all();
        $actual = collect(app(SidebarMenuTree::class)->categoryIdsWithCards())
            ->intersect(DB::table('sidebar_categories')->where('is_active', 1)->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id))
            ->sort()->values()->all();

        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $actual);
    }

    public function test_a_tab_with_only_module_cards_opens_its_dashboard(): void
    {
        $this->fixtureGroup();
        $this->restrictedUser(['card_test_child']); // no stat card on any tab

        $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        preg_match('#window\.SARGAM_CATEGORY_LANDING_URLS = (\{.*?\});#', $html, $m);
        $landing = json_decode($m[1] ?? 'null', true);

        $this->assertSame(route('admin.dashboard', ['category' => $this->setupId]), $landing['#tab-setup'] ?? null);
    }

    public function test_the_dashboard_renders_the_cards_as_accessible_links(): void
    {
        $this->fixtureGroup();
        $html = $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
            ->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent();

        $this->assertStringContainsString('aria-labelledby="dashboardModuleCardsTitle"', $html);
        $this->assertMatchesRegularExpression('#<h3 class="module-card__title mb-0">\s*<a href="[^"]*card-test/target[^"]*" class="stretched-link"\s*>Card Test Group</a>#', $html);

        // The menus button lists every link the card holds, in sidebar order.
        preg_match('#aria-label="3 menus in Card Test Group">.*?</ul>#s', $html, $list);
        $this->assertNotEmpty($list, 'the card has a menus dropdown');
        preg_match_all('#class="dropdown-item" href="[^"]*"[^>]*>([^<]+)#', $list[0], $items);
        $this->assertSame(['Broken', 'Target', 'Child one'], $items[1]);

        // More than four cards: a search box, and each card is searchable by its menus' names too.
        $this->assertGreaterThan(4, substr_count($html, 'class="card module-card'));
        $this->assertStringContainsString('id="dashboardModuleSearch"', $html);
        $this->assertStringContainsString('data-module-search="card test group broken target child one"', $html);
    }

    public function test_queue_cards_go_to_the_module_card_holding_the_most_specific_menu(): void
    {
        $tree = app(SidebarMenuTree::class);
        $card = fn (string $title, array $routes) => [
            'title' => $title,
            'links' => collect($routes)->map(fn ($r) => ['name' => $r, 'href' => url($r), 'target' => '_self', 'route' => $r]),
        ];
        $cards = collect([$card('Estate', ['estate', 'estate/other']), $card('Requests', ['estate/request-for-estate'])]);
        $stat = fn (string $key, ?string $link, bool $actionable = true, bool $counted = true) => [
            'key' => $key, 'link' => $link, 'actionable' => $actionable, 'show_count' => $counted,
        ];

        $result = $tree->withQueueKeys($cards, collect([
            $stat('pending_requests', url('estate/request-for-estate?status=pending')), // the longer menu wins
            $stat('pending_bills', url('estate/bills')),                                 // only "estate" matches
            $stat('not_a_queue', url('estate/request-for-estate'), false),               // not actionable
            $stat('no_figure', url('estate/bills'), true, false),                        // no count to add up
            $stat('elsewhere', url('mess/orders')),                                      // no menu here
            $stat('no_link', null),
        ]));

        $this->assertSame(['pending_bills'], $result[0]['queue_keys']);
        $this->assertSame(['pending_requests'], $result[1]['queue_keys']);
    }

    private function saveLayout(int $category, array $order, array $hidden): void
    {
        $this->postJson(route('admin.dashboard.layout.store'), ['category' => $category, 'order' => $order, 'hidden' => $hidden])->assertOk();
    }

    private function savedLayout(User $user): array
    {
        $row = DB::table('user_dashboard_layouts')->where('user_id', $user->pk)->where('sidebar_category_id', $this->setupId)->first();

        return [json_decode($row->card_order, true), json_decode($row->hidden_cards, true)];
    }

    public function test_customise_hides_and_reorders_module_cards(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_dashboard_layouts')->where('user_id', $user->pk)->delete();
        $this->as($user, ['Super Admin']);
        $fixture = 'module:'.$ids['group'];
        $first = $this->cards()->first()['key'];
        $homeGroup = 'module:'.DB::table('menu_groups')->where('category_id', '!=', $this->setupId)->where('is_active', '1')->value('id');

        // Another tab's module and a made-up key are dropped; this tab's are kept.
        $this->saveLayout($this->setupId, [$fixture, $homeGroup], [$first, 'module:999999']);
        $this->assertSame([[$fixture], [$first]], $this->savedLayout($user));

        $page = $this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk();
        $shown = $page->viewData('moduleCards')->pluck('key');
        $this->assertSame($fixture, $shown->first(), 'the saved order puts it first');
        $this->assertNotContains($first, $shown->all(), 'a hidden module card is not drawn');
        // Customise still lists it, unticked, so it can be brought back.
        $this->assertTrue($page->viewData('customiseModules')->firstWhere('key', $first)['hidden']);
        $page->assertSee('id="dashboardCustomiseModules"', false);
        $page->assertSee('id="dashboard-customise-'.$fixture.'"', false);
    }

    public function test_a_layout_keeps_only_module_cards_the_login_sees(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->restrictedUser(['card_test_child']);
        $other = 'module:'.DB::table('menu_groups')->where('category_id', $this->setupId)->where('id', '!=', $ids['group'])->where('is_active', '1')->value('id');

        $this->saveLayout($this->setupId, [], [$other, 'module:'.$ids['group']]);

        $this->assertSame([[], ['module:'.$ids['group']]], $this->savedLayout($user));
        $html = $this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent();
        $this->assertSame(0, substr_count($html, 'class="card module-card'));
        $this->assertStringContainsString('You have hidden every card here', $html, 'the way back is offered');
    }

    private function star(int $menuId, bool $on = true): TestResponse
    {
        return $this->postJson(route('admin.dashboard.favourites.store'), ['menu_id' => $menuId, 'favourite' => $on]);
    }

    private function favouriteRows(User $user): array
    {
        return DB::table('user_favourite_menus')->where('user_id', $user->pk)->orderBy('id')->pluck('menu_id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_a_visible_menu_is_starred_shown_on_every_dashboard_and_unstarred(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_favourite_menus')->where('user_id', $user->pk)->delete();
        $this->as($user, ['Super Admin']);

        $this->star($ids['target'])->assertOk()->assertJson(['favourite' => true])
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Target') && str_contains($html, 'Card Test Group'));
        $this->star($ids['target'])->assertOk(); // starring twice keeps one row
        $this->assertSame([$ids['target']], $this->favouriteRows($user));

        $setup = $this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent();
        $this->assertStringContainsString('id="dashboardFavouritesTitle"', $setup);
        $this->assertMatchesRegularExpression('#data-menu-id="'.$ids['target'].'" data-menu-name="Target"\s+aria-pressed="true"#', $setup, 'the card menu shows it starred');
        $this->assertMatchesRegularExpression('#data-menu-id="'.$ids['child'].'" data-menu-name="Child one"\s+aria-pressed="false"#', $setup);
        $home = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('id="dashboardFavouritesTitle"', $home, 'favourites show on every tab');

        $this->star($ids['target'], false)->assertOk()->assertJson(['favourite' => false]);
        $this->assertSame([], $this->favouriteRows($user));
        $this->assertStringNotContainsString('id="dashboardFavouritesTitle"', $this->get(route('admin.dashboard'))->getContent());
    }

    public function test_only_a_menu_the_sidebar_shows_can_be_starred(): void
    {
        // The dashboard's own menu is never a favourite, even for Super Admin.
        $dashboardMenu = (int) DB::table('menus')->where('route', 'dashboard')->where('is_active', 1)->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $dashboardMenu, 'the Dashboard menu row exists');
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
        $this->star($dashboardMenu)->assertStatus(422);

        $ids = $this->fixtureGroup();
        $user = $this->restrictedUser(['card_test_child']);
        DB::table('user_favourite_menus')->where('user_id', $user->pk)->delete();

        $this->star($ids['target'])->assertStatus(422);   // no permission
        $this->star($ids['hidden'])->assertStatus(422);   // inactive
        $this->star($ids['box'])->assertStatus(422);      // empty container, not a link
        $this->star(999999999)->assertStatus(422);        // no such menu
        $this->star($ids['child'])->assertOk();
        $this->assertSame([$ids['child']], $this->favouriteRows($user));
    }

    public function test_a_favourite_the_sidebar_no_longer_shows_drops_out(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->restrictedUser(['card_test_child']);
        DB::table('user_favourite_menus')->where('user_id', $user->pk)->delete();
        $this->star($ids['child'])->assertOk();

        DB::table('menus')->where('id', $ids['child'])->update(['is_active' => 0]);

        $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="dashboardFavouritesTitle"', $html);
        $this->assertSame([$ids['child']], $this->favouriteRows($user), 'the choice is kept; it shows again if the menu comes back');
    }

    public function test_favourites_are_capped(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->restrictedUser(['card_test_child', 'card_test_target']);
        DB::table('user_favourite_menus')->where('user_id', $user->pk)->delete();
        $this->star($ids['child'])->assertOk();
        DB::table('user_favourite_menus')->insert(collect(range(1, SidebarMenuTree::MAX_FAVOURITES - 1))
            ->map(fn ($n) => ['user_id' => $user->pk, 'menu_id' => 900000000 + $n])->all());

        $this->star($ids['target'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'up to '.SidebarMenuTree::MAX_FAVOURITES));
        $this->star($ids['child'])->assertOk(); // one already kept is not a new one
    }

    /** A real full page (Country list: 200, HTML) counted as $menuId's: ?menu= tells the nav resolver which. */
    private function openPageOf(int $menuId, array $extra = []): TestResponse
    {
        return $this->get(url('master/country').'?'.http_build_query(['menu' => $menuId] + $extra))->assertOk();
    }

    private function recentRows(User $user): array
    {
        return DB::table('user_recent_menus')->where('user_id', $user->pk)->orderByDesc('used_at')->orderByDesc('id')
            ->pluck('used_at', 'menu_id')->all();
    }

    private function recentStrip(string $html): string
    {
        preg_match('#<section class="dashboard-recent.*?</section>#s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_a_page_view_shows_as_recently_used_until_it_is_a_favourite(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_recent_menus')->where('user_id', $user->pk)->delete();
        DB::table('user_favourite_menus')->where('user_id', $user->pk)->delete();
        $this->as($user, ['Super Admin']);

        $this->openPageOf($ids['target']);
        $this->assertArrayHasKey($ids['target'], $this->recentRows($user));

        $strip = $this->recentStrip($this->get(route('admin.dashboard', ['category' => $this->setupId]))->assertOk()->getContent());
        $this->assertStringContainsString('Recently used', $strip);
        $this->assertStringContainsString('Target', $strip);
        $this->assertStringContainsString('Card Test Group', $strip);
        $this->assertStringContainsString('data-menu-id="'.$ids['target'].'"', $strip, 'it can be starred from here');

        $this->star($ids['target'])->assertOk();
        $this->assertSame('', $this->recentStrip($this->get(route('admin.dashboard'))->getContent()), 'a favourite is not repeated here');
    }

    public function test_only_full_page_views_count(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_recent_menus')->where('user_id', $user->pk)->delete();
        $this->as($user, ['Super Admin']);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get(url('master/country').'?menu='.$ids['target']);
        $this->getJson(url('master/country').'?menu='.$ids['target']);
        $this->openPageOf($ids['target'], ['embed' => 1]);
        $this->flushHeaders();
        $this->get(route('admin.dashboard'))->assertOk();

        $this->assertSame([], $this->recentRows($user));
    }

    public function test_staying_in_one_menu_writes_once_and_another_menu_moves_it_up(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_recent_menus')->where('user_id', $user->pk)->delete();
        $this->as($user, ['Super Admin']);
        $old = '2020-01-01 00:00:00';

        $this->openPageOf($ids['target']);
        DB::table('user_recent_menus')->where('user_id', $user->pk)->update(['used_at' => $old]);
        $this->openPageOf($ids['target']);
        $this->assertStringStartsWith($old, $this->recentRows($user)[$ids['target']], 'more pages in the same menu: not written again');

        $this->openPageOf($ids['child']);
        $this->openPageOf($ids['target']);
        $rows = $this->recentRows($user);
        $this->assertStringStartsNotWith($old, $rows[$ids['target']]);
        $this->assertSame([$ids['target'], $ids['child']], array_keys($rows), 'newest first');
    }

    public function test_clear_empties_the_history_and_it_is_kept_short(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->staffWithRole('Super Admin');
        DB::table('user_recent_menus')->where('user_id', $user->pk)->delete();
        DB::table('user_recent_menus')->insert(collect(range(1, 25))
            ->map(fn ($n) => ['user_id' => $user->pk, 'menu_id' => 800000000 + $n, 'used_at' => now()->subDays(30)->addMinutes($n)])->all());
        $this->as($user, ['Super Admin']);

        $this->openPageOf($ids['target']);
        $rows = $this->recentRows($user);
        $this->assertCount(RecordRecentMenu::KEEP, $rows);
        $this->assertSame($ids['target'], array_key_first($rows), 'the new one stays, the oldest go');

        $this->deleteJson(route('admin.dashboard.recent.destroy'))->assertOk();
        $this->assertSame([], $this->recentRows($user));
        $this->assertSame('', $this->recentStrip($this->get(route('admin.dashboard'))->getContent()));
    }

    public function test_a_menu_the_sidebar_does_not_show_is_not_listed(): void
    {
        $ids = $this->fixtureGroup();
        $user = $this->restrictedUser(['card_test_child']);
        DB::table('user_recent_menus')->where('user_id', $user->pk)->delete();
        DB::table('user_recent_menus')->insert([
            ['user_id' => $user->pk, 'menu_id' => $ids['target'], 'used_at' => now()],        // no permission
            ['user_id' => $user->pk, 'menu_id' => $ids['hidden'], 'used_at' => now()],        // inactive
            ['user_id' => $user->pk, 'menu_id' => $ids['child'], 'used_at' => now()->subMinute()],
        ]);

        $strip = $this->recentStrip($this->get(route('admin.dashboard'))->assertOk()->getContent());

        $this->assertStringContainsString('Child one', $strip);
        $this->assertStringNotContainsString('>Target<', $strip);
        $this->assertStringNotContainsString('Hidden child', $strip);
    }
}
