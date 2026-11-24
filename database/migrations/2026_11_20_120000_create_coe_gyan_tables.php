<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gyan (Moodle) marks for COE examination drive components whose Evaluation
 * Through is "Gyan". Four new tables; final marks still go to coe_evaluation_marks
 * (as draft, through ResultMarksService) — nothing existing is altered.
 *
 *   coe_gyan_component_links  which Gyan course a drive component uses
 *   coe_gyan_activity_links   the assignments / quizzes selected for it
 *   coe_gyan_fetched_marks    marks fetched from Gyan, per OT per activity (review before use)
 *   coe_gyan_sync_runs        one row per Fetch: status, counts, sanitised error
 *
 * A component is keyed by drive + subject + component (the coe_evaluation_marks key),
 * NOT by examination_drive_component_maps.id: saving the setup page deletes and
 * re-creates those rows, which would orphan anything tied to their id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coe_gyan_component_links')) {
            Schema::create('coe_gyan_component_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('examination_drive_id');
                $table->unsignedBigInteger('subject_master_pk');
                $table->unsignedBigInteger('component_master_pk');
                $table->unsignedBigInteger('faculty_master_pk')->nullable()->comment('faculty_master.pk who configured it');
                $table->unsignedBigInteger('moodle_course_id');
                $table->string('moodle_course_name', 255)->nullable()->comment('Snapshot for display');
                $table->string('aggregation', 20)->default('sum_scaled')->comment('How several activities make one component mark');
                $table->unsignedBigInteger('created_by')->nullable()->comment('user_credentials.user_id');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['examination_drive_id', 'subject_master_pk', 'component_master_pk'], 'coe_gcl_component_unique');
                $table->foreign('examination_drive_id', 'coe_gcl_drive_fk')->references('id')->on('examination_drives')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('coe_gyan_sync_runs')) {
            Schema::create('coe_gyan_sync_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('gyan_component_link_id');
                $table->unsignedBigInteger('examination_drive_id');
                $table->string('trigger', 20)->default('manual')->comment('manual | scheduled');
                $table->string('status', 20)->comment('running | completed | failed');
                $table->unsignedInteger('students_total')->default(0);
                $table->unsignedInteger('graded')->default(0)->comment('Fetched cells with a grade');
                $table->unsignedInteger('not_graded')->default(0);
                $table->unsignedInteger('unmapped')->default(0)->comment('OTs with no Gyan account');
                $table->string('error', 500)->nullable()->comment('Sanitised: never the token, names or marks');
                $table->unsignedBigInteger('triggered_by')->nullable()->comment('user_credentials.user_id');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['gyan_component_link_id', 'status'], 'coe_gsr_link_status_index');
                $table->foreign('gyan_component_link_id', 'coe_gsr_link_fk')->references('id')->on('coe_gyan_component_links')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('coe_gyan_activity_links')) {
            Schema::create('coe_gyan_activity_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('gyan_component_link_id');
                $table->string('activity_type', 10)->comment('assign | quiz');
                $table->unsignedBigInteger('moodle_instance_id')->comment('assign.id / quiz.id = gradebook iteminstance');
                $table->unsignedBigInteger('moodle_cmid')->nullable()->comment('Course module id');
                $table->string('name', 255);
                $table->decimal('grade_max', 8, 2)->nullable();
                $table->timestamp('missing_since')->nullable()->comment('Not found in Gyan at the last fetch (deleted / hidden)');
                $table->timestamps();

                $table->unique(['gyan_component_link_id', 'activity_type', 'moodle_instance_id'], 'coe_gal_activity_unique');
                $table->foreign('gyan_component_link_id', 'coe_gal_link_fk')->references('id')->on('coe_gyan_component_links')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('coe_gyan_fetched_marks')) {
            Schema::create('coe_gyan_fetched_marks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('gyan_activity_link_id');
                // Signed — matches student_master.pk (as coe_evaluation_marks does).
                $table->bigInteger('student_master_pk');
                $table->unsignedBigInteger('moodle_user_id')->nullable()->comment('Resolved server-side by username');
                $table->decimal('grade_raw', 8, 2)->nullable();
                $table->decimal('grade_max', 8, 2)->nullable();
                $table->string('state', 20)->comment('graded | not_graded | needs_update | not_enrolled | unmapped');
                $table->boolean('is_hidden')->default(false);
                $table->boolean('is_overridden')->default(false);
                $table->timestamp('graded_at')->nullable();
                $table->unsignedBigInteger('sync_run_id')->nullable();
                $table->timestamp('fetched_at');
                $table->timestamps();

                // One row per OT per activity: a fetch updates in place, never duplicates.
                $table->unique(['gyan_activity_link_id', 'student_master_pk'], 'coe_gfm_unique');
                $table->index('student_master_pk', 'coe_gfm_student_index');
                $table->foreign('gyan_activity_link_id', 'coe_gfm_activity_fk')->references('id')->on('coe_gyan_activity_links')->cascadeOnDelete();
                $table->foreign('student_master_pk', 'coe_gfm_student_fk')->references('pk')->on('student_master');
                $table->foreign('sync_run_id', 'coe_gfm_run_fk')->references('id')->on('coe_gyan_sync_runs')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coe_gyan_fetched_marks');
        Schema::dropIfExists('coe_gyan_activity_links');
        Schema::dropIfExists('coe_gyan_sync_runs');
        Schema::dropIfExists('coe_gyan_component_links');
    }
};
