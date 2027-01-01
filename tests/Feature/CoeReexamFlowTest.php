<?php

namespace Tests\Feature;

use App\Models\COE\Reexam;
use App\Models\COE\ReexamCandidate;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\ExaminationDriveFacultyMap;
use App\Models\FacultyMaster;
use App\Models\QuestionPaper;
use App\Models\User;
use App\Services\COE\QuestionPaperService;
use App\Services\COE\RajbhashaPaperService;
use App\Services\COE\ResultMarksService;
use App\Services\COE\ReexamService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE Re-exam, step 1 (COE side): who is listed (Failed / Absent per subject, score %),
 * the "results final" gate, creating the re-exam drive (copy of the main drive, dates
 * empty, candidates saved), Re-exam 2 from the latest results, and the guards (Edit /
 * Delete, re-exam drives kept out of the result screens). Development database, in a
 * transaction.
 *
 * Fixture: one Active, CC-approved main drive whose exams are over, on a course with
 * Unique Participant Codes. Subject A: component X (max 50). Subject B: component Y
 * (max 20). Every participant has approved (and moderated) marks: OT 1 scores 10/50 in A
 * (Failed), OT 2 is AB in B (Absent), everyone else passes.
 */
class CoeReexamFlowTest extends TestCase
{
    use DatabaseTransactions;

    private ExaminationDrive $drive;

    private User $admin;

    private int $subjectA;

    private int $subjectB;

    private int $compX;

    private int $compY;

    private int $facultyPk;

    /** The faculty's login (Faculty role), when the dev database has one. */
    private ?User $facultyUser = null;

    /** @var list<int> participant student pks, in code order */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('coe_reexams')) {
            $this->markTestSkipped('Run the migrations first (coe_reexams).');
        }
        $cohort = DB::table('coe_participant_codes')
            ->groupBy('course_master_pk', 'batch')->havingRaw('count(*) >= 3')
            ->first(['course_master_pk', 'batch']);
        $admin = User::role('Super Admin')->first();
        $subjects = DB::table('subject_master')->orderBy('pk')->limit(2)->pluck('pk');
        $term = DB::table('term_master')->value('pk');
        $examType = DB::table('examination_type_master')->where('exam_type_name', 'not like', '%director%')->value('pk');
        // A faculty with a login where there is one (the faculty-side tests need it).
        $this->facultyUser = User::role('Faculty')->get()
            ->first(fn (User $u) => FacultyMaster::where('employee_master_pk', $u->user_id)->exists());
        $faculty = $this->facultyUser
            ? FacultyMaster::where('employee_master_pk', $this->facultyUser->user_id)->value('pk')
            : DB::table('faculty_master')->value('pk');
        if (! $cohort || ! $admin || $subjects->count() < 2 || ! $term || ! $examType || ! $faculty) {
            $this->markTestSkipped('Needs a course with 3+ participant codes, a Super Admin, 2 subjects, a term, an exam type and a faculty.');
        }

        $this->admin = $admin;
        $this->facultyPk = (int) $faculty;
        [$this->subjectA, $this->subjectB] = [(int) $subjects[0], (int) $subjects[1]];
        $this->compX = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RX Test X '.uniqid(), 'active_inactive' => 1], 'pk');
        $this->compY = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RX Test Y '.uniqid(), 'active_inactive' => 1], 'pk');

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Reexam Test Drive',
            'examination_type_master_pk' => $examType,
            'term_master_pk' => $term,
            'course_master_pk' => $cohort->course_master_pk,
            'phase' => (string) $cohort->batch,
            'academic_session' => $cohort->batch,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        DB::table('examination_drive_faculty_maps')->insert([
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectA, 'faculty_master_pk' => $this->facultyPk],
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectB, 'faculty_master_pk' => $this->facultyPk],
        ]);
        $map = fn (int $subject, int $component, float $max) => [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
            'faculty_master_pk' => $this->facultyPk, 'max_marks' => $max, 'passing_marks' => $max / 2, 'source' => 'Faculty',
            'weightage' => 50, 'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(3)->toDateString(),
            'exam_mode' => 'Offline',
        ];
        DB::table('examination_drive_component_maps')->insert([
            $map($this->subjectA, $this->compX, 50),
            $map($this->subjectB, $this->compY, 20),
        ]);
        // Faculty setup checks a subject's total against Subject Max Marks.
        foreach ([$this->subjectA, $this->subjectB] as $subject) {
            DB::table('subject_max_marks_master')->updateOrInsert(['subject_master_pk' => $subject], ['max_marks' => 100, 'active_inactive' => 1]);
        }

        $this->ots = array_keys(app(ResultMarksService::class)->participants($this->drive));
        foreach ($this->ots as $i => $pk) {
            $this->mark($this->drive->id, $this->subjectA, $this->compX, $pk, $i === 0 ? 10 : 40);
            $this->mark($this->drive->id, $this->subjectB, $this->compY, $pk, $i === 1 ? null : 18);
        }
        // Agreed flow: a re-exam opens once Merit & Ranking shows Pass / Fail, which counts
        // every Active drive of the course. The dev database's other drives on this course
        // are put aside (rolled back with the test) so only the fixture decides.
        ExaminationDrive::where('course_master_pk', $this->drive->course_master_pk)
            ->where('id', '!=', $this->drive->id)->update(['status' => ExaminationDrive::STATUS_DRAFT]);
        // A re-exam must sit inside the course's dates (2026-12-04): the fixture course's dates
        // are opened wide (rolled back with the test) so the real course's dates don't decide.
        DB::table('course_master')->where('pk', $this->drive->course_master_pk)
            ->update(['start_year' => now()->subYear()->toDateString(), 'end_date' => now()->addYears(2)->toDateString()]);
    }

    /** An approved (and, unless $moderate is false, moderated) mark; null = absent. */
    private function mark(int $driveId, int $subject, int $component, int $student, ?float $marks, int $status = 2, bool $moderate = true): void
    {
        $row = [
            'examination_drive_id' => $driveId, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
            'student_master_pk' => $student, 'marks' => $marks, 'is_absent' => $marks === null ? 1 : 0, 'status' => $status,
        ];
        if ($moderate && ResultMarksService::moderationEnabled() && $marks !== null && $status === 2) {
            $row['moderated_marks'] = $marks;
        }
        DB::table('coe_evaluation_marks')->updateOrInsert(
            array_intersect_key($row, array_flip(['examination_drive_id', 'subject_master_pk', 'component_master_pk', 'student_master_pk'])),
            $row
        );
    }

    private function sheet(?int $driveId = null): array
    {
        return $this->actingAs($this->admin)->getJson(route('admin.coe.examination-drive.reexam.show', $driveId ?? $this->drive->id))
            ->assertOk()->json();
    }

    private function create(array $keys, ?string $name = null)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), [
            'keys' => $keys,
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'name' => $name,
        ]);
    }

    public function test_the_list_shows_failed_and_absent_ots_per_subject(): void
    {
        $sheet = $this->sheet();

        $this->assertTrue($sheet['ready']);
        $this->assertSame(1, $sheet['next_no']);
        $this->assertSame('ZZ Reexam Test Drive — Re-exam 1', $sheet['default_name']);
        $rows = collect($sheet['rows'])->keyBy('key');
        $this->assertCount(2, $rows);

        $failed = $rows[$this->subjectA.':'.$this->ots[0]];
        $this->assertSame(ReexamCandidate::REASON_FAILED, $failed['reason']);
        $this->assertEquals(20.0, $failed['score']);   // 10 / 50

        $absent = $rows[$this->subjectB.':'.$this->ots[1]];
        $this->assertSame(ReexamCandidate::REASON_ABSENT, $absent['reason']);
        $this->assertEquals(0.0, $absent['score']);
    }

    public function test_the_popup_gets_the_course_dates_to_pre_fill(): void
    {
        $course = DB::table('course_master')->where('pk', $this->drive->course_master_pk)->first(['start_year', 'end_date']);
        $day = fn ($v) => filled($v) ? \Carbon\Carbon::parse($v)->toDateString() : null;

        $sheet = $this->sheet();

        $this->assertSame($day($course->start_year), $sheet['course_start']);
        $this->assertSame($day($course->end_date), $sheet['course_end']);
    }

    /** Tester 2026-12-04: re-exam dates inside the course's dates, starting after the main drive ends. */
    public function test_reexam_dates_sit_inside_the_course_after_the_main_drive(): void
    {
        $courseEnd = now()->addDays(60)->toDateString();
        DB::table('course_master')->where('pk', $this->drive->course_master_pk)
            ->update(['start_year' => now()->subDays(30)->toDateString(), 'end_date' => $courseEnd]);
        $mainEnd = $this->drive->end_date->toDateString();
        $key = $this->subjectA.':'.$this->ots[0];
        $post = fn (string $start, string $end) => $this->actingAs($this->admin)
            ->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), ['keys' => [$key], 'start_date' => $start, 'end_date' => $end]);

        // The popup's pickers and pre-fill: from the day after the main drive ends to the course end.
        $sheet = $this->sheet();
        $this->assertSame($mainEnd, $sheet['main_end']);
        $this->assertSame(\Carbon\Carbon::parse($mainEnd)->addDay()->toDateString(), $sheet['reexam_min']);
        $this->assertSame($courseEnd, $sheet['reexam_max']);

        // Starting on (or before) the day the main drive ends: refused.
        $post($mainEnd, now()->addDays(5)->toDateString())->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'must start after the main examination drive ends'));
        // Ending after the course: refused.
        $post(now()->addDays(5)->toDateString(), now()->addDays(61)->toDateString())->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'within the course dates'));
        $this->assertFalse(Reexam::where('main_drive_id', $this->drive->id)->exists());

        // Inside: created. Edit Re-exam follows the same rule.
        $post($sheet['reexam_min'], $courseEnd)->assertOk();
        $reexam = ExaminationDrive::findOrFail(Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id'));
        $this->editReexam($reexam, 5, 61)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'within the course dates'));
        $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.reexam.update', $reexam->id), [
            'name' => 'ZZ Renamed Re-exam', 'start_date' => $mainEnd, 'end_date' => $courseEnd,
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'must start after the main examination drive ends'));
        $this->editReexam($reexam, 5, 60)->assertOk();
    }

    public function test_reexam_dates_cannot_include_a_day_with_another_exam_of_the_course(): void
    {
        DB::table('course_master')->where('pk', $this->drive->course_master_pk)
            ->update(['start_year' => now()->subDays(30)->toDateString(), 'end_date' => now()->addDays(60)->toDateString()]);
        // Another drive of the course has an exam on day +12 (a closed drive's does not count).
        $other = function (int $status) {
            $drive = ExaminationDrive::create([
                'drive_name' => 'ZZ Reexam Day Clash '.$status, 'examination_type_master_pk' => $this->drive->examination_type_master_pk,
                'term_master_pk' => $this->drive->term_master_pk, 'course_master_pk' => $this->drive->course_master_pk,
                'phase' => $this->drive->phase, 'academic_session' => $this->drive->academic_session,
                'start_date' => now()->addDays(11)->toDateString(), 'end_date' => now()->addDays(13)->toDateString(),
                'status' => $status, 'cc_status' => ExaminationDrive::CC_APPROVED,
            ]);
            DB::table('examination_drive_component_maps')->insert([
                'examination_drive_id' => $drive->id, 'subject_master_pk' => $this->subjectB, 'component_master_pk' => $this->compY,
                'faculty_master_pk' => $this->facultyPk, 'max_marks' => 10, 'passing_marks' => 5, 'source' => 'Faculty', 'weightage' => 100,
                'exam_date' => now()->addDays(12)->toDateString(), 'exam_end_date' => now()->addDays(12)->toDateString(),
            ]);
        };
        $post = fn (int $from, int $to) => $this->actingAs($this->admin)->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), [
            'keys' => [$this->subjectA.':'.$this->ots[0]],
            'start_date' => now()->addDays($from)->toDateString(), 'end_date' => now()->addDays($to)->toDateString(),
        ]);

        $other(ExaminationDrive::STATUS_CLOSED);
        $this->assertNull(ReexamService::examOnDays((int) $this->drive->course_master_pk, now()->addDays(10)->toDateString(), now()->addDays(20)->toDateString()));
        $other(ExaminationDrive::STATUS_ACTIVE);

        // A range holding day +12: refused, naming the exam.
        $post(10, 20)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'An exam is already set on '.now()->addDays(12)->format('d-m-Y'))
            && str_contains($m, 'ZZ Reexam Day Clash'));
        $post(12, 12)->assertStatus(422);
        $this->assertFalse(Reexam::where('main_drive_id', $this->drive->id)->exists());

        // Around it: allowed. Edit Re-exam refuses a range that takes the day in.
        $post(13, 20)->assertOk();
        $reexam = ExaminationDrive::findOrFail(Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id'));
        $this->editReexam($reexam, 5, 20)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'An exam is already set on'));
        $this->editReexam($reexam, 14, 25)->assertOk();
    }

    public function test_no_list_until_every_mark_is_final(): void
    {
        $this->mark($this->drive->id, $this->subjectA, $this->compX, $this->ots[2], 40, 1);   // a draft

        $sheet = $this->sheet();

        $this->assertFalse($sheet['ready']);
        $this->assertSame([], $sheet['rows']);
        // A draft mark keeps the OT off Merit & Ranking, so no Pass / Fail yet.
        $this->assertStringContainsString('Merit & Ranking does not show Pass / Fail yet for 1 of', $sheet['message']);
        $this->actingAs($this->admin)->getJson(route('admin.coe.examination-drive.reexam.ready', ['ids' => [$this->drive->id]]))
            ->assertOk()->assertJson(['ready' => []]);
    }

    public function test_no_reexam_until_merit_shows_pass_or_fail(): void
    {
        // Merit is drive-wise (2026-11-27): another Active drive on the course whose exam is
        // over but has no marks does NOT hold this drive's re-exam back.
        $other = ExaminationDrive::create([
            'drive_name' => 'ZZ Reexam Test Other', 'examination_type_master_pk' => $this->drive->examination_type_master_pk,
            'term_master_pk' => $this->drive->term_master_pk, 'course_master_pk' => $this->drive->course_master_pk,
            'phase' => $this->drive->phase, 'academic_session' => $this->drive->academic_session,
            'start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        $compZ = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RX Test Z '.uniqid(), 'active_inactive' => 1], 'pk');
        DB::table('examination_drive_component_maps')->insert([
            'examination_drive_id' => $other->id, 'subject_master_pk' => $this->subjectB, 'component_master_pk' => $compZ,
            'faculty_master_pk' => $this->facultyPk, 'max_marks' => 10, 'passing_marks' => 5, 'source' => 'Faculty',
            'weightage' => 100, 'exam_date' => now()->subDays(2)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString(),
        ]);
        $this->assertTrue($this->sheet()['ready']);

        // One of THIS drive's marks back to draft (not approved): Merit & Ranking cannot give
        // that OT a Pass / Fail on the drive, so no re-exam. (Moderation is not needed.)
        DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->drive->id)
            ->where('is_absent', 0)->limit(1)->update(['status' => \App\Models\COE\EvaluationMark::STATUS_DRAFT]);

        $sheet = $this->sheet();

        $this->assertFalse($sheet['ready']);
        $this->assertSame([], $sheet['rows']);
        $this->assertStringContainsString('Merit & Ranking does not show Pass / Fail yet', $sheet['message']);
        $this->actingAs($this->admin)->getJson(route('admin.coe.examination-drive.reexam.ready', ['ids' => [$this->drive->id]]))
            ->assertOk()->assertJson(['ready' => []]);
        $this->create([$this->subjectA.':'.$this->ots[0]])->assertStatus(422);
    }

    public function test_the_drive_list_shows_the_button_only_when_ready(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.coe.examination-drive.reexam.ready', ['ids' => [$this->drive->id]]))
            ->assertOk()->assertJson(['ready' => [$this->drive->id]]);
    }

    public function test_creating_a_reexam_copies_the_main_drive_for_the_ticked_ots(): void
    {
        $key = $this->subjectA.':'.$this->ots[0];

        $this->create([$key])->assertOk();

        $link = Reexam::where('main_drive_id', $this->drive->id)->firstOrFail();
        $this->assertSame(1, $link->reexam_no);
        $reexam = ExaminationDrive::findOrFail($link->reexam_drive_id);
        $this->assertSame('ZZ Reexam Test Drive — Re-exam 1', $reexam->drive_name);
        $this->assertSame(ExaminationDrive::STATUS_ACTIVE, $reexam->status);
        $this->assertNull($reexam->cc_status);
        $this->assertSame((int) $this->drive->course_master_pk, (int) $reexam->course_master_pk);
        $this->assertSame(now()->addDays(10)->toDateString(), $reexam->start_date->toDateString());

        // Only subject A (the ticked one) is copied, faculty and component, dates empty.
        $this->assertSame([$this->subjectA], DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $reexam->id)->pluck('subject_master_pk')->map(fn ($v) => (int) $v)->all());
        $components = DB::table('examination_drive_component_maps')->where('examination_drive_id', $reexam->id)->get();
        $this->assertCount(1, $components);
        $this->assertSame($this->compX, (int) $components[0]->component_master_pk);
        $this->assertEquals(50, $components[0]->max_marks);
        $this->assertSame('Offline', $components[0]->exam_mode);
        $this->assertNull($components[0]->exam_date);
        $this->assertNull($components[0]->exam_end_date);

        $candidates = $link->candidates()->get();
        $this->assertCount(1, $candidates);
        $this->assertSame($this->ots[0], $candidates[0]->student_master_pk);
        $this->assertSame(ReexamCandidate::REASON_FAILED, $candidates[0]->reason);
        $this->assertEquals(20.0, $candidates[0]->score_percent);

        // The main drive is untouched.
        $this->assertSame(2, DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)->count());
        $this->assertSame(ExaminationDrive::CC_APPROVED, $this->drive->fresh()->cc_status);
    }

    public function test_a_custom_name_is_kept(): void
    {
        $this->create([$this->subjectA.':'.$this->ots[0]], 'Law Supplementary')->assertOk();

        $this->assertSame('Law Supplementary', Reexam::where('main_drive_id', $this->drive->id)->firstOrFail()->reexamDrive->drive_name);
    }

    public function test_an_ot_not_on_the_list_is_refused(): void
    {
        $passed = $this->subjectA.':'.$this->ots[2];

        $this->create([$passed])->assertStatus(422);
        $this->create([])->assertStatus(422);
        $this->assertFalse(Reexam::where('main_drive_id', $this->drive->id)->exists());
    }

    public function test_reexam_two_uses_the_latest_results(): void
    {
        $this->create([$this->subjectA.':'.$this->ots[0], $this->subjectB.':'.$this->ots[1]])->assertOk();
        $reexamId = Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id');

        // Re-exam 1 marks not in yet: no Re-exam 2.
        $sheet = $this->sheet();
        $this->assertFalse($sheet['ready']);
        $this->assertStringContainsString('Re-exam 1', $sheet['message']);

        // OT 1 passes A on the re-exam (replaces 10/50); OT 2 still fails B. Re-exams have
        // no moderation: approved marks count as they are.
        $this->mark($reexamId, $this->subjectA, $this->compX, $this->ots[0], 30, 2, false);
        $this->mark($reexamId, $this->subjectB, $this->compY, $this->ots[1], 5, 2, false);

        $sheet = $this->sheet();
        $this->assertTrue($sheet['ready']);
        $this->assertSame(2, $sheet['next_no']);
        $this->assertSame([$this->subjectB.':'.$this->ots[1]], array_column($sheet['rows'], 'key'));
        $this->assertSame(ReexamCandidate::REASON_FAILED, $sheet['rows'][0]['reason']);
        $this->assertEquals(25.0, $sheet['rows'][0]['score']);   // 5 / 20

        $this->create([$this->subjectB.':'.$this->ots[1]])->assertOk();
        $this->assertSame([1, 2], Reexam::where('main_drive_id', $this->drive->id)->orderBy('reexam_no')->pluck('reexam_no')->all());
    }

    public function test_a_reexam_drive_has_no_reexam_and_cannot_be_edited(): void
    {
        $this->create([$this->subjectA.':'.$this->ots[0]])->assertOk();
        $reexamId = (int) Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id');

        $this->assertFalse($this->sheet($reexamId)['ready']);
        $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.update', $reexamId), [])->assertStatus(422);
    }

    public function test_the_main_drive_cannot_be_deleted_while_it_has_reexams_but_a_reexam_can(): void
    {
        $this->create([$this->subjectA.':'.$this->ots[0]])->assertOk();
        $reexamId = (int) Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id');
        $this->drive->update(['cc_status' => null]);   // so only the re-exam rule refuses

        $this->actingAs($this->admin)->deleteJson(route('admin.coe.examination-drive.destroy', $this->drive->id))->assertStatus(422);

        $this->actingAs($this->admin)->deleteJson(route('admin.coe.examination-drive.destroy', $reexamId))->assertOk();
        $this->assertFalse(Reexam::where('reexam_drive_id', $reexamId)->exists());
        $this->assertSame(0, DB::table('coe_reexam_candidates')->whereNotIn('reexam_id', DB::table('coe_reexams')->select('id'))->count());
    }

    /* ───────────── Edit Re-exam (name + dates) and View ───────────── */

    private function editReexam(ExaminationDrive $reexam, int $from, int $to, string $name = 'ZZ Renamed Re-exam')
    {
        return $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.reexam.update', $reexam->id), [
            'name' => $name,
            'start_date' => now()->addDays($from)->toDateString(),
            'end_date' => now()->addDays($to)->toDateString(),
        ]);
    }

    public function test_a_reexam_edits_only_its_name_and_dates_until_the_cc_has_it(): void
    {
        $reexam = $this->reexamDrive();
        $course = $reexam->course_master_pk;

        $this->editReexam($reexam, 401, 415)->assertOk();
        $fresh = $reexam->fresh();
        $this->assertSame('ZZ Renamed Re-exam', $fresh->drive_name);
        $this->assertSame(now()->addDays(401)->toDateString(), $fresh->start_date->toDateString());
        $this->assertSame(now()->addDays(415)->toDateString(), $fresh->end_date->toDateString());
        $this->assertSame($course, $fresh->course_master_pk);
        $this->assertSame(1, ReexamCandidate::where('reexam_id', Reexam::where('reexam_drive_id', $reexam->id)->value('id'))->count());

        // Locked like a main drive once the CC has it.
        foreach ([ExaminationDrive::CC_PENDING, ExaminationDrive::CC_APPROVED] as $cc) {
            $reexam->update(['cc_status' => $cc]);
            $this->editReexam($reexam, 401, 420, 'ZZ Not Saved')->assertStatus(422);
        }
        $reexam->update(['cc_status' => ExaminationDrive::CC_REJECTED]);
        $this->editReexam($reexam, 401, 420)->assertOk();

        // A main drive is not edited through this route; the drive form still refuses a re-exam.
        $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.reexam.update', $this->drive->id), [
            'name' => 'x', 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
        ])->assertStatus(422);
        $this->assertSame('ZZ Reexam Test Drive', $this->drive->fresh()->drive_name);
    }

    public function test_edit_keeps_exam_dates_already_set_inside_the_reexam(): void
    {
        $reexam = $this->reexamDrive();
        $day = now()->addDays(402)->toDateString();
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $reexam->id)
            ->update(['exam_date' => $day, 'exam_end_date' => $day]);

        $this->editReexam($reexam, 405, 410)->assertStatus(422);
        $this->assertSame(now()->addDays(400)->toDateString(), $reexam->fresh()->start_date->toDateString());
        $this->editReexam($reexam, 401, 403)->assertOk();
    }

    public function test_view_shows_the_main_exam_and_the_reexam_ots(): void
    {
        $reexam = $this->reexamDrive();
        $subjectName = DB::table('subject_master')->where('pk', $this->subjectA)->value('subject_name');

        $this->actingAs($this->admin)->get(route('admin.coe.examination-drive.coordinates', $reexam->id))
            ->assertOk()
            ->assertSee('Re-exam 1 of')
            ->assertSee('Main Exam · ZZ Reexam Test Drive')
            ->assertSee('Re-exam OTs (1)')
            ->assertSee(e(trim($subjectName)), false)
            ->assertSee('20.0%')        // main score: 10 / 50
            ->assertSee('Not set yet'); // re-exam exam date not set by the faculty yet

        // The main drive lists its re-exams.
        $this->actingAs($this->admin)->get(route('admin.coe.examination-drive.coordinates', $this->drive->id))
            ->assertOk()
            ->assertSee('Re-exams (1)')
            ->assertSee(route('admin.coe.examination-drive.coordinates', $reexam->id), false);
    }

    /* ───────────── Step 2: faculty setup and CC approval ───────────── */

    /** Re-exam 1 for OT 1 in subject A, far in the future so no real exam slot clashes. */
    private function reexamDrive(): ExaminationDrive
    {
        $this->actingAs($this->admin)->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), [
            'keys' => [$this->subjectA.':'.$this->ots[0]],
            'start_date' => now()->addDays(400)->toDateString(),
            'end_date' => now()->addDays(410)->toDateString(),
        ])->assertOk();

        return ExaminationDrive::findOrFail(Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id'));
    }

    private function needsFacultyLogin(): void
    {
        if (! $this->facultyUser) {
            $this->markTestSkipped('Needs a Faculty-role user linked to faculty_master.');
        }
        if (! Schema::hasColumn('examination_drive_component_maps', 'exam_start_at')) {
            $this->markTestSkipped('Run the COE migrations first (exam_start_at).');
        }
    }

    private function setupRequest(ExaminationDrive $reexam, array $row)
    {
        return $this->actingAs($this->facultyUser)->putJson(route('admin.coe.examination-drive.components.save', $reexam->id), [
            'subject_master_pk' => $this->subjectA,
            'rows' => [$row],
        ]);
    }

    public function test_faculty_sets_only_the_exam_range_on_a_reexam(): void
    {
        $this->needsFacultyLogin();
        // The topic comes over from the main drive and stays (2026-12-28).
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)->update(['topic' => 'ZZ Main topic']);
        $reexam = $this->reexamDrive();
        $component = DB::table('component_master')->where('pk', $this->compX)->value('component_name');
        $day = now()->addDays(402)->toDateString();

        $facultyName = trim((string) FacultyMaster::where('pk', $this->facultyPk)->value('full_name'));

        // Tries to change topic, marks and mode too: only the range is taken.
        $this->setupRequest($reexam, [
            'component' => $component, 'topic' => 'Other', 'max_marks' => 5, 'source' => 'Faculty', 'faculty' => $facultyName,
            'exam_start_at' => $day.' 10:00', 'exam_end_at' => $day.' 13:00',
            'exam_mode' => 'Online', 'exam_type' => 'MCQs',
        ])->assertOk()->assertJsonFragment(['message' => 'Component mapping saved. Sent to the Course Coordinator for approval.']);

        $map = DB::table('examination_drive_component_maps')->where('examination_drive_id', $reexam->id)->first();
        $this->assertEquals(50, $map->max_marks);
        $this->assertSame('ZZ Main topic', $map->topic);
        $this->assertSame('Offline', $map->exam_mode);
        $this->assertSame($this->facultyPk, (int) $map->faculty_master_pk);
        $this->assertSame($day.' 10:00:00', $map->exam_start_at);
        $this->assertSame($day, $map->exam_date);
        // Every subject of the re-exam dated: off to the CC.
        $this->assertSame(ExaminationDrive::CC_PENDING, $reexam->fresh()->cc_status);
    }

    public function test_a_reexam_component_needs_its_range_inside_the_reexam_dates(): void
    {
        $this->needsFacultyLogin();
        $reexam = $this->reexamDrive();
        $component = DB::table('component_master')->where('pk', $this->compX)->value('component_name');
        $base = ['component' => $component, 'max_marks' => 50, 'source' => 'Faculty', 'exam_mode' => 'Offline', 'exam_type' => 'MCQs'];

        $this->setupRequest($reexam, $base)->assertStatus(422);
        $outside = now()->addDays(420)->toDateString();
        $this->setupRequest($reexam, $base + ['exam_start_at' => $outside.' 10:00', 'exam_end_at' => $outside.' 12:00'])->assertStatus(422);
        $this->assertNull($reexam->fresh()->cc_status);
    }

    public function test_faculty_and_their_ots_are_picked_on_a_reexam_from_its_ots_only(): void
    {
        $this->needsFacultyLogin();
        $reexam = $this->reexamDrive();   // OT 1 sits subject A
        $component = DB::table('component_master')->where('pk', $this->compX)->value('component_name');
        $facultyName = trim((string) FacultyMaster::where('pk', $this->facultyPk)->value('full_name'));
        $people = app(ResultMarksService::class)->participants($this->drive);
        // The OT's roll number, else its subject A code: whichever the course has.
        $code = fn (int $pk) => $people[$pk]['roll'] ?? ($people[$pk]['uniques'][$this->subjectA] ?? null);
        $key = ($people[$this->ots[0]]['roll'] ?? null) !== null ? 'codes' : 'unique_codes';
        [$mine, $other] = [$code($this->ots[0]), $code($this->ots[1])];
        if ($mine === null || $other === null) {
            $this->markTestSkipped('Needs OTs with a roll number or a subject A code.');
        }
        $day = now()->addDays(402)->toDateString();
        $row = fn (string $codes) => [
            'component' => $component, 'max_marks' => 50, 'source' => 'Faculty', 'faculty' => $facultyName,
            'sub_faculty' => '[]', 'codes' => '{}', 'unique_codes' => '{}', $key => $codes,
            'exam_start_at' => $day.' 10:00', 'exam_end_at' => $day.' 13:00',
            'exam_mode' => 'Offline', 'exam_type' => 'Descriptive',
        ];

        // The page lists only the subject's re-exam OT.
        $page = $this->actingAs($this->facultyUser)
            ->get(route('admin.coe.faculty-examination-drive.setup', ['id' => $reexam->id, 'subject' => $this->subjectA]))->assertOk();
        $listed = $key === 'codes' ? array_column($page->viewData('rollNumbers'), 'code') : $page->viewData('uniqueCodes');
        $this->assertSame([$mine], array_values($listed));

        // An OT not on the re-exam is refused; the re-exam OT is saved for the faculty.
        $this->setupRequest($reexam, $row(json_encode([$facultyName => [$other]])))
            ->assertStatus(422)->assertJsonFragment(['message' => "{$component}: {$other} is not on this re-exam for the subject. Pick only its re-exam OTs."]);
        $this->setupRequest($reexam, $row(json_encode([$facultyName => [$mine]])))->assertOk();

        $map = \App\Models\ExaminationDriveComponentMap::where('examination_drive_id', $reexam->id)->firstOrFail();
        $this->assertSame([$facultyName => [$mine]], $key === 'codes' ? $map->faculty_codes : $map->faculty_unique_codes);
        $this->assertSame($this->facultyPk, (int) $map->faculty_master_pk);
    }

    public function test_assign_faculty_on_a_reexam_takes_only_its_ots(): void
    {
        $reexam = $this->reexamDrive();   // OT 1 sits subject A
        $component = DB::table('component_master')->where('pk', $this->compX)->value('component_name');
        $facultyName = trim((string) FacultyMaster::where('pk', $this->facultyPk)->value('full_name'));
        $people = app(ResultMarksService::class)->participants($this->drive);
        $key = ($people[$this->ots[0]]['roll'] ?? null) !== null ? 'codes' : 'unique_codes';
        $code = fn (int $pk) => $key === 'codes' ? $people[$pk]['roll'] : ($people[$pk]['uniques'][$this->subjectA] ?? null);
        [$mine, $other] = [$code($this->ots[0]), $code($this->ots[1])];
        if ($mine === null || $other === null) {
            $this->markTestSkipped('Needs OTs with a roll number or a subject A code.');
        }
        $assign = fn (string $c) => $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.components.assign-faculty', $reexam->id), [
            'subject_master_pk' => $this->subjectA, 'component' => $component, 'faculty' => $facultyName, $key => [$facultyName => [$c]],
        ]);

        $assign($other)->assertStatus(422)->assertJsonFragment(['message' => "{$component}: {$other} is not on this re-exam for the subject. Pick only its re-exam OTs."]);
        $assign($mine)->assertOk();

        $map = \App\Models\ExaminationDriveComponentMap::where('examination_drive_id', $reexam->id)->firstOrFail();
        $this->assertSame([$facultyName => [$mine]], $key === 'codes' ? $map->faculty_codes : $map->faculty_unique_codes);
    }

    public function test_the_cc_confirms_reexam_slots_inside_the_reexam_dates(): void
    {
        if (! Schema::hasColumn('examination_drive_component_maps', 'proposed_start_at')) {
            $this->markTestSkipped('Run the COE migrations first (proposed_start_at).');
        }
        $reexam = $this->reexamDrive();
        $reexam->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        $mapId = (int) DB::table('examination_drive_component_maps')->where('examination_drive_id', $reexam->id)->value('id');
        $slot = fn (int $days) => ['slots' => [$mapId => [
            'start' => now()->addDays($days)->format('Y-m-d').'T10:00', 'end' => now()->addDays($days)->format('Y-m-d').'T13:00',
        ]]];

        $this->actingAs($this->admin)->putJson(route('admin.coe.cc-examination-drive.approve', $reexam->id), $slot(430))
            ->assertStatus(422)->assertJsonFragment(['message' => 'The proposed exam dates must be within the re-exam dates ('
                .now()->addDays(400)->format('d-m-Y').' to '.now()->addDays(410)->format('d-m-Y').').']);

        // After the course has ended is fine for a re-exam.
        $this->actingAs($this->admin)->putJson(route('admin.coe.cc-examination-drive.approve', $reexam->id), $slot(405))->assertOk();
        $this->assertSame(ExaminationDrive::CC_APPROVED, $reexam->fresh()->cc_status);
    }

    public function test_the_cc_saves_a_draft_and_approves_component_by_component(): void
    {
        if (! Schema::hasColumn('examination_drive_component_maps', 'cc_approved_at')) {
            $this->markTestSkipped('Run migration 2026_12_18_000002 (cc_approved_at) first.');
        }
        $this->drive->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->update(['cc_approved_at' => null, 'cc_approved_by' => null, 'proposed_start_at' => null, 'proposed_end_at' => null]);
        [$x, $y] = DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)->orderBy('id')->pluck('id')->all();
        $day = now()->addDays(20)->toDateString();
        $put = fn (string $what, array $body) => $this->actingAs($this->admin)
            ->putJson(route('admin.coe.cc-examination-drive.'.$what, $this->drive->id), $body);
        $map = fn (int $id) => DB::table('examination_drive_component_maps')->where('id', $id)->first();

        // Save Draft: the slots entered are kept, nothing is approved, a half-filled slot is refused.
        $put('draft', ['slots' => [$x => ['start' => $day.'T10:00', 'end' => '']]])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Enter the date, start time and end time of '.DB::table('subject_master')->where('pk', $this->subjectA)->value('subject_name')
                .' – '.DB::table('component_master')->where('pk', $this->compX)->value('component_name').'.']);
        $put('draft', ['slots' => [$x => ['start' => $day.'T10:00', 'end' => $day.'T12:00']]])->assertOk()
            ->assertJsonFragment(['message' => 'Draft saved: 1 of 2 exam slot(s) saved. Nothing is approved yet.']);
        $this->assertSame($day.' 10:00:00', $map($x)->proposed_start_at);
        $this->assertNull($map($x)->cc_approved_at);
        $this->assertSame(ExaminationDrive::CC_PENDING, $this->drive->fresh()->cc_status);

        // Approve selected: nothing ticked is refused; X (its draft slot) is approved; the drive waits for Y.
        $put('approve', ['approve' => []])->assertStatus(422)->assertJsonFragment(['message' => 'Tick the components to approve.']);
        $this->assertStringStartsWith('1 component(s) approved (1 of 2). The drive is approved once every component is approved.',
            $put('approve', ['approve' => [$x]])->assertOk()->json('message'));
        $this->assertNotNull($map($x)->cc_approved_at);
        $this->assertSame(ExaminationDrive::CC_PENDING, $this->drive->fresh()->cc_status);
        // X's subject faculty is told its paper can be written now, and its paper opens (Y's does not yet).
        $bell = DB::table('notifications')->where('type', 'exam_drive')->where('reference_pk', $this->drive->id)
            ->where('title', 'Examination Drive Component Approved')->orderByDesc('pk');
        if ($this->facultyUser && DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectA)->where('faculty_master_pk', $this->facultyPk)->exists()) {
            $this->assertSame(1, (clone $bell)->where('receiver_user_id', $this->facultyUser->user_id)->count());
            $this->assertStringContainsString('You can now create the question paper for this component.', (clone $bell)->value('message'));
            $rows = collect(app(\App\Services\COE\QuestionPaperService::class)->papersForFaculty($this->facultyPk));
            $this->assertTrue($rows->firstWhere('id', $x)['editable']);
            if ($rowY = $rows->firstWhere('id', $y)) {
                $this->assertFalse($rowY['editable']);
            }
        }
        $details = $this->actingAs($this->admin)->getJson(route('admin.coe.cc-examination-drive.details', $this->drive->id))->assertOk();
        $this->assertSame([true, false], collect($details->json('components'))->sortBy('id')->pluck('approved')->all());
        $this->assertStringContainsString('(1 of 2 components approved)', $details->json('status'));

        // An approved slot is locked; Y needs its own slot, which may not overlap X's.
        $put('approve', ['approve' => [$y], 'slots' => [$x => ['start' => $day.'T15:00', 'end' => $day.'T16:00']]])->assertStatus(422);
        $this->assertSame($day.' 10:00:00', $map($x)->proposed_start_at);
        $put('approve', ['approve' => [$y], 'slots' => [$y => ['start' => $day.'T11:00', 'end' => $day.'T13:00']]])->assertStatus(422);
        $this->assertSame(ExaminationDrive::CC_PENDING, $this->drive->fresh()->cc_status);

        // Y approved: every component is, so the drive is approved over their slots.
        $this->assertStringStartsWith('Every component approved: examination drive approved.',
            $put('approve', ['approve' => [$y], 'slots' => [$y => ['start' => $day.'T14:00', 'end' => $day.'T16:00']]])->assertOk()->json('message'));
        $drive = $this->drive->fresh();
        $this->assertSame(ExaminationDrive::CC_APPROVED, $drive->cc_status);
        $this->assertSame([$day, $day], [$drive->start_date->toDateString(), $drive->end_date->toDateString()]);
    }

    /** Tester 2027-01-01: a re-exam took over the main drive's component approval, so the CC could give no date. */
    public function test_a_reexam_starts_unapproved_so_the_cc_gives_its_date(): void
    {
        if (! Schema::hasColumn('examination_drive_component_maps', 'cc_approved_at')) {
            $this->markTestSkipped('Run migration 2026_12_18_000002 (cc_approved_at) first.');
        }
        $maps = fn (int $driveId) => DB::table('examination_drive_component_maps')->where('examination_drive_id', $driveId);
        $maps($this->drive->id)->update(['cc_approved_at' => now()->subDays(3), 'cc_approved_by' => $this->admin->user_id]);

        $reexam = $this->reexamDrive();
        $ids = $maps($reexam->id)->orderBy('id')->pluck('id')->all();
        $this->assertNotEmpty($ids);
        $this->assertSame(0, $maps($reexam->id)->where(fn ($q) => $q->whereNotNull('cc_approved_at')->orWhereNotNull('cc_approved_by'))->count());
        $this->assertSame(0, $maps($this->drive->id)->whereNull('cc_approved_at')->count(), 'The main drive keeps its approval.');

        // The CC's window offers the date of every component, and approving saves it.
        $reexam->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        $details = $this->actingAs($this->admin)->getJson(route('admin.coe.cc-examination-drive.details', $reexam->id))->assertOk();
        $this->assertSame([false], collect($details->json('components'))->pluck('approved')->unique()->values()->all());
        $day = $reexam->fresh()->start_date->toDateString();
        $slots = [];
        foreach ($ids as $i => $id) {
            $slots[$id] = ['start' => sprintf('%sT%02d:00', $day, 9 + 2 * $i), 'end' => sprintf('%sT%02d:00', $day, 10 + 2 * $i)];
        }
        $this->putJson(route('admin.coe.cc-examination-drive.approve', $reexam->id), ['approve' => $ids, 'slots' => $slots])->assertOk();
        $this->assertSame(ExaminationDrive::CC_APPROVED, $reexam->fresh()->cc_status);
        $this->assertSame($day.' 09:00:00', $maps($reexam->id)->where('id', $ids[0])->value('proposed_start_at'));
    }

    public function test_the_cc_can_view_an_approved_drive(): void
    {
        $reexam = $this->reexamDrive();
        $reexam->update(['cc_status' => ExaminationDrive::CC_APPROVED]);

        // The row offers View (not "-"), and the details open read-only after approval.
        $grid = $this->actingAs($this->admin)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('admin.coe.cc-examination-drive.index', ['scope' => 'active', 'draw' => 1, 'start' => 0, 'length' => -1]))->assertOk();
        $row = collect($grid->json('data'))->firstWhere('DT_RowAttr.data-coe-id', $reexam->id);
        $this->assertNotNull($row, 'The approved drive is on the CC list.');
        $this->assertStringContainsString('coe-act--view', $row['actions']);
        $this->assertStringNotContainsString('coe-act--approve', $row['actions']);
        $this->actingAs($this->admin)->getJson(route('admin.coe.cc-examination-drive.details', $reexam->id))
            ->assertOk()->assertJsonStructure(['name', 'mapping', 'components' => [['subject', 'component', 'cc_start', 'cc_end']]]);
    }

    public function test_a_reexams_cc_and_approval_bells_say_re_examination(): void
    {
        $this->needsFacultyLogin();
        $reexam = $this->reexamDrive();
        $component = DB::table('component_master')->where('pk', $this->compX)->value('component_name');
        $day = now()->addDays(402)->toDateString();
        $bells = fn (string $module) => DB::table('notifications')->where('type', 'exam_drive')
            ->where('reference_pk', $reexam->id)->where('module_name', $module);

        // Faculty setup sends it to the CC: "Re-Examination for Approval" (when the course has a CC login).
        $this->setupRequest($reexam, [
            'component' => $component, 'max_marks' => 50, 'source' => 'Faculty',
            'faculty' => trim((string) FacultyMaster::where('pk', $this->facultyPk)->value('full_name')),
            'exam_start_at' => $day.' 10:00', 'exam_end_at' => $day.' 13:00', 'exam_mode' => 'Offline', 'exam_type' => 'MCQs',
        ])->assertOk();
        $this->assertSame(0, $bells('ExaminationDriveCc')->where('title', 'Examination Drive for Approval')->count());
        $this->assertSame($bells('ExaminationDriveCc')->count(), $bells('ExaminationDriveCc')->where('title', 'Re-Examination for Approval')->count());

        // CC approves: the subject's faculty is told to create the question paper, titled "Re-Examination Approved".
        $mapId = (int) DB::table('examination_drive_component_maps')->where('examination_drive_id', $reexam->id)->value('id');
        $this->actingAs($this->admin)->putJson(route('admin.coe.cc-examination-drive.approve', $reexam->id), ['slots' => [$mapId => [
            'start' => $day.'T10:00', 'end' => $day.'T13:00',
        ]]])->assertOk();
        $bell = $bells('ExaminationDriveApproved')->where('receiver_user_id', $this->facultyUser->user_id)->first();
        $this->assertNotNull($bell);
        $this->assertSame('Re-Examination Approved', $bell->title);
        $this->assertStringContainsString('You can now create the question paper for', $bell->message);
    }

    public function test_the_faculty_list_marks_a_reexam(): void
    {
        $this->reexamDrive();

        $json = $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('admin.coe.faculty-examination-drive.index', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()->json('data');

        $row = collect($json)->first(fn ($r) => str_contains($r['name'], 'ZZ Reexam Test Drive — Re-exam 1'));
        $this->assertNotNull($row);
        $this->assertStringContainsString('edc-reexam-sub">Re-exam 1</span>', $row['name']);
        $this->assertStringContainsString('Complete<br>Setup', $row['actions']);
    }

    /* ───────────── Step 3: question paper and Rajbhasha ───────────── */

    public function test_a_reexam_gets_its_own_question_paper_through_rajbhasha(): void
    {
        Storage::fake(QuestionPaper::DISK);
        $reexam = $this->reexamDrive();
        $faculty = app(QuestionPaperService::class);

        // Not before the CC approves the re-exam. One paper per component: the list id is the
        // re-exam's own (copied) component row.
        $mapId = (int) ExaminationDriveComponentMap::where('examination_drive_id', $reexam->id)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $mapId);
        $this->assertFalse($faculty->papersForFaculty($this->facultyPk)->firstWhere('id', $mapId)['editable']);

        $reexam->update(['cc_status' => ExaminationDrive::CC_APPROVED]);
        $row = $faculty->papersForFaculty($this->facultyPk)->firstWhere('id', $mapId);
        $this->assertTrue($row['editable']);
        $this->assertSame('ZZ Reexam Test Drive — Re-exam 1', $row['drive']);

        $this->actingAs($this->facultyUser ?? $this->admin);
        $paper = $faculty->saveOriginalPaper($this->facultyPk, $mapId, '<p>Re-exam question 1</p>');

        $this->assertSame($reexam->id, (int) $paper->examination_drive_id);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertSame(0, QuestionPaper::where('examination_drive_id', $this->drive->id)->count());
        $this->assertTrue(app(RajbhashaPaperService::class)->papers()->contains(fn ($p) => $p['drive'] === 'ZZ Reexam Test Drive — Re-exam 1'));
    }

    public function test_reexam_drives_stay_out_of_the_result_screens(): void
    {
        $this->create([$this->subjectA.':'.$this->ots[0]])->assertOk();
        $reexamId = (int) Reexam::where('main_drive_id', $this->drive->id)->value('reexam_drive_id');
        ExaminationDrive::whereKey($reexamId)->update(['cc_status' => ExaminationDrive::CC_APPROVED]);

        $ids = ReexamService::excludeFrom(ExaminationDrive::where('course_master_pk', $this->drive->course_master_pk))->pluck('id')->all();
        $this->assertContains($this->drive->id, $ids);
        $this->assertNotContains($reexamId, $ids);

        // Result Entry lists a re-exam drive (its OTs only) once its exam is over; here its
        // exam dates are still empty and the drive runs into the future, so not yet
        // (CoeReexamResultFlowTest covers entry). The main drive is listed as before.
        $columns = collect(app(ResultMarksService::class)->entryColumns($this->admin, (int) $this->drive->course_master_pk));
        $this->assertTrue($columns->contains('drive_id', $this->drive->id));
        $this->assertFalse($columns->contains('drive_id', $reexamId));
    }
}
