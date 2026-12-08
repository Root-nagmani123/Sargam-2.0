<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, BRD Addendum v1.1 Features E, F and I (§8 Data requirements):
 * activities that the elected office bearers of the Officers' Mess and the Societies post,
 * their photos, co-organisers, participants, join requests and an append-only change log.
 *
 * Main goal, arrangements and the participant list are for the Super Admin and the
 * creator only (NF-10); the screens enforce that, not the schema. Participants are never
 * hard-deleted: removed_at marks one taken off.
 */
return new class extends Migration
{
    private const TABLES = [
        'society_activity_change_log',
        'society_activity_join_request',
        'society_activity_participant',
        'society_activity_organiser',
        'society_activity_photo',
        'society_activity',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('society_activity')) {
            Schema::create('society_activity', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('election_body_pk');           // the Mess or a Society (kind SOCIETY)
                $table->unsignedBigInteger('created_by_student_pk');      // the OT who posted it (E-11)
                $table->string('title', 150);
                $table->string('category', 20)->nullable();               // SOCIAL_SERVICE | CULTURAL | SPORTS | TALK | PUBLICATION | OTHER
                $table->dateTime('start_at')->nullable();                 // IST
                $table->dateTime('end_at')->nullable();
                $table->string('venue', 255)->nullable();
                $table->text('description')->nullable();                  // public (section 2)
                // Section 4: Super Admin and creator only
                $table->text('main_goal')->nullable();
                $table->text('arrangements')->nullable();
                $table->unsignedInteger('expected_participants')->nullable();
                $table->unsignedSmallInteger('staff_volunteers')->default(0); // Q-10: staff as a count
                $table->string('outcome_note', 500)->nullable();
                // Section 3: who can join (Feature F)
                $table->boolean('allow_join')->default(0);
                $table->boolean('auto_approve')->default(0);
                $table->unsignedInteger('max_participants')->nullable();
                $table->dateTime('join_close_at')->nullable();
                $table->string('who_can_join', 10)->default('COURSE');   // COURSE | HOUSE (the creator's)
                // DRAFT | PUBLISHED; Upcoming, Live now and Completed follow from the times
                $table->string('status', 10)->default('DRAFT');
                $table->dateTime('published_at')->nullable();
                $table->dateTime('hidden_at')->nullable();                 // E-22
                $table->unsignedBigInteger('hidden_by')->nullable();      // user_credentials.pk
                $table->string('hidden_reason', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();     // user_credentials.pk
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->index(['course_master_pk', 'status', 'start_at'], 'society_activity_course_index');
                $table->index(['election_body_pk', 'status'], 'society_activity_body_index');
            });
        }

        if (! Schema::hasTable('society_activity_photo')) {
            Schema::create('society_activity_photo', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('society_activity_pk');
                $table->string('path', 255);                              // public disk, original kept (NF-12)
                $table->string('original_name', 255)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();

                $table->index('society_activity_pk', 'society_activity_photo_activity_index');
            });
        }

        if (! Schema::hasTable('society_activity_organiser')) {
            Schema::create('society_activity_organiser', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('society_activity_pk');
                $table->unsignedBigInteger('student_pk');                 // an office bearer of the body
                $table->timestamp('created_date')->useCurrent();

                $table->unique(['society_activity_pk', 'student_pk'], 'society_activity_organiser_unique');
            });
        }

        if (! Schema::hasTable('society_activity_participant')) {
            Schema::create('society_activity_participant', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('society_activity_pk');
                $table->unsignedBigInteger('student_pk');
                // ADDED_BY_CREATOR | JOIN_REQUEST | AUTO_JOINED | ON_THE_SPOT
                $table->string('source', 20);
                $table->string('role_in_activity', 100)->nullable();
                $table->unsignedBigInteger('added_by_student_pk')->nullable();
                $table->dateTime('added_at');
                $table->dateTime('removed_at')->nullable();
                // "<activity>:<student>" while taking part, NULL once removed: one live row each
                $table->string('live_key', 60)->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('live_key', 'society_activity_participant_live_unique');
                $table->index(['society_activity_pk', 'removed_at'], 'society_activity_participant_index');
            });
        }

        if (! Schema::hasTable('society_activity_join_request')) {
            Schema::create('society_activity_join_request', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('society_activity_pk');
                $table->unsignedBigInteger('student_pk');
                $table->string('message', 250)->nullable();
                // PENDING | APPROVED | DECLINED | CANCELLED | AUTO_DECLINED
                $table->string('status', 14)->default('PENDING');
                $table->dateTime('requested_at');
                $table->unsignedBigInteger('decided_by_student_pk')->nullable();
                $table->dateTime('decided_at')->nullable();
                // "<activity>:<student>" while PENDING or APPROVED: one active request per OT
                $table->string('active_key', 60)->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('active_key', 'society_activity_join_active_unique');
                $table->index(['society_activity_pk', 'status'], 'society_activity_join_index');
            });
        }

        if (! Schema::hasTable('society_activity_change_log')) {
            Schema::create('society_activity_change_log', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('society_activity_pk');
                $table->unsignedBigInteger('changed_by')->nullable();     // user_credentials.pk
                $table->unsignedBigInteger('changed_by_student_pk')->nullable();
                $table->dateTime('changed_at');
                $table->string('field', 60);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();

                $table->index(['society_activity_pk', 'changed_at'], 'society_activity_change_index');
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
