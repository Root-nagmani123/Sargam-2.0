<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several choice links (drives) may run for the same group type and course, so a
 * student's choices now belong to the link they were made through:
 *  - the unique key gains choice_link_id: the same activity may be chosen again in a
 *    later drive (when that link allows it);
 *  - ecm_choice_links.allow_repeat: 1 (Enable) lets a student choose again an activity
 *    they chose through an earlier link of the same group type and course; 0 (Disable)
 *    blocks those activities on this link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_student_selections', function (Blueprint $table) {
            // New key first: it also serves lookups by (student, course).
            $table->unique(['student_master_pk', 'course_master_pk', 'ecm_master_id', 'choice_link_id'], 'ecm_sel_student_course_ecm_link_unique');
            $table->dropUnique('ecm_sel_student_course_ecm_unique');
        });

        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->boolean('allow_repeat')->default(true)->after('selection_mode');
        });
    }

    /** Fails if a student already chose the same activity in a course through two links. */
    public function down(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->dropColumn('allow_repeat');
        });

        Schema::table('ecm_student_selections', function (Blueprint $table) {
            $table->unique(['student_master_pk', 'course_master_pk', 'ecm_master_id'], 'ecm_sel_student_course_ecm_unique');
            $table->dropUnique('ecm_sel_student_course_ecm_link_unique');
        });
    }
};
