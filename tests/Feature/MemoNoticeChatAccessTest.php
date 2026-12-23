<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Remediation L-134: the Notice/Memo chat routes checked only the login, so any
 * trainee could read another trainee's conversation, and anyone could post as anyone
 * by sending created_by / role_type / student_id. Now a trainee may only open or post
 * in their own thread, staff access is unchanged, and the poster's identity comes from
 * the login.
 *
 * Requests go through the real HTTP kernel; fixture threads and messages roll back.
 */
class MemoNoticeChatAccessTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const MARK = 'L134-CHAT-PROBE';

    /** A trainee login whose user_id is a real student_master pk. */
    private function trainee(): User
    {
        $pk = DB::table('user_credentials as u')
            ->join('student_master as sm', 'sm.pk', '=', 'u.user_id')
            ->where('u.user_category', 'S')
            ->orderByDesc('u.pk')
            ->value('u.pk');
        if (! $pk) {
            $this->markTestSkipped('no trainee login mapped to a student');
        }

        return User::findOrFail($pk);
    }

    private function otherStudentPk(User $trainee): int
    {
        return (int) DB::table('student_master')->where('pk', '!=', $trainee->user_id)->orderByDesc('pk')->value('pk');
    }

    private function noticeFor(int $studentPk): int
    {
        $t = DB::table('student_notice_status')->orderByDesc('pk')->first();
        if (! $t) {
            $this->markTestSkipped('needs an existing notice to copy required fields from');
        }

        return (int) DB::table('student_notice_status')->insertGetId([
            'course_master_pk' => $t->course_master_pk, 'venue_id' => $t->venue_id,
            'faculty_master_pk' => $t->faculty_master_pk, 'course_student_attendance_pk' => 0,
            'student_pk' => $studentPk, 'notice_memo' => 1, 'status' => 1,
        ]);
    }

    private function memoFor(int $studentPk): int
    {
        $t = DB::table('student_memo_status')->orderByDesc('pk')->first();
        if (! $t) {
            $this->markTestSkipped('needs an existing memo to copy required fields from');
        }
        $row = (array) $t;
        unset($row['pk']);
        $row['student_pk'] = $studentPk;
        $row['memo_no'] = self::MARK.'-'.uniqid(); // memo_no is UNIQUE

        return (int) DB::table('student_memo_status')->insertGetId($row);
    }

    private function asTrainee(User $trainee)
    {
        return $this->as($trainee, ['Student-OT']);
    }

    private function asStaff(User $staff)
    {
        return $this->as($staff, ['Super Admin']);
    }

    private function probeMessages(): array
    {
        return DB::table('notice_message_student_decip_incharge')->where('student_decip_incharge_msg', 'like', self::MARK.'%')
            ->get(['student_decip_incharge_msg as msg', 'role_type', 'created_by'])
            ->merge(DB::table('memo_message_student_decip_incharge')->where('student_decip_incharge_msg', 'like', self::MARK.'%')
                ->get(['student_decip_incharge_msg as msg', 'role_type', 'created_by']))
            ->map(fn ($r) => [$r->msg, $r->role_type, (int) $r->created_by])->sortBy(0)->values()->all();
    }

    public function test_a_trainee_cannot_open_another_trainees_chat(): void
    {
        $trainee = $this->trainee();
        $notice = $this->noticeFor($this->otherStudentPk($trainee));
        $memo = $this->memoFor($this->otherStudentPk($trainee));

        foreach ([
            route('memo.notice.management.get_conversation_model', [$notice, 'notice', 'student']),
            route('memo.notice.management.get_conversation_model', [$memo, 'memo', 'student']),
            route('memo.notice.management.conversation_student', [$notice, 'notice']),
            route('memo.notice.management.conversation', [$notice, 'notice']),
        ] as $url) {
            $this->asTrainee($trainee)->get($url)->assertForbidden();
        }
    }

    public function test_a_trainee_opens_their_own_chat_as_the_trainee_whatever_the_url_says(): void
    {
        $trainee = $this->trainee();
        $notice = $this->noticeFor((int) $trainee->user_id);

        $this->asTrainee($trainee)
            ->get(route('memo.notice.management.get_conversation_model', [$notice, 'notice', 'admin']))
            ->assertOk()
            ->assertSee('name="role_type" value="s"', false)
            ->assertDontSee('name="role_type" value="f"', false);
    }

    public function test_staff_keep_access_and_are_never_rendered_as_the_trainee(): void
    {
        $staff = $this->staffWithRole('Super Admin');
        $notice = $this->noticeFor($this->otherStudentPk($this->trainee()));

        $this->asStaff($staff)
            ->get(route('memo.notice.management.get_conversation_model', [$notice, 'notice', 'student']))
            ->assertOk()
            ->assertSee('name="role_type" value="f"', false)
            ->assertDontSee('name="role_type" value="s"', false);
    }

    public function test_a_trainee_cannot_post_into_another_trainees_chat(): void
    {
        $trainee = $this->trainee();
        $other = $this->otherStudentPk($trainee);
        $notice = $this->noticeFor($other);

        $this->asTrainee($trainee)->postJson(route('memo.notice.management.memo_notice_conversation_model'), [
            'memo_notice_id' => $notice, 'type' => 'notice', 'student_decip_incharge_msg' => self::MARK.'-a',
            'created_by' => $other, 'role_type' => 's', 'user_type' => 'student',
        ])->assertForbidden();
        $this->asTrainee($trainee)->post(route('memo.notice.management.memo_notice_conversation_student'), [
            'memo_notice_id' => $notice, 'type' => 'notice', 'message' => self::MARK.'-b', 'student_id' => $other,
        ])->assertForbidden();

        $this->assertSame([], $this->probeMessages());
    }

    public function test_a_post_is_recorded_as_the_logged_in_user_whatever_the_form_says(): void
    {
        $trainee = $this->trainee();
        $staff = $this->staffWithRole('Super Admin');
        $own = (int) $trainee->user_id;
        $notice = $this->noticeFor($own);
        $memo = $this->memoFor($own);

        // The trainee claims to be staff; staff claim to be the trainee.
        $this->asTrainee($trainee)->postJson(route('memo.notice.management.memo_notice_conversation_model'), [
            'memo_notice_id' => $notice, 'type' => 'notice', 'student_decip_incharge_msg' => self::MARK.'-1',
            'created_by' => $staff->pk, 'role_type' => 'f', 'user_type' => 'admin',
        ])->assertOk()->assertJson(['success' => true]);
        $this->asStaff($staff)->postJson(route('memo.notice.management.memo_notice_conversation_model'), [
            'memo_notice_id' => $memo, 'type' => 'memo', 'student_decip_incharge_msg' => self::MARK.'-2',
            'created_by' => $own, 'role_type' => 's', 'user_type' => 'student',
        ])->assertOk()->assertJson(['success' => true]);
        $this->asStaff($staff)->post(route('memo.notice.management.memo_notice_conversation_student'), [
            'memo_notice_id' => $notice, 'type' => 'notice', 'message' => self::MARK.'-3', 'student_id' => $own,
        ])->assertRedirect();

        $this->assertSame([
            [self::MARK.'-1', 's', $own],
            [self::MARK.'-2', 'f', (int) $staff->pk],
            [self::MARK.'-3', 'f', (int) $staff->pk],
        ], $this->probeMessages());
    }

    /** L-135: the staff reply/close form refuses every trainee, the thread's owner included. */
    public function test_a_trainee_cannot_use_the_staff_reply_and_close_form(): void
    {
        $trainee = $this->trainee();
        $ownMemo = $this->memoFor((int) $trainee->user_id);
        $otherNotice = $this->noticeFor($this->otherStudentPk($trainee));
        $memoBefore = (array) DB::table('student_memo_status')->where('pk', $ownMemo)->first();
        $conclusion = (int) DB::table('memo_conclusion_master')->where('active_inactive', 1)->value('pk');
        $close = ['date' => now()->toDateString(), 'time' => '10:00', 'status' => 2];

        $this->asTrainee($trainee)->post(route('memo.notice.management.memo_notice_conversation'), $close + [
            'memo_notice_id' => $ownMemo, 'type' => 'memo', 'message' => self::MARK.'-close-own',
            'conclusion_type' => $conclusion, 'mark_of_deduction' => 0, 'conclusion_remark' => self::MARK,
        ])->assertForbidden();
        $this->asTrainee($trainee)->post(route('memo.notice.management.memo_notice_conversation'), $close + [
            'memo_notice_id' => $otherNotice, 'type' => 'notice', 'message' => self::MARK.'-close-other',
        ])->assertForbidden();

        $this->assertSame($memoBefore, (array) DB::table('student_memo_status')->where('pk', $ownMemo)->first());
        $this->assertSame(1, (int) DB::table('student_notice_status')->where('pk', $otherNotice)->value('status'));
        $this->assertSame([], $this->probeMessages());
    }

    public function test_the_staff_reply_form_records_the_logged_in_staff_member(): void
    {
        $staff = $this->staffWithRole('Super Admin');
        $notice = $this->noticeFor($this->otherStudentPk($this->trainee()));

        $this->asStaff($staff)->post(route('memo.notice.management.memo_notice_conversation'), [
            'memo_notice_id' => $notice, 'type' => 'notice', 'message' => self::MARK.'-staff',
            'date' => now()->toDateString(), 'time' => '10:00', 'status' => 1,
        ])->assertRedirect();

        $this->assertSame([[self::MARK.'-staff', 'f', (int) $staff->pk]], $this->probeMessages());
    }

    /** L-136: the message poll serves a trainee only their own thread; staff keep access. */
    public function test_the_message_poll_serves_a_trainee_only_their_own_thread(): void
    {
        $trainee = $this->trainee();
        $own = $this->noticeFor((int) $trainee->user_id);
        $other = $this->noticeFor($this->otherStudentPk($trainee));
        $otherMemo = $this->memoFor($this->otherStudentPk($trainee));
        foreach ([$own, $other] as $n) {
            DB::table('notice_message_student_decip_incharge')->insert([
                'student_notice_status_pk' => $n, 'student_decip_incharge_msg' => self::MARK.'-poll-'.$n,
                'role_type' => 'f', 'created_by' => 1, 'created_date' => now('UTC'),
            ]);
        }
        $poll = fn (int $id, string $type) => route('memo.notice.management.getNewMessages', [$id, $type]).'?last_pk=0';

        $this->asTrainee($trainee)->get($poll($other, 'notice'))->assertForbidden();
        $this->asTrainee($trainee)->get($poll($otherMemo, 'memo'))->assertForbidden();
        $this->asTrainee($trainee)->get($poll($own, 'notice'))->assertOk()->assertSee(self::MARK.'-poll-'.$own);
        $this->asStaff($this->staffWithRole('Super Admin'))->get($poll($other, 'notice'))
            ->assertOk()->assertSee(self::MARK.'-poll-'.$other);
    }
}
