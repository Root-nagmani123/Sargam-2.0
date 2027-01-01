<?php

namespace Modules\OtsMessMenu\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class OtsMessMenuDatabaseSeeder extends Seeder
{
    /**
     * Every permission the module's routes check. A missing row denies everyone, so run this
     * once per environment. Creates rows only, grants nothing; safe to run again.
     */
    const PERMISSIONS = [
        'mess-menu.manage_daily_menus',
        'mess-menu.view_daily_menus',
        'mess-menu.view_all_daily_menus',
        'mess-menu.view_feedback',
        'mess-menu.view_recipe_report',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
