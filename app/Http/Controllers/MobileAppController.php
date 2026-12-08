<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\SidebarMenu\MenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The Android app's own screens (docs/mobile-app.md): its login page and the app
 * shell (Modules, Alerts, Profile), plus the data the shell reads. Home is the web
 * dashboard (UserController::dashboard), shown with the app's bars.
 *
 * Nothing here signs anyone in or grants anything: the login form posts to the
 * web's LoginController::authenticate(), the data comes from the same services the
 * web pages use (permission-filtered for the signed-in user), and every page the
 * shell opens is an existing route with its own checks.
 */
class MobileAppController extends Controller
{
    public function login(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        // After sign-in, back to the page that asked for it, else Home (the web dashboard).
        if (! $request->session()->has('url.intended')) {
            $request->session()->put('url.intended', route('admin.dashboard'));
        }

        return view('app.login');
    }

    public function shell()
    {
        return view('app.shell');
    }

    /** The menus the user may open, by header module and group (MenuService::getAppMenus()). */
    public function modules(MenuService $menus): JsonResponse
    {
        $item = fn ($menu, $url) => [
            'name' => $menu->name,
            'icon' => $menu->icon ?: null,
            'url' => $url,
            'external' => $menu->target === '_blank',
        ];

        $tree = $menus->getAppMenus()->map(fn ($category) => [
            'name' => $category->name,
            'slug' => $category->slug,
            'groups' => $category->groups->map(fn ($group) => [
                'name' => $group->name,
                'icon' => $group->icon ?: null,
                'menus' => $group->menus->map(fn ($menu) => $item($menu, $menu->url) + [
                    'children' => $menu->children->map(fn ($child) => $item($child, $menus->menuUrl($child)))->values(),
                ])->values(),
            ])->values(),
        ])->values();

        return response()->json(['modules' => $tree])->header('Cache-Control', 'no-store, private');
    }

    /** The signed-in user's bell notifications, newest first (the same rows as the web bell). */
    public function notifications(NotificationService $notifications): JsonResponse
    {
        $userId = (int) (Auth::user()->user_id ?? 0);
        // As the web bell (NotificationController::notificationListContext): Admin sees the last 10 days.
        $days = hasRole('Admin') ? 10 : null;

        $items = $notifications->getNotifications($userId, 50, false, $days)->map(fn ($n) => [
            'id' => $n->pk,
            'title' => $n->title,
            'message' => $n->message,
            'type' => $n->type,
            'module' => $n->module_name,
            'is_read' => (bool) $n->is_read,
            'created_at' => optional($n->created_at)->toIso8601String(),
            'when' => optional($n->created_at)->diffForHumans(),
        ])->values();

        return response()->json([
            'unread' => $notifications->getUnreadCount($userId, $days),
            'items' => $items,
        ])->header('Cache-Control', 'no-store, private');
    }
}
