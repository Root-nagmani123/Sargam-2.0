<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records the FIRST Grade Pay / Employee Category / Basic Pay entry in employee_master_history.
 *
 * 2026_11_27_000001 installed only AFTER UPDATE triggers. When the Member edit form saves Step 6
 * for an employee who has no payroll_salary_master row yet, MemberController::saveStep6PayrollData()
 * INSERTs that row, so nothing was recorded. This adds trg_payroll_salary_master_history_ins:
 * AFTER INSERT ON payroll_salary_master, same gate (@sargam_history_source = 'member_form', set only
 * by MemberController::update() / toggleStatus()), same snapshot columns as the UPDATE trigger.
 * It records a row only when at least one of the three fields is filled in. action is 'UPDATE' (the
 * Member View screen highlights changed cells only for that value): from the user's side the
 * member's record was updated. The name avoids trg_payroll_salary_master_history_ai, which
 * 2026_11_27_000001 drops as a legacy name.
 *
 * New members (MemberController::store()) do not set the gate, so creating a member still writes
 * no history, as before. Works on MariaDB 10.x and MySQL 8.0 (no session-variable assignment).
 */
return new class extends Migration
{
    private const TRIGGER = 'trg_payroll_salary_master_history_ins';

    private const REQUIRED_TABLES = [
        'employee_master',
        'employee_master_history',
        'payroll_salary_master',
        'designation_master',
        'department_master',
        'salary_grade_master',
        'employee_category_master',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::REQUIRED_TABLES as $required) {
            if (! Schema::hasTable($required)) {
                echo "employee_master_history: '{$required}' missing — insert trigger not installed.\n";

                return;
            }
        }

        // Same rule as 2026_11_27_000001: payroll_salary_master.employee_master_pk holds the
        // employee's pk_old when it has one, else its pk.
        $resolveEmployee = Schema::hasColumn('employee_master', 'pk_old')
            ? "COALESCE(
                   (SELECT pk FROM employee_master WHERE pk_old = NEW.employee_master_pk AND pk_old <> 0 LIMIT 1),
                   (SELECT pk FROM employee_master WHERE pk = NEW.employee_master_pk AND (pk_old IS NULL OR pk_old = 0) LIMIT 1))"
            : '(SELECT pk FROM employee_master WHERE pk = NEW.employee_master_pk LIMIT 1)';

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        DB::unprepared("
            CREATE TRIGGER ".self::TRIGGER."
            AFTER INSERT ON payroll_salary_master FOR EACH ROW
            BEGIN
                DECLARE v_changed VARCHAR(255);
                DECLARE v_emp BIGINT;
                SET v_changed = CONCAT_WS(',',
                    IF(NEW.salary_grade_pk IS NOT NULL, 'grade_pay', NULL),
                    IF(NEW.employee_category_master_pk IS NOT NULL, 'employee_category', NULL),
                    IF(NEW.basic_pay IS NOT NULL, 'basic_pay', NULL));
                IF @sargam_history_source = 'member_form' AND v_changed <> '' THEN
                    SET v_emp = {$resolveEmployee};
                    IF v_emp IS NOT NULL THEN
                        INSERT INTO employee_master_history
                            (employee_master_pk, emp_id, designation_master_pk, designation_name,
                             department_master_pk, department_name, current_address,
                             salary_grade_pk, grade_pay, employee_category_master_pk, employee_category,
                             basic_pay, status, change_source, action, changed_fields, changed_by, changed_at)
                        SELECT e.pk, e.emp_id, e.designation_master_pk, dg.designation_name,
                               e.department_master_pk, dp.department_name, e.current_address,
                               NEW.salary_grade_pk,
                               (SELECT salary_grade FROM salary_grade_master WHERE pk = NEW.salary_grade_pk),
                               NEW.employee_category_master_pk,
                               (SELECT category FROM employee_category_master WHERE pk = NEW.employee_category_master_pk),
                               NEW.basic_pay, e.status, 'payroll_salary_master', 'UPDATE', v_changed,
                               @sargam_user_id, NOW()
                        FROM employee_master e
                        LEFT JOIN designation_master dg ON dg.pk = e.designation_master_pk
                        LEFT JOIN department_master dp  ON dp.pk = e.department_master_pk
                        WHERE e.pk = v_emp;
                    END IF;
                END IF;
            END
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        }
    }
};
