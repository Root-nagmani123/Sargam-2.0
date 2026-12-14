<?php

namespace Tests\Feature;

use App\Models\EmployeeMasterHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The employee_master_history triggers (2026_11_27_000001). Runs against the .env database
 * inside a transaction, so every row written here is rolled back.
 *
 * The triggers record only while @sargam_history_source = 'member_form', which
 * MemberController::update() (the Member edit form) sets around its writes.
 */
class EmployeeMasterHistoryTriggerTest extends TestCase
{
    use DatabaseTransactions;

    private int $employeePk;

    private int $payrollKey;

    protected function setUp(): void
    {
        parent::setUp();

        $hasTrigger = Schema::hasTable('employee_master_history')
            && DB::selectOne("SHOW TRIGGERS WHERE `Trigger` = 'trg_employee_master_history'");
        if (! $hasTrigger) {
            $this->markTestSkipped('employee_master_history triggers are not installed.');
        }

        $row = DB::selectOne('SELECT e.pk, p.employee_master_pk AS payroll_key FROM employee_master e
            JOIN payroll_salary_master p ON p.employee_master_pk = COALESCE(NULLIF(e.pk_old, 0), e.pk) LIMIT 1');
        if (! $row) {
            $this->markTestSkipped('No employee with a payroll row to exercise.');
        }

        $this->employeePk = (int) $row->pk;
        $this->payrollKey = (int) $row->payroll_key;
        DB::statement('SET @sargam_user_id = 4242');
    }

    protected function tearDown(): void
    {
        DB::statement('SET @sargam_user_id = NULL, @sargam_history_source = NULL');
        parent::tearDown();
    }

    private function asMemberForm(callable $writes): void
    {
        DB::statement("SET @sargam_history_source = 'member_form'");
        try {
            $writes();
        } finally {
            DB::statement('SET @sargam_history_source = NULL');
        }
    }

    private function rowsAfter(int $pk)
    {
        return EmployeeMasterHistory::where('employee_master_pk', $this->employeePk)->where('pk', '>', $pk)->orderBy('pk')->get();
    }

    public function test_member_form_change_is_recorded_with_fields_and_user(): void
    {
        $before = (int) EmployeeMasterHistory::max('pk');

        $this->asMemberForm(fn () => DB::table('employee_master')->where('pk', $this->employeePk)
            ->update(['emp_id' => 'TMP-HIST-1', 'status' => DB::raw('IF(status = 1, 2, 1)')]));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame('UPDATE', $rows[0]->action);
        $this->assertSame(['emp_id', 'status'], $rows[0]->changedFieldList());
        $this->assertSame('TMP-HIST-1', $rows[0]->emp_id);
        $this->assertSame(4242, (int) $rows[0]->changed_by);
    }

    public function test_changes_outside_the_member_form_are_not_recorded(): void
    {
        $before = (int) EmployeeMasterHistory::max('pk');

        // e.g. ID-card approval setting the official emp_id, or the list's status toggle.
        DB::table('employee_master')->where('pk', $this->employeePk)->update(['emp_id' => 'TMP-HIST-2']);
        DB::table('payroll_salary_master')->where('employee_master_pk', $this->payrollKey)
            ->update(['basic_pay' => DB::raw('COALESCE(basic_pay, 0) + 1')]);

        $this->assertCount(0, $this->rowsAfter($before));
    }

    public function test_untracked_or_unchanged_update_writes_nothing(): void
    {
        $before = (int) EmployeeMasterHistory::max('pk');

        $this->asMemberForm(function () {
            DB::table('employee_master')->where('pk', $this->employeePk)->update(['emp_id' => DB::raw('emp_id')]);
            DB::table('employee_master')->where('pk', $this->employeePk)->update(['father_name' => 'History Test']);
        });

        $this->assertCount(0, $this->rowsAfter($before));
    }

    public function test_member_form_payroll_change_is_attributed_to_the_employee(): void
    {
        $before = (int) EmployeeMasterHistory::max('pk');

        $this->asMemberForm(fn () => DB::table('payroll_salary_master')->where('employee_master_pk', $this->payrollKey)
            ->update(['basic_pay' => DB::raw('COALESCE(basic_pay, 0) + 1')]));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame('payroll_salary_master', $rows[0]->change_source);
        $this->assertSame(['basic_pay'], $rows[0]->changedFieldList());
        $this->assertSame(
            (string) DB::table('payroll_salary_master')->where('employee_master_pk', $this->payrollKey)->value('basic_pay'),
            (string) $rows[0]->basic_pay
        );
    }

    /**
     * Re-creates the employee's payroll row the way saveStep6PayrollData() does for an employee
     * who has none yet (an INSERT). Rolled back with the test transaction.
     */
    private function recreatePayrollRow(array $values): void
    {
        $row = (array) DB::table('payroll_salary_master')->where('employee_master_pk', $this->payrollKey)->first();
        DB::table('payroll_salary_master')->where('employee_master_pk', $this->payrollKey)->delete();
        unset($row['pk']);
        DB::table('payroll_salary_master')->insert(array_merge($row, [
            'salary_grade_pk' => null, 'employee_category_master_pk' => null, 'basic_pay' => null,
        ], $values));
    }

    /** Sheet row 9 (14-12-2026): activating / deactivating from the Member list left no history. */
    public function test_status_toggle_from_member_list_is_recorded(): void
    {
        $user = \App\Models\User::query()->orderBy('pk')->first();
        if (! $user) {
            $this->markTestSkipped('No user_credentials row to act as.');
        }
        $this->actingAs($user);
        session(['user_roles' => ['Super Admin']]);

        $oldStatus = (int) DB::table('employee_master')->where('pk', $this->employeePk)->value('status');
        $before = (int) EmployeeMasterHistory::max('pk');

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('member.toggle-status', $this->employeePk))
            ->assertOk();

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame(['status'], $rows[0]->changedFieldList());
        $this->assertSame($oldStatus == 1 ? 2 : 1, (int) $rows[0]->status);

        // The flag is cleared afterwards: a later write outside the form is not recorded.
        DB::table('employee_master')->where('pk', $this->employeePk)->update(['status' => $oldStatus]);
        $this->assertCount(1, $this->rowsAfter($before));
    }

    /** Sheet row 10 (14-12-2026): the first Grade Pay / Basic Pay entry was not recorded. */
    public function test_first_payroll_entry_from_member_form_is_recorded(): void
    {
        if (! DB::selectOne("SHOW TRIGGERS WHERE `Trigger` = 'trg_payroll_salary_master_history_ins'")) {
            $this->markTestSkipped('2026_12_14_000002 is not installed.');
        }

        $before = (int) EmployeeMasterHistory::max('pk');

        $this->asMemberForm(fn () => $this->recreatePayrollRow(['basic_pay' => 45678]));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame('payroll_salary_master', $rows[0]->change_source);
        $this->assertSame(['basic_pay'], $rows[0]->changedFieldList());
        $this->assertSame('45678.00', (string) $rows[0]->basic_pay);
        $this->assertSame(4242, (int) $rows[0]->changed_by);
    }

    public function test_payroll_insert_outside_member_form_or_with_nothing_filled_is_not_recorded(): void
    {
        $before = (int) EmployeeMasterHistory::max('pk');

        $this->recreatePayrollRow(['basic_pay' => 45678]);           // no member_form flag
        $this->asMemberForm(fn () => $this->recreatePayrollRow([]));  // flag, but all three empty

        $this->assertCount(0, $this->rowsAfter($before));
    }
}
