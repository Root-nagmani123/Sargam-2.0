<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

        // Table created by hand: add what is missing. Check its id type and unique index manually.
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
        Schema::dropIfExists('vehicle_types');
    }
};
