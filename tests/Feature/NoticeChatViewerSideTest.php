<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * The Notice/Memo conversation partial must put the viewer's own messages on the right.
 * The trainee view used to test `$type == 'student'`, which is never true because the
 * controller forces $type to memo/notice, so trainees saw staff messages as their own.
 * The viewer comes from the login: get_conversation_model() ignores the {user_type}
 * route segment (PR #428 F-001, PR #431).
 *
 * Requests go through the real HTTP kernel; the fixture thread rolls back.
 */
class NoticeChatViewerSideTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const STAFF_TEXT = 'PR428-STAFF-MESSAGE';

    private const TRAINEE_TEXT = 'PR428-TRAINEE-MESSAGE';

    /**
     * A notice thread owned by $trainee (trainees may only open their own chat),
     * holding one staff ('f') message followed by one trainee ('s') message.
     */
    private function threadWithBothSides(User $staff, User $trainee): int
    {
        $template = DB::table('student_notice_status')->orderByDesc('pk')->first();
        if (! $template) {
            $this->markTestSkipped('needs an existing notice to copy required fields from');
        }
        $studentPk = (int) $trainee->user_id; // a trainee login's user_id is its student_master pk

        $threadPk = (int) DB::table('student_notice_status')->insertGetId([
            'course_master_pk' => $template->course_master_pk,
            'venue_id' => $template->venue_id,
            'faculty_master_pk' => $template->faculty_master_pk,
            'course_student_attendance_pk' => 0,
            'student_pk' => $studentPk,
            'notice_memo' => 1,
            'status' => 1,
        ]);

        DB::table('notice_message_student_decip_incharge')->insert([
            ['student_notice_status_pk' => $threadPk, 'student_decip_incharge_msg' => self::STAFF_TEXT,
                'created_by' => $staff->pk, 'role_type' => 'f', 'created_date' => now('UTC')->subMinutes(2)],
            ['student_notice_status_pk' => $threadPk, 'student_decip_incharge_msg' => self::TRAINEE_TEXT,
                'created_by' => $studentPk, 'role_type' => 's', 'created_date' => now('UTC')->subMinute()],
        ]);

        return $threadPk;
    }

    /** 'chat-right' or 'chat-left' for the bubble holding $text, plus whether it is labelled "You". */
    private function bubble(string $html, string $text): array
    {
        foreach (explode('<div class="chat-row ', $html) as $chunk) {
            if (str_contains($chunk, $text)) {
                return [
                    str_starts_with($chunk, 'chat-right') ? 'chat-right' : 'chat-left',
                    (bool) preg_match('/class="chat-user">\s*You\s*</', $chunk),
                ];
            }
        }
        $this->fail("no chat bubble holds {$text}");
    }

    private function conversation(User $viewer, array $sessionRoles, int $threadPk, string $userType): string
    {
        return $this->as($viewer, $sessionRoles)
            ->get(route('memo.notice.management.get_conversation_model', [$threadPk, 'notice', $userType]))
            ->assertOk()
            ->getContent();
    }

    public function test_the_trainee_view_puts_the_trainees_own_message_on_the_right(): void
    {
        $trainee = $this->officerTrainee();
        $thread = $this->threadWithBothSides($this->staffWithRole('Super Admin'), $trainee);
        $html = $this->conversation($trainee, ['Student-OT'], $thread, 'student');

        $this->assertSame(['chat-right', true], $this->bubble($html, self::TRAINEE_TEXT));
        $this->assertSame(['chat-left', false], $this->bubble($html, self::STAFF_TEXT));
    }

    public function test_the_admin_view_puts_the_staff_message_on_the_right(): void
    {
        $staff = $this->staffWithRole('Super Admin');
        $thread = $this->threadWithBothSides($staff, $this->officerTrainee());
        $html = $this->conversation($staff, ['Super Admin'], $thread, 'admin');

        $this->assertSame(['chat-right', false], $this->bubble($html, self::STAFF_TEXT));
        $this->assertSame(['chat-left', false], $this->bubble($html, self::TRAINEE_TEXT));
    }
}
