<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\COE\CoeReportController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE › Reports (design pages, 2026-12-21): every page renders for a holder of coe_reports,
 * nobody else gets in, and the sums the views work out match the Figma figures.
 * Development database, in a transaction.
 */
class CoeReportsPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('Needs a non-Super-Admin user.');
        }
        $this->user = $user;
        $role = Role::create(['name' => 'ZZ Reports Test '.uniqid(), 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grant(): void
    {
        Permission::firstOrCreate(['name' => 'coe_reports', 'guard_name' => 'web']);
        $this->user->roles->first()->givePermissionTo('coe_reports');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->refresh();
    }

    public function test_without_coe_reports_every_page_is_refused(): void
    {
        $this->actingAs($this->user)->get(route('admin.coe.reports.index'))->assertForbidden();
        $this->actingAs($this->user)->get(route('admin.coe.reports.show', 'honorarium'))->assertForbidden();
    }

    public function test_every_report_page_renders(): void
    {
        $this->grant();

        $this->actingAs($this->user)->get(route('admin.coe.reports.index'))
            ->assertOk()->assertSee('COE Reports')->assertSee('Generate all (ZIP)')
            ->assertSee(route('admin.coe.reports.show', 'invigilation-duty'));

        foreach (CoeReportController::REPORTS as $slug => [$title]) {
            $this->actingAs($this->user)->get(route('admin.coe.reports.show', $slug))
                ->assertOk()->assertSee($title);
        }

        $this->actingAs($this->user)->get('/admin/coe/reports/no-such-report')->assertNotFound();
    }

    public function test_the_worked_out_figures_match_the_design(): void
    {
        $this->grant();
        $get = fn ($slug) => $this->actingAs($this->user)->get(route('admin.coe.reports.show', $slug));

        $get('director-assessment')->assertSeeInOrder(['Course average', '11.38', '26.04', '17.00', '16.92', '8.00', '36.50', '31.00', '146.83']);
        $get('honorarium')->assertSee('8 persons · Rs. 10,280')->assertSee('Invigilation: 44 sessions · Rs. 8,800')
            ->assertSee('Evaluation: 72 scripts · Rs. 1,080');
        $get('invigilation-duty')->assertSee('Rs. 6,150')->assertSee('Partial')->assertSee('Absent')
            ->assertSeeInOrder(['Total', '10', '35', '33', '6,150']);
        // Ranked on the summed Grand Total: Arjun 1994.00, Ishita 1965.00, Kabir 1911.00, Vikram 1836.50.
        $get('inter-se-seniority')->assertSeeInOrder(['Arjun Pillai', '1994.00', 'Ishita Rao', '1965.00', 'Kabir Malhotra', '1911.00', 'Vikram Joshi', '1836.50']);
    }
}
