<?php

namespace Tests\Feature;

use App\Services\FacultyFeedbackReportService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * A trainee's blank "Give Feedback" on a session whose faculty takes no feedback ("none")
 * closes it with a submitted topic_feedback row that has no rating and no remark. That row
 * is not feedback: the faculty's own report must not list it as a 0.00% record, and the
 * report's count must keep matching the dashboard card (PR #422 F-012).
 */
class FacultyFeedbackReportNoFeedbackRowTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** A session naming a faculty (as faculty_master lists it) with no feedback for that faculty yet. */
    private function sessionAndFaculty(): array
    {
        $sessions = DB::table('timetable')
            ->whereRaw('JSON_VALID(faculty_master)')
            ->whereRaw('JSON_LENGTH(faculty_master) > 0')
            ->orderByDesc('pk')->limit(200)
            ->get(['pk', 'faculty_master', 'faculty_details', 'course_master_pk']);

        foreach ($sessions as $t) {
            $first = json_decode($t->faculty_master, true)[0] ?? null;
            if (! is_string($first) || (int) $first <= 0) {
                continue;
            }
            $faculty = (int) $first;
            if (DB::table('faculty_master')->where('pk', $faculty)->exists()
                && DB::table('course_master')->where('pk', $t->course_master_pk)->exists()
                && ! DB::table('topic_feedback')->where('timetable_pk', $t->pk)->where('faculty_pk', $faculty)->exists()) {
                return [$t, $faculty];
            }
        }

        $this->markTestSkipped('no session naming a faculty without feedback');
    }

    public function test_a_session_closed_with_no_feedback_is_not_a_report_record(): void
    {
        [$session, $faculty] = $this->sessionAndFaculty();
        $trainee = $this->officerTrainee();

        // The rollback undoes both: the course is current, and the faculty takes no feedback.
        DB::table('course_master')->where('pk', $session->course_master_pk)
            ->update(['active_inactive' => 1, 'end_date' => '2099-12-31']);
        $details = collect(json_decode((string) $session->faculty_details, true) ?: [])
            ->reject(fn ($d) => (int) ($d['faculty_pk'] ?? 0) === $faculty)
            ->push(['faculty_pk' => $faculty, 'role' => 'Teaching', 'feedback' => 'none'])
            ->values()->all();
        DB::table('timetable')->where('pk', $session->pk)->update(['faculty_details' => json_encode($details)]);

        $service = app(FacultyFeedbackReportService::class);
        $records = fn () => $service->getPaginatedReport($faculty, ['course_type' => 'current', 'page' => 1, 'per_page' => 1])['totalRecords'];
        $before = $records();

        // The body the page's submitIndividual(0) posts for a "none" row: no field, both flags 0.
        $this->actingAs($trainee)->post(route('feedback.submit.feedback'), [
            'submit_index' => '0',
            'timetable_pk' => [$session->pk.'_'.$faculty],
            'faculty_pk' => [$faculty],
            'original_timetable_pk' => [$session->pk],
            'topic_name' => ['No-feedback session'],
            'Ratting_checkbox' => ['0'],
            'Remark_checkbox' => ['0'],
        ])->assertSessionHas('success');

        $this->assertSame(1, DB::table('topic_feedback')
            ->where('timetable_pk', $session->pk)->where('faculty_pk', $faculty)
            ->where('student_master_pk', $trainee->user_id)->where('is_submitted', 1)->count(),
            'the blank click still closes the session');
        $this->assertSame($before, $records(), 'the closed session is not a report record');
        $this->assertSame($service->getTotalFeedbackCount($faculty), $records(), 'report and dashboard card agree');
    }
}
