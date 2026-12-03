<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE Unique Participant Code: what the faculty is shown about an OT besides the code
 * ("What information would show to the Faculty?" on Generate Unique Code).
 *
 * One row per course + batch + subject, the same key the codes are generated on. The
 * Unique Code itself is always shown, so it has no column. Saved by every Generate run for
 * that course + batch + subject, including one that finds every OT already coded.
 */
return new class extends Migration
{
    private const TABLE = 'coe_participant_code_display';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id('pk');

            // Same types as coe_participant_codes.
            $table->unsignedBigInteger('course_master_pk');
            $table->integer('batch')->comment('Matches student_master.batch (year as int)');
            $table->unsignedBigInteger('subject_master_pk');

            $table->boolean('show_ot_code')->default(false);
            $table->boolean('show_roll_number')->default(false);
            $table->boolean('show_ot_name')->default(false);
            $table->boolean('show_user_name')->default(false);

            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_date')->useCurrent();
            $table->unsignedBigInteger('modified_by')->nullable();
            $table->timestamp('modified_date')->nullable();

            $table->unique(['course_master_pk', 'batch', 'subject_master_pk'], 'coe_pcd_subject_unique');

            $table->foreign('course_master_pk', 'coe_pcd_course_fk')
                ->references('pk')->on('course_master');
            $table->foreign('subject_master_pk', 'coe_pcd_subject_fk')
                ->references('pk')->on('subject_master');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
