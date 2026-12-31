<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setup › COE › Reports: removes Honorarium (Invigilation), Invigilation Duty Report and Duty Pay Settings,
 * the design copies 2026_12_21_000003 added. They live in Setup › COE › Duty Pay (2026_12_30_000002,
 * CoeDutyPayController); their pages under Reports are gone (CoeReportController::REPORTS).
 * Idempotent: removes only those three rows, if present. Down puts them back under Reports, but their
 * pages no longer exist, so it is only for a full rollback of the code too.
 */
return new class extends Migration
{
    /** [name, route] as 2026_12_21_000003 made them, with their old order. */
    private const ROWS = [
        8 => ['Honorarium (Invigilation)', 'admin/coe/reports/honorarium'],
        9 => ['Invigilation Duty Report', 'admin/coe/reports/invigilation-duty'],
        11 => ['Duty Pay Settings', 'admin/coe/reports/duty-pay-settings'],
    ];

    public function up(): void
    {
        DB::table('menus')->whereIn('route', array_column(self::ROWS, 1))->delete();
        $this->clearCaches();
    }

    public function down(): void
    {
        // The Reports container these rows sat in: parent of the other Reports pages.
        $parent = DB::table('menus')->where('route', 'admin/coe/reports')->whereNull('deleted_at')->value('parent_id');
        $container = $parent ? DB::table('menus')->where('id', $parent)->first() : null;
        if (! $container) {
            return;
        }
        $now = now();
        foreach (self::ROWS as $order => [$name, $route]) {
            if (! DB::table('menus')->where('route', $route)->whereNull('deleted_at')->exists()) {
                DB::table('menus')->insert([
                    'category_id' => $container->category_id, 'group_id' => $container->group_id, 'parent_id' => $container->id,
                    'name' => $name, 'route' => $route, 'icon' => 'description', 'permission_name' => 'coe_reports',
                    'order' => $order, 'is_active' => 1, 'is_container' => 0, 'target' => '0',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        $this->clearCaches();
    }

    private function clearCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
