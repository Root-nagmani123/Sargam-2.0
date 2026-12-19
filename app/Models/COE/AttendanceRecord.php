<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;

/**
 * One OT's attendance at one exam paper (drive + subject + component), marked by COE on
 * Attendance Records (2026-12-18). Evaluation & Marks Entry reads it: Absent = AB, Present =
 * marks, no row = not marked (the faculty's marks stay a draft). See App\Services\COE\ExamAttendance.
 */
class AttendanceRecord extends Model
{
    public const STATUS_PRESENT = 1;

    public const STATUS_ABSENT = 2;

    public const REMARKS_MAX = 500;

    protected $table = 'coe_exam_attendance';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    protected $fillable = [
        'examination_drive_id',
        'subject_master_pk',
        'component_master_pk',
        'student_master_pk',
        'status',
        'remarks',
        'created_by',
        'created_date',
        'modified_by',
        'modified_date',
    ];

    protected $casts = [
        'status' => 'integer',
    ];

    /** "drive:subject:component", the column key used across Result Management. */
    public function columnKey(): string
    {
        return $this->examination_drive_id.':'.$this->subject_master_pk.':'.$this->component_master_pk;
    }

    public function isAbsent(): bool
    {
        return $this->status === self::STATUS_ABSENT;
    }
}
