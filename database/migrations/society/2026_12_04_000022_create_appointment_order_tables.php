<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 3: the appointment order (BRD Feature A; Figma 11 to 13).
 *
 *  appointment_order      the original order of a course and, from Phase 4, each
 *                         corrigendum. DRAFT holds the letterhead fields while the
 *                         Super Admin prepares it; PUBLISHED is immutable.
 *  office_bearer_change   Change History, append-only. Phase 3 writes the PUBLISH
 *                         entry; Phase 4 adds REPLACE, ROLE_CHANGE and REMOVE.
 *
 * No FK constraints, as in the rest of this module.
 */
return new class extends Migration
{
    private const TABLES = ['office_bearer_change', 'appointment_order'];

    public function up(): void
    {
        if (! Schema::hasTable('appointment_order')) {
            Schema::create('appointment_order', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->string('type', 12)->default('ORIGINAL');          // ORIGINAL | CORRIGENDUM
                $table->string('order_no', 100);
                $table->unsignedSmallInteger('corr_no')->default(0);      // 0 for the original
                $table->date('order_date');
                $table->unsignedBigInteger('signed_by_employee_pk');
                $table->string('signer_designation', 255);
                $table->text('intro');
                $table->string('pdf_path', 255)->nullable();              // private disk, once published
                $table->string('status', 10)->default('DRAFT');           // DRAFT | PUBLISHED
                $table->dateTime('published_at')->nullable();
                $table->unsignedBigInteger('published_by')->nullable();   // user_credentials.pk
                $table->unsignedBigInteger('notice_pk')->nullable();      // the Sargam circular
                $table->unsignedBigInteger('parent_order_pk')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['course_master_pk', 'type', 'corr_no'], 'appointment_order_course_corr_unique');
            });
        }

        if (! Schema::hasTable('office_bearer_change')) {
            Schema::create('office_bearer_change', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                // PUBLISH | REPLACE | ROLE_CHANGE | REMOVE | COPY
                $table->string('change_type', 12);
                $table->unsignedBigInteger('old_assignment_pk')->nullable();
                $table->unsignedBigInteger('new_assignment_pk')->nullable();
                $table->string('reason_code', 30)->nullable();
                $table->string('remarks', 500)->nullable();
                $table->text('justification')->nullable();
                $table->date('effective_date');
                $table->unsignedBigInteger('changed_by')->nullable();     // user_credentials.pk
                $table->dateTime('changed_at');
                $table->unsignedBigInteger('appointment_order_pk')->nullable();
                $table->timestamp('created_date')->useCurrent();

                $table->index(['course_master_pk', 'changed_at'], 'ob_change_course_index');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new \RuntimeException(
                    "Refusing to roll back: table {$name} has rows. Back it up and empty it with the DBA first."
                );
            }
        }

        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }
    }
};
