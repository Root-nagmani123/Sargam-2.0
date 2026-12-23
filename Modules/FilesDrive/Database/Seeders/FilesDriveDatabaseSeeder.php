<?php

namespace Modules\FilesDrive\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class FilesDriveDatabaseSeeder extends Seeder
{
    /**
     * Every permission the module's routes check. A missing row denies everyone, so run this
     * once per environment. Creates rows only, grants nothing; safe to run again.
     */
    const PERMISSIONS = [
        'file-drive.view_files',
        'file-drive.upload_files',
        'file-drive.manage_files',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
