<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * admin/travel/* (travel plan report, arrival slots, travel-plan edit) is gated on the
 * Travel Plan Report menu permission. With 'auth' alone any login could create slots
 * and edit any trainee's plan (PR #389 review, L-104).
 */
class TravelAdminGateTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** An open (not closed-on-request) login: a closed one is logged out with a 302, which would hide a missing 403. */
    private function openLogin(string $role, bool $student, bool $onlyRole = true): User
    {
        $closed = AccountDeletionRequest::closedAccountPks();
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
}
