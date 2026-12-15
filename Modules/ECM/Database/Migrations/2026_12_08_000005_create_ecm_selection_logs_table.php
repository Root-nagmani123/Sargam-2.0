<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change to a student's activities for one course through one choice link:
 * who did it (a student choosing, or an administrator assigning / changing), when,
 * and the activities before and after. Names are stored as they were at the time,
 * so the log still reads right if an activity is renamed later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecm_selection_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_master_pk');
            $table->unsignedBigInteger('course_master_pk');
            $table->unsignedBigInteger('choice_link_id')->nullable();
            // chosen | updated (student), assigned | changed (administrator)
            $table->string('action', 20);
            $table->text('activities_before')->nullable();
            $table->text('activities_after')->nullable();
            // user_credentials.pk of whoever made the change (legacy table, no foreign key)
            $table->unsignedBigInteger('done_by')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_master_pk', 'course_master_pk', 'choice_link_id'], 'ecm_sel_logs_student_course_link_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecm_selection_logs');
    }
};
