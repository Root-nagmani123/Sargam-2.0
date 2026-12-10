<?php

use App\Models\SidebarMenu\Menu;
use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * BRD v1.2 Feature K (K-01): "Other Nominations" in the OT's Club/ Society menu, right after
 * Nominations (Nominations · Other Nominations · Office Bearers · Explore Activities ·
 * My Society Activities).
 *
 *  Other Nominations  club-society/other-nominations  ot_club_society_other_nominations
 *
 * For OTs only (exclude_from_admin, as 000026), granted to the two roles an OT login holds
 * (Officer Trainee, Student-OT). Idempotent. down() removes the menu and the permission
 * unless something other than the OT roles holds it (PR #340 F-008).
 */
return new class extends Migration
{
    private string $route        = 'club-society/other-nominations';
    private string $name         = 'Other Nominations';
    private string $permission   = 'ot_club_society_other_nominations';
    private string $groupName    = 'Club/ Society';
    private string $categorySlug = 'communications';
    private array  $otRoles      = ['Officer Trainee', 'Student-OT'];

    public function up(): void
    {
        $category = DB::table('sidebar_categories')->where('slug', $this->categorySlug)->whereNull('deleted_at')->first();
        if (! $category) {
            return;
        }

        $groupId = DB::table('menu_groups')->where('category_id', $category->id)->where('name', $this->groupName)->whereNull('deleted_at')->value('id')
            ?? DB::table('menu_groups')->insertGetId([
                'category_id' => $category->id,
                'name'        => $this->groupName,
                'icon'        => 'groups',
                'order'       => ((int) DB::table('menu_groups')->where('category_id', $category->id)->max('order')) + 1,
                'is_active'   => 1,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

        // Right after Nominations; the admin menus in between are hidden from OTs.
        $after = DB::table('menus')->where('route', 'club-society/nominations')->value('order');

        Menu::firstOrCreate(['route' => $this->route], [
            'category_id'     => $category->id,
            'group_id'        => $groupId,
            'parent_id'       => null,
            'name'            => $this->name,
            'icon'            => 'how_to_reg',
            'permission_name' => $this->permission,
            'order'           => $after !== null ? (int) $after + 1 : ((int) Menu::where('category_id', $category->id)->max('order')) + 1,
            'is_active'       => 1,
            'target'          => '0',
        ]);

        $schema = DB::getSchemaBuilder();
        if ($schema->hasColumn('menus', 'exclude_from_admin')) {
            DB::table('menus')->where('route', $this->route)->update(['exclude_from_admin' => 1]);
        }

        if ($schema->hasTable('permissions')) {
            if (! DB::table('permissions')->where('name', $this->permission)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert(['name' => $this->permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($schema->hasTable('roles') && $schema->hasTable('role_has_permissions')) {
                $permissionId = DB::table('permissions')->where('name', $this->permission)->where('guard_name', 'web')->value('id');
                foreach (DB::table('roles')->whereIn('name', $this->otRoles)->where('guard_name', 'web')->pluck('id') as $roleId) {
                    $row = ['permission_id' => $permissionId, 'role_id' => $roleId];
                    if (! DB::table('role_has_permissions')->where($row)->exists()) {
                        DB::table('role_has_permissions')->insert($row);
                    }
                }
            }
        }

        $this->clearCaches();
    }

    public function down(): void
    {
        Menu::where('route', $this->route)->delete();

        if (DB::getSchemaBuilder()->hasTable('permissions')) {
            $permissionId = DB::table('permissions')->where('name', $this->permission)->where('guard_name', 'web')->value('id');
            if ($permissionId) {
                $otRoleIds  = DB::table('roles')->whereIn('name', $this->otRoles)->pluck('id');
                $otherGrant = DB::table('role_has_permissions')->where('permission_id', $permissionId)->whereNotIn('role_id', $otRoleIds)->exists()
                    || DB::table('model_has_permissions')->where('permission_id', $permissionId)->exists();
                if (! $otherGrant) {
                    DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
                    DB::table('permissions')->where('id', $permissionId)->delete();
                }
            }
        }

        $this->clearCaches();
    }

    private function clearCaches(): void
    {
        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
