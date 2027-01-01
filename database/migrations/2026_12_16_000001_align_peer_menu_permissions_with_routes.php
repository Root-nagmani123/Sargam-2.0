<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Makes each Peer Evaluation menu carry the permission its routes check.
 *
 * The menu migrations used firstOrCreate on `route`, so where a menu row already
 * existed (made by hand, permission_name derived from its title) it kept that
 * name. Roles ticked on /roles then hold the menu's permission and see the link,
 * but the route is gated on a different one and answers 403.
 *
 * For each peer menu whose permission_name differs from its route's, every role
 * and user holding the old permission is also given the route's permission, and
 * the menu is pointed at it. The old permission row is left in place. Idempotent.
 */
return new class extends Migration
{
    /** menus.route => the permission its routes are gated on (routes/fc_route.php). */
    private array $routePermissions = [
        'admin/peer-evaluation' => 'peer_evaluation_admin',
        'admin/peer/events' => 'peer_manage_events',
        'admin/peer/reflection-fields' => 'peer_manage_reflection_fields',
        'admin/peer/reports' => 'peer_evaluation_reports',
        'admin/peer/columns' => 'peer_evaluation_columns',
        'peer/my-groups' => 'my_peer_evaluation',
    ];

    public function up(): void
    {
        $schema = DB::getSchemaBuilder();

        if (! $schema->hasTable('menus') || ! $schema->hasTable('permissions')) {
            return;
        }

        foreach ($this->routePermissions as $route => $permissionName) {
            $menus = DB::table('menus')->whereIn('route', [$route, '/'.$route])->get(['id', 'permission_name']);

            foreach ($menus as $menu) {
                if ($menu->permission_name === $permissionName) {
                    continue;
                }

                $newId = $this->permissionId($permissionName);
                $oldId = $menu->permission_name
                    ? DB::table('permissions')->where('name', $menu->permission_name)->where('guard_name', 'web')->value('id')
                    : null;

                if ($oldId) {
                    foreach (DB::table('role_has_permissions')->where('permission_id', $oldId)->pluck('role_id') as $roleId) {
                        DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $newId, 'role_id' => $roleId]);
                    }

                    foreach (DB::table('model_has_permissions')->where('permission_id', $oldId)->get() as $row) {
                        DB::table('model_has_permissions')->insertOrIgnore([
                            'permission_id' => $newId,
                            'model_type' => $row->model_type,
                            'model_id' => $row->model_id,
                        ]);
                    }
                }

                DB::table('menus')->where('id', $menu->id)->update(['permission_name' => $permissionName]);
            }
        }

        // Raw writes flush neither Spatie's permission map nor the sidebar caches.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }

    /**
     * No-op: the menus' previous permission names are not recorded, and the
     * copied grants may since have been made by hand as well.
     */
    public function down(): void
    {
    }

    /** Exists-check + insert, so a pre-existing row keeps its created_at. */
    private function permissionId(string $name): int
    {
        $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        return (int) ($id ?: DB::table('permissions')->insertGetId([
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }
};
