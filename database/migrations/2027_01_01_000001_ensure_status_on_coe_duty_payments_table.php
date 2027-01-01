<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * COE Duty Pay › Payment status: "Unknown column 'status'" on a server whose coe_duty_payments never
 * got the columns of 2026_12_31_000001 (not run there, or recorded as run while the table was missing).
 * Runs that migration's steps again under a new name: each column / table is added only if missing, so
 * it changes nothing where they exist. Fails, instead of being recorded as run, when it could not.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coe_duty_payments')) {
            throw new RuntimeException('coe_duty_payments is missing: run 2026_12_30_000003_create_coe_duty_pay_tables first.');
        }

        (require __DIR__ . '/2026_12_31_000001_add_status_to_coe_duty_payments_table.php')->up();

        if (! Schema::hasColumn('coe_duty_payments', 'status') || ! Schema::hasTable('coe_duty_payment_logs')) {
            throw new RuntimeException('coe_duty_payments.status or coe_duty_payment_logs was not created.');
        }
    }

    public function down(): void
    {
        // The columns belong to 2026_12_31_000001, whose rollback removes them.
    }
};
