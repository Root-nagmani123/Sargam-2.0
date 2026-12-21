<?php

namespace Tests\Feature;

use App\Exports\DisciplineMemoExport;
use App\Models\MemoDiscipline;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * "Marks Submitted" on the OT's discipline memo page is off unless the Training
 * Section switches it on, and only the Training Section can switch it.
 */
class DisciplineOtSubmittedMarksFlagTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const OT_PAGE = '/memo/discipline/my-memos';

    private const SWITCH = '/memo/discipline/ot-marks-visibility';

    public function test_ot_page_hides_submitted_marks_until_the_flag_is_on(): void
    {
        $ot = $this->officerTrainee();

        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $this->as($ot, ['Student-OT'])->get(self::OT_PAGE)->assertOk()->assertDontSee('Marks Submitted');

        MemoDiscipline::setOtCanSeeSubmittedMarks(true, null);
        $this->as($ot, ['Student-OT'])->get(self::OT_PAGE)->assertOk()->assertSee('Marks Submitted');
    }

    public function test_an_officer_trainee_cannot_flip_the_switch(): void
    {
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);

        $this->as($this->officerTrainee(), ['Student-OT'])
            ->post(self::SWITCH, ['show' => 1])
            ->assertForbidden();

        $this->assertFalse(MemoDiscipline::otCanSeeSubmittedMarks());
    }

    public function test_training_section_flips_the_switch(): void
    {
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);

        $admin = $this->staffWithRole('Super Admin');

        $this->as($admin, ['Super Admin'])->get('/memo/discipline')
            ->assertOk()->assertSee('Show submitted marks on OT page');

        $this->as($admin, ['Super Admin'])
            ->post(self::SWITCH, ['show' => 1])
            ->assertRedirect();

        $this->assertTrue(MemoDiscipline::otCanSeeSubmittedMarks());
    }

    public function test_an_officer_trainee_cannot_read_the_staff_edit_payload(): void
    {
        $ot = $this->officerTrainee();
        $pk = $this->memoFor($ot, '13.37');
        $url = "/memo/discipline/edit/{$pk}";

        foreach ([false, true] as $shown) {
            MemoDiscipline::setOtCanSeeSubmittedMarks($shown, null);
            $this->as($ot, ['Student-OT'])->getJson($url)->assertForbidden();
        }

        $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])->getJson($url)
            ->assertOk()->assertJsonPath('mark_deduction_submit', '13.37');
    }

    public function test_an_officer_trainee_cannot_change_close_or_bulk_export_memos(): void
    {
        $ot = $this->officerTrainee();
        $pk = $this->memoFor($ot, '13.37');
        $memo = fn () => DB::table('discipline_memo_status')->where('pk', $pk)->first();

        $this->as($ot, ['Student-OT'])->postJson("/memo/discipline/update/{$pk}", [
            'date' => now()->toDateString(),
            'discipline_master_pk' => $memo()->discipline_master_pk,
            'mark_deduction_submit' => '0',
            'minor_major' => 1,
        ])->assertForbidden();
        $this->assertSame('13.37', $memo()->mark_deduction_submit);

        $this->as($ot, ['Student-OT'])->post('/memo/discipline/export-pdf-zip', ['ids' => [$pk]])->assertForbidden();

        $reply = [
            'memo_discipline_id' => $pk,
            'student_decip_incharge_msg' => 'test reply',
            'role_type' => 'OT',
        ];
        $closing = $reply + [
            'status' => 2,
            'conclusion_type' => DB::table('memo_conclusion_master')->value('pk'),
            'mark_of_deduction' => 0,
        ];
        $this->as($ot, ['Student-OT'])->post('/memo/discipline/memo-discipline-conversation-store', $closing)->assertForbidden();
        $this->assertSame(2, (int) $memo()->status);

        // Replying is still the OT's to do.
        $messages = fn () => DB::table('discipline_message_student_decip_incharge')->where('discipline_memo_status_pk', $pk)->count();
        $this->as($ot, ['Student-OT'])->post('/memo/discipline/memo-discipline-conversation-store', $reply)->assertRedirect();
        $this->assertSame(1, $messages());
    }

    public function test_an_officer_trainee_export_cannot_be_ordered_by_the_hidden_mark(): void
    {
        $ot = $this->officerTrainee();
        // Inserted low mark first, so the default order (pk desc) and "submitted asc" disagree.
        $low = $this->memoFor($ot, '1');
        $high = $this->memoFor($ot, '9');
        $query = ['from_date' => '', 'to_date' => '', 'sort_col' => 'submitted', 'sort_dir' => 'asc'];

        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $this->assertSame([$high, $low], $this->exportedOrder($ot, $query, [$low, $high]));

        MemoDiscipline::setOtCanSeeSubmittedMarks(true, null);
        $this->assertSame([$low, $high], $this->exportedOrder($ot, $query, [$low, $high]));
    }

    public function test_every_flip_of_the_switch_is_kept_with_who_and_what(): void
    {
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $before = DB::table('app_setting_changes')->max('id') ?? 0;
        $admin = $this->staffWithRole('Super Admin');

        $this->as($admin, ['Super Admin'])->post(self::SWITCH, ['show' => 1])->assertRedirect();
        $this->as($admin, ['Super Admin'])->post(self::SWITCH, ['show' => 0])->assertRedirect();

        $rows = DB::table('app_setting_changes')->where('id', '>', $before)->orderBy('id')->get();
        $this->assertSame(
            [['0', '1', $admin->pk], ['1', '0', $admin->pk]],
            $rows->map(fn ($r) => [$r->old_value, $r->new_value, (int) $r->changed_by])->all()
        );
        $this->assertSame([MemoDiscipline::OT_SHOW_SUBMITTED_MARKS], $rows->pluck('key')->unique()->values()->all());
        $this->assertNotNull($rows->first()->changed_at);
    }

    public function test_an_officer_trainee_cannot_read_the_default_mark_catalogue(): void
    {
        // A memo's submitted mark is almost always its infraction's default, so the
        // catalogue would give an OT the mark the switch hides.
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $discipline = DB::table('discipline_master')->where('active_inactive', 1)->whereNotNull('course_master_pk')->first();
        if (! $discipline) {
            $this->markTestSkipped('needs an active discipline with a course');
        }
        $students = '/memo/discipline/get-student-by-course?course_id='.$discipline->course_master_pk;
        $mark = '/memo/discipline/getMarkDeduction?'.http_build_query([
            'course_id' => $discipline->course_master_pk,
            'discipline_master_pk' => $discipline->pk,
        ]);

        $ot = $this->officerTrainee();
        $this->as($ot, ['Student-OT'])->getJson($students)->assertForbidden();
        $this->as($ot, ['Student-OT'])->getJson($mark)->assertForbidden();

        $admin = $this->staffWithRole('Super Admin');
        $this->as($admin, ['Super Admin'])->getJson($students)->assertOk()->assertJsonPath('status', true);
        $this->assertSame($discipline->mark_deduction, $this->as($admin, ['Super Admin'])->getJson($mark)->assertOk()->json());
    }

    public function test_an_officer_trainee_cannot_read_the_discipline_master(): void
    {
        // The Discipline Master screen shows the same default marks, so it must not answer an OT.
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $discipline = DB::table('discipline_master')->where('active_inactive', 1)->whereNotNull('course_master_pk')->first();
        if (! $discipline) {
            $this->markTestSkipped('needs an active discipline with a course');
        }
        $grid = '/admin/discipline?draw=1&start=0&length=-1';
        $edit = '/admin/discipline/edit/'.encrypt($discipline->pk);
        $xhr = ['X-Requested-With' => 'XMLHttpRequest'];

        $ot = $this->officerTrainee();
        $this->as($ot, ['Student-OT'])->withHeaders($xhr)->getJson($grid)->assertForbidden();
        $this->as($ot, ['Student-OT'])->get($edit)->assertForbidden();

        $admin = $this->staffWithRole('Super Admin');
        $this->as($admin, ['Super Admin'])->withHeaders($xhr)->getJson($grid)->assertOk()->assertJsonStructure(['data']);
        $this->as($admin, ['Super Admin'])->get($edit)->assertOk()->assertSee('value="'.$discipline->mark_deduction.'"', false);
    }

    /** A Memo Sent discipline memo for $ot in one of their courses, or the test is skipped. */
    private function memoFor($ot, string $mark): int
    {
        $course = DB::table('student_master_course__map')->where('student_master_pk', $ot->user_id)->value('course_master_pk');
        $discipline = DB::table('discipline_master')->where('active_inactive', 1)->value('pk');
        if (! $course || ! $discipline) {
            $this->markTestSkipped('needs an officer trainee with a course and an active discipline');
        }

        return (int) DB::table('discipline_memo_status')->insertGetId([
            'course_master_pk' => $course,
            'date' => now()->toDateString(),
            'discipline_master_pk' => $discipline,
            'mark_deduction_submit' => $mark,
            'student_master_pk' => $ot->user_id,
            'minor_major' => 1,
            'status' => 2,
        ]);
    }

    /** The order the OT's Excel export lists $pks in. */
    private function exportedOrder($ot, array $query, array $pks): array
    {
        Excel::fake();
        Excel::matchByRegex();
        $this->as($ot, ['Student-OT'])->get('/memo/discipline/export-csv?'.http_build_query($query))->assertOk();

        $order = null;
        Excel::assertDownloaded('/^send-discipline-memo-.*\.xlsx$/', function (DisciplineMemoExport $export) use (&$order, $pks) {
            $memos = (new \ReflectionProperty(DisciplineMemoExport::class, 'memos'))->getValue($export);
            $order = $memos->pluck('pk')->map(fn ($pk) => (int) $pk)->intersect($pks)->values()->all();

            return true;
        });

        return $order;
    }
}
