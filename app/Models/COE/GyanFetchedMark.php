<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;

/** A mark fetched from Gyan for one OT on one activity — for review, not final. */
class GyanFetchedMark extends Model
{
    protected $table = 'coe_gyan_fetched_marks';

    public const GRADED = 'graded';

    public const NOT_GRADED = 'not_graded';

    public const NEEDS_UPDATE = 'needs_update';

    public const NOT_ENROLLED = 'not_enrolled';

    public const UNMAPPED = 'unmapped';

    public const STATE_LABELS = [
        self::GRADED => 'Graded',
        self::NOT_GRADED => 'Not graded',
        self::NEEDS_UPDATE => 'Being recalculated in Gyan',
        self::NOT_ENROLLED => 'Not enrolled in the Gyan course',
        self::UNMAPPED => 'No Gyan account',
    ];

    protected $fillable = [
        'gyan_activity_link_id', 'student_master_pk', 'moodle_user_id', 'grade_raw', 'grade_max', 'state',
        'is_hidden', 'is_overridden', 'graded_at', 'sync_run_id', 'fetched_at',
    ];

    protected $casts = [
        'grade_raw' => 'float', 'grade_max' => 'float', 'is_hidden' => 'boolean', 'is_overridden' => 'boolean',
        'graded_at' => 'datetime', 'fetched_at' => 'datetime',
    ];
}
