<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Grants the Peer Evaluation admin permissions to Super Admin.
 *
 * Manage Groups, Manage Events, Manage Reflection Fields and Evaluation Reports
 * are gated `can:<menu permission>`, and `can:` has no super-admin bypass in
 * this app, so without these grants each page is a 403 for every account until
 * someone ticks it on /roles. Manage Evaluation Columns is granted by
 * 2026_12_09_000000.
 *
 * The permission rows are created by the menus' own migrations; one that does
 * not exist on this environment is skipped.
 *
 * Idempotent. down() revokes these Super Admin grants, including ones made by hand.
 */
return new class extends Migration
{
    private array $permissionNames = [
        'peer_evaluation_admin',
        'peer_manage_events',
        'peer_manage_reflection_fields',
        'peer_evaluation_reports',
    ];

    private string $roleName = 'Super Admin';

    public function up(): void
    {
        [$permissionIds, $roleId] = $this->ids();

        if (! $roleId) {
            return;
        }

        foreach ($permissionIds as $permissionId) {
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
        }

        // Raw writes do not flush Spatie's cached permission map.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        [$permissionIds, $roleId] = $this->ids();

        if ($roleId && $permissionIds) {
            DB::table('role_has_permissions')
                ->whereIn('permission_id', $permissionIds)
                ->where('role_id', $roleId)
                ->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{0: list<int>, 1: int|null} */
    private function ids(): array
    {
        $schema = DB::getSchemaBuilder();

        if (! $schema->hasTable('permissions') || ! $schema->hasTable('roles')
            || ! $schema->hasTable('role_has_permissions')) {
            return [[], null];
        }

        return [
            DB::table('permissions')->whereIn('name', $this->permissionNames)->where('guard_name', 'web')
                ->pluck('id')->map(fn ($id) => (int) $id)->all(),
            DB::table('roles')->where('name', $this->roleName)->where('guard_name', 'web')->value('id'),
        ];
    }
};
