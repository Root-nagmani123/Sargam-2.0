<?php

namespace Tests\Feature;

use App\Models\COE\Reexam;
use App\Models\COE\ReexamMarksheet;
use App\Models\ExaminationDrive;
use App\Models\User;
use App\Services\COE\MarksheetService;
use App\Services\COE\ReexamMarksheetService;
use App\Services\COE\ReexamService;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\SignsCoeMarksheets;
use Tests\TestCase;

/**
 * COE Re-exam, steps 5–7: Result Entry on a re-exam drive lists only its re-exam OTs
 * (main drives unchanged), the re-exam result (Pass / Fail on the re-exam's own approved
 * marks, no moderation; rank unchanged) and the re-exam marksheet (Pass / Fail only,
 * signed UDC → AAO → COE). Development database, in a transaction.
 *
 * Fixture (as CoeReexamFlowTest): a main drive, subject A (component X, max 50) and
 * subject B (component Y, max 20), every mark approved and moderated: OT 1 fails A
 * (10/50), OT 2 is AB in B. Re-exam 1 for both, CC-approved, its exam over.
 */
class CoeReexamResultFlowTest extends TestCase
{
    use DatabaseTransactions;
    use Concerns\MarksExamAttendance;
    use SignsCoeMarksheets;

    private ExaminationDrive $drive;

    private ExaminationDrive $reexam;

    private User $admin;

    private int $subjectA;

    private int $subjectB;

    private int $compX;

    private int $compY;

    /** @var list<int> */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('coe_reexams')) {
            $this->markTestSkipped('Run the migrations first (coe_reexams).');
        }
        // A course that exists, with 3+ roll numbers; its OTs get codes below (rolled back).
        $cohort = DB::table('coe_roll_number_allocations as a')
            ->join('coe_roll_numbers as r', 'r.roll_number_allocation_pk', '=', 'a.pk')
            ->join('course_master as c', 'c.pk', '=', 'a.course_master_pk')
            ->groupBy('a.pk', 'a.course_master_pk', 'a.batch')->havingRaw('count(*) >= 3')
            ->first(['a.pk', 'a.course_master_pk', 'a.batch']);
        $admin = User::role('Super Admin')->first();
        $subjects = DB::table('subject_master')->orderBy('pk')->limit(2)->pluck('pk');
        $term = DB::table('term_master')->value('pk');
        $examType = DB::table('examination_type_master')->where('exam_type_name', 'not like', '%director%')->value('pk');
        $faculty = DB::table('faculty_master')->value('pk');
        if (! $cohort || ! $admin || $subjects->count() < 2 || ! $term || ! $examType || ! $faculty) {
            $this->markTestSkipped('Needs a course with 3+ roll numbers, a Super Admin, 2 subjects, a term, an exam type and a faculty.');
        }
        $this->admin = $admin;
        [$this->subjectA, $this->subjectB] = [(int) $subjects[0], (int) $subjects[1]];
        DB::table('coe_participant_codes')->where('course_master_pk', $cohort->course_master_pk)->delete();
        $students = DB::table('coe_roll_numbers')->where('roll_number_allocation_pk', $cohort->pk)->pluck('student_master_pk');
        foreach ([$this->subjectA => 'RA', $this->subjectB => 'RB'] as $subject => $prefix) {
            DB::table('coe_participant_codes')->insert($students->values()->map(fn ($pk, $i) => [
                'student_master_pk' => $pk, 'course_master_pk' => $cohort->course_master_pk, 'subject_master_pk' => $subject,
                'batch' => $cohort->batch, 'unique_code' => $prefix.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'status' => 1,
            ])->all());
        }
        $this->compX = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RXR Test X '.uniqid(), 'active_inactive' => 1], 'pk');
        $this->compY = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RXR Test Y '.uniqid(), 'active_inactive' => 1], 'pk');

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Reexam Result Drive',
            'examination_type_master_pk' => $examType,
            'term_master_pk' => $term,
            'course_master_pk' => $cohort->course_master_pk,
            'phase' => (string) $cohort->batch,
            'academic_session' => $cohort->batch,
            'start_date' => now()->subDays(5)->toDateString(),
            // Ends before the re-exam starts (a re-exam starts after its main drive, 2026-12-04).
            'end_date' => now()->subDays(3)->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        DB::table('examination_drive_faculty_maps')->insert([
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectA, 'faculty_master_pk' => $faculty],
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectB, 'faculty_master_pk' => $faculty],
        ]);
        $map = fn (int $subject, int $component, float $max) => [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
            'faculty_master_pk' => $faculty, 'max_marks' => $max, 'passing_marks' => $max / 2, 'source' => 'Faculty',
            'weightage' => 50, 'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(3)->toDateString(),
            'exam_mode' => 'Offline',
        ];
        DB::table('examination_drive_component_maps')->insert([$map($this->subjectA, $this->compX, 50), $map($this->subjectB, $this->compY, 20)]);

        $this->ots = array_keys(app(ResultMarksService::class)->participants($this->drive));
        foreach ($this->ots as $i => $pk) {
            $this->mark($this->drive->id, $this->subjectA, $this->compX, $pk, $i === 0 ? 10 : 40);
            $this->mark($this->drive->id, $this->subjectB, $this->compY, $pk, $i === 1 ? null : 18);
        }
        ExaminationDrive::where('course_master_pk', $this->drive->course_master_pk)
            ->where('id', '!=', $this->drive->id)->update(['status' => ExaminationDrive::STATUS_DRAFT]);
        // A re-exam must sit inside the course's dates (2026-12-04): the fixture course's dates
        // are opened wide (rolled back with the test) so the real course's dates don't decide.
        DB::table('course_master')->where('pk', $this->drive->course_master_pk)
            ->update(['start_year' => now()->subYear()->toDateString(), 'end_date' => now()->addYears(2)->toDateString()]);

        // Re-exam 1 for OT 1 (A) and OT 2 (B); CC-approved and its exam over, so marks can be entered.
        $this->actingAs($this->admin)->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), [
            'keys' => [$this->subjectA.':'.$this->ots[0], $this->subjectB.':'.$this->ots[1]],
            'start_date' => now()->subDays(2)->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
        ])->assertOk();
        $this->reexam = ExaminationDrive::findOrFail(Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id'));
        $this->reexam->update(['cc_status' => ExaminationDrive::CC_APPROVED]);
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->reexam->id)
            ->update(['exam_date' => now()->subDay()->toDateString(), 'exam_end_date' => now()->subDay()->toDateString()]);
    }

    /** An approved mark (moderated on the main drive only, as Marks Moderation would); null = absent. */
    private function mark(int $driveId, int $subject, int $component, int $student, ?float $marks, int $status = 2): void
    {
        $row = [
            'examination_drive_id' => $driveId, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
            'student_master_pk' => $student, 'marks' => $marks, 'is_absent' => $marks === null ? 1 : 0, 'status' => $status,
        ];
        if ($driveId === $this->drive->id && ResultMarksService::moderationEnabled() && $marks !== null && $status === 2) {
            $row['moderated_marks'] = $marks;
        }
        DB::table('coe_evaluation_marks')->updateOrInsert(
            array_intersect_key($row, array_flip(['examination_drive_id', 'subject_master_pk', 'component_master_pk', 'student_master_pk'])),
            $row
        );
    }

    private function key(int $driveId, int $subject, int $component): string
    {
        return $driveId.':'.$subject.':'.$component;
    }

    private function result(): array
    {
        return $this->actingAs($this->admin)->getJson(route('admin.coe.examination-drive.reexam.result', $this->reexam->id))->assertOk()->json();
    }

    /** Re-exam marks in: OT 1 passes A (30/50), OT 2 is absent again in B. */
    private function reexamMarksIn(): void
    {
        $this->mark($this->reexam->id, $this->subjectA, $this->compX, $this->ots[0], 30);
        $this->mark($this->reexam->id, $this->subjectB, $this->compY, $this->ots[1], null);
    }

    /* ───────────── Step 5: Result Entry ───────────── */

    public function test_result_entry_lists_only_the_reexam_ots_and_the_main_drive_is_unchanged(): void
    {
        $columns = collect(app(ResultMarksService::class)->entryColumns($this->admin, (int) $this->drive->course_master_pk))->keyBy('key');

        $this->assertSame([$this->ots[0]], $columns[$this->key($this->reexam->id, $this->subjectA, $this->compX)]['students']);
        $this->assertSame([$this->ots[1]], $columns[$this->key($this->reexam->id, $this->subjectB, $this->compY)]['students']);
        $this->assertSame($this->ots, $columns[$this->key($this->drive->id, $this->subjectA, $this->compX)]['students']);
        $this->assertSame($this->ots, $columns[$this->key($this->drive->id, $this->subjectB, $this->compY)]['students']);
    }

    public function test_reexam_marks_are_saved_and_approved_only_for_its_ots(): void
    {
        $key = $this->key($this->reexam->id, $this->subjectA, $this->compX);
        $save = fn (array $marks) => $this->postMarks($this->admin, [
            'course' => (int) $this->drive->course_master_pk, 'subject' => $this->subjectA, 'component' => $key,
            'marks' => [$key => $marks], 'approve' => true,
        ]);

        $save([$this->ots[2] => '45'])->assertStatus(422)->assertJsonFragment(['message' => 'You are not assigned to some of these participants. Reload the page.']);
        $save([$this->ots[0] => '30'])->assertOk();

        $this->assertSame(2, (int) DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->reexam->id)
            ->where('student_master_pk', $this->ots[0])->value('status'));
        $this->assertFalse(DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->reexam->id)
            ->where('student_master_pk', $this->ots[2])->exists());
    }

    /* ───────────── Result Compilation: "(Re-exam)" rows ───────────── */

    /** This course's Result Compilation rows, in page order. */
    private function compilationRows(): array
    {
        $rows = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.index'))->assertOk()->viewData('rows');

        return array_values(array_filter($rows, fn ($r) => $r['course_pk'] === (int) $this->drive->course_master_pk));
    }

    /** @return list<int> student pks of a participants list */
    private function listed(array $query): array
    {
        $rows = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', $query + ['course' => (int) $this->drive->course_master_pk]))
            ->assertOk()->viewData('rows');

        return array_column($rows, 'student');
    }

    public function test_compilation_adds_a_reexam_row_after_each_main_subject_row(): void
    {
        $rows = $this->compilationRows();
        $at = fn (int $subject, ?int $reexam) => collect($rows)->search(fn ($r) => $r['subject_pk'] === $subject && $r['reexam'] === $reexam);

        foreach ([$this->subjectA, $this->subjectB] as $subject) {
            $this->assertNotFalse($at($subject, null));
            $this->assertSame($at($subject, null) + 1, $at($subject, $this->reexam->id));
        }
        $rxA = $rows[$at($this->subjectA, $this->reexam->id)];
        $this->assertSame([0, 1, 1, null, null], [$rxA['approved'], $rxA['pending'], $rxA['total'], $rxA['average'], $rxA['blocker']]);

        // Re-exam marks in: counted on the re-exam row only (raw, no moderation); the main row is unchanged.
        $mainA = $rows[$at($this->subjectA, null)];
        $this->reexamMarksIn();
        $rows = $this->compilationRows();
        $rxA = $rows[$at($this->subjectA, $this->reexam->id)];
        $this->assertSame([1, 0, 1], [$rxA['approved'], $rxA['pending'], $rxA['total']]);
        $this->assertEquals(60.0, $rxA['average']);   // 30 / 50
        $this->assertSame($mainA, $rows[$at($this->subjectA, null)]);
        $this->assertEquals(0.0, $rows[$at($this->subjectB, $this->reexam->id)]['average']);   // absent again
    }

    public function test_a_reexam_row_shows_from_creation_with_why_marks_wait(): void
    {
        $this->reexam->update(['cc_status' => null]);
        $rx = collect($this->compilationRows())->firstWhere('reexam', $this->reexam->id);
        $this->assertSame('Waiting for Course Coordinator approval', $rx['blocker']);

        $this->reexam->update(['cc_status' => ExaminationDrive::CC_APPROVED]);
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->reexam->id)
            ->update(['exam_date' => now()->addDays(3)->toDateString(), 'exam_end_date' => now()->addDays(3)->toDateString()]);
        $rx = collect($this->compilationRows())->firstWhere('reexam', $this->reexam->id);
        $this->assertSame('Re-exam not held yet', $rx['blocker']);
    }

    public function test_the_reexam_participants_lists_show_only_its_ots(): void
    {
        $q = ['reexam' => $this->reexam->id];
        $this->assertSame([$this->ots[0]], $this->listed($q + ['subject' => $this->subjectA, 'status' => 'pending']));
        $this->assertSame([], $this->listed($q + ['subject' => $this->subjectA, 'status' => 'evaluated']));
        $this->assertEqualsCanonicalizing([$this->ots[0], $this->ots[1]], $this->listed($q + ['status' => 'pending']));

        $this->reexamMarksIn();
        $this->assertSame([$this->ots[0]], $this->listed($q + ['subject' => $this->subjectA, 'status' => 'evaluated']));
        $this->assertSame([], $this->listed($q + ['subject' => $this->subjectA, 'status' => 'pending']));
        // The main row's list is unchanged: every OT, on the main marks.
        $this->assertEqualsCanonicalizing($this->ots, $this->listed(['subject' => $this->subjectA, 'status' => 'evaluated']));
    }

    public function test_notify_for_pending_on_a_reexam_row_counts_only_its_ots(): void
    {
        $results = app(ResultMarksService::class);
        $course = (int) $this->drive->course_master_pk;

        $this->assertSame(1, $results->notifyPending($course, $this->subjectA, null, $this->reexam->id)['pending']);
        $this->assertSame(2, $results->notifyPending($course, null, null, $this->reexam->id)['pending']);
        // The main row: every main mark is approved, and the re-exam is not counted there.
        $this->assertSame(0, $results->notifyPending($course, $this->subjectA)['pending']);
        // A main drive id is not taken as a re-exam.
        $this->assertSame(0, $results->notifyPending($course, $this->subjectA, null, $this->drive->id)['pending']);
    }

    /* ───────────── Merit & Ranking: Drive / Status / Re-exam filters ───────────── */

    private function meritPage(array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index', $query))->assertOk();
    }

    public function test_merit_reexam_filter_shows_both_marks_and_keeps_the_rank(): void
    {
        $this->reexamMarksIn();
        $course = (int) $this->drive->course_master_pk;
        $main = collect($this->meritPage(['course' => $course])->viewData('rows'))->keyBy('student');
        $this->assertCount(count($this->ots), $main);   // the normal list is unchanged

        $page = $this->meritPage(['reexam' => $this->reexam->id]);
        $this->assertSame($course, $page->viewData('coursePk'));
        $this->assertSame($this->drive->id, $page->viewData('drivePk'));
        $rows = collect($page->viewData('rows'))->keyBy('student');
        $this->assertEqualsCanonicalizing([$this->ots[0], $this->ots[1]], $rows->keys()->all());

        // OT 1 re-sat A: 30 replaces 10 in the totals, both shown; Pass now, rank as before.
        $ot1 = $rows[$this->ots[0]];
        $this->assertCount(1, $ot1['reexam']['subjects']);
        $key = array_key_first($ot1['reexam']['subjects']);
        $this->assertEquals(10.0, $ot1['reexam']['subjects'][$key]);
        $this->assertEquals(30.0, $ot1['subjects'][$key]);
        $this->assertEquals(round($main[$this->ots[0]]['grand'] + 20, 2), $ot1['grand']);
        $this->assertSame('Fail', $ot1['reexam']['result']);
        $this->assertSame('Pass', $ot1['result']);
        $this->assertSame($main[$this->ots[0]]['rank'], $ot1['rank']);
        // OT 2 absent again in B: still Fail.
        $this->assertSame('Fail', $rows[$this->ots[1]]['result']);
        $page->assertSee('Re-exam 1 of ZZ Reexam Result Drive');

        // Status narrows the rows.
        $pass = $this->meritPage(['reexam' => $this->reexam->id, 'status' => 'Pass'])->viewData('rows');
        $this->assertSame([$this->ots[0]], array_column($pass, 'student'));
    }

    /** "Both · Re-exam N" (2026-12-04): every OT of the drive, the re-exam results combined with the main ones. */
    public function test_merit_reexam_both_lists_every_ot_combined(): void
    {
        $this->reexamMarksIn();
        $main = collect($this->meritPage(['course' => (int) $this->drive->course_master_pk])->viewData('rows'))->keyBy('student');
        $only = collect($this->meritPage(['reexam' => $this->reexam->id])->viewData('rows'))->keyBy('student');

        $page = $this->meritPage(['reexam' => 'both-'.$this->reexam->id]);
        $this->assertTrue($page->viewData('reexamBoth'));
        $this->assertSame($this->reexam->id, $page->viewData('reexamPk'));
        $page->assertSee('value="both-'.$this->reexam->id.'" selected', false)->assertSee('every OT of the drive');
        $rows = collect($page->viewData('rows'))->keyBy('student');

        // Every OT of the drive; the re-exam OTs as on "Re-exam N", the others as on the main merit.
        $this->assertEqualsCanonicalizing($main->keys()->all(), $rows->keys()->all());
        foreach ($rows as $pk => $row) {
            if ($only->has($pk)) {
                $this->assertSame($only[$pk]['result'], $row['result']);
                $this->assertEquals($only[$pk]['grand'], $row['grand']);
                $this->assertNotNull($row['reexam']);
            } else {
                $this->assertNull($row['reexam']);
                $this->assertSame($main[$pk]['result'], $row['result']);
                $this->assertEquals($main[$pk]['grand'], $row['grand']);
                $this->assertSame($main[$pk]['rank'], $row['rank']);
            }
        }

        // "Re-exam N" alone is unchanged: only its OTs.
        $this->assertEqualsCanonicalizing([$this->ots[0], $this->ots[1]], $only->keys()->all());
    }

    public function test_merit_reexam_filter_is_pending_until_the_reexam_marks_are_approved(): void
    {
        $rows = collect($this->meritPage(['reexam' => $this->reexam->id])->viewData('rows'))->keyBy('student');
        $ot1 = $rows[$this->ots[0]];
        $this->assertSame('Pending', $ot1['result']);
        $this->assertNull($ot1['grand']);
        $this->assertNull($ot1['subjects'][array_key_first($ot1['reexam']['subjects'])]);
    }

    public function test_merit_drive_filter_lists_only_its_reexams(): void
    {
        $filters = app(ResultMarksService::class)->meritReexamFilters('active');
        $this->assertSame($this->drive->id, $filters['reexams'][$this->reexam->id]['main']);
        $this->assertArrayHasKey($this->drive->id, $filters['drives']);
        // Every main drive is listed, with or without a re-exam; a re-exam drive only under Re-exam.
        $this->assertArrayNotHasKey($this->reexam->id, $filters['drives']);
        $plain = ExaminationDrive::create($this->drive->only(['examination_type_master_pk', 'term_master_pk', 'course_master_pk', 'phase', 'academic_session', 'start_date', 'end_date'])
            + ['drive_name' => 'ZZ Plain Drive', 'status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED]);
        DB::table('examination_drive_component_maps')->insert(['examination_drive_id' => $plain->id, 'subject_master_pk' => $this->subjectA,
            'component_master_pk' => $this->compY, 'max_marks' => 10, 'passing_marks' => 5, 'source' => 'Faculty', 'weightage' => 10, 'exam_mode' => 'Offline']);
        $filters = app(ResultMarksService::class)->meritReexamFilters('active');
        $this->assertSame('ZZ Plain Drive', $filters['drives'][$plain->id]['name']);

        $page = $this->meritPage(['drive' => $this->drive->id]);
        $this->assertArrayHasKey($this->reexam->id, $page->viewData('reexamOptions'));
        $this->assertNull($page->viewData('reexam'));   // Drive alone does not switch the table

        // A re-exam that is not the picked drive's is ignored: the normal merit list.
        $this->assertNull($this->meritPage(['drive' => $this->drive->id + 999999, 'reexam' => $this->reexam->id])->viewData('reexam'));
        $this->assertNull($this->meritPage(['reexam' => $this->drive->id])->viewData('reexam'));   // a main drive is not a re-exam
    }

    /* ───────────── Step 6: Re-exam result ───────────── */

    public function test_the_result_is_pending_until_the_reexam_marks_are_approved(): void
    {
        $this->mark($this->reexam->id, $this->subjectA, $this->compX, $this->ots[0], 30, 1);   // draft

        $result = $this->result();
        $this->assertFalse($result['ready']);
        $this->assertSame(2, $result['counts']['Pending']);
        $this->assertSame(['Pending', 'Pending'], array_column($result['ots'], 'result'));
    }

    public function test_the_reexam_marks_decide_pass_or_fail_without_moderation(): void
    {
        $this->reexamMarksIn();

        $result = $this->result();
        $this->assertTrue($result['ready']);
        $this->assertSame(1, $result['reexam_no']);
        $ots = collect($result['ots'])->keyBy('student_pk');
        $this->assertSame('Pass', $ots[$this->ots[0]]['result']);   // 30/50 replaces 10/50
        $this->assertSame('Fail', $ots[$this->ots[1]]['result']);   // AB again
        $rows = collect($result['rows'])->keyBy('student_pk');
        $this->assertEquals(60.0, $rows[$this->ots[0]]['score']);
        $this->assertSame('Failed', $rows[$this->ots[0]]['previous']);
        $this->assertTrue($rows[$this->ots[1]]['absent']);
        $this->assertSame('Absent', $rows[$this->ots[1]]['previous']);
    }

    public function test_the_main_merit_result_and_rank_are_not_touched(): void
    {
        $before = collect(app(ResultMarksService::class)->merit('active', (int) $this->drive->course_master_pk)['rows'])->keyBy('student');
        $this->reexamMarksIn();
        $after = collect(app(ResultMarksService::class)->merit('active', (int) $this->drive->course_master_pk)['rows'])->keyBy('student');

        foreach ($this->ots as $pk) {
            $this->assertSame($before[$pk]['result'] ?? null, $after[$pk]['result'] ?? null);
            $this->assertSame($before[$pk]['rank'] ?? null, $after[$pk]['rank'] ?? null);
        }
    }

    public function test_the_drive_list_shows_result_on_a_cc_approved_reexam_only(): void
    {
        $table = app(\App\DataTables\ExaminationDriveDataTable::class);
        $cell = fn (ExaminationDrive $d) => (string) (new \ReflectionMethod($table, 'actionsCell'))->invoke($table, $d->fresh()->load('reexamLink'));

        $this->assertStringContainsString('coe-act--rxresult', $cell($this->reexam));
        $this->assertStringNotContainsString('coe-act--rxresult', $cell($this->drive));
        $this->reexam->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        $this->assertStringNotContainsString('coe-act--rxresult', $cell($this->reexam));
    }

    /* ───────────── Step 7: Re-exam marksheet ───────────── */

    private function needsMarksheetTable(): void
    {
        if (! ReexamMarksheetService::enabled()) {
            $this->markTestSkipped('Run the coe_reexam_marksheets migration first.');
        }
    }

    /** @return list<array<string, mixed>> this re-exam's marksheets as the Re-exam tab lists them now */
    private function marksheets(): array
    {
        return array_values(array_filter(app(ReexamMarksheetService::class)->rows(),
            fn ($m) => $m['reexam_key'] === (string) Reexam::where('reexam_drive_id', $this->reexam->id)->value('id')));
    }

    public function test_a_reexam_marksheet_appears_once_the_result_is_in_with_pass_or_fail_only(): void
    {
        $this->needsMarksheetTable();
        $this->assertSame([], $this->marksheets());

        $this->reexamMarksIn();
        $rows = collect($this->marksheets())->keyBy('code');

        $this->assertCount(2, $rows);
        $this->assertSame('Pass', $rows[(string) $this->ots[0]]['result']);
        $this->assertSame([['name' => $rows[(string) $this->ots[0]]['subjects'][0]['name'], 'result' => 'Pass']], $rows[(string) $this->ots[0]]['subjects']);
        $this->assertSame('Fail', $rows[(string) $this->ots[1]]['result']);
        $this->assertArrayNotHasKey('marks', $rows[(string) $this->ots[0]]);
        $this->assertArrayNotHasKey('grand', $rows[(string) $this->ots[0]]);
        $this->assertMatchesRegularExpression('#^RMS/[A-Z0-9]+/\d{4}/\d{4}$#', $rows[(string) $this->ots[0]]['number']);
        $this->assertSame('Generated', $rows[(string) $this->ots[0]]['status']);
        $this->assertSame(2, ReexamMarksheet::where('reexam_id', (int) $rows[(string) $this->ots[0]]['reexam_key'])->count());
    }

    public function test_the_pages_open_and_the_sheet_has_no_marks(): void
    {
        $this->needsMarksheetTable();
        $this->reexamMarksIn();
        $row = collect($this->marksheets())->firstWhere('code', (string) $this->ots[0]);

        $this->actingAs($this->admin)->get(route('admin.coe.reexam-marksheet.index'))->assertOk()->assertSee($row['number']);
        $this->actingAs($this->admin)->get(route('admin.coe.reexam-marksheet.verified'))->assertOk()->assertDontSee($row['number']);
        $this->actingAs($this->admin)->get(route('admin.coe.reexam-marksheet.show', ['reexam' => $row['reexam_key'], 'ot' => $row['code']]))
            ->assertOk()->assertSee('RE-EXAMINATION RESULT')->assertSee('Pass')->assertDontSee('Marks obtained');
        $this->actingAs($this->admin)->get(route('admin.coe.marksheet-generation.index'))->assertOk()->assertSee(route('admin.coe.reexam-marksheet.index'));
    }

    public function test_the_sheet_names_the_subject_qualified_and_the_reexam_date(): void
    {
        $this->needsMarksheetTable();
        $this->reexamMarksIn();
        $rows = collect($this->marksheets())->keyBy('code');
        $page = fn (array $row) => $this->actingAs($this->admin)
            ->get(route('admin.coe.reexam-marksheet.show', ['reexam' => $row['reexam_key'], 'ot' => $row['code']]))->assertOk()->assertDontSee('Remarks:');

        $pass = $rows[(string) $this->ots[0]];
        $page($pass)->assertSee('Pass *')
            ->assertSee('* '.$pass['subjects'][0]['name'].' Qualified in Re-examination held on '.now()->subDay()->format('d.m.Y'))
            ->assertSee('Note: Qualifying marks is '.(float) $pass['pass_percent'].'% in each subject.');
        // Failed again: the note only.
        $page($rows[(string) $this->ots[1]])->assertDontSee('Qualified in Re-examination')->assertSee('Note: Qualifying marks is');
    }

    public function test_the_main_marksheet_lists_show_the_reexam_marksheet_tagged(): void
    {
        $this->needsMarksheetTable();
        $this->reexamMarksIn();
        $row = collect($this->marksheets())->firstWhere('code', (string) $this->ots[0]);

        // Marksheet Generation: in the same list, right after the OT's main marksheet, "(Re-exam)" under the name.
        $page = $this->actingAs($this->admin)->get(route('admin.coe.marksheet-generation.index'))->assertOk()
            ->assertSee($row['number'])->assertSee('(Re-exam)')
            ->assertSee(route('admin.coe.reexam-marksheet.show', ['reexam' => $row['reexam_key'], 'ot' => $row['code']]), false);
        $list = collect($page->viewData('rows'));
        $rx = $list->search(fn ($m) => $m['reexam_key'] === $row['reexam_key'] && $m['code'] === $row['code']);
        $this->assertNotFalse($rx);
        // After the OT's main marksheet on the course (and any earlier re-exam marksheet of theirs), when it has one.
        $main = $list->search(fn ($m) => $m['reexam_key'] === null && $m['code'] === $row['code'] && $m['course_key'] === $row['course_key']);
        if ($main !== false) {
            $this->assertGreaterThan($main, $rx);
            foreach ($list->slice($main, $rx - $main + 1) as $m) {
                $this->assertSame([$row['code'], $row['course_key']], [$m['code'], $m['course_key']]);
            }
        }
        // Not on the Archived tab (the re-exam drive is Active), nor on Verified Marksheet until published.
        $this->assertFalse(collect($this->actingAs($this->admin)->get(route('admin.coe.marksheet-generation.index', ['scope' => 'archived']))
            ->viewData('rows'))->contains(fn ($m) => $m['reexam_key'] === $row['reexam_key']));
        $this->actingAs($this->admin)->get(route('admin.coe.verified-marksheet.index'))->assertOk()->assertDontSee($row['number']);
    }

    public function test_udc_then_aao_then_coe_sign_and_the_coe_publishes(): void
    {
        $this->needsMarksheetTable();
        $this->signatureImage();   // skips when no signature image is on the disk
        $this->reexamMarksIn();
        $row = collect($this->marksheets())->firstWhere('code', (string) $this->ots[0]);
        $verify = fn (User $u) => $this->actingAs($u)->postJson(route('admin.coe.reexam-marksheet.publish'), ['reexam' => $row['reexam_key'], 'ots' => [$row['code']]]);
        [$udc, $aao, $coe] = [$this->signer('UDC'), $this->signer('AAO'), $this->signer('COE')];

        $verify($aao)->assertStatus(422)->assertJsonFragment(['message' => '1 marksheet is not verified by the UDC yet. The UDC verifies first, then the AAO.']);
        $verify($udc)->assertOk();
        $verify($aao)->assertOk();
        $verify($coe)->assertOk()->assertJsonFragment(['published' => 1]);

        $record = ReexamMarksheet::where('reexam_id', (int) $row['reexam_key'])->where('student_master_pk', $this->ots[0])->firstOrFail();
        $this->assertTrue($record->isPublished());
        $this->assertEqualsCanonicalizing(['UDC', 'AAO', 'COE'], array_keys($record->snapshot['signatures']));
        $this->assertSame('Pass', $record->snapshot['result']);
        $this->actingAs($this->admin)->get(route('admin.coe.reexam-marksheet.verified'))->assertOk()->assertSee($row['number']);
        // Published: on Verified Marksheet with the main ones too.
        $this->actingAs($this->admin)->get(route('admin.coe.verified-marksheet.index'))->assertOk()->assertSee($row['number'])->assertSee('(Re-exam)');
    }

    /* ───────────── Reports → Re-examination Tabulation (2026-12-30) ───────────── */

    private function tabulation(): array
    {
        return $this->actingAs($this->admin)->get(route('admin.coe.reports.reexam-tabulation', ['course' => $this->drive->course_master_pk, 'drive' => $this->reexam->id]))
            ->assertOk()->viewData('report');
    }

    public function test_the_tabulation_report_agrees_with_the_result_and_the_merit(): void
    {
        $this->assertSame([], $this->tabulation()['rows']);
        $this->assertSame(2, $this->tabulation()['pending']);

        $this->mark($this->reexam->id, $this->subjectA, $this->compX, $this->ots[0], 30);
        $report = $this->tabulation();
        $this->assertCount(1, $report['rows']);
        $this->assertSame(1, $report['pending']);

        $this->reexamMarksIn();
        $report = $this->tabulation();
        $this->assertSame(0, $report['pending']);
        $this->assertSame([$this->subjectA, $this->subjectB], array_keys($report['columns']));
        $this->assertSame(70.0, $report['max']);
        $merit = collect($this->meritPage(['reexam' => $this->reexam->id])->viewData('rows'))->keyBy('roll');
        $rows = collect($report['rows'])->keyBy('roll');
        $this->assertEqualsCanonicalizing($merit->keys()->all(), $rows->keys()->all());
        foreach ($rows as $roll => $row) {
            $this->assertEquals($merit[$roll]['total_a'], $row['total']);
            $this->assertSame(strtoupper($merit[$roll]['result']), $row['result']);
        }

        // Only the re-sat subject is filled; the main mark and the re-exam's day beside it.
        $ot1 = $rows->firstWhere('result', 'PASS');
        $this->assertSame([$this->subjectA => 30.0], $ot1['cells']);
        $this->assertStringEndsWith(': 10.00', $ot1['main']);
        $this->assertSame(now()->subDay()->format('d M Y'), $ot1['date']);
        $this->assertSame(48.0, $ot1['total']);
        $ot2 = $rows->firstWhere('result', 'FAIL');
        $this->assertSame([$this->subjectB => 'AB'], $ot2['cells']);
        $this->assertStringEndsWith(': AB', $ot2['main']);
        $this->assertSame(40.0, $ot2['total']);
        $this->assertSame(['Appeared' => 1, 'Absent' => 1, 'Passed' => 1, 'Failed' => 1], $report['counts']);
    }

    public function test_the_tabulation_report_uses_moderated_main_marks_and_never_totals_a_qualifying_paper(): void
    {
        $this->reexamMarksIn();
        if (ResultMarksService::moderationEnabled()) {
            DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->drive->id)->where('subject_master_pk', $this->subjectB)
                ->where('student_master_pk', $this->ots[0])->update(['moderated_marks' => 15]);
            $this->assertSame(45.0, collect($this->tabulation()['rows'])->firstWhere('result', 'PASS')['total']);
        }
        DB::table('subject_master')->where('pk', $this->subjectB)->update(['subject_name' => 'Hindi']);
        $report = $this->tabulation();
        $this->assertSame('Hindi (Qualifying)', $report['columns'][$this->subjectB]['name']);
        $this->assertSame(50.0, $report['max']);
        $this->assertSame(30.0, collect($report['rows'])->firstWhere('result', 'PASS')['total']);
    }

    public function test_the_tabulation_report_downloads(): void
    {
        $this->reexamMarksIn();
        $export = fn (string $format) => $this->actingAs($this->admin)
            ->get(route('admin.coe.reports.reexam-tabulation.export', ['format' => $format, 'drive' => $this->reexam->id, 'course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertStringStartsWith('%PDF', $export('pdf')->getContent());
        $cells = \PhpOffice\PhpSpreadsheet\IOFactory::load($export('excel')->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
        $this->assertSame(['Marks in main exam', 'Re-exam date', 'Revised Total (A) /70', 'Result'], array_slice($cells[5], -4));
        $this->assertEqualsCanonicalizing(['PASS', 'FAIL'], [end($cells[6]), end($cells[7])]);
    }
}
