<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setup › COE › Duty Pay (Figma "COE Duty Pay"), right after the Reports container:
 *
 *     └─ Duty Pay                         (container)
 *          ├─ Duty Pay Settings           admin/coe/duty-pay/settings
 *          ├─ Invigilation Duty Report    admin/coe/duty-pay/invigilation-duty
 *          └─ Honorarium Report           admin/coe/duty-pay/honorarium
 *
 * One permission, coe_duty_pay, for the container and its pages (the routes check it). No role is
 * granted it: Super Admin passes, others get it through Roles & Permissions. The same three pages
 * under Reports (2026_12_21_000003) are left alone, to be removed later.
 * Idempotent, same pattern as 2026_12_21_000003_add_coe_reports_menus.php.
 */
return new class extends Migration
{
    private const CATEGORY_SLUG = 'setup';

    private const GROUP_NAME = 'COE';

    private const CONTAINER = 'Duty Pay';

    private const AFTER = 'Reports';

    private const PERMISSION = 'coe_duty_pay';

    /** [name, route, icon] in sidebar order. */
    private function children(): array
    {
        return [
            ['Duty Pay Settings', 'admin/coe/duty-pay/settings', 'settings'],
            ['Invigilation Duty Report', 'admin/coe/duty-pay/invigilation-duty', 'description'],
            ['Honorarium Report', 'admin/coe/duty-pay/honorarium', 'description'],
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

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        DB::transaction(function () use ($categoryId, $groupId, $now) {
            $top = fn () => DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')->whereNull('deleted_at');

            $containerId = $top()->where('name', self::CONTAINER)->value('id');
            if (! $containerId) {
                // Right after Reports (the containers below it move down one); last when Reports is missing.
                $after = $top()->where('name', self::AFTER)->value('order');
                if ($after !== null) {
                    $order = (int) $after + 1;
                    $top()->where('order', '>=', $order)->increment('order');
                } else {
                    $order = (int) $top()->max('order') + 1;
                }

                $containerId = DB::table('menus')->insertGetId([
                    'category_id' => $categoryId,
                    'group_id' => $groupId,
                    'parent_id' => null,
                    'name' => self::CONTAINER,
                    'route' => null,
                    'icon' => 'currency_rupee',
                    'permission_name' => self::PERMISSION,
                    'order' => $order,
                    'is_active' => 1,
                    'is_container' => 1,
                    'target' => '0',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($this->children() as $i => [$name, $route, $icon]) {
                if (DB::table('menus')->where('route', $route)->whereNull('deleted_at')->exists()) {
                    continue;
                }

                DB::table('menus')->insert([
                    'category_id' => $categoryId,
                    'group_id' => $groupId,
                    'parent_id' => $containerId,
                    'name' => $name,
                    'route' => $route,
                    'icon' => $icon,
                    'permission_name' => self::PERMISSION,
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

            $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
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
