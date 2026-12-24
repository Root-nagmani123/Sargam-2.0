<?php

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Google Calendar tests: one real group with members, two faculty with email
 * and a venue, read from the application database, and timetable sessions
 * added for them. Use with RollsBackAgainstAppDatabase so the rows go away.
 */
trait GcalTimetableFixture
{
    /** @return array{group: int, course: int, venue: int, venue_name: string, members: array<int, string>, faculty: array<int, string>, outsider: int} */
    protected function gcalFixture(): array
    {
        $group = DB::table('student_course_group_map as s')
            ->join('student_master as sm', 'sm.pk', '=', 's.student_master_pk')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 's.group_type_master_course_master_map_pk')
            ->where('s.active_inactive', 1)
            ->where('sm.email', 'like', '%@%.%')
            ->groupBy('g.pk', 'g.course_name')
            ->havingRaw('COUNT(*) BETWEEN 2 AND 80')
            ->orderByDesc('g.pk')
            ->first(['g.pk as grp', 'g.course_name as course']);

        $faculty = DB::table('faculty_master')->where('email_id', 'like', '%@%.%')->orderByDesc('pk')->limit(2)->pluck('email_id', 'pk')->all();
        $venue = DB::table('venue_master')->whereNotNull('venue_name')->where('venue_name', '<>', '')->first(['venue_id', 'venue_name']);

        if (! $group || count($faculty) < 2 || ! $venue) {
            $this->markTestSkipped('needs a group with members, two faculty with email and a venue');
        }

        $members = DB::table('student_course_group_map as s')
            ->join('student_master as sm', 'sm.pk', '=', 's.student_master_pk')
            ->where('s.group_type_master_course_master_map_pk', $group->grp)
            ->where('s.active_inactive', 1)
            ->pluck('sm.email', 'sm.pk')->all();

        $outsider = (int) DB::table('student_master')
            ->where('email', 'like', '%@%.%')
            ->whereNotIn('pk', array_keys($members))
            ->orderByDesc('pk')
            ->value('pk');

        return [
            'group' => (int) $group->grp,
            'course' => (int) $group->course,
            'venue' => (int) $venue->venue_id,
            'venue_name' => (string) $venue->venue_name,
            'members' => $members,
            'faculty' => $faculty,
            'outsider' => $outsider,
        ];
    }

    protected function gcalSession(array $f, array $overrides = []): int
    {
        [$teaching, $supporting] = array_keys($f['faculty']);
        $day = $overrides['START_DATE'] ?? '2031-04-15';

        $pk = (int) DB::table('timetable')->insertGetId($overrides + [
            'course_master_pk' => $f['course'],
            'subject_master_pk' => 0,
            'subject_module_master_pk' => 0,
            'subject_topic' => 'GCAL test session',
            'course_group_type_master' => 0,
            'group_name' => json_encode([(string) $f['group']]),
            'faculty_master' => json_encode([(string) $teaching]),
            'internal_faculty' => (string) $supporting, // the old bare-pk shape
            'venue_id' => $f['venue'],
            'session_type' => 2,
            'class_session' => '09:45 AM - 10:45 AM',
            'START_DATE' => $day,
            'END_DATE' => $day,
            'active_inactive' => 1,
        ]);
        DB::table('course_group_timetable_mapping')->insert(['group_pk' => $f['group'], 'Programme_pk' => $f['course'], 'timetable_pk' => $pk]);

        return $pk;
    }
}
