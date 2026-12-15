<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A choice link may allow several ECMs per course, so a student now has one row
 * per (course, ECM) instead of one per course. "One per course" for single-choice
 * links is enforced by EcmSelectionService under a row lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_student_selections', function (Blueprint $table) {
            // Add the new key first: it also serves lookups by (student, course).
            $table->unique(['student_master_pk', 'course_master_pk', 'ecm_master_id'], 'ecm_sel_student_course_ecm_unique');
            $table->dropUnique(['student_master_pk', 'course_master_pk']);
        });
    }

    /** Fails if a student already has more than one ECM in a course. */
    public function down(): void
    {
        Schema::table('ecm_student_selections', function (Blueprint $table) {
            $table->unique(['student_master_pk', 'course_master_pk']);
            $table->dropUnique('ecm_sel_student_course_ecm_unique');
        });
    }
};
