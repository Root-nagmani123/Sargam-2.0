<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Setup › COE › Medal & Prize Management › Award Master (Settings)   admin/coe/medal-prize/award-master
 *
 * Last child of the container made by 2026_12_23_000002_add_coe_medal_prize_menus, permission
 * coe_medal_prize (made there; the route checks it). Idempotent.
 */
return new class extends Migration
{
    private const CONTAINER = 'Medal & Prize Management';

    private const NAME = 'Award Master (Settings)';

    private const ROUTE = 'admin/coe/medal-prize/award-master';

    public function up(): void
    {
        if (DB::table('menus')->where('route', self::ROUTE)->whereNull('deleted_at')->exists()) {
            return;
        }

        $container = DB::table('menus')
            ->where('name', self::CONTAINER)->whereNull('parent_id')->where('is_container', 1)->whereNull('deleted_at')
            ->first();
        if (! $container) {
            throw new RuntimeException('Menu "'.self::CONTAINER.'" not found — run 2026_12_23_000002_add_coe_medal_prize_menus first.');
        }

        $now = now();
        DB::table('menus')->insert([
            'category_id' => $container->category_id,
            'group_id' => $container->group_id,
            'parent_id' => $container->id,
            'name' => self::NAME,
            'route' => self::ROUTE,
            'icon' => 'settings',
            'permission_name' => 'coe_medal_prize',
            'order' => (int) DB::table('menus')->where('parent_id', $container->id)->max('order') + 1,
            'is_active' => 1,
            'is_container' => 0,
            'target' => '0',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->clearCaches();
    }

    public function down(): void
    {
        DB::table('menus')->where('route', self::ROUTE)->delete();
        $this->clearCaches();
    }

    private function clearCaches(): void
    {
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
