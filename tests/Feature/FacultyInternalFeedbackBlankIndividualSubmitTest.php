<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * "Give Feedback" on one Faculty Internal Feedback row posts submit_index. A blank click
 * on a remark-only row (Ratting_checkbox 0) used to mark the pending row submitted with
 * no rating or remark, so the faculty member could never give that feedback.
 */
class FacultyInternalFeedbackBlankIndividualSubmitTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    /** A pending row and a faculty login that resolves to its supporting faculty. */
    private function pendingRowAndFaculty(): array
    {
        $candidates = DB::table('supporting_faculty_feedback as s')
            ->join('faculty_master as f', 'f.pk', '=', 's.supporting_faculty_master_pk')
            ->join('user_credentials as u', 'u.user_id', '=', 'f.employee_master_pk')
            ->where('s.is_submitted', 0)->where('s.active_inactive', 1)
            ->orderBy('s.pk')->limit(20)
            ->get(['s.pk as feedback_pk', 's.supporting_faculty_master_pk as faculty_pk', 'u.pk as login_pk']);

        foreach ($candidates as $c) {
            $user = User::find($c->login_pk);
            Auth::login($user);
            $resolves = get_auth_faculty_master_pk() === (int) $c->faculty_pk;
            Auth::logout();
            if ($resolves) {
                return [$c->feedback_pk, $user];
            }
        }

        $this->markTestSkipped('no pending supporting_faculty_feedback row with a matching faculty login');
    }

    private function individualSubmit(?string $remark, bool $noFeedbackRow = false): array
    {
        [$feedbackPk, $faculty] = $this->pendingRowAndFaculty();

        $body = [
            'submit_index' => '0',
            'feedback_pk' => [$feedbackPk],
            'Ratting_checkbox' => ['0'],
            'Remark_checkbox' => ['1'],
            'remarks' => [$remark ?? ''],
        ];

        if ($noFeedbackRow) {
            // The session's teaching faculty takes no feedback: the page shows the row with no
            // field, so submitFacultyFeedback() posts only the pk and two 0 flags.
            $row = DB::table('supporting_faculty_feedback')->where('pk', $feedbackPk)->first();
            $details = collect(json_decode((string) DB::table('timetable')->where('pk', $row->timetable_pk)->value('faculty_details'), true) ?: [])
                ->reject(fn ($d) => (int) ($d['faculty_pk'] ?? 0) === (int) $row->main_faculty_master_pk)
                ->push(['faculty_pk' => (int) $row->main_faculty_master_pk, 'role' => 'Teaching', 'feedback' => 'none'])
                ->values()->all();
            DB::table('timetable')->where('pk', $row->timetable_pk)->update(['faculty_details' => json_encode($details)]);
            $body = ['submit_index' => '0', 'feedback_pk' => [$feedbackPk], 'Ratting_checkbox' => ['0'], 'Remark_checkbox' => ['0']];
        }

        $response = $this->actingAs($faculty)->post(route('feedback.submit.facultyInternalFeedback'), $body);

        return [$response, DB::table('supporting_faculty_feedback')->where('pk', $feedbackPk)->first()];
    }

    public function test_a_blank_individual_submit_closes_a_row_whose_teaching_faculty_takes_no_feedback(): void
    {
        [$response, $row] = $this->individualSubmit(null, true);

        $this->assertSame(1, (int) $row->is_submitted);
        $response->assertSessionHas('success');
    }

    public function test_a_blank_individual_submit_leaves_the_row_pending_and_says_why(): void
    {
        [$response, $row] = $this->individualSubmit(null);

        $this->assertSame(0, (int) $row->is_submitted);
        $response->assertSessionHasErrors('error');
    }

    public function test_an_individual_submit_with_a_remark_is_still_stored(): void
    {
        [$response, $row] = $this->individualSubmit('Clear and well paced');

        $this->assertSame(1, (int) $row->is_submitted);
        $this->assertSame('Clear and well paced', $row->remark);
        $response->assertSessionHas('success');
    }
}
