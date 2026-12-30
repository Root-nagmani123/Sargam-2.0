<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Setup › COE › Reports: "Final Marks Tabulation" reads "Final Marks Tabulation (Component Wise)" in
 * the sidebar (Figma 4331:44249). The page's own title stays. A name changed by hand is left alone.
 */
return new class extends Migration
{
    private const ROUTE = 'admin/coe/reports/final-tabulation';

    private const OLD = 'Final Marks Tabulation';

    private const NEW = 'Final Marks Tabulation (Component Wise)';

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD);
    }

    private function rename(string $from, string $to): void
    {
        DB::table('menus')->where('route', self::ROUTE)->where('name', $from)->update(['name' => $to, 'updated_at' => now()]);
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
