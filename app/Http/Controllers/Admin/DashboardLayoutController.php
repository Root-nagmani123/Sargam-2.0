<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardCard;
use App\Services\SidebarMenu\SidebarMenuTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Customise on the dashboard: a login reorders and hides the cards, panels and module cards it
 * has on one module's dashboard. Only keys it has there are kept: the cards assigned to its roles
 * on that module, and the module cards its sidebar gives it there (SidebarMenuTree). So a layout
 * can hide or reorder what the login already sees, never add to it.
 */
class DashboardLayoutController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'integer'],
            'order' => ['present', 'array', 'max:200'],
            'order.*' => ['string', 'max:100', 'distinct'],
            'hidden' => ['present', 'array', 'max:200'],
            'hidden.*' => ['string', 'max:100', 'distinct'],
        ]);
        $module = $this->module($data['category']);
        $assigned = array_merge(
            DashboardCard::assignedTo($this->roleIds(), $module->id)->pluck('key')->all(),
            app(SidebarMenuTree::class)->moduleCards($module)->pluck('key')->all()
        );
        $keep = fn (array $keys) => array_values(array_intersect($keys, $assigned));

        // One atomic INSERT ... ON DUPLICATE KEY UPDATE on the (user_id, sidebar_category_id) unique
        // key: two saves racing on a login's first layout no longer collide into a 500 (PR #356 F-005).
        DB::table('user_dashboard_layouts')->upsert([
            'user_id' => (int) Auth::id(),
            'sidebar_category_id' => $module->id,
            'card_order' => json_encode($keep($data['order'])),
            'hidden_cards' => json_encode($keep($data['hidden'])),
            'created_at' => now(),
            'updated_at' => now(),
        ], ['user_id', 'sidebar_category_id'], ['card_order', 'hidden_cards', 'updated_at']);

        return response()->json(['message' => 'Dashboard layout saved.']);
    }

    /** Reset to default: drop the login's layout for the module. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['required', 'integer']]);
        DB::table('user_dashboard_layouts')
            ->where('user_id', (int) Auth::id())
            ->where('sidebar_category_id', $this->module($data['category'])->id)
            ->delete();

        return response()->json(['message' => 'Dashboard layout reset.']);
    }

    private function module(int $id)
    {
        return DashboardCard::liveModule($id) ?? abort(422, 'Unknown dashboard.');
    }

    private function roleIds(): array
    {
        return (Auth::user()->roles ?? collect())->pluck('id')->all();
    }
}
