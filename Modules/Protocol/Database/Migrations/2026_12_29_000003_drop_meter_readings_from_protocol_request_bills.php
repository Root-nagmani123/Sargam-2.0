<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = array_values(array_filter(
            ['meter_start', 'meter_end'],
            fn (string $column): bool => Schema::hasColumn('protocol_request_bills', $column)
        ));

        if ($columns) {
            Schema::table('protocol_request_bills', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        $hasMeterStart = Schema::hasColumn('protocol_request_bills', 'meter_start');
        $hasMeterEnd = Schema::hasColumn('protocol_request_bills', 'meter_end');

        if (!$hasMeterStart || !$hasMeterEnd) {
            Schema::table('protocol_request_bills', function (Blueprint $table) use ($hasMeterStart, $hasMeterEnd) {
                if (!$hasMeterStart) {
                    $table->decimal('meter_start', 12, 2)->nullable();
                }
                if (!$hasMeterEnd) {
                    $table->decimal('meter_end', 12, 2)->nullable();
                }
            });
        }
    }
};
