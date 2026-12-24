<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * My Timetable → Google Calendar (config/gcal.php).
 *
 * gcal_event_links   one row per timetable session that has a Google event. No
 *                    foreign key to timetable: delete_event() removes the row
 *                    outright, and the link has to outlive it so the Google
 *                    event can still be cancelled.
 * gcal_share_targets who receives a person's sessions: their own address from
 *                    student_master / faculty_master (auto), or one they typed
 *                    on My Timetable (manual).
 * gcal_share_logs    every attempt, successful or not: the "sharing status"
 *                    record the requirement asks for.
 * gcal_feed_tokens   secret subscription links (see below).
 *
 * Faculty receive Google invitations; Officer Trainees subscribe to a feed,
 * because a week's sessions come to over ten thousand trainee invitations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gcal_event_links', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('timetable_pk')->unique();
            $table->string('google_calendar_id', 255);
            $table->string('google_event_id', 255)->nullable();
            // CalendarEventPayload::contentHash() / attendeesHash() of what Google last accepted.
            $table->char('payload_hash', 64)->nullable();
            $table->char('attendees_hash', 64)->nullable();
            // The guest list Google last accepted, so a cancellation can be logged per guest.
            $table->json('attendee_emails')->nullable();
            // pending | synced | cancelled | skipped | failed
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gcal_share_targets', function (Blueprint $table) {
            $table->bigIncrements('id');
            // student (student_master.pk) | faculty (faculty_master.pk)
            $table->string('person_type', 10);
            $table->unsignedBigInteger('person_pk');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email', 191);
            // auto | manual
            $table->string('source', 10);
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamps();

            $table->unique(['person_type', 'person_pk', 'email'], 'gcal_share_targets_person_email_unique');
            $table->index(['person_type', 'person_pk', 'active'], 'gcal_share_targets_person_active_idx');
            $table->index('email');
        });

        Schema::create('gcal_share_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('timetable_pk')->nullable()->index();
            $table->unsignedBigInteger('share_target_id')->nullable()->index();
            $table->string('email', 191)->nullable();
            // create | update | cancel | share | unshare
            $table->string('action', 20);
            // success | failed | skipped
            $table->string('status', 10);
            // weekly | edit | reconcile | manual | retry
            $table->string('trigger', 20);
            $table->string('google_event_id', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error_message')->nullable();
            $table->date('week_start')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['status', 'created_at'], 'gcal_share_logs_status_created_idx');
            // The admin page's "last weekly share" / "last nightly check": MAX(created_at) per trigger.
            $table->index(['trigger', 'created_at'], 'gcal_share_logs_trigger_created_idx');
        });

        // One secret subscription link per person (Officer Trainees: their sessions
        // reach Google Calendar by subscription, not invitation). Looked up by an
        // HMAC of the token; the token itself is kept encrypted so My Timetable can
        // show the same link again.
        Schema::create('gcal_feed_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('person_type', 10);
            $table->unsignedBigInteger('person_pk');
            // Null: the person's own link. Set: the link sent to an address they
            // shared with (gcal_share_targets), so stopping that share revokes
            // only that link.
            $table->unsignedBigInteger('share_target_id')->nullable()->index();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['person_type', 'person_pk', 'revoked_at'], 'gcal_feed_tokens_person_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gcal_feed_tokens');
        Schema::dropIfExists('gcal_share_logs');
        Schema::dropIfExists('gcal_share_targets');
        Schema::dropIfExists('gcal_event_links');
    }
};
