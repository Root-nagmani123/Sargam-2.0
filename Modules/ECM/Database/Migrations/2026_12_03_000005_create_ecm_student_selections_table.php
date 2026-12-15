<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_student_selections', function (Blueprint $table) {
            $table->id();
            // student_master.pk, course_master.pk and group_type_master_course_master_map.pk.
            // Indexed only, no foreign keys: shared legacy tables.
            $table->unsignedBigInteger('student_master_pk');
            $table->unsignedBigInteger('course_master_pk');
            // The student's group whose ECM limits applied; null when the course has none set
            $table->unsignedBigInteger('group_map_pk')->nullable();
            $table->foreignId('ecm_master_id')->constrained('ecm_masters');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // A student chooses once per course
            $table->unique(['student_master_pk', 'course_master_pk']);
            // Seat counting: selections of one ECM within one group
            $table->index(['group_map_pk', 'ecm_master_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_student_selections');
    }
};
