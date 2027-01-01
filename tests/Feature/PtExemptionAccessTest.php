<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PtExemptionListController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Who reaches the PT Exemption List and the Apply Leave preview (PR #409, review F-003).
 *
 * PT Exemption List: Super Admin, or a staff login granted `pt_exemption_list` (the
 * migration grants it to no role); never an officer trainee. Apply Leave: Super
 * Admin may open the page as a preview, but cannot submit through it.
 *
 * Every row is written inside a transaction that is rolled back.
 */
class PtExemptionAccessTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** A staff login with a role, but neither Super Admin nor holding the PT Exemption List permission. */
    private function staffWithoutTheMenu(): array
    {
        $holders = DB::table('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('r.name', 'Super Admin')
            ->where('m.model_type', User::class)
            ->pluck('m.model_id');

        $candidates = DB::table('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')
            ->join('user_credentials as u', 'u.pk', '=', 'm.model_id')
            ->where('m.model_type', User::class)
            ->where(fn ($q) => $q->whereNull('u.user_category')->orWhere('u.user_category', '!=', 'S'))
            ->whereNotIn('r.name', ['Super Admin', 'Student-OT', 'Officer Trainee'])
            ->whereNotIn('m.model_id', $holders)
            ->orderBy('m.model_id')
            ->limit(50)
            ->get(['m.model_id as pk', 'r.name as role']);

        foreach ($candidates as $c) {
            $user = User::find($c->pk);
            if ($user && ! $this->holds($user, PtExemptionListController::MENU_PERMISSION)) {
                return [$user, $c->role];
            }
        }

        $this->markTestSkipped('no staff login without the PT Exemption List permission');
    }

    private function holds(User $user, string $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission);
        } catch (\Throwable $e) {
            return false; // permission not created on this database
        }
    }

    public function test_super_admin_opens_the_pt_exemption_list_and_its_export(): void
    {
        $admin = $this->staffWithRole('Super Admin');

        $this->as($admin, ['Super Admin'])->get(route('admin.pt-exemption-list.index'))->assertOk();
        $this->as($admin, ['Super Admin'])->get(route('admin.pt-exemption-list.export', ['format' => 'excel']))->assertOk();
    }

    public function test_staff_without_the_permission_get_403_on_the_list_and_its_export(): void
    {
        [$user, $role] = $this->staffWithoutTheMenu();

        $this->as($user, [$role])->get(route('admin.pt-exemption-list.index'))->assertForbidden();
        $this->as($user, [$role])->get(route('admin.pt-exemption-list.export', ['format' => 'excel']))->assertForbidden();
    }

    public function test_an_officer_trainee_gets_403_on_the_list_and_its_export(): void
    {
        $ot = $this->officerTrainee();

        $this->as($ot, ['Student-OT'])->get(route('admin.pt-exemption-list.index'))->assertForbidden();
        $this->as($ot, ['Student-OT'])->get(route('admin.pt-exemption-list.export', ['format' => 'excel']))->assertForbidden();
    }

    public function test_super_admin_sees_apply_leave_as_a_preview_only(): void
    {
        $admin = $this->staffWithRole('Super Admin');

        $this->as($admin, ['Super Admin'])->get(route('leave.apply'))
            ->assertOk()
            ->assertViewHas('previewOnly', true);
    }

    public function test_super_admin_cannot_submit_a_leave_through_the_preview(): void
    {
        $admin = $this->staffWithRole('Super Admin');
        $before = DB::table('leave_application')->count();

        $this->as($admin, ['Super Admin'])->post(route('leave.store'), [
            'leave_type' => 'PT_EXEMPTION',
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
            'reason' => 'PR409 preview probe',
            'submit_action' => 'submit',
        ])->assertForbidden();

        $this->assertSame($before, DB::table('leave_application')->count(), 'no leave was saved');
    }
}
