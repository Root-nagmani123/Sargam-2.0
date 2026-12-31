<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE → Duty Pay (2026-12-30), the three tables the pages read and write:
 *
 *   coe_duty_rates       one row per rate of a duty role (DutyPayService::roles(): Venue Allocation's invigilator roles + evaluation). Status 1 Active
 *                        (one per role), 2 Archived (replaced by a newer rate: it still prices duties
 *                        notified before the newer rate's effective date), 0 Deactivated.
 *   coe_duty_pay_rules   the Payment rules switches, key => value.
 *   coe_duty_payments    one row per person (employee_master pk) per month marked Paid by COE.
 *
 * Idempotent (each table created only when missing); no foreign keys, as the other COE tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coe_duty_rates')) {
            Schema::create('coe_duty_rates', function (Blueprint $table) {
                $table->id('pk');
                $table->string('duty_role', 30)->comment('DutyPayService::roles() key');
                $table->decimal('rate', 10, 2);
                $table->json('designation_pks')->nullable()->comment('designation_master pks the role applies to');
                $table->string('pay_basis', 30)->comment('DutyPayService::PAY_BASES key');
                $table->date('effective_from');
                $table->string('remarks', 255)->nullable()->comment('office order no. & date');
                $table->tinyInteger('status')->default(1)->comment('1 Active, 2 Archived, 0 Deactivated');
                $table->unsignedBigInteger('replaced_by_pk')->nullable()->comment('the rate that archived this one');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->unsignedBigInteger('modified_by')->nullable();
                $table->timestamp('modified_date')->nullable();

                $table->index(['duty_role', 'status'], 'coe_duty_rates_role_status_index');
            });
        }

        if (! Schema::hasTable('coe_duty_pay_rules')) {
            Schema::create('coe_duty_pay_rules', function (Blueprint $table) {
                $table->string('rule_key', 50)->primary();
                $table->string('rule_value', 50);
                $table->unsignedBigInteger('modified_by')->nullable();
                $table->timestamp('modified_date')->nullable();
            });
        }

        if (! Schema::hasTable('coe_duty_payments')) {
            Schema::create('coe_duty_payments', function (Blueprint $table) {
                $table->id('pk');
                $table->char('pay_month', 7)->comment('YYYY-MM of the exam dates paid for');
                $table->unsignedBigInteger('employee_pk')->comment('employee_master pk');
                $table->decimal('amount', 12, 2);
                $table->string('bill_reference', 100);
                $table->date('paid_on');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();

                $table->unique(['pay_month', 'employee_pk'], 'coe_duty_payments_month_person_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coe_duty_payments');
        Schema::dropIfExists('coe_duty_pay_rules');
        Schema::dropIfExists('coe_duty_rates');
    }
};
