<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setup › COE › Reports (Figma "COE Reports Sidebar"), after the existing containers:
 *
 *     └─ Reports                          (container)
 *          ├─ Reports Home                admin/coe/reports
 *          ├─ Subject-wise Breakup of Marks  admin/coe/reports/subject-breakup
 *          ├─ …                           one row per CoeReportController::REPORTS, in the sidebar's order
 *          └─ Duty Pay Settings           admin/coe/reports/duty-pay-settings
 *
 * One permission, coe_reports, for the container and every page (the routes check it). No role
 * is granted it: Super Admin passes, others get it through Roles & Permissions.
 * Idempotent, same pattern as 2026_11_03_000002_add_coe_result_and_document_menus.php.
 */
return new class extends Migration
{
    private const CATEGORY_SLUG = 'setup';

    private const GROUP_NAME = 'COE';

    private const CONTAINER = 'Reports';

    private const PERMISSION = 'coe_reports';

    /** [name, route, icon] in sidebar order (written out: a migration must not follow later code). */
    private function children(): array
    {
        return [
            ['Reports Home', 'admin/coe/reports', 'home'],
            ['Subject-wise Breakup of Marks', 'admin/coe/reports/subject-breakup', 'description'],
            ['Final Marks Tabulation', 'admin/coe/reports/final-tabulation', 'description'],
            ['Final Marksheet', 'admin/coe/reports/final-marksheet', 'description'],
            ["Director's Assessment Marks", 'admin/coe/reports/director-assessment', 'description'],
            ['Re-examination Tabulation', 'admin/coe/reports/reexam-tabulation', 'description'],
            ['Awards & Medals', 'admin/coe/reports/awards-medals', 'description'],
            ['Honorarium (Invigilation)', 'admin/coe/reports/honorarium', 'description'],
            ['Invigilation Duty Report', 'admin/coe/reports/invigilation-duty', 'description'],
            ['Inter se Seniority', 'admin/coe/reports/inter-se-seniority', 'description'],
            ['Duty Pay Settings', 'admin/coe/reports/duty-pay-settings', 'description'],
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
                    'icon' => 'analytics',
                    'permission_name' => self::PERMISSION,
                    'order' => (int) DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')->max('order') + 1,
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
