<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocol_academy_fare_masters', function (Blueprint $table) {
            $table->id();
            $table->string('place', 150)->unique();
            $table->decimal('distance', 10, 2);
            $table->decimal('one_way_price', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_academy_fare_masters');
    }
};
