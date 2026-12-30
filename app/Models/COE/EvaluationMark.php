<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;

/**
 * One participant's marks in one component of a drive subject.
 *
 * Keyed on (examination_drive_id, subject_master_pk, component_master_pk,
 * student_master_pk) rather than the component map's id — see the migration
 * 2026_11_05_000001_create_coe_evaluation_marks_table for why.
 */
class EvaluationMark extends Model
{
    /** Saved by faculty, still editable. */
    public const STATUS_DRAFT = 1;

    /** Approved by faculty; locked, and counted by Result Compilation. */
    public const STATUS_APPROVED = 2;

    /**
     * A faculty-evaluated Director paper (Evaluation Through = Faculty on a Director drive)
     * the faculty approved: locked for the faculty, waiting for the Training Section's review
     * on Evaluation & Marks, whose Send to COE makes it STATUS_APPROVED (final). Not final:
     * Compilation, Moderation and Merit wait for it (isApproved() is false).
     */
    public const STATUS_FACULTY_APPROVED = 3;

    protected $table = 'coe_evaluation_marks';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    /** status / approved_* are set by ResultMarksService::approve(), never from a request. */
    protected $fillable = [
        'examination_drive_id',
        'subject_master_pk',
        'component_master_pk',
        'student_master_pk',
        'marks',
        'is_absent',
        // The mark came from the OT's OMR sheet; only once the column exists — see ResultMarksService::fromOmrEnabled().
        'from_omr',
        // Only once the column exists — see ResultMarksService::remarksEnabled().
        'remarks',
        // The Training Section's own marks / remarks on a faculty-evaluated Director paper
        // (migration 2026_12_01_000001); see ResultMarksService::reviewEnabled().
        'review_marks',
        'review_remarks',
        'evaluated_by_faculty_pk',
        'created_by',
        'created_date',
        'modified_by',
        'modified_date',
    ];

    protected $casts = [
        'marks' => 'float',
        'review_marks' => 'float',
        'is_absent' => 'boolean',
        'from_omr' => 'boolean',
        'status' => 'integer',
        'approved_at' => 'datetime',
        // Only once the columns exist — see ResultMarksService::moderationEnabled().
        'moderated_marks' => 'float',
        'moderated_at' => 'datetime',
    ];

    /** "drive:subject:component", the column key used across Result Management. */
    public function columnKey(): string
    {
        return $this->examination_drive_id.':'.$this->subject_master_pk.':'.$this->component_master_pk;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Done for the faculty: approved, or approved by the faculty and awaiting the TI's review. */
    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_FACULTY_APPROVED], true);
    }

    /**
     * The marks a result counts before moderation: the Training Section's review marks on a
     * faculty-evaluated Director paper once given, else the marks entered (2026-12-01).
     */
    public function resultSource(): ?float
    {
        $review = $this->getAttribute('review_marks');

        return $review !== null ? (float) $review : $this->marks;
    }

    /**
     * The Director's remarks COE sees (Result Compilation): the Training Section's review
     * remarks on a faculty-evaluated Director paper, else the remarks entered (the TI's own on a
     * Sargam 2.0 Director component).
     */
    public function resultRemarks(): string
    {
        $review = trim((string) $this->getAttribute('review_remarks'));

        return $review !== '' ? $review : trim((string) $this->getAttribute('remarks'));
    }

    /** Approved by the faculty, waiting for the Training Section to review and send it to COE. */
    public function awaitsReview(): bool
    {
        return $this->status === self::STATUS_FACULTY_APPROVED;
    }

    /** Filled in: a mark, or marked absent. */
    public function isFilled(): bool
    {
        return $this->is_absent || $this->marks !== null;
    }
}
