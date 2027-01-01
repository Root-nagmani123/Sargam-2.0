<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Club/ Society Election, BRD Addendum v1.1 CR-03 (G-01): the sidebar item "Nomination
 * Randomisation" (000021) is now "Club and Society Result Drive". The route and the
 * permission `nomination_randomisation` stay as they are.
 *
 * Renames only the row 000021 created, and only while it still has the old name, so a
 * name an administrator set at /sidebar/menus is kept. Idempotent.
 */
return new class extends Migration
{
    private string $route   = 'master/nomination-randomisation';
    private string $oldName = 'Nomination Randomisation';
    private string $newName = 'Club and Society Result Drive';

    public function up(): void
    {
        $this->rename($this->oldName, $this->newName);
    }

    public function down(): void
    {
        $this->rename($this->newName, $this->oldName);
    }

    private function rename(string $from, string $to): void
    {
        if (! DB::getSchemaBuilder()->hasTable('menus')) {
            return;
        }

        DB::table('menus')->where('route', $this->route)->where('name', $from)->update(['name' => $to, 'updated_at' => now()]);

        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
