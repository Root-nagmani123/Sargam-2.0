<?php

namespace App\Services\SidebarMenu;

use App\Models\SidebarMenu\Menu;
use App\Models\SidebarMenu\MenuGroup;
use App\Models\SidebarMenu\SidebarCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which sidebar menus the signed-in user sees, and where each one links.
 *
 * The sidebar (SidebarController) and the dashboard's module cards both read this,
 * so a menu hidden from one is hidden from the other and both open the same URL.
 */
class SidebarMenuTree
{
    /** Most favourites one login keeps: the strip is a shortcut row, not a second sidebar. */
    public const MAX_FAVOURITES = 24;

    /** allVisibleLinks() for this instance's request, built once. */
    private ?Collection $allLinks = null;

    public function __construct(
        protected MenuRouteMatcher $routeMatcher
    ) {}

    /** [isAdmin, permission names], or null when the login may see no menu at all. */
    public function viewer(): ?array
    {
        $isAdmin = isSidebarPrivilegedUser();

        if (! $isAdmin && ! userHasAssignedRoles()) {
            return null;
        }

        return [$isAdmin, $isAdmin ? [] : auth()->user()->getAllPermissions()->pluck('name')->toArray()];
    }

    /**
     * The group's top-level menus this user sees, in sidebar order, each as
     * ['menu' => Menu, 'children' => its visible sub-menus]. A menu with visible
     * sub-menus is a toggle in the sidebar; one without is a link of its own.
     */
    public function visibleMenus(MenuGroup $group, bool $isAdmin, array $permissions): Collection
    {
        return $group->menus->map(function (Menu $menu) use ($isAdmin, $permissions) {
            if ($isAdmin && $menu->exclude_from_admin) {
                return null;
            }

            $children = $menu->children->filter(
                fn (Menu $child) => $isAdmin || $this->menuVisibleToUser($child->permission_name, $permissions)
            )->values();

            $hasMenuPermission = $isAdmin || $this->menuVisibleToUser($menu->permission_name, $permissions);

            if (! $hasMenuPermission && $children->isEmpty()) {
                return null;
            }

            // A container has no destination of its own — it exists to hold the
            // sub-menus. With none of them visible to this user there is nothing to
            // open, and rendering it anyway produced a link straight to the
            // navigation-error page ("Centcom Links" did exactly that for any role
            // without its children). Drop the empty shell.
            if ($children->isEmpty() && $menu->is_container && blank($menu->route) && blank($menu->attachment)) {
                return null;
            }

            return ['menu' => $menu, 'children' => $children];
        })->filter()->values();
    }

    /** The menus that are links in the group: each visible sub-menu, or the menu itself when it has none. */
    public function visibleLinks(MenuGroup $group, bool $isAdmin, array $permissions): Collection
    {
        return $this->visibleMenus($group, $isAdmin, $permissions)
            ->flatMap(fn (array $row) => $row['children']->isNotEmpty() ? $row['children'] : [$row['menu']])
            ->values();
    }

    /** ['id', 'name', 'href', 'target', 'route'] for one menu, exactly as the sidebar renders its link. */
    public function link(Menu $menu): array
    {
        return [
            'id' => (int) $menu->id,
            'name' => $menu->name,
            'href' => $this->routeMatcher->resolveHref($menu->route, $menu->id, $menu->attachment ?? null),
            'target' => $this->linkTarget($menu),
            'route' => $menu->route,
        ];
    }

    /**
     * Adds 'queue_keys' to each module card: the keys of the actionable stat cards
     * whose page sits under one of the card's menus. The most specific menu wins,
     * as for the sidebar's highlight. The page sums those keys' figures (which the
     * stat grid already fetches) into the card's "N pending" badge.
     *
     * @param  Collection  $statCards  rows of UserController::dashboardStatCards()
     */
    public function withQueueKeys(Collection $cards, Collection $statCards): Collection
    {
        $keys = [];

        foreach ($statCards as $stat) {
            if (! ($stat['actionable'] ?? false) || ! ($stat['show_count'] ?? true) || blank($stat['link'] ?? null)) {
                continue;
            }

            $path = $this->routeMatcher->normalizePath((string) $stat['link']);
            [$best, $owner] = [-1, null];

            foreach ($cards as $i => $card) {
                foreach ($card['links'] as $link) {
                    $score = $this->routeMatcher->matchScore($link['route'] ?? null, $path);
                    if ($score > $best) {
                        [$best, $owner] = [$score, $i];
                    }
                }
            }

            if ($owner !== null) {
                $keys[$owner][] = $stat['key'];
            }
        }

        return $cards->map(fn (array $card, $i) => $card + ['queue_keys' => $keys[$i] ?? []]);
    }

    /**
     * Dashboard module cards for a header tab: one per sidebar group the user can
     * open something in (config dashboard_menu_cards.level = 'menu': one per
     * top-level menu instead). Built from the sidebar's own rows and rules, so a
     * menu added, disabled, re-routed or re-permissioned changes both at once.
     *
     * @return Collection<int, array{key: string, title: string, icon: string, description: string, href: string, target: string, count: int, links: Collection}>
     */
    public function moduleCards(?SidebarCategory $category): Collection
    {
        $viewer = $category ? $this->viewer() : null;
        if (! $viewer) {
            return collect();
        }
        [$isAdmin, $permissions] = $viewer;

        $perMenu = config('dashboard_menu_cards.level') === 'menu';
        $errorPrefix = route('admin.navigation.error');

        $cards = collect();

        foreach ($category->groups()->with('menus.children')->get() as $group) {
            $units = $perMenu
                ? $this->visibleMenus($group, $isAdmin, $permissions)->map(fn (array $row) => [
                    'module-menu:'.$row['menu']->id,
                    $row['menu']->name,
                    $row['menu']->icon,
                    $row['children']->isNotEmpty() ? $row['children'] : collect([$row['menu']]),
                ])
                : collect([['module:'.$group->id, $group->name, $group->icon, $this->visibleLinks($group, $isAdmin, $permissions)]]);

            // The key is the card's Customise key (user_dashboard_layouts). The colon keeps it apart
            // from dashboard_cards keys, which are Str::slug($label, '_') and so never hold one.
            foreach ($units as [$key, $title, $icon, $menus]) {
                $links = $menus
                    ->reject(fn (Menu $m) => $this->isDashboardLink($m))
                    ->map(fn (Menu $m) => $this->link($m))
                    ->values();

                if ($links->isEmpty()) {
                    continue;
                }

                // Open the first link that has a destination; a menu with no path
                // resolves to the navigation-error page, so it is the last resort.
                $open = $links->first(fn (array $l) => ! str_starts_with($l['href'], $errorPrefix)) ?? $links->first();

                $cards->push([
                    'key' => $key,
                    'group_id' => $group->id,
                    'title' => $title,
                    'icon' => $this->icon($icon),
                    'description' => $this->describe($title, $links),
                    'href' => $open['href'],
                    'target' => $open['target'],
                    'count' => $links->count(),
                    'links' => $links,
                ]);
            }
        }

        return $cards;
    }

    /**
     * Ids of the header tabs where this user has at least one module card, so the
     * header can open those tabs on their dashboard. One pass over every group
     * (a handful of queries, not one set per tab): the header runs it on every page.
     */
    public function categoryIdsWithCards(): array
    {
        return $this->allVisibleLinks()
            ->map(fn (array $row) => (int) $row['group']->category_id)
            ->unique()
            ->values()
            ->all();
    }

    /** Whether this login may keep $menuId as a favourite: it is a link its sidebar shows. */
    public function isFavouritable(int $menuId): bool
    {
        return $this->allVisibleLinks()->contains(fn (array $row) => (int) $row['menu']->id === $menuId);
    }

    /**
     * The login's favourite menus, oldest first, as link() rows plus their module's
     * name and an icon. Only those its sidebar still shows: a revoked permission or a
     * disabled menu drops out here while its user_favourite_menus row stays.
     */
    public function favourites(int $userId): Collection
    {
        $ids = DB::table('user_favourite_menus')->where('user_id', $userId)->orderBy('id')->pluck('menu_id');
        if ($ids->isEmpty()) {
            return collect();
        }

        $visible = $this->allVisibleLinks()->keyBy(fn (array $row) => (int) $row['menu']->id);

        return $ids->map(fn ($id) => $visible->get((int) $id))
            ->filter()
            ->map(fn (array $row) => $this->link($row['menu']) + [
                'module' => $row['group']->name,
                'icon' => $this->icon(filled($row['menu']->icon) ? $row['menu']->icon : $row['group']->icon),
            ])
            ->values();
    }

    /**
     * The menus the login opened lately (RecordRecentMenu), newest first, as link() rows plus
     * their module's name, an icon and 'used_at'. Favourites are left out (they have their own
     * strip), and so is anything its sidebar no longer shows.
     *
     * @param  array<int>  $exceptIds  menu ids not to repeat (the login's favourites)
     */
    public function recent(int $userId, array $exceptIds = [], int $limit = 6): Collection
    {
        $rows = DB::table('user_recent_menus')->where('user_id', $userId)
            ->orderByDesc('used_at')->orderByDesc('id')->get(['menu_id', 'used_at']);
        if ($rows->isEmpty()) {
            return collect();
        }

        $visible = $this->allVisibleLinks()->keyBy(fn (array $row) => (int) $row['menu']->id);

        return $rows->reject(fn ($r) => in_array((int) $r->menu_id, $exceptIds, true))
            ->map(fn ($r) => ($row = $visible->get((int) $r->menu_id)) ? $this->link($row['menu']) + [
                'module' => $row['group']->name,
                'icon' => $this->icon(filled($row['menu']->icon) ? $row['menu']->icon : $row['group']->icon),
                'used_at' => Carbon::parse($r->used_at),
            ] : null)
            ->filter()
            ->take($limit)
            ->values();
    }

    /**
     * Every link this login's sidebar shows, as ['menu' => Menu, 'group' => MenuGroup],
     * the dashboard's own menu left out. One pass over every group of every live tab
     * (a handful of queries, not one set per tab): the header runs it on every page.
     */
    private function allVisibleLinks(): Collection
    {
        if ($this->allLinks !== null) {
            return $this->allLinks;
        }

        $viewer = $this->viewer();
        if (! $viewer) {
            return $this->allLinks = collect();
        }
        [$isAdmin, $permissions] = $viewer;

        return $this->allLinks = MenuGroup::where('is_active', '1') // enum('1','0')
            ->whereIn('category_id', SidebarCategory::where('is_active', '1')->select('id'))
            ->orderBy('order')
            ->with('menus.children')
            ->get()
            ->flatMap(fn (MenuGroup $group) => $this->visibleLinks($group, $isAdmin, $permissions)
                ->reject(fn (Menu $m) => $this->isDashboardLink($m))
                ->map(fn (Menu $m) => ['menu' => $m, 'group' => $group]))
            ->values();
    }

    /** The dashboard's own menu: as a card it would open the page it sits on. */
    private function isDashboardLink(Menu $menu): bool
    {
        return $this->routeMatcher->normalizePath((string) $menu->route)
            === $this->routeMatcher->normalizePath(route('admin.dashboard'));
    }

    /** Material Symbols name, with the sidebar's neutral fallback when unset. */
    public function icon(?string $icon): string
    {
        $icon = trim((string) $icon);

        return $icon !== '' ? $icon : 'label';
    }

    /**
     * Where a menu's link opens.
     *
     * Honours the menu's own "Opens in" setting, except that an attachment always
     * opens in a new tab: it is a document, and letting a PDF replace the admin
     * shell means the user loses their place and has to navigate back in. Matches
     * Useful Links, which also defaults its file links to a new tab.
     */
    public function linkTarget($menu): string
    {
        $isAttachmentOnly = blank($menu->route ?? null) && filled($menu->attachment ?? null);

        return ($isAttachmentOnly || ($menu->target ?? null) == 1) ? '_blank' : '_self';
    }

    /**
     * Non-admin users must have an explicit permission; empty permission_name is not public.
     */
    public function menuVisibleToUser(?string $permissionName, array $permissions): bool
    {
        if ($permissionName === null || $permissionName === '') {
            return false;
        }

        return in_array($permissionName, $permissions, true);
    }

    /** No description column exists: name what the card opens ("Users, Roles and 2 more"). */
    private function describe(string $title, Collection $links): string
    {
        $names = $links->pluck('name')->unique()
            ->reject(fn ($n) => strcasecmp(trim($n), trim($title)) === 0)
            ->values();

        if ($names->isEmpty()) {
            return 'Open '.$title.'.';
        }

        $shown = $names->take(3)->implode(', ');

        return $names->count() > 3 ? $shown.' and '.($names->count() - 3).' more' : $shown;
    }
}
