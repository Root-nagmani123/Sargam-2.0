<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sidebar entry for the OMR module (Sargam-2.0/omr):
 *
 *     OMR Evaluation   admin/coe/omr   coe_omr_evaluation   roles COE, Super Admin
 *
 * Placed next to Result Entry (Faculty) (its container, whatever it is called on this database),
 * else at the top level of the group holding the COE screens. A route already on the sidebar is
 * left where it is and only gets its permission. The route itself checks the same permission.
 */
return new class extends Migration
{
    private const NAME = 'OMR Evaluation';
    private const ROUTE = 'admin/coe/omr';
    private const ICON = 'fact_check';
    private const PERMISSION = 'coe_omr_evaluation';
    /** Super Admin passes every menu anyway; it is listed so the grant shows on Roles & Permissions. */
    private const ROLES = ['COE', 'Super Admin'];
    private const ANCHOR_ROUTE = 'admin/coe/faculty-result-entry';

    public function up(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

            $existing = $this->live(DB::table('menus'), 'menus')->where('route', self::ROUTE)->value('id');
            if ($existing) {
                DB::table('menus')->where('id', $existing)->update(['permission_name' => self::PERMISSION, 'updated_at' => $now]);
            } else {
                $anchor = $this->live(DB::table('menus'), 'menus')->where('route', self::ANCHOR_ROUTE)
                    ->first(['category_id', 'group_id', 'parent_id', 'order']);
                $anchor ??= $this->live(DB::table('menus'), 'menus')->where('route', 'like', 'admin/coe/%')
                    ->whereNotNull('group_id')->orderBy('id')->first(['category_id', 'group_id', 'parent_id', 'order']);
                if ($anchor === null) {
                    throw new RuntimeException('No COE screen on the sidebar — cannot place OMR Evaluation.');
                }

                DB::table('menus')->insert($this->menuColumns([
                    'category_id' => $anchor->category_id,
                    'group_id' => $anchor->group_id,
                    'parent_id' => $anchor->parent_id ? (int) $anchor->parent_id : null,
                    'name' => self::NAME,
                    'route' => self::ROUTE,
                    'icon' => self::ICON,
                    'permission_name' => self::PERMISSION,
                    'order' => (int) $anchor->order + 1,
                    'is_active' => 1,
                    'is_container' => 0,
                    'target' => '0',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }

            foreach (self::ROLES as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role && ! $role->hasPermissionTo(self::PERMISSION)) {
                    $role->givePermissionTo(self::PERMISSION);
                }
            }
        });

        $this->clearCaches();
    }

    /** Removes the menu and its permission. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::table('menus')->where('route', self::ROUTE)->delete();

            $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        });

        $this->clearCaches();
    }

    /** Not soft-deleted, on tables that have deleted_at. */
    private function live(Builder $query, string $table): Builder
    {
        return Schema::hasColumn($table, 'deleted_at') ? $query->whereNull('deleted_at') : $query;
    }

    /** Only the columns the menus table has on this database. */
    private function menuColumns(array $row): array
    {
        static $columns;
        $columns ??= array_flip(Schema::getColumnListing('menus'));

        return array_intersect_key($row, $columns);
    }

    private function clearCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
