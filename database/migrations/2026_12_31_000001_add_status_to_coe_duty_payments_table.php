<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COE Duty Pay › Payment status (Figma "Invigilation Duty Report › Payment status"): a person's pay for a
 * month is Paid, Pending (bill sent to Accounts) or Unpaid (with a reason); every change is logged.
 *
 *   coe_duty_payments      + status (1 Paid, 2 Pending, 3 Unpaid; rows made before = Paid), payment_mode,
 *                          bill_no (Pending), unpaid_reason (Unpaid), modified_by / modified_date;
 *                          amount, bill_reference, paid_on become nullable (only a Paid row has them).
 *   coe_duty_payment_logs  one row per change: month, person, old / new status, details, by, at.
 *
 * Idempotent (each column / table only if missing). Raw ALTER for the nullable change: no doctrine/dbal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coe_duty_payments')) {
            Schema::table('coe_duty_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('coe_duty_payments', 'status')) {
                    $table->unsignedTinyInteger('status')->default(1)->after('employee_pk')->comment('1 Paid, 2 Pending, 3 Unpaid');
                }
                if (! Schema::hasColumn('coe_duty_payments', 'payment_mode')) {
                    $table->string('payment_mode', 30)->nullable()->after('paid_on')->comment('Paid: NEFT, cheque, …');
                }
                if (! Schema::hasColumn('coe_duty_payments', 'bill_no')) {
                    $table->string('bill_no', 100)->nullable()->after('payment_mode')->comment('Pending: bill / file no. sent to Accounts');
                }
                if (! Schema::hasColumn('coe_duty_payments', 'unpaid_reason')) {
                    $table->string('unpaid_reason', 150)->nullable()->after('bill_no');
                }
                if (! Schema::hasColumn('coe_duty_payments', 'modified_by')) {
                    $table->unsignedBigInteger('modified_by')->nullable();
                }
                if (! Schema::hasColumn('coe_duty_payments', 'modified_date')) {
                    $table->timestamp('modified_date')->nullable();
                }
            });
            DB::statement('ALTER TABLE coe_duty_payments MODIFY amount DECIMAL(12,2) NULL, MODIFY bill_reference VARCHAR(100) NULL, MODIFY paid_on DATE NULL');
        }

        if (! Schema::hasTable('coe_duty_payment_logs')) {
            Schema::create('coe_duty_payment_logs', function (Blueprint $table) {
                $table->id('pk');
                $table->char('pay_month', 7);
                $table->unsignedBigInteger('employee_pk');
                $table->unsignedTinyInteger('old_status')->nullable()->comment('null = not updated before');
                $table->unsignedTinyInteger('new_status');
                $table->decimal('amount', 12, 2)->nullable()->comment('payable when changed');
                $table->string('details', 255)->nullable()->comment('reference, mode, bill no. or reason');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();

                $table->index(['pay_month', 'employee_pk'], 'coe_duty_payment_logs_month_person');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coe_duty_payment_logs');
        if (Schema::hasTable('coe_duty_payments')) {
            if (DB::table('coe_duty_payments')->where('status', '<>', 1)->exists()) {
                throw new RuntimeException('Pending / Unpaid rows exist: they would read as Paid after a rollback.');
            }
            Schema::table('coe_duty_payments', function (Blueprint $table) {
                foreach (['status', 'payment_mode', 'bill_no', 'unpaid_reason', 'modified_by', 'modified_date'] as $col) {
                    if (Schema::hasColumn('coe_duty_payments', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
