<?php

namespace App\Models\COE;

use App\Models\ExaminationDrive;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which Gyan (Moodle) course a COE drive component uses, keyed by
 * drive + subject + component (the coe_evaluation_marks key).
 */
class GyanComponentLink extends Model
{
    protected $table = 'coe_gyan_component_links';

    public const AGGREGATION_SUM_SCALED = 'sum_scaled';

    protected $fillable = [
        'examination_drive_id', 'subject_master_pk', 'component_master_pk', 'faculty_master_pk',
        'moodle_course_id', 'moodle_course_name', 'aggregation', 'created_by', 'updated_by',
    ];

    protected $casts = ['moodle_course_id' => 'integer'];

    public function drive(): BelongsTo
    {
        return $this->belongsTo(ExaminationDrive::class, 'examination_drive_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(GyanActivityLink::class, 'gyan_component_link_id')->orderBy('activity_type')->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(GyanSyncRun::class, 'gyan_component_link_id');
    }

    public function lastRun(): ?GyanSyncRun
    {
        return $this->runs()->latest('id')->first();
    }

    /** "drive:subject:component" — the ResultMarksService column key. */
    public function columnKey(): string
    {
        return $this->examination_drive_id.':'.$this->subject_master_pk.':'.$this->component_master_pk;
    }
}
