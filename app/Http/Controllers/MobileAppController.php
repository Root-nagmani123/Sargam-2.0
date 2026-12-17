<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\SidebarMenu\MenuService;
use App\Support\DeviceSessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

    /**
     * The session's CSRF token, for a page the app kept open while its session ended: the
     * remembered sign-in starts a new session with a new token, so the page's next form or
     * AJAX post would fail with 419 Page Expired (public/js/app-native.js, on resume).
     * Same-origin only: no CORS for this path, so another site cannot read it.
     */
    public function csrf(Request $request): JsonResponse
    {
        return response()->json(['token' => $request->session()->token()])->header('Cache-Control', 'no-store, private');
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

    /**
     * This phone's push token (Firebase Cloud Messaging, App\Services\PushService), kept on
     * the phone's remembered sign-in: deleting that row (sign-out, password change) ends its pushes.
     */
    public function pushToken(Request $request): JsonResponse
    {
        // Not "token": Authenticate reads a token field as a Moodle sign-in and signs the user out.
        $token = $request->validate([
            'push_token' => ['required', 'string', 'between:20,255', 'regex:/^[A-Za-z0-9_:\-]+$/'],
        ])['push_token'];

        $guard = Auth::guard();
        $remember = $guard instanceof DeviceSessionGuard ? $guard->currentRememberToken() : null;
        if ($remember === null) {
            // Only app sign-ins are remembered (LoginController): a browser gets no pushes.
            return response()->json(['registered' => false], 409);
        }

        DB::transaction(function () use ($token, $remember) {
            // A token belongs to one phone: whoever signed in there before no longer gets its pushes.
            DB::table(DeviceSessionGuard::TABLE)->where('push_token', $token)->update(['push_token' => null]);
            DB::table(DeviceSessionGuard::TABLE)->where('token', DeviceSessionGuard::hashToken($remember))->update(['push_token' => $token]);
        });

        return response()->json(['registered' => true]);
    }
}
