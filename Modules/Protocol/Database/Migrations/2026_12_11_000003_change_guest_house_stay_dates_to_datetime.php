<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE protocol_guest_houses MODIFY date_from DATETIME NOT NULL, MODIFY date_to DATETIME NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE protocol_guest_houses MODIFY date_from DATE NOT NULL, MODIFY date_to DATE NOT NULL');
    }
};
