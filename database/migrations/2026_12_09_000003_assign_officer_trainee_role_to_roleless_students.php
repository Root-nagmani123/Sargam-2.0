<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gives the Officer Trainee role to every student login that has no role at all.
 *
 * The OT-facing peer routes are gated `can:my_peer_evaluation`, which the
 * Officer Trainee role carries. A student login (user_credentials.user_category
 * = 'S') with no role was refused there even when it was a member of the group.
 * On the dev DB that was 227 logins; each environment has its own count.
 *
 * Only logins with NO role are touched: a student someone deliberately gave a
 * different role keeps it as it is. The role brings all of its permissions, not
 * just peer evaluation (dashboard, attendance, leave, feedback, memos, ...).
 *
 * The pks it assigned are written to storage/app/backups first; down() removes
 * the role from exactly those logins, using the newest such file. Idempotent.
 */
return new class extends Migration
{
    private string $roleName = 'Officer Trainee';
    private string $backupPrefix = 'officer_trainee_role_backfill_';

    public function up(): void
    {
        $roleId = $this->roleId();

        if (! $roleId) {
            return;
        }

        $pks = DB::table('user_credentials as u')
            ->where('u.user_category', 'S')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('model_has_roles as m')
                ->whereColumn('m.model_id', 'u.pk'))
            ->orderBy('u.pk')
            ->pluck('u.pk')
            ->map(fn ($pk) => (int) $pk);

        if ($pks->isEmpty()) {
            return;
        }

        $dir = storage_path('app/backups');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir} - refusing to assign roles without a record of who got them.");
        }

        $path = $dir . DIRECTORY_SEPARATOR . $this->backupPrefix . now()->format('Ymd_His') . '.json';
        $json = json_encode([
            'assigned_at' => now()->toIso8601String(),
            'role' => $this->roleName,
            'user_credentials_pks' => $pks->all(),
        ], JSON_PRETTY_PRINT);

        if ($json === false || file_put_contents($path, $json) === false) {
            throw new \RuntimeException("Cannot write {$path} - refusing to assign roles without a record of who got them.");
        }

        DB::transaction(function () use ($pks, $roleId) {
            foreach ($pks->chunk(500) as $chunk) {
                DB::table('model_has_roles')->insertOrIgnore(
                    $chunk->map(fn ($pk) => [
                        'role_id' => $roleId,
                        'model_type' => User::class,
                        'model_id' => $pk,
                    ])->values()->all()
                );
            }
        });

        // Raw writes do not flush Spatie's cached permission map.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $roleId = $this->roleId();
        $files = glob(storage_path('app/backups/' . $this->backupPrefix . '*.json')) ?: [];

        if (! $roleId || ! $files) {
            return;
        }

        sort($files);
        $pks = json_decode((string) file_get_contents(end($files)), true)['user_credentials_pks'] ?? [];

        foreach (array_chunk($pks, 500) as $chunk) {
            DB::table('model_has_roles')
                ->where('role_id', $roleId)
                ->where('model_type', User::class)
                ->whereIn('model_id', $chunk)
                ->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function roleId(): ?int
    {
        $schema = DB::getSchemaBuilder();

        if (! $schema->hasTable('roles') || ! $schema->hasTable('model_has_roles')
            || ! $schema->hasTable('user_credentials')) {
            return null;
        }

        $id = DB::table('roles')->where('name', $this->roleName)->where('guard_name', 'web')->value('id');

        return $id ? (int) $id : null;
    }
};
