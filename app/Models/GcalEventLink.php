<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A timetable session's Google Calendar event. See the gcal tables migration.
 */
class GcalEventLink extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SYNCED = 'synced';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_FAILED = 'failed';

    protected $table = 'gcal_event_links';

    protected $fillable = [
        'timetable_pk',
        'send_to_google',
        'google_calendar_id',
        'google_event_id',
        'payload_hash',
        'attendees_hash',
        'attendee_emails',
        'status',
        'attempts',
        'last_error',
        'last_synced_at',
    ];

    /**
     * The timetable form's "Send to Google Calendar" switch for a session.
     * On unless switched off: a session with no link row is sent.
     */
    public static function sendsToGoogle(int $timetablePk): bool
    {
        $value = static::where('timetable_pk', $timetablePk)->value('send_to_google');

        return $value === null || (bool) $value;
    }

    public static function setSendToGoogle(int $timetablePk, bool $send): void
    {
        $link = static::firstOrNew(['timetable_pk' => $timetablePk]);
        if (! $link->exists && $send) {
            return; // on is the default; no row needed
        }
        $link->google_calendar_id ??= (string) config('gcal.calendar_id', 'primary');
        $link->send_to_google = $send;
        $link->save();
    }

    protected $casts = [
        'timetable_pk' => 'integer',
        'send_to_google' => 'boolean',
        'attempts' => 'integer',
        'attendee_emails' => 'array',
        'last_synced_at' => 'datetime',
    ];
}
