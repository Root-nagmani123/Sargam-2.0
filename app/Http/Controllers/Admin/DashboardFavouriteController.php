<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SidebarMenu\SidebarMenuTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Stars and unstars a sidebar menu as one of the login's dashboard favourites. A menu can be
 * added only while the login's sidebar shows it; removing is always allowed. Answers with the
 * re-rendered Favourites strip, so the page and the server never disagree on what is in it.
 */
class DashboardFavouriteController extends Controller
{
    public function store(Request $request, SidebarMenuTree $tree): JsonResponse
    {
        $data = $request->validate([
            'menu_id' => ['required', 'integer', 'min:1'],
            'favourite' => ['required', 'boolean'],
        ]);
        $userId = (int) Auth::id();
        $menuId = (int) $data['menu_id'];
        $rows = DB::table('user_favourite_menus')->where('user_id', $userId);

        if ($data['favourite']) {
            abort_unless($tree->isFavouritable($menuId), 422, 'This menu cannot be added to your favourites.');
            $already = (clone $rows)->where('menu_id', $menuId)->exists();
            abort_if(! $already && (clone $rows)->count() >= SidebarMenuTree::MAX_FAVOURITES, 422,
                'You can keep up to '.SidebarMenuTree::MAX_FAVOURITES.' favourites. Remove one to add another.');
            DB::table('user_favourite_menus')->insertOrIgnore([
                'user_id' => $userId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            (clone $rows)->where('menu_id', $menuId)->delete();
        }

        return response()->json([
            'favourite' => (bool) $data['favourite'],
            'html' => view('admin.dashboard.partials.favourites', ['favourites' => $tree->favourites($userId)])->render(),
        ]);
    }
}
