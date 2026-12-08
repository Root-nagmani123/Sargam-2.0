<?php

use App\Models\SidebarMenu\Menu;
use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Club/ Society Election, BRD Addendum v1.1 Feature E (E-01, E-20): three menus under
 * Communications -> Club/ Society.
 *
 *  Explore Activities     club-society/activities     ot_club_society_activities     every OT
 *  My Society Activities  club-society/my-activities  ot_club_society_my_activities  society office bearers
 *  Society Activities     master/society-activities   society_activities             Super Admin
 *
 * The two OT menus are for OTs only (exclude_from_admin, as 000026). Explore is granted
 * to the two roles an OT login holds (Officer Trainee, Student-OT). My Society Activities
 * is granted to no role: SocietyActivityService::syncOfficeBearerAccess() gives it, per
 * user, to the OTs who are office bearers of the Mess or a Society now (BR-E0), and is
 * run here and after every publish or change of appointments, so the menu appears and
 * disappears with the appointment.
 *
 * Idempotent. down() removes the menus and any permission nothing else holds; grants an
 * administrator may since have made are kept (PR #340 F-008).
 */
return new class extends Migration
{
    private string $groupName    = 'Club/ Society';
    private string $categorySlug = 'communications';
    private array  $otRoles      = ['Officer Trainee', 'Student-OT'];

    /** route => [name, permission, icon, for OTs only, granted to the OT roles] */
    private array $menus = [
        'club-society/activities'    => ['Explore Activities', 'ot_club_society_activities', 'explore', true, true],
        'club-society/my-activities' => ['My Society Activities', 'ot_club_society_my_activities', 'event_note', true, false],
        'master/society-activities'  => ['Society Activities', 'society_activities', 'event_note', false, false],
    ];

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

        $hasExclude = DB::getSchemaBuilder()->hasColumn('menus', 'exclude_from_admin');
        $schema     = DB::getSchemaBuilder();

        foreach ($this->menus as $route => [$name, $permission, $icon, $otOnly, $grant]) {
            Menu::firstOrCreate(['route' => $route], [
                'category_id'     => $category->id,
                'group_id'        => $groupId,
                'parent_id'       => null,
                'name'            => $name,
                'icon'            => $icon,
                'permission_name' => $permission,
                'order'           => ((int) Menu::where('category_id', $category->id)->max('order')) + 1,
                'is_active'       => 1,
                'target'          => '0',
            ]);
            if ($otOnly && $hasExclude) {
                DB::table('menus')->where('route', $route)->update(['exclude_from_admin' => 1]);
            }

            if (! $schema->hasTable('permissions')) {
                continue;
            }
            if (! DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }

            if ($grant && $schema->hasTable('roles') && $schema->hasTable('role_has_permissions')) {
                $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
                foreach (DB::table('roles')->whereIn('name', $this->otRoles)->where('guard_name', 'web')->pluck('id') as $roleId) {
                    $row = ['permission_id' => $permissionId, 'role_id' => $roleId];
                    if (! DB::table('role_has_permissions')->where($row)->exists()) {
                        DB::table('role_has_permissions')->insert($row);
                    }
                }
            }
        }

        \App\Services\ClubSociety\SocietyActivityService::syncOfficeBearerAccess();
        $this->clearCaches();
    }

    public function down(): void
    {
        foreach ($this->menus as $route => [$name, $permission, , , $grant]) {
            Menu::where('route', $route)->delete();

            if (! DB::getSchemaBuilder()->hasTable('permissions')) {
                continue;
            }
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
            if (! $permissionId) {
                continue;
            }
            $otRoleIds = DB::table('roles')->whereIn('name', $this->otRoles)->pluck('id');
            $otherGrant = DB::table('role_has_permissions')->where('permission_id', $permissionId)
                ->when($grant, fn ($q) => $q->whereNotIn('role_id', $otRoleIds))->exists()
                || DB::table('model_has_permissions')->where('permission_id', $permissionId)->exists();
            if (! $otherGrant) {
                DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
                DB::table('permissions')->where('id', $permissionId)->delete();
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
