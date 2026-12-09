<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('protocol_request_bills')) {
            throw new RuntimeException('Create protocol_request_bills before expanding its total amount precision.');
        }

        DB::statement('ALTER TABLE protocol_request_bills MODIFY total_amount DECIMAL(20, 2) NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('protocol_request_bills')->where('total_amount', '>=', 1000000000000)->exists()) {
            throw new RuntimeException('Cannot reduce bill precision while a total is at least 1,000,000,000,000.');
        }

        DB::statement('ALTER TABLE protocol_request_bills MODIFY total_amount DECIMAL(14, 2) NOT NULL');
    }
};
