<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Facades\DB;

/** The one definition of an active course: started, and not ended. A missing date does not exclude it. */
class ActiveCourses
{
    /** Limits a course_master query; $orPk also keeps that course, e.g. the one already on a menu being edited */
    public static function limit($query, $orPk = null)
    {
        $today = now()->toDateString();

        return $query->where(fn ($q) => $q
            ->where(fn ($active) => $active
                // start_year holds the full start date
                ->where(fn ($q) => $q->whereNull('start_year')->orWhereDate('start_year', '<=', $today))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today)))
            ->when($orPk, fn ($q) => $q->orWhere('pk', $orPk)));
    }

    /** Menu form dropdown */
    public static function options($orPk = null)
    {
        return self::limit(DB::table('course_master'), $orPk)->orderBy('course_name')->get(['pk', 'course_name']);
    }

    /** Filter dropdowns: active courses, then ended ones. Courses that have not started are in neither. */
    public static function grouped(): array
    {
        return [
            'Active' => self::options(),
            'Archive courses' => DB::table('course_master')->whereDate('end_date', '<', now()->toDateString())
                ->orderBy('course_name')->get(['pk', 'course_name']),
        ];
    }
}
