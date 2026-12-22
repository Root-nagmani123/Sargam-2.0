<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;

/** One Fetch from Gyan for one component: status and counts. */
class GyanSyncRun extends Model
{
    protected $table = 'coe_gyan_sync_runs';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $fillable = [
        'gyan_component_link_id', 'examination_drive_id', 'trigger', 'status', 'students_total', 'graded',
        'not_graded', 'unmapped', 'error', 'triggered_by', 'started_at', 'finished_at',
    ];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];
}
