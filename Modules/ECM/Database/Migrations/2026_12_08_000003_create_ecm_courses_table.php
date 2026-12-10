<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The courses the ECM module works with: only these appear in the module's course
 * dropdowns (choice links, limits, selections). Empty table = every active course.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_courses', function (Blueprint $table) {
            $table->id();
            // course_master.pk (legacy table, no foreign key).
            $table->unsignedBigInteger('course_master_pk')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_courses');
    }
};
