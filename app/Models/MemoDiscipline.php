<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MemoDiscipline extends Model
{
    use HasFactory;

    protected $table = 'discipline_memo_status';
    protected $primaryKey = 'pk';
    public $timestamps = false; // created_date / modified_date manual hain

    /** status: 1 Recorded, 2 Memo Sent, 3 Closed (see MemoDisciplineController). */
    public const STATUS_CLOSED = 3;

    /** Not yet closed: Recorded and Memo Sent (the listing's "Open" status filter). */
    public const OPEN_STATUSES = [1, 2];

    /** app_settings key: may an OT see the marks submitted against them? Off unless the Training Section turns it on. */
    public const OT_SHOW_SUBMITTED_MARKS = 'discipline_memo.ot_show_submitted_marks';

    public static function otCanSeeSubmittedMarks(): bool
    {
        return (string) \Illuminate\Support\Facades\DB::table('app_settings')
            ->where('key', self::OT_SHOW_SUBMITTED_MARKS)
            ->value('value') === '1';
    }

    public static function setOtCanSeeSubmittedMarks(bool $show, ?int $by): void
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->transaction(function () use ($db, $show, $by) {
            $old = $db->table('app_settings')->where('key', self::OT_SHOW_SUBMITTED_MARKS)->lockForUpdate()->value('value');
            $new = $show ? '1' : '0';

            $db->table('app_settings')->updateOrInsert(
                ['key' => self::OT_SHOW_SUBMITTED_MARKS],
                ['value' => $new, 'updated_by' => $by, 'updated_at' => now()]
            );
            // app_settings keeps only the last writer; this keeps every change.
            $db->table('app_setting_changes')->insert([
                'key' => self::OT_SHOW_SUBMITTED_MARKS,
                'old_value' => $old,
                'new_value' => $new,
                'changed_by' => $by,
                'changed_at' => now(),
            ]);
        });
    }

    /**
     * Marks actually deducted from this OT — the dashboard's "Total Marks Deducted
     * in Discipline".
     *
     * Only CLOSED memos count, and only their final_mark_deduction. A memo that is
     * merely Recorded or Sent carries mark_deduction_submit, which is what was
     * proposed, not what was taken: closeMemo() writes final_mark_deduction at
     * conclusion and the incharge can settle on a different figure — 5 of the rows
     * on record differ from what was submitted, and an exonerating conclusion
     * closes at nothing at all. Summing the proposal would overstate the penalty.
     *
     * final_mark_deduction is a varchar column, so it is cast before summing
     * rather than left to an implicit conversion.
     */
    public static function totalMarksDeductedFor(int $studentPk): float
    {
        return (float) static::query()
            ->where('student_master_pk', $studentPk)
            ->where('status', self::STATUS_CLOSED)
            ->sum(\Illuminate\Support\Facades\DB::raw('CAST(COALESCE(final_mark_deduction, 0) AS DECIMAL(10,2))'));
    }

    protected $fillable = [
        'course_master_pk',
        'discipline_master_pk',
        'student_master_pk',
        'date',
        'mark_deduction_submit',
        'final_mark_deduction',
        'minor_major',
        'remarks',
        'status',
        'conclusion_type_pk',
        'conclusion_remark',
        'memo_notice_template_pk',
        'template_snapshot',
        'created_date',
        'modified_date'
    ];

    /* ================= Relations ================= */

    public function course()
    {
        return $this->belongsTo(CourseMaster::class, 'course_master_pk', 'pk');
    }

    public function discipline()
    {
        return $this->belongsTo(DisciplineMaster::class, 'discipline_master_pk', 'pk');
    }

    public function student()
    {
        return $this->belongsTo(StudentMaster::class, 'student_master_pk', 'pk');
    }
    public function messages()
{
    return $this->hasMany(
        DisciplineMessageStudentDecipIncharge::class,
        'discipline_memo_status_pk',
        'pk'
    )->orderBy('created_date', 'asc');
}

public function template()
{
    return $this->hasOne(MemoNoticeTemplate::class, 'course_master_pk', 'course_master_pk')
        ->where('memo_notice_type', 'Discipline Memo');
}

/**
 * The exact template chosen at send time (pinned). Falls back to the course-level
 * template() when a memo predates this feature.
 */
public function chosenTemplate()
{
    return $this->belongsTo(MemoNoticeTemplate::class, 'memo_notice_template_pk', 'pk');
}

/**
 * Effective template for display: the pinned one if set, else the course-level default.
 */
public function getResolvedTemplateAttribute()
{
    return $this->chosenTemplate ?: $this->template;
}

}
