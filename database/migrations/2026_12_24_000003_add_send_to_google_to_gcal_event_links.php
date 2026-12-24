<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The "Send to Google Calendar" switch on the timetable's Add / Edit Event
 * form. On by default: a session with no row here, or with true, is sent.
 * False: the session gets no Google invitation (and leaves the trainees'
 * calendar feed); if it was already on Google it is cancelled there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gcal_event_links', 'send_to_google')) {
            Schema::table('gcal_event_links', function (Blueprint $table) {
                $table->boolean('send_to_google')->default(true)->after('timetable_pk');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gcal_event_links', 'send_to_google')) {
            Schema::table('gcal_event_links', function (Blueprint $table) {
                $table->dropColumn('send_to_google');
            });
        }
    }
};
