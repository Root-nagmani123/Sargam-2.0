<?php

namespace App\Models;

use App\Models\SidebarMenu\MenuGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IssueReport extends Model
{
    use HasFactory;

    protected $table = 'issue_reports';

    protected $fillable = [
        'reported_by',
        'menu_group_id',
        'module_name',
        'sub_module',
        'description',
        'attachment',
        'page_url',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
    ];

    public const STATUS_OPEN = 0;
    public const STATUS_IN_PROGRESS = 1;
    public const STATUS_RESOLVED = 2;
    public const STATUS_CLOSED = 3;

    public function menuGroup()
    {
        return $this->belongsTo(MenuGroup::class, 'menu_group_id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /**
     * SQL for the reporter's OT code, or NULL. reported_by holds a user_id, and several logins
     * can share one (a staff id can equal a trainee's student_master pk), so the code is given
     * only when exactly one login carries that user_id and it is a trainee (category S) login.
     */
    public static function reporterOtCodeSql(string $reportedBy = 'issue_reports.reported_by'): string
    {
        return self::reporterTraineeSql("NULLIF(TRIM(rsm.generated_OT_code), '')", $reportedBy);
    }

    /** The same code with its course beside it ("A16 · FC100"): OT codes repeat across courses. */
    public static function reporterOtLabelSql(string $reportedBy = 'issue_reports.reported_by'): string
    {
        return self::reporterTraineeSql(
            "CONCAT_WS(' · ', TRIM(rsm.generated_OT_code), NULLIF(TRIM(rcm.couse_short_name), ''))",
            $reportedBy
        );
    }

    private static function reporterTraineeSql(string $value, string $reportedBy): string
    {
        return "(SELECT {$value} FROM user_credentials ruc"
            .' JOIN student_master rsm ON rsm.pk = ruc.user_id'
            .' LEFT JOIN course_master rcm ON rcm.pk = rsm.course_master_pk'
            ." WHERE ruc.user_id = {$reportedBy} AND ruc.user_category = 'S'"
            ." AND NULLIF(TRIM(rsm.generated_OT_code), '') IS NOT NULL"
            ." AND (SELECT COUNT(*) FROM user_credentials ruc2 WHERE ruc2.user_id = {$reportedBy}) = 1)";
    }
}
