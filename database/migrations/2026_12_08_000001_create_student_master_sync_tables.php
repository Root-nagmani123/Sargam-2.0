<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit trail for "Sync Student Master from FC Forms".
     *
     * Every value the sync writes into student_master is recorded here with the value it
     * replaced, so a run can be listed, reviewed and undone. Only empty columns are ever
     * filled, so old_value is normally NULL or '' — it is still stored, because "empty"
     * covers '' and 0 as well as NULL and undo must put back exactly what was there.
     */
    public function up(): void
    {
        if (! Schema::hasTable('student_master_sync_runs')) {
            Schema::create('student_master_sync_runs', function (Blueprint $table) {
                $table->id();
                // page | migration | command
                $table->string('source', 20);
                $table->unsignedBigInteger('actor_user_pk')->nullable();
                $table->json('field_groups')->nullable();
                $table->unsignedInteger('students_selected')->default(0);
                $table->unsignedInteger('students_updated')->default(0);
                $table->unsignedInteger('fields_filled')->default(0);
                $table->unsignedInteger('photos_copied')->default(0);
                $table->timestamp('created_at')->nullable();
                $table->timestamp('undone_at')->nullable();
                $table->unsignedBigInteger('undone_by')->nullable();
            });
        }

        if (! Schema::hasTable('student_master_sync_changes')) {
            Schema::create('student_master_sync_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('run_id')->index();
                $table->unsignedBigInteger('student_master_pk')->index();
                $table->string('column_name', 64);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                // public-disk path of a photo file the run created, deleted again on undo
                $table->string('file_created', 255)->nullable();
                $table->boolean('reverted')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_master_sync_changes');
        Schema::dropIfExists('student_master_sync_runs');
    }
};
