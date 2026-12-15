<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * FC admin screens are gated per screen (PR #389 review L-104, L-105). With 'auth' alone any
 * login - FC trainees included - could open bank, health and document reports, verify
 * documents, edit forms, create arrival slots and edit any trainee's travel plan.
 */
class FcAdminGateTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** An open (not closed-on-request) login: a closed one is logged out with a 302, which would hide a missing 403. */
    private function openLogin(string $role, bool $student, bool $onlyRole = true, array $exceptPks = []): User
    {
        $closed = AccountDeletionRequest::closedAccountPks() + array_fill_keys($exceptPks, true);
        $roleId = DB::table('roles')->where('name', $role)->value('id');
        $candidates = $roleId ? DB::table('user_credentials as u')
            ->where('u.Active_inactive', 1)
            ->where('u.user_category', $student ? '=' : '!=', 'S')
            ->whereExists(fn ($q) => $q->from('model_has_roles as m')->whereColumn('m.model_id', 'u.pk')
                ->where('m.model_type', User::class)->where('m.role_id', $roleId))
            ->when($onlyRole, fn ($q) => $q->whereNotExists(fn ($q) => $q->from('model_has_roles as m')->whereColumn('m.model_id', 'u.pk')
                ->where('m.model_type', User::class)->where('m.role_id', '!=', $roleId)))
            ->orderBy('u.pk')
            ->pluck('u.pk') : collect();

        $pk = $candidates->first(fn ($pk) => ! isset($closed[(int) $pk]));
        if (! $pk) {
            $this->markTestSkipped("no open login holding the '{$role}' role");
        }

        return User::findOrFail($pk);
    }

    private function asUser(User $user)
    {
        $user = $user->fresh();

        return $this->as($user, $user->user_category === 'S' ? ['Student-OT'] : $user->roles()->pluck('name')->all());
    }

    private function slotPayload(string $label): array
    {
        return ['slot_date' => '2026-12-10', 'slot_label' => $label, 'time_start' => '09:00', 'time_end' => '10:00'];
    }

    public function test_an_officer_trainee_is_refused_every_travel_admin_action(): void
    {
        $trainee = $this->openLogin('Officer Trainee', true);
        $before = DB::table('fc_travel_arrival_slots')->count();

        $this->asUser($trainee)->get(route('admin.travel.index'))->assertForbidden();
        $this->asUser($trainee)->get(route('admin.travel.slots.index'))->assertForbidden();
        $this->asUser($trainee)->post(route('admin.travel.slots.store'), $this->slotPayload('trainee-probe'))->assertForbidden();
        $this->asUser($trainee)->put(route('admin.travel.update', 1), [])->assertForbidden();

        $this->assertSame($before, DB::table('fc_travel_arrival_slots')->count());
    }

    public function test_super_admin_still_manages_slots(): void
    {
        // Every Super Admin on the dev databases also holds a second role.
        $admin = $this->openLogin('Super Admin', false, false);

        $this->asUser($admin)->get(route('admin.travel.slots.index'))->assertOk();
        $this->asUser($admin)->post(route('admin.travel.slots.store'), $this->slotPayload('sa-probe'))
            ->assertRedirect(route('admin.travel.slots.index'));
        $this->assertTrue(DB::table('fc_travel_arrival_slots')->where('slot_label', 'sa-probe')->exists());
    }

    public function test_a_holder_of_the_menu_permission_is_admitted(): void
    {
        $staff = $this->openLogin('Employee', false);
        $staff->givePermissionTo('travel_plan_report');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->asUser($staff)->get(route('admin.travel.slots.index'))->assertOk();
    }

    /** One URL per gated FC admin screen (L-105). */
    private function fcAdminScreens(): array
    {
        return [
            route('admin.reports.overview'), route('admin.reports.student', 'probe'),
            route('admin.reports.bank'), route('admin.reports.documents'),
            route('admin.reports.document-verification'), route('admin.reports.health-risk'),
            route('admin.reports.descriptive-roll'), route('admin.reports.descriptive-data'),
            route('admin.joining-documents.index', 30),
            // A real step: route-model binding 404s an unknown id before the gate runs.
            route('fc-reg.admin.forms.index'),
            route('fc-reg.admin.form-builder.preview', DB::table('fc_form_steps')->value('id') ?? 1),
            route('fc-reg.admin.sample-documents.index'),
            route('fc-reg.admin.activities.index'), route('fc-reg.admin.activities.status.index'),
            route('fc-reg.admin.activities.reports.summary'), route('fc-reg.admin.activities.medical.index'),
            route('fc-reg.admin.activity-setup.departments.index'),
        ];
    }

    public function test_an_officer_trainee_is_refused_every_fc_admin_screen(): void
    {
        $trainee = $this->openLogin('Officer Trainee', true);

        foreach ($this->fcAdminScreens() as $url) {
            $this->asUser($trainee)->get($url)->assertForbidden();
        }
        $this->asUser($trainee)
            ->post(route('admin.reports.student.documents.verify', ['username' => 'probe', 'documentMasterId' => 1]))
            ->assertForbidden();
    }

    public function test_super_admin_still_opens_the_fc_admin_screens(): void
    {
        $admin = $this->openLogin('Super Admin', false, false);

        foreach (['admin.reports.bank', 'admin.reports.documents', 'fc-reg.admin.forms.index', 'fc-reg.admin.activities.index'] as $name) {
            $this->asUser($admin)->get(route($name))->assertOk();
        }
    }

    public function test_the_report_permission_does_not_open_other_fc_screens(): void
    {
        $staff = $this->openLogin('Employee', false);
        $staff->givePermissionTo('joining_documents_admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->asUser($staff)->get(route('admin.reports.bank'))->assertOk();
        $this->asUser($staff)->get(route('admin.reports.health-risk'))->assertOk();
        $this->asUser($staff)->get(route('fc-reg.admin.sample-documents.index'))->assertForbidden();
        $this->asUser($staff)->get(route('fc-reg.admin.forms.index'))->assertForbidden();
    }

    /** Staff placed in FC activities keep access without a menu permission; only the no-row default is closed. */
    public function test_an_assigned_activity_coordinator_is_admitted_without_a_menu_permission(): void
    {
        $assigned = DB::table('fc_activity_department_user')->pluck('user_credentials_pk')->map(fn ($pk) => (int) $pk)->all();
        $staff = $this->openLogin('Employee', false, true, $assigned);

        $this->asUser($staff)->get(route('fc-reg.admin.activities.index'))->assertForbidden();

        DB::table('fc_staff_activity_access')->insert(['user_name' => $staff->user_name, 'department_id' => null]);
        $this->asUser($staff)->get(route('fc-reg.admin.activities.index'))->assertOk();
    }
}
