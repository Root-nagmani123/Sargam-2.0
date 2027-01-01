<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Grants my_peer_evaluation to Super Admin.
 *
 * The OT-facing peer routes (peer-evaluation, peer/my-groups, evaluate, store,
 * report) are gated `can:my_peer_evaluation`, and `can:` has no super-admin
 * bypass in this app. The Officer Trainee role already holds the permission
 * (2026_09_01_000100_enable_peer_evaluation_menu_for_ot); this gives Super Admin
 * the same pages, which it sees in the sidebar either way.
 *
 * Skipped when the permission row does not exist. Idempotent. down() revokes the
 * Super Admin grant, including one made by hand.
 */
return new class extends Migration
{
    private string $permissionName = 'my_peer_evaluation';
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
