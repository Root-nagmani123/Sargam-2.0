<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Restores access to the Peer Evaluation screens where they return 403.
 *
 * Every peer route is gated `can:<menu permission>`, and `can:` has no
 * super-admin bypass in this app. The 2026_12_09_* grant migrations skip a
 * permission whose row does not exist yet, and they are still recorded as run,
 * so on an environment where the rows were missing Super Admin never got the
 * grants. Running `migrate` again does not fix that.
 *
 * This one creates any missing permission row, then grants all six to Super
 * Admin and my_peer_evaluation to Officer Trainee. Idempotent.
 */
return new class extends Migration
{
    private array $grants = [
        'Super Admin' => [
            'peer_evaluation_admin',
            'peer_manage_events',
            'peer_manage_reflection_fields',
            'peer_evaluation_reports',
            'peer_evaluation_columns',
            'my_peer_evaluation',
        ],
        'Officer Trainee' => ['my_peer_evaluation'],
    ];

    public function up(): void
    {
        $schema = DB::getSchemaBuilder();

        if (! $schema->hasTable('permissions') || ! $schema->hasTable('roles')
            || ! $schema->hasTable('role_has_permissions')) {
            return;
        }

        foreach ($this->grants as $roleName => $permissionNames) {
            $roleId = DB::table('roles')->where('name', $roleName)->where('guard_name', 'web')->value('id');

            if (! $roleId) {
                continue;
            }

            foreach ($permissionNames as $name) {
                $permissionId = $this->permissionId($name);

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
        }

        // Raw writes do not flush Spatie's cached permission map.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * No-op: these grants may predate this migration (by hand on /roles or by the
     * 2026_12_09_* migrations), and revoking them would bring the 403 back.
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
