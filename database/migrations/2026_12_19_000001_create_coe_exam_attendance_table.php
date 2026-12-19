<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE → Examination Management → Attendance Records (decided 2026-12-18): COE marks each OT
 * Present / Absent at an exam paper, and Evaluation & Marks Entry reads it from here (no longer
 * from the timetable attendance module).
 *
 * One row per OT per paper, keyed like coe_evaluation_marks (drive + subject + component + OT,
 * not the component map's id, so a paper saved again in the faculty setup keeps its attendance).
 * No row = not marked.
 *
 * Type mapping, checked against the live schema (as coe_evaluation_marks):
 *   examination_drives.id   bigint UNSIGNED
 *   subject_master.pk       bigint UNSIGNED
 *   component_master.pk     bigint UNSIGNED
 *   student_master.pk       bigint (signed)
 *
 * Idempotent: does nothing when the table is there. Rollback drops it.
 */
return new class extends Migration
{
    private const TABLE = 'coe_exam_attendance';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id('pk');
            $table->unsignedBigInteger('examination_drive_id');
            $table->unsignedBigInteger('subject_master_pk');
            $table->unsignedBigInteger('component_master_pk');
            $table->bigInteger('student_master_pk');
            $table->tinyInteger('status')->comment('1=Present, 2=Absent');
            $table->string('remarks', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->comment('user_credentials.user_id');
            $table->timestamp('created_date')->useCurrent();
            $table->unsignedBigInteger('modified_by')->nullable()->comment('user_credentials.user_id');
            $table->timestamp('modified_date')->nullable();

            $table->unique(['examination_drive_id', 'subject_master_pk', 'component_master_pk', 'student_master_pk'], 'coe_ea_unique');
            $table->index('student_master_pk', 'coe_ea_student_index');

            $table->foreign('examination_drive_id', 'coe_ea_drive_fk')->references('id')->on('examination_drives')->cascadeOnDelete();
            $table->foreign('subject_master_pk', 'coe_ea_subject_fk')->references('pk')->on('subject_master');
            $table->foreign('component_master_pk', 'coe_ea_component_fk')->references('pk')->on('component_master');
            $table->foreign('student_master_pk', 'coe_ea_student_fk')->references('pk')->on('student_master');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
