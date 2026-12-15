<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 0: per-course set-up (BRD "Club/ Society Election
 * Module" v1.0, sections 4 and 9; Figma "Election Rules" R1).
 *
 *  election_rule              one row of rules per course (Election Rules screen)
 *  election_body              the bodies of a course in display order: one per House
 *                             (a "House Group" of that course) and one per society
 *  election_responsibility    positions inside a body: OT positions given by draw
 *                             (Chief Steward, President, Member, ...) and staff
 *                             positions given by appointment (DN, ADN, clerk)
 *  election_post              the House-level posts OTs nominate for, and the body
 *                             each one feeds (NULL = the nominee's own House)
 *  office_bearer_assignment   who holds which responsibility, from when to when.
 *                             Phase 0 writes only DRAFT staff rows; later phases add
 *                             the OT rows and close rows instead of updating them.
 *
 * Houses are not copied into a table of their own: a House body points at the
 * course's existing House Group (group_type_master_course_master_map.pk).
 *
 * DDL for DBA approval.
 */
return new class extends Migration
{
    private const TABLES = [
        'office_bearer_assignment',
        'election_post',
        'election_responsibility',
        'election_body',
        'election_rule',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('election_rule')) {
            Schema::create('election_rule', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                // Card 2: Nominations. Datetimes are IST (app timezone Asia/Kolkata).
                $table->unsignedTinyInteger('max_nominations_per_ot')->default(2);
                $table->dateTime('nomination_open_at')->nullable();
                $table->dateTime('nomination_close_at')->nullable();
                // DN_ADN = the house's DN/ADN adds nominations; VACANT = seat left empty.
                $table->string('shortfall_mode', 16)->default('DN_ADN');
                // Card 3: Gender balance. At least ceil(seats / divisor) of each gender.
                $table->boolean('gender_rule_enabled')->default(1);
                $table->unsignedTinyInteger('gender_min_divisor')->default(3);
                // Card 4: OT_CHOOSES = the OT keeps one post; HIGHER_RANK = system keeps the better-ranked post.
                $table->string('two_post_mode', 16)->default('OT_CHOOSES');
                // Card 6: Who runs the draw (employee_master.pk).
                $table->unsignedBigInteger('draw_run_by_employee_pk')->nullable();
                $table->boolean('dn_must_attend')->default(1);
                $table->boolean('members_must_attend')->default(1);
                // Card 7: After the order is published.
                $table->boolean('revised_order_on_change')->default(1);
                $table->boolean('notify_on_change')->default(1);
                // ASK = ask the Super Admin each time; COPY; NEW_DRIVE.
                $table->string('carry_forward_mode', 16)->default('ASK');
                $table->unsignedBigInteger('copied_from_course_pk')->nullable();
                // user_credentials.pk
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('course_master_pk', 'election_rule_course_unique');
            });
        }

        if (! Schema::hasTable('election_body')) {
            Schema::create('election_body', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                // HOUSE or SOCIETY
                $table->string('kind', 10);
                $table->string('name', 255);
                // HOUSE: group_type_master_course_master_map.pk of the course's House Group.
                $table->unsignedBigInteger('house_group_pk')->nullable();
                // SOCIETY: club_society_master.pk when the society is in the master.
                $table->unsignedBigInteger('club_society_master_pk')->nullable();
                $table->unsignedSmallInteger('display_order')->default(0);
                $table->string('meeting_venue', 255)->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['course_master_pk', 'name'], 'election_body_course_name_unique');
                $table->index(['course_master_pk', 'display_order'], 'election_body_course_order_index');
            });
        }

        if (! Schema::hasTable('election_responsibility')) {
            Schema::create('election_responsibility', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('election_body_pk');
                $table->string('title', 100);
                // OT (given by draw among the body's members) or STAFF (appointed).
                $table->string('person_type', 5);
                $table->unsignedSmallInteger('seats')->default(1);
                // Order inside the body: staff first, then e.g. Chief Steward before Steward.
                $table->unsignedSmallInteger('rank_order')->default(0);
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['election_body_pk', 'title'], 'election_resp_body_title_unique');
            });
        }

        if (! Schema::hasTable('election_post')) {
            Schema::create('election_post', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->string('title', 100);
                $table->unsignedSmallInteger('seats_per_house')->default(1);
                // The body this post's selected OTs become members of. NULL = their own House.
                $table->unsignedBigInteger('feeds_body_pk')->nullable();
                // Where the gender rule is checked: STAGE1 (per House), STAGE2 (across Houses), NONE.
                $table->string('gender_rule', 8)->default('STAGE1');
                $table->unsignedSmallInteger('display_order')->default(0);
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['course_master_pk', 'title'], 'election_post_course_title_unique');
            });
        }

        if (! Schema::hasTable('office_bearer_assignment')) {
            Schema::create('office_bearer_assignment', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('election_responsibility_pk');
                // OT -> student_pk (student_master.pk); STAFF -> employee_pk (employee_master.pk).
                $table->string('person_type', 5);
                $table->unsignedBigInteger('student_pk')->nullable();
                $table->unsignedBigInteger('employee_pk')->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                // DRAW, REPLACEMENT, COPY, MANUAL
                $table->string('appointed_via', 12);
                $table->unsignedBigInteger('election_draw_run_pk')->nullable();
                $table->unsignedSmallInteger('draw_rank')->nullable();
                $table->unsignedBigInteger('source_assignment_pk')->nullable();
                // DRAFT (before the order is published), ACTIVE, ENDED, VACANT
                $table->string('status', 8);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->index(['course_master_pk', 'status'], 'ob_assignment_course_status_index');
                $table->index(['election_responsibility_pk', 'status'], 'ob_assignment_resp_status_index');
                $table->index('student_pk', 'ob_assignment_student_index');
                $table->index('employee_pk', 'ob_assignment_employee_index');
            });
        }
    }

    public function down(): void
    {
        // Same guard as the other society/ migrations (PR #340 F-008): never drop a
        // table that holds rows, since up() may not have created it. Checked for all
        // five before dropping any, so a refusal leaves the schema whole.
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
