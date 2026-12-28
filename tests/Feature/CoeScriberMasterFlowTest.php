<?php

namespace Tests\Feature;

use App\Models\COE\ScriberMaster;
use App\Models\EmployeeMaster;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Scriber's Master: Scriber Name is an Active employee; phone and email are pre-filled.
 * Development database, in a transaction.
 */
class CoeScriberMasterFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $admin) {
            $this->markTestSkipped('Needs a Super Admin.');
        }
        $this->admin = $admin;
    }

    private function employee(array $with = []): EmployeeMaster
    {
        $model = EmployeeMaster::where('status', 1)->firstOrFail()->replicate();
        $model->forceFill($with + [
            'first_name' => 'Zzscriber', 'middle_name' => '', 'last_name' => 'Test', 'status' => 1,
            'mobile' => 9876543210, 'email' => 'Zz.Scriber@example.com', 'officalemail' => null,
        ])->save();

        return $model;
    }

    private function offered(int $pk): ?array
    {
        return $this->actingAs($this->admin)->get(route('admin.coe.scriber-master.index'))->assertOk()
            ->viewData('employees')->firstWhere('pk', $pk);
    }

    private function save(array $with)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.scriber-master.store'), $with + [
            'phone_number' => '9876543210', 'email' => 'zz.scriber@example.com',
            'scriber_role' => '1', 'remarks' => '', 'active_inactive' => '1',
        ]);
    }

    public function test_active_employees_are_offered_with_their_phone_and_email(): void
    {
        $offered = $this->offered($this->employee()->pk);
        $this->assertSame('Zzscriber Test', $offered['name']);
        $this->assertSame('9876543210', $offered['phone']);
        $this->assertSame('zz.scriber@example.com', $offered['email']);

        // Unusable contact details come blank; the official email stands in for a bad one.
        $poor = $this->offered($this->employee(['mobile' => 0, 'email' => 'x', 'officalemail' => 'zz.office@example.com'])->pk);
        $this->assertSame('', $poor['phone']);
        $this->assertSame('zz.office@example.com', $poor['email']);

        $this->assertNull($this->offered($this->employee(['status' => 2])->pk));
    }

    public function test_a_scriber_is_saved_with_the_employees_name(): void
    {
        $this->save(['employee_pk' => (string) $this->employee()->pk])->assertOk();
        $this->assertSame('Zzscriber Test', ScriberMaster::where('email', 'zz.scriber@example.com')->value('scriber_name'));

        $other = ['email' => 'zz.other@example.com'];
        $this->save($other)->assertStatus(422)->assertJsonValidationErrors('employee_pk');
        $this->save($other + ['employee_pk' => 'saved'])->assertStatus(422)->assertJsonValidationErrors('employee_pk');
        $this->save($other + ['employee_pk' => (string) $this->employee(['status' => 2])->pk])
            ->assertStatus(422)->assertJsonValidationErrors('employee_pk');
    }

    public function test_an_edit_can_keep_a_name_that_is_no_employees(): void
    {
        $scriber = new ScriberMaster([
            'scriber_name' => 'Zz Outside Person', 'phone_number' => '9876543210', 'email' => 'zz.scriber@example.com',
            'scriber_role' => 1, 'active_inactive' => 1,
        ]);
        $scriber->created_date = now();
        $scriber->save();

        $this->save(['pk' => $scriber->pk, 'employee_pk' => 'saved', 'phone_number' => '9876500000'])->assertOk();
        $scriber->refresh();
        $this->assertSame('Zz Outside Person', $scriber->scriber_name);
        $this->assertSame('9876500000', $scriber->phone_number);
    }
}
