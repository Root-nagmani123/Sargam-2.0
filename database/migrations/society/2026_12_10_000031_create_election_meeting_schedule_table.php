<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club and Society Result Drive -> House meeting schedule (Figma "Publish Randomisation
 * Schedule"): where and when each House holds the meeting at which its Stage 1 draw is run.
 *
 *  election_meeting_schedule  one row per course and House. DRAFT until the Super Admin
 *                             publishes it; publishing tells the House's OTs and its DN/ADN.
 *                             A published schedule is changed only by cancelling it (back to
 *                             DRAFT, everyone told) and publishing again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('election_meeting_schedule')) {
            Schema::create('election_meeting_schedule', function (Blueprint $table) {
                $table->bigIncrements('pk');
                $table->unsignedBigInteger('course_master_pk');
                $table->unsignedBigInteger('house_group_pk');
                $table->string('venue', 255);
                $table->date('meeting_date');
                $table->time('start_time');
                $table->time('end_time');
                $table->string('status', 10)->default('DRAFT'); // DRAFT | PUBLISHED
                $table->dateTime('published_at')->nullable();    // IST
                $table->unsignedBigInteger('published_by')->nullable(); // user_credentials.pk
                $table->dateTime('cancelled_at')->nullable();    // last cancellation, IST
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('created_date')->useCurrent();
                $table->timestamp('updated_date')->useCurrent()->useCurrentOnUpdate();
                $table->unique(['course_master_pk', 'house_group_pk'], 'election_meeting_schedule_house_unique');
            });
        }
    }

    public function down(): void
    {
        // up() skips a table that already exists; never drop one that holds rows.
        if (Schema::hasTable('election_meeting_schedule') && DB::table('election_meeting_schedule')->exists()) {
            throw new \RuntimeException(
                'Refusing to roll back: table election_meeting_schedule has rows. Back it up and empty it with the DBA first.'
            );
        }
        Schema::dropIfExists('election_meeting_schedule');
    }
};
