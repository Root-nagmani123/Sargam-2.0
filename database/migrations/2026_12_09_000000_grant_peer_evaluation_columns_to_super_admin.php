<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Grants peer_evaluation_columns to Super Admin.
 *
 * admin/peer/columns is gated `can:peer_evaluation_columns`, and `can:` has no
 * super-admin bypass in this app, so without this grant the page is a 403 for
 * every account until someone ticks it on /roles.
 *
 * The permission row is created by 2026_08_25_000004_add_peer_evaluation_columns_menu;
 * if that migration found no Peer Evaluation menu and skipped, this one skips too.
 *
 * Idempotent. down() revokes the Super Admin grant, including one made by hand.
 */
return new class extends Migration
{
    private string $permissionName = 'peer_evaluation_columns';
    private string $roleName = 'Super Admin';

    public function up(): void
    {
        [$permissionId, $roleId] = $this->ids();

        if (! $permissionId || ! $roleId) {
            return;
        }

        $alreadyGranted = DB::table('role_has_permissions')
            ->where('permission_id', $permissionId)
            ->where('role_id', $roleId)
            ->exists();

        if (! $alreadyGranted) {
            DB::table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }

        // Raw writes do not flush Spatie's cached permission map.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        [$permissionId, $roleId] = $this->ids();

        if ($permissionId && $roleId) {
            DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->where('role_id', $roleId)
                ->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{0: int|null, 1: int|null} */
    private function ids(): array
    {
        $schema = DB::getSchemaBuilder();

        if (! $schema->hasTable('permissions') || ! $schema->hasTable('roles')
            || ! $schema->hasTable('role_has_permissions')) {
            return [null, null];
        }

        return [
            DB::table('permissions')->where('name', $this->permissionName)->where('guard_name', 'web')->value('id'),
            DB::table('roles')->where('name', $this->roleName)->where('guard_name', 'web')->value('id'),
        ];
    }
};
