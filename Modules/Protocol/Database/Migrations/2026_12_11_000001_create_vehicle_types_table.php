<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehicle_types')) {
            Schema::create('vehicle_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 50)->unique();
                $table->boolean('status')->default(true);
            });
        }

        // Table created by hand: add what is missing. The next migration follows its id type.
        foreach (['name', 'status'] as $column) {
            if (! Schema::hasColumn('vehicle_types', $column)) {
                Schema::table('vehicle_types', function (Blueprint $table) use ($column) {
                    $column === 'name'
                        ? $table->string('name', 50)->nullable()
                        : $table->boolean('status')->default(true);
                });
            }
        }
    }

    public function down(): void
    {
        // The table may have been created by hand before this migration, so keep it if it holds types;
        // up() accepts an existing table
        if (Schema::hasTable('vehicle_types') && ! DB::table('vehicle_types')->exists()) {
            Schema::drop('vehicle_types');
        }
    }
};
