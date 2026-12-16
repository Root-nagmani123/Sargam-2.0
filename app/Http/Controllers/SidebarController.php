<?php

namespace App\Http\Controllers;

use App\Models\SidebarMenu\Menu;
use App\Models\SidebarMenu\MenuGroup;
use App\Models\SidebarMenu\SidebarCategory;
use App\Services\SidebarMenu\MenuRouteMatcher;
use App\Services\SidebarMenu\SidebarMenuTree;
use Illuminate\Http\Request;

class SidebarController extends Controller
{
    public function __construct(
        protected MenuRouteMatcher $routeMatcher,
        protected SidebarMenuTree $tree
    ) {}

    public function getGroups(Request $request)
    {
        $viewer = $this->tree->viewer();

        if (! $viewer) {
            return '<ul class="sidebar-groups-list"><li>No groups found.</li></ul>';
        }

        [$isAdmin, $permissions] = $viewer;

        $category = SidebarCategory::with(['groups.menus.children'])->find($request->category_id);

        if (!$category) {
            return '<ul class="sidebar-groups-list"><li>No groups found.</li></ul>';
        }

        $groups = $category->groups->filter(function ($group) use ($permissions, $isAdmin) {
            if ($isAdmin) {
                return true;
            }

            return $group->menus->contains(function ($menu) use ($permissions) {
                $hasMenuPermission = $this->menuVisibleToUser($menu->permission_name, $permissions);

                $hasChildPermission = $menu->children->contains(function ($child) use ($permissions) {
                    return $this->menuVisibleToUser($child->permission_name, $permissions);
                });

                return $hasMenuPermission || $hasChildPermission;
            });
        });

        if ($groups->isEmpty()) {
            return '<ul class="sidebar-groups-list"><li>No groups found.</li></ul>';
        }

        $activeGroupId = $request->get('active_group_id');

        $html = '<ul class="sidebar-groups-list">';

        foreach ($groups as $group) {
            $groupSelected = $activeGroupId && (string) $activeGroupId === (string) $group->id;
            $selectedClass = $groupSelected ? ' selected' : '';

            $html .= '<li class="sidebar-group-item mini-nav-item py-2'.$selectedClass.'" id="'.$group->id.'" data-id="'.$group->id.'">';
            $html .= '<a href="javascript:void(0)" class="sidebar-google-item d-flex flex-column align-items-center justify-content-center rounded-3 sidebar-group-link'.$selectedClass.'" data-id="'.$group->id.'" data-name="'.e($group->name).'"'.($groupSelected ? ' aria-current="true"' : '').'>';
            $html .= '<span class="sidebar-google-icon-wrap d-flex align-items-center justify-content-center">';
            $html .= '<i class="material-icons menu-icon material-symbols-rounded" aria-hidden="true">'.e($group->icon).'</i>';
            $html .= '</span>';
            $html .= '<span class="sidebar-google-label">'.e($group->name).'</span>';
            $html .= '</a>';
            $html .= '</li>';
        }

        $html .= '</ul>';

        return $html;
    }

    public function sidebarMenus(Request $request)
    {
        $viewer = $this->tree->viewer();

        if (! $viewer) {
            return $this->renderNoActiveMenuMessage();
        }

        [$isAdmin, $permissions] = $viewer;

        $groupId = $request->group_id;
        $currentPath = $this->resolveCurrentPath($request);
        $currentRouteName = $request->input('current_route', request()->route()?->getName() ?? '');

        $group = MenuGroup::with([
            'menus' => function ($q) {
                $q->whereNull('parent_id')
                    ->where('is_active', 1)
                    ->orderBy('order', 'ASC');
            },
            'menus.children' => function ($q) {
                $q->where('is_active', 1)
                    ->orderBy('order', 'ASC');
            },
        ])->find($groupId);

        if (!$group) {
            return $this->renderNoActiveMenuMessage();
        }

        // Resolve the single most-specific active link in this group first, so a
        // child page (Create/Edit/View/Show/History/…) keeps exactly its parent
        // Index/List menu highlighted — or a dedicated child menu when one
        // exists (e.g. both "users" and "users/create") — and never two at once.
        $bestScore = $this->bestMatchScore($group, $currentPath, $currentRouteName, $permissions, $isAdmin);

        $html = '';

        // Visibility (permissions, exclude_from_admin, empty containers) lives in
        // SidebarMenuTree, which the dashboard's module cards read too.
        foreach ($this->tree->visibleMenus($group, $isAdmin, $permissions) as ['menu' => $menu, 'children' => $children]) {
            $hasChild = $children->count() > 0;
            $collapseId = 'menu_' . $menu->id;
            $childActive = false;

            if ($hasChild) {
                foreach ($children as $submenu) {
                    if ($this->isWinningLink($submenu->route, $currentPath, $currentRouteName, $bestScore)) {
                        $childActive = true;
                        break;
                    }
                }

                $collapseClass = $childActive ? 'collapse show' : 'collapse';
                $parentLinkClass = 'sidebar-link';
                $ariaExpanded = $childActive ? 'true' : 'false';

                $html .= '
                <li class="sidebar-item">

                    <a class="'.$parentLinkClass.' d-flex justify-content-between align-items-center"
                        data-bs-toggle="collapse"
                        href="#'.$collapseId.'"
                        aria-expanded="'.$ariaExpanded.'" aria-controls="'.$collapseId.'">
                        <i class="material-icons material-symbols-rounded" aria-hidden="true">'.e($this->menuIcon($menu)).'</i>
                        <span class="hide-menu fw-bold">'.e($menu->name).'</span>
                        <i class="material-icons" aria-hidden="true">chevron_right</i>
                    </a>
                <ul class="'.$collapseClass.' list-unstyled ps-3" id="'.$collapseId.'">';

                foreach ($children as $submenu) {
                    $activeClass = $this->isWinningLink($submenu->route, $currentPath, $currentRouteName, $bestScore) ? ' active' : '';
                    ['href' => $href, 'target' => $target] = $this->tree->link($submenu);
                    $html .= '
                <li class="sidebar-item">
                    <a class="sidebar-link'.$activeClass.'" href="'.e($href).'" target="'.$target.'"'.($target === '_blank' ? ' rel="noopener"' : '').'>
                        <span class="hide-menu">'.e($submenu->name).'</span>
                    </a>
                </li>';
                }

                // The sub-list lives inside its group's <li>, so the nesting is announced.
                $html .= '</ul>
                </li>';
            } else {
                // No visible sub-menu: visibleMenus() only kept it because the user holds its own permission.
                $activeClass = $this->isWinningLink($menu->route, $currentPath, $currentRouteName, $bestScore) ? ' active' : '';
                ['href' => $href, 'target' => $target] = $this->tree->link($menu);
                $html .= '
                <li class="sidebar-item">
                    <a class="sidebar-link'.$activeClass.'" href="'.e($href).'" target="'.$target.'"'.($target === '_blank' ? ' rel="noopener"' : '').'>
                        <i class="material-icons material-symbols-rounded" aria-hidden="true">'.e($this->menuIcon($menu)).'</i>
                        <span class="hide-menu">'.e($menu->name).'</span>
                    </a>
                </li>';
            }
        }

        return $html ?: $this->renderNoActiveMenuMessage();
    }

    /**
     * Best (most specific) match score among every permission-visible link the
     * group will render. Returns -1 when nothing in the group matches the
     * current request. Mirrors the rendering loop's permission rules so a link
     * the user cannot see can never claim the active highlight.
     */
    protected function bestMatchScore($group, string $currentPath, ?string $currentRouteName, array $permissions, bool $isAdmin): int
    {
        $best = -1;

        foreach ($this->tree->visibleLinks($group, $isAdmin, $permissions) as $link) {
            $best = max($best, $this->routeMatcher->matchScore($link->route, $currentPath, $currentRouteName));
        }

        return $best;
    }

    /**
     * A link is highlighted only when it is the most specific match in its
     * group, so child pages keep a single Index/parent menu active.
     */
    protected function isWinningLink(?string $menuRoute, string $currentPath, ?string $currentRouteName, int $bestScore): bool
    {
        if ($bestScore < 0) {
            return false;
        }

        return $this->routeMatcher->matchScore($menuRoute, $currentPath, $currentRouteName) === $bestScore;
    }

    /**
     * Material Symbols icon for a menu row, with a neutral fallback when unset.
     */
    protected function menuIcon($menu): string
    {
        return $this->tree->icon($menu->icon ?? null);
    }

    protected function renderNoActiveMenuMessage(): string
    {
        return '<li class="sidebar-item sidebar-empty-state list-unstyled">'
            . '<div class="px-3 py-4 text-center">'
            . '<i class="material-icons material-symbols-rounded sidebar-empty-icon mb-2" aria-hidden="true">info</i>'
            . '<span class="sidebar-empty-message small fw-medium d-block">No active menu</span>'
            . '</div></li>';
    }

    protected function resolveCurrentPath(Request $request): string
    {
        if ($request->filled('current_path')) {
            return $this->routeMatcher->normalizePath($request->input('current_path'));
        }

        $referer = $request->headers->get('Referer');
        if ($referer) {
            $path = parse_url($referer, PHP_URL_PATH);

            return $this->routeMatcher->normalizePath($path ?? '');
        }

        return $this->routeMatcher->normalizePath($request->path());
    }

    public function getGroupMenus(Request $request, $group_id)
    {
        $query = Menu::query()
            ->select('id', 'name')
            ->where('group_id', $group_id)
            ->whereNull('parent_id')
            ->where('is_active', 1)
            ->orderBy('order', 'ASC');

        if ($request->filled('exclude_id')) {
            $query->where('id', '!=', (int) $request->input('exclude_id'));
        }

        $menus = $query->get();

        return response()->json([
            'success' => true,
            'menus' => $menus,
            'message' => $menus->isEmpty() ? 'No parent menus in this group' : 'Menus fetched successfully',
        ]);
    }

    public function getCategoryGroups(Request $request, $category_id)
    {
        $groups = MenuGroup::where('category_id', $category_id)->where('is_active', 1)->orderBy('order', 'ASC')->get();
        if ($groups->count() > 0) {
            return response()->json([
                'success' => true,
                'groups' => $groups,
                'message' => 'Groups fetched successfully',
            ]);
        }

        return response()->json([
            'success' => false,
            'groups' => [],
            'message' => 'No groups found',
        ]);
    }

    protected function menuVisibleToUser(?string $permissionName, array $permissions): bool
    {
        return $this->tree->menuVisibleToUser($permissionName, $permissions);
    }
}
