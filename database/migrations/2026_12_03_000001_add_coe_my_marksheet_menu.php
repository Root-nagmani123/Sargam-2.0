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
 * Sidebar entry for the OT's own published marksheets (bell "Marksheet Published"):
 *
 *     My Marksheet   admin/coe/my-marksheet   coe_my_marksheet   OT roles
 *
 * Placed right after My Exam Seat (else after Verified Marksheet, else any COE screen, at its
 * level). A route already on the sidebar (added through Menu Management) is left where it is and
 * only gets its permission. Roles that do not exist here are skipped. The page shows only the
 * OT's own data; the permission also lets them load the signature images on it
 * (signature-master.file). Idempotent, as add_coe_my_duty_and_exam_seat_menus.
 */
return new class extends Migration
{
    private const NAME = 'My Marksheet';
    private const ROUTE = 'admin/coe/my-marksheet';
    private const ICON = 'description';
    private const PERMISSION = 'coe_my_marksheet';
    private const ROLES = ['Officer Trainee', 'Student-OT'];
    private const ANCHOR_ROUTES = ['admin/coe/my-exam-seat', 'admin/coe/verified-marksheet'];

    public function up(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

            $existing = $this->live(DB::table('menus'), 'menus')->where('route', self::ROUTE)->value('id');
            if ($existing) {
                DB::table('menus')->where('id', $existing)->update(['permission_name' => self::PERMISSION, 'updated_at' => $now]);
            } else {
                $anchor = null;
                foreach (self::ANCHOR_ROUTES as $route) {
                    $anchor ??= $this->live(DB::table('menus'), 'menus')->where('route', $route)
                        ->first(['category_id', 'group_id', 'parent_id', 'order']);
                }
                $anchor ??= $this->live(DB::table('menus'), 'menus')->where('route', 'like', 'admin/coe/%')
                    ->whereNotNull('group_id')->orderBy('id')->first(['category_id', 'group_id', 'parent_id', 'order']);
                if ($anchor === null) {
                    throw new RuntimeException('No COE screen on the sidebar — cannot place My Marksheet.');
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
