<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One subject/component mark scheme row for an examination drive. */
class ExaminationDriveComponentMap extends Model
{
    protected $table = 'examination_drive_component_maps';

    protected $guarded = [];

    /**
     * Evaluation Through of the Director Assessment row (2026-12-03): on a Director Assessment
     * drive the system adds one per subject (DirectorAssessmentService::ensureRows), on which the
     * Training Section enters the Director's mark (/100). It is told apart by this source, never
     * by a component's name; every other component of the drive is a faculty component.
     */
    public const DIRECTOR_SOURCE = 'Training Section';

    /** Global scope hiding that row from setup, CC, coordinates, exports and re-exam copying. */
    public const HIDE_DIRECTOR = 'hideDirectorAssessment';

    protected static function booted(): void
    {
        // Only the results side (marks entry, Evaluation & Marks, Compilation, Merit,
        // marksheets) asks for it: ->withDirectorRows().
        static::addGlobalScope(self::HIDE_DIRECTOR, function (Builder $q) {
            $q->where($q->getModel()->getTable().'.source', '!=', self::DIRECTOR_SOURCE);
        });
    }

    /**
     * With the Director rows the global scope hides, except on a re-exam drive: the Director's
     * Assessment has no re-exam, the main drive's mark stands (2027-01-01). Rows added to a
     * re-exam before that stay in the table and are left out here.
     */
    public function scopeWithDirectorRows(Builder $q): void
    {
        $q->withoutGlobalScope(self::HIDE_DIRECTOR);
        if (\App\Services\COE\ReexamService::enabled()) {
            $q->where(fn (Builder $w) => $w->where('source', '!=', self::DIRECTOR_SOURCE)
                ->orWhereNotIn('examination_drive_id', DB::table('coe_reexams')->select('reexam_drive_id')));
        }
    }

    /** The system's Director Assessment row (DIRECTOR_SOURCE). */
    public function isDirectorRow(): bool
    {
        return trim((string) $this->source) === self::DIRECTOR_SOURCE;
    }

    public $timestamps = false;

    protected $casts = [
        'sub_faculty_names' => 'array',
        'faculty_codes' => 'array',
        'faculty_unique_codes' => 'array',
        // Tentative Exam Range: dates, kept in step with the times below.
        'exam_date' => 'date',
        'exam_end_date' => 'date',
        // Tentative Exam Range with times (date + time); when set, it decides when the exam is over.
        'exam_start_at' => 'datetime',
        'exam_end_at' => 'datetime',
        // The Course Coordinator's confirmed slot, set on approval.
        'proposed_start_at' => 'datetime',
        'proposed_end_at' => 'datetime',
        // the CC approved this component's slot (approved component by component; the drive once all are)
        'cc_approved_at' => 'datetime',
    ];

    /** The slot that counts: the CC's confirmed one once set, else the tentative one (may be null). */
    public function slotStart(): ?\Carbon\Carbon
    {
        return $this->proposed_start_at ?? $this->exam_start_at;
    }

    public function slotEnd(): ?\Carbon\Carbon
    {
        return $this->proposed_end_at ?? $this->exam_end_at;
    }

    public function drive(): BelongsTo
    {
        return $this->belongsTo(ExaminationDrive::class, 'examination_drive_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SubjectMaster::class, 'subject_master_pk', 'pk');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(ComponentMaster::class, 'component_master_pk', 'pk');
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(FacultyMaster::class, 'faculty_master_pk', 'pk');
    }

    /**
     * Sub-coordinators for this component: the faculty set during faculty
     * Complete Setup (faculty_master_pk) plus any further names
     * (sub_faculty_names). Trimmed and de-duplicated, setup faculty first.
     *
     * @return string[]
     */
    public function subCoordinatorNames(): array
    {
        return collect([$this->faculty->full_name ?? null])
            ->merge($this->sub_faculty_names ?? [])
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
