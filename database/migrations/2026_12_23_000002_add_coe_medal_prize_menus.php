<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setup › COE › Medal & Prize Management (Figma "COE Sidebar · Medal & Prize" and
 * "Section Sidebar · Medal & Prize (TI / CRS)"), after the existing containers:
 *
 *     └─ Medal & Prize Management          (container, coe_medal_prize)
 *          ├─ Award Drives                 admin/coe/medal-prize/award-drives      coe_medal_prize
 *          ├─ Section Nominations          admin/coe/medal-prize/nominations       coe_section_nominations
 *          ├─ Published Lists              admin/coe/medal-prize/published-lists   coe_section_nominations
 *          └─ Prize Winners List           admin/coe/medal-prize/prize-winners     coe_medal_prize
 *
 * coe_medal_prize = COE; coe_section_nominations = Training Induction and CRS (the routes also let a
 * coe_medal_prize holder in). The container shows when any child does. No role is granted either:
 * Super Admin passes, others get them through Roles & Permissions. Figma's "Award Master (Settings)"
 * has no screen yet, so no row. Idempotent, same pattern as 2026_12_21_000003_add_coe_reports_menus.php.
 */
return new class extends Migration
{
    private const CATEGORY_SLUG = 'setup';

    private const GROUP_NAME = 'COE';

    private const CONTAINER = 'Medal & Prize Management';

    private const PERMISSIONS = ['coe_medal_prize', 'coe_section_nominations'];

    /** [name, route, permission] in sidebar order (written out: a migration must not follow later code). */
    private function children(): array
    {
        return [
            ['Award Drives', 'admin/coe/medal-prize/award-drives', 'coe_medal_prize'],
            ['Section Nominations', 'admin/coe/medal-prize/nominations', 'coe_section_nominations'],
            ['Published Lists', 'admin/coe/medal-prize/published-lists', 'coe_section_nominations'],
            ['Prize Winners List', 'admin/coe/medal-prize/prize-winners', 'coe_medal_prize'],
        ];
    }

    public function up(): void
    {
        $now = now();

        $categoryId = DB::table('sidebar_categories')
            ->where('slug', self::CATEGORY_SLUG)->whereNull('deleted_at')->value('id');
        if (! $categoryId) {
            throw new RuntimeException('Sidebar category "'.self::CATEGORY_SLUG.'" not found.');
        }

        $groupId = DB::table('menu_groups')
            ->where('category_id', $categoryId)->where('name', self::GROUP_NAME)->whereNull('deleted_at')
            ->value('id');
        if (! $groupId) {
            throw new RuntimeException('Menu group "'.self::GROUP_NAME.'" not found — run the COE sidebar migration first.');
        }

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        DB::transaction(function () use ($categoryId, $groupId, $now) {
            $containerId = DB::table('menus')
                ->where('group_id', $groupId)->whereNull('parent_id')->where('name', self::CONTAINER)->whereNull('deleted_at')
                ->value('id');
            if (! $containerId) {
                $containerId = DB::table('menus')->insertGetId([
                    'category_id' => $categoryId,
                    'group_id' => $groupId,
                    'parent_id' => null,
                    'name' => self::CONTAINER,
                    'route' => null,
                    'icon' => 'military_tech',
                    'permission_name' => self::PERMISSIONS[0],
                    'order' => (int) DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')->max('order') + 1,
                    'is_active' => 1,
                    'is_container' => 1,
                    'target' => '0',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($this->children() as $i => [$name, $route, $permission]) {
                if (DB::table('menus')->where('route', $route)->whereNull('deleted_at')->exists()) {
                    continue;
                }

                DB::table('menus')->insert([
                    'category_id' => $categoryId,
                    'group_id' => $groupId,
                    'parent_id' => $containerId,
                    'name' => $name,
                    'route' => $route,
                    'icon' => 'description',
                    'permission_name' => $permission,
                    'order' => $i + 1,
                    'is_active' => 1,
                    'is_container' => 0,
                    'target' => '0',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $this->clearCaches();
    }

    public function down(): void
    {
        $categoryId = DB::table('sidebar_categories')->where('slug', self::CATEGORY_SLUG)->value('id');
        $groupId = DB::table('menu_groups')
            ->where('category_id', $categoryId)->where('name', self::GROUP_NAME)
            ->value('id');

        DB::transaction(function () use ($groupId) {
            DB::table('menus')->whereIn('route', array_column($this->children(), 1))->delete();
            if ($groupId) {
                DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')
                    ->where('name', self::CONTAINER)->delete();
            }

            foreach (self::PERMISSIONS as $permission) {
                $id = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
                if ($id) {
                    DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('permissions')->where('id', $id)->delete();
                }
            }
        });

        $this->clearCaches();
    }

    private function clearCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
