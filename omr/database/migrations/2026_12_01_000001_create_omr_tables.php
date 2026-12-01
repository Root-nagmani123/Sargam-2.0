<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The OMR module's three tables, as the OMR app's own migrations left them (its 9 migrations
 * folded into one). Idempotent: `exams` and `sheets` already exist on the Sargam database
 * (copied from the OMR app), so only a missing table is created; nothing existing is altered.
 *
 *     exams        an OMR exam, linked to a Sargam paper by drive_component_map_id
 *     sheets       one scanned answer sheet (roll number, answers, score, status)
 *     candidates   the exam's candidate list: roll number -> name (names the scanned sheets)
 *
 * sheets.reviewed_by holds the Sargam user (user_credentials.pk); no foreign key, as in the
 * copy already on the Sargam database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exams')) {
            Schema::create('exams', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('course', 150)->nullable();
                $table->unsignedBigInteger('course_master_pk')->nullable()->index();
                $table->unsignedBigInteger('drive_component_map_id')->nullable()->index();
                $table->unsignedBigInteger('examination_drive_id')->nullable()->index();
                $table->unsignedBigInteger('subject_master_pk')->nullable()->index();
                $table->unsignedBigInteger('component_master_pk')->nullable()->index();
                $table->string('subject_name', 200)->nullable();
                $table->string('component_name', 100)->nullable();
                $table->string('exam_mode', 30)->nullable();
                $table->string('exam_type', 30)->nullable();
                $table->date('exam_date')->nullable();
                $table->unsignedSmallInteger('total_questions')->default(150);
                $table->decimal('marks_correct', 6, 2)->default(1);
                $table->decimal('marks_wrong', 6, 2)->default(0);
                $table->decimal('max_marks', 6, 2)->nullable();
                $table->decimal('passing_marks', 6, 2)->nullable();
                $table->json('answer_key')->nullable();
                $table->string('key_scan_path')->nullable();
                $table->json('sheet_design')->nullable();
                $table->json('sheet_template')->nullable();
                $table->json('sheet_design_history')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sheets')) {
            Schema::create('sheets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
                $table->string('upload_name');
                $table->string('path');
                $table->string('file_hash', 40)->nullable()->index();
                $table->unsignedSmallInteger('page')->default(1);
                $table->string('candidate_name')->nullable();
                $table->string('name_source', 10)->nullable();
                $table->string('name_image')->nullable();
                $table->string('name_read', 60)->nullable();
                $table->string('roll_number', 20)->nullable()->index();
                $table->json('roll_detail')->nullable();
                $table->string('ot_code', 12)->nullable()->index();
                $table->json('ot_detail')->nullable();
                $table->string('series', 1)->nullable();
                $table->string('upload_series', 1)->nullable();
                $table->json('answers')->nullable();
                $table->json('fills')->nullable();
                $table->json('review')->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->text('error')->nullable();
                $table->unsignedSmallInteger('correct')->default(0);
                $table->unsignedSmallInteger('wrong')->default(0);
                $table->unsignedSmallInteger('multiple')->default(0);
                $table->unsignedSmallInteger('blank')->default(0);
                $table->unsignedSmallInteger('max_questions')->default(0);
                $table->decimal('score', 8, 2)->default(0);
                $table->decimal('percentage', 6, 2)->default(0);
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('candidates')) {
            Schema::create('candidates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
                $table->string('roll_number', 20);
                $table->string('name', 150);
                $table->timestamps();
                $table->unique(['exam_id', 'roll_number']);
            });
        }
    }

    /** Drops only `candidates`: exams and sheets hold scanned results and are never dropped here. */
    public function down(): void
    {
        Schema::dropIfExists('candidates');
    }
};
