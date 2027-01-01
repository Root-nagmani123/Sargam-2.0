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
 * is granted to no role: it is held per user by the OTs who are office bearers of the Mess
 * or a Society now (BR-E0). After deploy, SocietyActivityService::syncOfficeBearerAccess()
 * keeps it in step after every publish or change of appointments. Here grantOfficeBearers()
 * gives it once to the current office bearers: a copy of that rule frozen with this
 * migration (it calls no application service, so a later change to the service cannot
 * change what this migration does), add-only, and a failure fails the migration.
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

        $this->grantOfficeBearers();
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

    /**
     * Give "My Society Activities" to the logins of the OTs who are office bearers of the
     * Mess or a Society today. Logins by the auth_student_master_pk() rule: a category-S
     * login whose user_id is the student, or, for a student with no category-S login, an
     * uncategorised login whose user_id is the student and whose email is the student's.
     * Adds only; never removes. Skips when a table it needs does not exist yet.
     */
    private function grantOfficeBearers(): void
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
            ->where('a.person_type', 'OT')->where('a.status', 'ACTIVE')->where('b.kind', 'SOCIETY')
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
