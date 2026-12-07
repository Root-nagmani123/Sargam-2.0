<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Club/ Society Election: the two OT panel menus (Nominations, 000018; Office Bearers,
 * 000025) are for OTs only.
 *
 * - exclude_from_admin = 1: the sidebar shows an administrator every menu that is not
 *   excluded, and both screens refuse anyone who is not an OT, so a Super Admin saw two
 *   menu items that led to a refusal.
 * - Grant both permissions to the two roles an OT login can hold, the ones
 *   isOfficerTraineeUser() accepts: Officer Trainee, which OT accounts carry in
 *   model_has_roles (2,676 of 2,891 OT logins on the development copy), and Student-OT,
 *   which the other OT menus are granted to. The sidebar and EnsureMenuPermission read
 *   the user's database roles, not the session one, so without the Officer Trainee grant
 *   no OT sees these menus or opens the screens.
 *
 * Idempotent. down() restores the menu flag but keeps the grants: by then a grant may
 * be one an administrator made, and revoking it would remove access this migration
 * cannot tell it gave (the rule of the menu migrations, PR #340 F-008).
 */
return new class extends Migration
{
    private array $routes      = ['club-society/nominations', 'club-society/office-bearers'];
    private array $permissions = ['ot_club_society_nominations', 'ot_club_society_office_bearers'];
    private array $roles       = ['Officer Trainee', 'Student-OT'];

    public function up(): void
    {
        DB::table('menus')->whereIn('route', $this->routes)->update(['exclude_from_admin' => 1]);

        $schema = DB::getSchemaBuilder();
        if ($schema->hasTable('roles') && $schema->hasTable('permissions') && $schema->hasTable('role_has_permissions')) {
            $roleIds = DB::table('roles')->whereIn('name', $this->roles)->where('guard_name', 'web')->pluck('id');
            $ids     = DB::table('permissions')->whereIn('name', $this->permissions)->where('guard_name', 'web')->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($ids as $permissionId) {
                    $grant = ['permission_id' => $permissionId, 'role_id' => $roleId];
                    if (! DB::table('role_has_permissions')->where($grant)->exists()) {
                        DB::table('role_has_permissions')->insert($grant);
                    }
                }
            }
        }

        $this->clearCaches();
    }

    public function down(): void
    {
        DB::table('menus')->whereIn('route', $this->routes)->update(['exclude_from_admin' => 0]);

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
