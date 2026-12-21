<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * "Give Feedback" on one Session Feedback row posts submit_index. A blank click on a
 * remark-only row (Ratting_checkbox 0) used to store an empty, submitted topic_feedback
 * row, which then blocked any real feedback for that session (PR #422 F-009).
 * A session whose faculty takes no feedback ("none") shows no field, so its blank
 * click is the only submit it can get and must still close it (L-127).
 */
class StudentFeedbackBlankIndividualSubmitTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** The body the page's submitIndividual() posts for row 0 of a remark-only (or "none") session. */
    private function individualSubmit(?string $remark, string $facultyFeedback = 'remark'): array
    {
        $trainee = $this->officerTrainee();
        $timetablePk = DB::table('timetable')->orderBy('pk')->value('pk');
        $facultyPk = DB::table('faculty_master')->orderBy('pk')->value('pk');
        if (! $timetablePk || ! $facultyPk) {
            $this->markTestSkipped('no timetable or faculty row');
        }

        $rows = fn () => DB::table('topic_feedback')
            ->where('timetable_pk', $timetablePk)->where('faculty_pk', $facultyPk)
            ->where('student_master_pk', $trainee->user_id)->count();
        if ($rows() !== 0) {
            $this->markTestSkipped('the trainee already has feedback for the probe session');
        }

        // Pin the faculty's feedback type on the session; the rollback undoes it.
        $details = collect(json_decode((string) DB::table('timetable')->where('pk', $timetablePk)->value('faculty_details'), true) ?: [])
            ->reject(fn ($d) => (int) ($d['faculty_pk'] ?? 0) === (int) $facultyPk)
            ->push(['faculty_pk' => (int) $facultyPk, 'role' => 'Teaching', 'feedback' => $facultyFeedback])
            ->values()->all();
        DB::table('timetable')->where('pk', $timetablePk)->update(['faculty_details' => json_encode($details)]);
        $showRemark = $facultyFeedback === 'none' ? '0' : '1';

        $response = $this->actingAs($trainee)->post(route('feedback.submit.feedback'), [
            'submit_index' => '0',
            'timetable_pk' => [$timetablePk.'_'.$facultyPk],
            'faculty_pk' => [$facultyPk],
            'original_timetable_pk' => [$timetablePk],
            'topic_name' => ['Remark-only session'],
            'Ratting_checkbox' => ['0'],
            'Remark_checkbox' => [$showRemark],
        ] + ($showRemark === '1' ? ['remarks' => [$remark ?? '']] : []));

        return [$response, $rows()];
    }

    public function test_a_blank_individual_submit_stores_nothing_and_says_why(): void
    {
        [$response, $rows] = $this->individualSubmit(null);

        $this->assertSame(0, $rows);
        $response->assertSessionHasErrors('error');
    }

    public function test_a_blank_individual_submit_closes_a_session_whose_faculty_takes_no_feedback(): void
    {
        [$response, $rows] = $this->individualSubmit(null, 'none');

        $this->assertSame(1, $rows);
        $response->assertSessionHas('success');
    }

    public function test_an_individual_submit_with_a_remark_is_still_stored(): void
    {
        [$response, $rows] = $this->individualSubmit('Clear and well paced');

        $this->assertSame(1, $rows);
        $response->assertSessionHas('success');
    }
}
