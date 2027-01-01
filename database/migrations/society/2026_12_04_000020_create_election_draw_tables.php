<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 2: the House draws (BRD Feature E, Stage 1 and the
 * Chief Steward draw; Figma 05 to 09).
 *
 *  election_draw_run         one locked draw, with its Run ID (RND-FC101-KJ-01). Stage 1
 *                            draws every post of a House at once; CHIEF draws the Chief
 *                            Steward from the House's final Stewards; STAGE2 allocates a
 *                            society's positions among its members from all Houses (Phase 3).
 *                            One of each per House or society.
 *  election_draw_rank        the shuffled order of one post in one run. `outcome` and
 *                            `remark` are the draw's result and never change once written;
 *                            `seat` follows the seat after the draw (HELD, RELEASED in a
 *                            two-post choice, FILLED as the replacement).
 *  election_two_post_choice  an OT selected for two posts keeps one (Figma 08). Written
 *                            once and never updated, except to record who fills an open
 *                            seat (decision D-1).
 *
 * No FK constraints, as in the rest of this module.
 */
return new class extends Migration
{
    private const TABLES = ['election_two_post_choice', 'election_draw_rank', 'election_draw_run'];

    public function up(): void
    {
        if (! Schema::hasTable('election_draw_run')) {
            Schema::create('election_draw_run', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('house_group_pk')->nullable();   // STAGE1, CHIEF
                $table->unsignedBigInteger('election_body_pk')->nullable(); // STAGE2: the society
                $table->string('stage', 8);                              // STAGE1 | CHIEF | STAGE2
                // One run per stage per House or body: "H<house>:STAGE1", "B<body>:STAGE2".
                $table->string('scope_key', 40);
                $table->string('run_code', 40);
                $table->string('venue', 255)->nullable();            // optional on the Chief Steward draw
                $table->dateTime('run_at');                              // IST, as entered
                $table->unsignedBigInteger('run_by_employee_pk')->nullable(); // IT Technical Assistant
                $table->unsignedBigInteger('witness_employee_pk')->nullable(); // DN/ADN present
                $table->string('remarks', 500)->nullable();
                $table->dateTime('locked_at');
                $table->unsignedBigInteger('created_by')->nullable();    // user_credentials.pk
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique('run_code', 'election_draw_run_code_unique');
                $table->unique(['course_master_pk', 'scope_key'], 'election_draw_run_scope_unique');
            });
        }

        if (! Schema::hasTable('election_draw_rank')) {
            Schema::create('election_draw_rank', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('election_draw_run_pk');
                $table->unsignedBigInteger('election_post_pk');
                $table->unsignedBigInteger('student_pk');
                $table->unsignedSmallInteger('rank_no');
                // CHIEF and STAGE2: the position this draw position gives (Chief Steward, President, ...).
                $table->unsignedBigInteger('election_responsibility_pk')->nullable();
                $table->string('gender', 1)->nullable();                // F | M, as recorded at the draw
                // SELECTED | MOVED_UP | SKIPPED_GENDER | BELOW_LIMIT | ADDED | CHIEF | STEWARD | POSITION
                $table->string('outcome', 16);
                $table->string('remark', 255)->nullable();
                $table->string('seat', 10)->nullable();                 // HELD | RELEASED | FILLED
                $table->string('seat_remark', 255)->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['election_draw_run_pk', 'election_post_pk', 'rank_no'], 'election_draw_rank_order_unique');
                $table->unique(['election_draw_run_pk', 'election_post_pk', 'student_pk'], 'election_draw_rank_student_unique');
            });
        }

        if (! Schema::hasTable('election_two_post_choice')) {
            Schema::create('election_two_post_choice', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('election_draw_run_pk');
                $table->unsignedBigInteger('student_pk');
                $table->unsignedBigInteger('kept_post_pk');
                $table->unsignedBigInteger('released_post_pk');
                $table->string('mode', 12);                              // OT_CHOOSES | HIGHER_RANK
                $table->unsignedBigInteger('replacement_student_pk')->nullable();
                // NEXT_IN_ORDER | DN_ADN | VACANT; NULL while the seat is open (decision D-1)
                $table->string('replacement_via', 14)->nullable();
                $table->string('open_reason', 10)->nullable();          // GENDER | NONE_LEFT
                $table->unsignedBigInteger('confirmed_by_employee_pk')->nullable();
                $table->string('remarks', 500)->nullable();
                $table->dateTime('confirmed_at');
                $table->unsignedBigInteger('filled_by_employee_pk')->nullable();
                $table->dateTime('filled_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['election_draw_run_pk', 'student_pk', 'released_post_pk'], 'election_two_post_unique');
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
