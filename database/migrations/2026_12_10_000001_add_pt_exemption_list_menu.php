<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'pt_exemption_list';

    private const ROUTE = 'admin/pt-exemption-list';

    /**
     * Sidebar entry for "PT Exemption List" — a child of Leave Managment, next to
     * PT Exemption Master, Stationed Leave Master and Apply Leave on Behalf of OT.
     *
     * Super Admin only: the sidebar shows every menu to Super Admin, so the
     * permission is created but granted to no role. To open the page to another
     * role later, grant it this menu on the roles screen.
     */
    public function up(): void
    {
        $now = now();

        if (! DB::table('permissions')->where('name', self::PERMISSION)->exists()) {
            DB::table('permissions')->insert([
                'name' => self::PERMISSION,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (DB::table('menus')->where('route', self::ROUTE)->exists()) {
            return;
        }

        $parent = DB::table('menus')
            ->where('route', 'leave-managment')
            ->first(['id', 'group_id', 'category_id']);

        if (! $parent) {
            return;
        }

        $maxOrder = (int) DB::table('menus')->where('parent_id', $parent->id)->max('order');

        DB::table('menus')->insert([
            'category_id' => $parent->category_id,
            'group_id' => $parent->group_id,
            'parent_id' => $parent->id,
            'name' => 'PT Exemption List',
            'route' => self::ROUTE,
            'icon' => 'list_alt',
            'permission_name' => self::PERMISSION,
            'order' => $maxOrder + 1,
            'is_active' => 1,
            'target' => '0',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Forward-fix only, like 2026_09_17_000002_add_leave_on_behalf_menu: up()
     * leaves alone any row that already exists, so down() cannot tell a row this
     * migration created from one an administrator made. Remove the menu row and
     * the permission by hand if they must go.
     */
    public function down(): void
    {
        //
    }
};
