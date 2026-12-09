<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 1: OT nominations (BRD Feature D).
 *
 *  election_nomination          a submitted nomination: self, an accepted peer
 *                               request, or a DN/ADN nomination on shortfall.
 *                               Only SUBMITTED rows go to the draw.
 *  election_nomination_request  a peer nomination waiting for the nominee's consent.
 *
 * Both are keyed by course: the nomination window lives in election_rule (decision D-4).
 *
 * live_key / pending_key are set only while a row is live (SUBMITTED / PENDING) and
 * cleared otherwise, so a unique index on a nullable column enforces "one live
 * nomination per OT per post" and "one pending request per OT per post" on MySQL,
 * MariaDB and SQLite alike (NULLs never collide).
 *
 * No FK constraints, as in the rest of this module.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('election_nomination')) {
            Schema::create('election_nomination', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('election_post_pk');
                $table->unsignedBigInteger('house_group_pk');
                $table->unsignedBigInteger('nominee_student_pk');
                $table->string('source', 10);                     // SELF | PEER | DN_ADN
                $table->unsignedBigInteger('nominated_by_student_pk')->nullable();
                $table->unsignedBigInteger('nominated_by_employee_pk')->nullable();
                $table->unsignedBigInteger('election_nomination_request_pk')->nullable();
                $table->string('status', 12)->default('SUBMITTED'); // SUBMITTED | WITHDRAWN
                $table->string('live_key', 80)->nullable();
                $table->dateTime('consent_at')->nullable();
                $table->dateTime('submitted_at');
                $table->dateTime('withdrawn_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable(); // user_credentials.pk
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('live_key', 'election_nomination_live_unique');
                $table->index(['course_master_pk', 'nominee_student_pk', 'status'], 'election_nom_nominee_index');
                $table->index(['course_master_pk', 'house_group_pk', 'election_post_pk'], 'election_nom_house_post_index');
            });
        }

        if (! Schema::hasTable('election_nomination_request')) {
            Schema::create('election_nomination_request', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('election_post_pk');
                $table->unsignedBigInteger('house_group_pk');
                $table->unsignedBigInteger('nominator_student_pk');
                $table->unsignedBigInteger('nominee_student_pk');
                $table->string('message', 250)->nullable();
                // PENDING | ACCEPTED | DECLINED | WITHDRAWN | EXPIRED
                $table->string('status', 10)->default('PENDING');
                $table->string('pending_key', 80)->nullable();
                $table->dateTime('sent_at');
                $table->dateTime('responded_at')->nullable();
                // Visible to the nominee and the Super Admin only (BR-D9).
                $table->string('decline_reason_code', 20)->nullable();
                $table->string('decline_comment', 500)->nullable();
                $table->unsignedBigInteger('election_nomination_pk')->nullable();
                $table->dateTime('reminded_at')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('pending_key', 'election_nom_req_pending_unique');
                $table->index(['course_master_pk', 'nominee_student_pk', 'status'], 'election_nom_req_nominee_index');
                $table->index(['course_master_pk', 'nominator_student_pk'], 'election_nom_req_nominator_index');
                $table->index(['status', 'course_master_pk'], 'election_nom_req_status_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['election_nomination_request', 'election_nomination'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new \RuntimeException(
                    "Refusing to roll back: table {$table} has rows. Back it up and empty it with the DBA first."
                );
            }
        }

        Schema::dropIfExists('election_nomination_request');
        Schema::dropIfExists('election_nomination');
    }
};
