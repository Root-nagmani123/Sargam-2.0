<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Club/ Society Election, Feature E: House office bearers (Chief Steward, Stewards) now
 * post activities too, as the Officers' Mess and the Societies do. "My Society Activities"
 * is held per user (000030); SocietyActivityService::syncOfficeBearerAccess() keeps it in
 * step after every change of appointments, but the House office bearers already appointed
 * would only get it at the next change. This gives it to them once now.
 *
 * The rule is a copy frozen with this migration (it calls no application service, so a
 * later change to the service cannot change what this migration does), add-only, and a
 * failure fails the migration. Logins by the auth_student_master_pk() rule: a category-S
 * login whose user_id is the student, or, for a student with no category-S login, an
 * uncategorised login whose user_id is the student and whose email is the student's.
 *
 * Idempotent. down() changes nothing: the next appointment change, or a refused visit to
 * the screen, puts the grants right through the service.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = DB::getSchemaBuilder();
        foreach (['permissions', 'model_has_permissions', 'user_credentials', 'student_master', 'office_bearer_assignment', 'election_responsibility', 'election_body'] as $table) {
            if (! $schema->hasTable($table)) {
                return;
            }
        }
        $permissionId = DB::table('permissions')->where('name', 'ot_club_society_my_activities')->where('guard_name', 'web')->value('id');
        if (! $permissionId) {
            return;
        }

        $students = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('a.person_type', 'OT')->where('a.status', 'ACTIVE')->whereIn('b.kind', ['HOUSE', 'SOCIETY'])
            ->where(fn ($q) => $q->whereNull('a.end_date')->orWhere('a.end_date', '>=', now()->toDateString()))
            ->distinct()->pluck('a.student_pk')->map(fn ($p) => (string) (int) $p)->unique()->values();
        if ($students->isEmpty()) {
            return;
        }

        $s     = DB::table('user_credentials')->where('user_category', 'S')->whereIn('user_id', $students)->get(['pk', 'user_id']);
        $users = $s->pluck('pk');
        $rest  = $students->diff($s->pluck('user_id')->map(fn ($u) => (string) $u))->values();
        if ($rest->isNotEmpty() && $schema->hasColumn('user_credentials', 'email_id')) {
            $emails = DB::table('student_master')->whereIn('pk', $rest->map(fn ($u) => (int) $u))->pluck('email', 'pk')
                ->map(fn ($e) => strtolower(trim((string) $e)))->filter();
            $users = $users->merge(DB::table('user_credentials')
                ->where(fn ($q) => $q->whereNull('user_category')->orWhere('user_category', ''))
                ->whereIn('user_id', $emails->keys()->map(fn ($p) => (string) $p))
                ->get(['pk', 'user_id', 'email_id'])
                ->filter(fn ($u) => ($emails[(int) $u->user_id] ?? null) === strtolower(trim((string) $u->email_id)))
                ->pluck('pk'));
        }

        // Spatie's model_type for a login (the app registers no morph map), as text so this
        // migration does not depend on the model.
        $type = 'App\\Models\\User';
        $held = DB::table('model_has_permissions')->where('permission_id', $permissionId)->where('model_type', $type)->pluck('model_id')->map(fn ($p) => (int) $p);
        $add  = $users->map(fn ($p) => (int) $p)->unique()->diff($held)->values();
        if ($add->isNotEmpty()) {
            DB::table('model_has_permissions')->insert($add->map(fn ($id) => ['permission_id' => $permissionId, 'model_type' => $type, 'model_id' => $id])->all());
        }

        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
    }
};
