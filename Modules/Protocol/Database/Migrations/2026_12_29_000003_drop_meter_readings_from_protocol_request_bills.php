<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Readings behind bills already issued; kept so an old bill's km can still be checked */
    private const ARCHIVE = 'protocol_request_bill_meter_readings';

    public function up(): void
    {
        $columns = array_values(array_filter(
            ['meter_start', 'meter_end'],
            fn (string $column): bool => Schema::hasColumn('protocol_request_bills', $column)
        ));

        // Both columns only: one alone means an earlier run already archived the readings
        if (count($columns) === 2) {
            if (! Schema::hasTable(self::ARCHIVE)) {
                Schema::create(self::ARCHIVE, function (Blueprint $table) {
                    $table->unsignedBigInteger('protocol_request_bill_id')->primary();
                    $table->decimal('meter_start', 12, 2)->nullable();
                    $table->decimal('meter_end', 12, 2)->nullable();
                });
            }
            DB::table(self::ARCHIVE)->insertOrIgnore(
                DB::table('protocol_request_bills')
                    ->where(fn ($q) => $q->whereNotNull('meter_start')->orWhereNotNull('meter_end'))
                    ->get(['id as protocol_request_bill_id', 'meter_start', 'meter_end'])
                    ->map(fn ($row) => (array) $row)->all()
            );
        }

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

        if (Schema::hasTable(self::ARCHIVE)) {
            foreach (DB::table(self::ARCHIVE)->get() as $row) {
                DB::table('protocol_request_bills')->where('id', $row->protocol_request_bill_id)
                    ->update(['meter_start' => $row->meter_start, 'meter_end' => $row->meter_end]);
            }
            Schema::drop(self::ARCHIVE);
        }
    }
};
