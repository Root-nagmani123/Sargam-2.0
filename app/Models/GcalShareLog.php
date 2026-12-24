<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One attempt to put a session (or a person's timetable) on Google Calendar.
 * Append-only.
 */
class GcalShareLog extends Model
{
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'gcal_share_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'timetable_pk',
        'share_target_id',
        'email',
        'action',
        'status',
        'trigger',
        'google_event_id',
        'http_status',
        'error_message',
        'week_start',
        'created_by',
    ];

    protected $casts = [
        'timetable_pk' => 'integer',
        'share_target_id' => 'integer',
        'http_status' => 'integer',
        'week_start' => 'date',
        'created_at' => 'datetime',
    ];
}
