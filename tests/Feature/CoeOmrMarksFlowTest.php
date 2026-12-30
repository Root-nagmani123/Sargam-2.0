<?php

namespace Tests\Feature;

use App\Models\COE\EvaluationMark;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use App\Services\COE\OmrMarks;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * COE → Evaluation Through = OMR: Result Entry's Fetch OMR Marks gives an OMR component's marks from
 * the OMR app's `sheets` (sheets.exam_id = exams.id, exams.drive_component_map_id = the
 * component row id, matched on roll number, verified sheets only, latest wins,
 * negative → 0), a saved mark wins over the sheet, and saving the component mapping
 * keeps the row id so the exam stays linked. Development database, in a transaction.
 */
class CoeOmrMarksFlowTest extends TestCase
{
    use DatabaseTransactions;
    use Concerns\MarksExamAttendance;

    private ExaminationDrive $drive;

    private User $admin;

    private int $subject;

    /** @var array<string, int> component pks: OMR, FAC */
    private array $components = [];

    /** @var array<string, ExaminationDriveComponentMap> */
    private array $maps = [];

    /** @var list<array{pk:int, roll:string}> the course's OTs with roll numbers */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        $allocation = DB::table('coe_roll_number_allocations as a')
            ->join('coe_roll_numbers as r', 'r.roll_number_allocation_pk', '=', 'a.pk')
            ->groupBy('a.pk', 'a.course_master_pk', 'a.batch')->havingRaw('count(*) >= 4')
            ->first(['a.pk', 'a.course_master_pk', 'a.batch']);
        $admin = User::role('Super Admin')->first();
        $subject = DB::table('subject_master')->orderBy('pk')->value('pk');
        $service = DB::table('service_master')->value('pk');
        $term = DB::table('term_master')->value('pk');
        $examType = DB::table('examination_type_master')->value('pk');

        if (! OmrMarks::enabled() || ! $allocation || ! $admin || ! $subject || ! $service || ! $term || ! $examType) {
            $this->markTestSkipped('Needs the OMR app tables (sheets, exams), a roll allocation with 4+ roll numbers, a Super Admin, a subject, a service, a term and an exam type.');
        }

        $this->admin = $admin;
        $this->subject = (int) $subject;

        // Masters the component save checks: passing marks for the service, max marks for the subject.
        DB::table('service_passing_marks_master')->updateOrInsert(['service_master_pk' => $service], ['passing_marks' => 40, 'active_inactive' => 1]);
        DB::table('subject_max_marks_master')->where('subject_master_pk', $this->subject)->update(['active_inactive' => 2]);
        DB::table('subject_max_marks_master')->insert(['subject_master_pk' => $this->subject, 'max_marks' => 200, 'active_inactive' => 1]);

        foreach (['OMR', 'FAC', 'NEW'] as $c) {
            $this->components[$c] = DB::table('component_master')->insertGetId(['component_name' => 'ZZ OMR Test '.$c.' '.uniqid(), 'active_inactive' => 1], 'pk');
        }

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ OMR Test',
            'examination_type_master_pk' => $examType,
            'term_master_pk' => $term,
            'course_master_pk' => $allocation->course_master_pk,
            'service_master_pk' => $service,
            'phase' => (string) $allocation->batch,
            'academic_session' => $allocation->batch,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        DB::table('examination_drive_faculty_maps')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'faculty_master_pk' => DB::table('faculty_master')->value('pk'),
        ]);

        foreach (['OMR' => OmrMarks::SOURCE, 'FAC' => 'Faculty'] as $c => $source) {
            $this->maps[$c] = ExaminationDriveComponentMap::create([
                'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
                'component_master_pk' => $this->components[$c], 'max_marks' => 50, 'passing_marks' => 40,
                'source' => $source, 'weightage' => 50,
                'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString(),
                'exam_mode' => 'Offline', 'exam_type' => 'MCQs', 'created_date' => now(),
            ]);
        }

        $this->ots = DB::table('coe_roll_numbers')->where('roll_number_allocation_pk', $allocation->pk)
            ->orderBy('serial_number')->limit(4)->get(['student_master_pk', 'roll_number'])
            ->map(fn ($r) => ['pk' => (int) $r->student_master_pk, 'roll' => trim($r->roll_number)])->all();
    }

    /** @var array<string, int> OMR app exam id per component (null key = an exam linked to nothing) */
    private array $exams = [];

    /** The OMR app's exam of a component (one per component), or one linked to no component. */
    private function exam(?string $component): int
    {
        return $this->exams[$component ?? ''] ??= DB::table(OmrMarks::EXAMS)->insertGetId([
            'name' => 'ZZ OMR Test exam '.($component ?? 'unlinked'),
            'drive_component_map_id' => $component === null ? null : $this->maps[$component]->id,
            'examination_drive_id' => $this->drive->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sheet(?string $component, string $roll, float $score, string $status = 'verified'): void
    {
        DB::table(OmrMarks::SHEETS)->insert([
            'exam_id' => $this->exam($component), 'upload_name' => 'zz.jpg', 'path' => 'zz/zz.jpg',
            'roll_number' => $roll, 'status' => $status, 'score' => $score, 'max_questions' => 50,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<int, ?float> student pk => pre-filled OMR score of the component */
    private function omrOf(string $component): array
    {
        $key = $this->drive->id.':'.$this->subject.':'.$this->components[$component];
        $sheet = app(ResultMarksService::class)->entrySheet($this->admin, (int) $this->drive->course_master_pk, $this->subject, $key);

        return collect($sheet['entries'])->mapWithKeys(fn ($e) => [$e['student'] => $e['omr']])->all();
    }

    public function test_omr_is_an_evaluation_through_option(): void
    {
        $this->assertContains('OMR', \App\Http\Controllers\Admin\COE\ExaminationDriveController::SOURCES);
    }

    public function test_setup_page_shows_the_omr_exam_id_of_an_omr_row_only(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('admin.coe.faculty-examination-drive.setup', ['id' => $this->drive->id, 'subject' => $this->subject]))
            ->assertOk()
            ->getContent();

        // assertTrue, not assertSee: a failure must not print the whole page.
        $this->assertTrue((bool) preg_match('/<option value="OMR"\s+selected\s*>OMR<\/option>/', $html), 'OMR is not picked on the OMR row.');
        // Shown on the OMR row; the Faculty row has it too, hidden until OMR is picked.
        $this->assertTrue((bool) preg_match('/fedc-omr-id"\s*>OMR Exam ID: '.$this->maps['OMR']->id.'</', $html), 'OMR Exam ID not shown on the OMR row.');
        $this->assertTrue((bool) preg_match('/fedc-omr-id"\s+hidden\s*>OMR Exam ID: '.$this->maps['FAC']->id.'</', $html), 'OMR Exam ID not hidden on the Faculty row.');
    }

    public function test_an_omr_component_is_prefilled_with_each_ots_verified_score(): void
    {
        [$a, $b, $c, $d] = $this->ots;
        $this->sheet('OMR', $a['roll'], 30);          // older sheet of A
        $this->sheet('OMR', $a['roll'], 42);          // latest sheet of A wins
        $this->sheet('OMR', $b['roll'], 40, 'review'); // not checked yet: not used
        $this->sheet('OMR', $c['roll'], -5);          // negative marking below zero → 0
        $this->sheet('OMR', $d['roll'], 60);          // above the max marks (50): not used

        $omr = $this->omrOf('OMR');

        $this->assertSame(42.0, $omr[$a['pk']]);
        $this->assertNull($omr[$b['pk']]);
        $this->assertSame(0.0, $omr[$c['pk']]);
        $this->assertNull($omr[$d['pk']]);
    }

    public function test_sheets_of_another_paper_or_a_faculty_component_are_not_used(): void
    {
        [$a, $b] = $this->ots;
        // An exam linked to the Faculty component: it is not OMR, so nothing is pre-filled.
        $this->sheet('FAC', $a['roll'], 25);
        // An exam linked to no component (e.g. a mock test) feeds nothing.
        $this->sheet(null, $b['roll'], 33);

        $this->assertNull($this->omrOf('FAC')[$a['pk']]);
        $this->assertNull($this->omrOf('OMR')[$a['pk']]);
        $this->assertNull($this->omrOf('OMR')[$b['pk']]);
    }

    public function test_a_sheet_counts_once_its_exam_is_linked_to_the_component(): void
    {
        [$a] = $this->ots;
        // The component link is exams.drive_component_map_id: a verified sheet of an
        // exam linked to nothing feeds no component.
        $unlinked = $this->exam(null);
        DB::table(OmrMarks::SHEETS)->insert([
            'exam_id' => $unlinked, 'upload_name' => 'zz.jpg', 'path' => 'zz/zz.jpg',
            'roll_number' => $a['roll'], 'status' => 'verified', 'score' => 44, 'max_questions' => 50,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNull($this->omrOf('OMR')[$a['pk']]);

        // Linking that exam to the OMR component brings the score in.
        DB::table(OmrMarks::EXAMS)->where('id', $unlinked)->update(['drive_component_map_id' => $this->maps['OMR']->id]);
        $this->assertSame(44.0, $this->omrOf('OMR')[$a['pk']]);
    }

    public function test_a_saved_mark_wins_over_the_omr_sheet(): void
    {
        [$a, $b] = $this->ots;
        $this->sheet('OMR', $a['roll'], 42);
        $this->sheet('OMR', $b['roll'], 38);
        EvaluationMark::create([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->components['OMR'], 'student_master_pk' => $a['pk'],
            'marks' => 20, 'is_absent' => false, 'status' => EvaluationMark::STATUS_DRAFT,
            'created_date' => now(),
        ]);

        $omr = $this->omrOf('OMR');

        $this->assertNull($omr[$a['pk']]);
        $this->assertSame(38.0, $omr[$b['pk']]);
    }

    /** The Result Entry sheet of one component, as query parameters. */
    private function filters(string $component): array
    {
        return [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subject,
            'component' => $this->drive->id.':'.$this->subject.':'.$this->components[$component],
        ];
    }

    public function test_omr_marks_come_on_fetch_not_when_the_page_opens(): void
    {
        [$a, $b] = $this->ots;
        $this->sheet('OMR', $a['roll'], 42.37);
        $this->sheet('OMR', $b['roll'], 40, 'review');

        // The page opens without the score, with the button on an OMR sheet only.
        // assertTrue, not assertSee: a failure must not print the whole page.
        $page = fn (array $q) => $this->actingAs($this->admin)
            ->get(route('admin.coe.faculty-result-entry.index', $q))->assertOk()->getContent();
        $html = $page($this->filters('OMR'));
        $this->assertFalse(str_contains($html, '42.37'), 'The OMR score is filled in on opening the page.');
        $this->assertTrue(str_contains($html, 'id="rreOmrBtn"'), 'No Fetch OMR Marks button on an OMR sheet.');
        $this->assertFalse(str_contains($page($this->filters('FAC')), 'id="rreOmrBtn"'), 'The button shows on a Faculty component.');
        $this->assertFalse(str_contains($page($this->filters('OMR') + ['tab' => 'completed']), 'id="rreOmrBtn"'), 'The button shows on Completed.');

        // The click reads the verified sheets as they are now, and saves nothing.
        $key = $this->filters('OMR')['component'];
        $fetch = fn () => $this->actingAs($this->admin)
            ->getJson(route('admin.coe.faculty-result-entry.omr-marks', $this->filters('OMR')))->assertOk()->json();
        $this->assertSame([$key], $fetch()['columns']);
        $this->assertEquals([$a['pk'] => 42.37], $fetch()['scores'][$key]);

        DB::table(OmrMarks::SHEETS)->where('exam_id', $this->exam('OMR'))->where('roll_number', $b['roll'])->update(['status' => 'verified']);
        $this->assertEquals([$a['pk'] => 42.37, $b['pk'] => 40], $fetch()['scores'][$key]);
        $this->assertSame(0, EvaluationMark::where('examination_drive_id', $this->drive->id)->count());
    }

    public function test_fetched_marks_stay_after_a_reload_and_a_changed_score_can_be_fetched_again(): void
    {
        [$a, $b] = $this->ots;
        $key = $this->filters('OMR')['component'];
        $this->sheet('OMR', $a['roll'], 42.37);
        $scores = fn () => $this->actingAs($this->admin)
            ->getJson(route('admin.coe.faculty-result-entry.omr-marks', $this->filters('OMR')))->assertOk()->json('scores')[$key];
        // What the button posts after reading the scores: marks only, as a draft.
        $save = fn (array $cells) => $this->postMarks($this->admin, $this->filters('OMR') + ['marks' => [$key => $cells], 'approve' => false])->assertOk();
        $page = fn () => $this->actingAs($this->admin)
            ->get(route('admin.coe.faculty-result-entry.index', $this->filters('OMR')))->assertOk()->getContent();

        $save($scores());
        $this->assertTrue(str_contains($page(), 'value="42.37"'), 'The fetched mark is gone after a reload.');

        // Later: A's sheet is corrected, B's is verified. The scores come again although A has a saved mark.
        EvaluationMark::where('examination_drive_id', $this->drive->id)->where('student_master_pk', $a['pk'])->update(['remarks' => 'checked']);
        DB::table(OmrMarks::SHEETS)->where('exam_id', $this->exam('OMR'))->update(['score' => 44.61]);
        $this->sheet('OMR', $b['roll'], 31.29);
        $this->assertEquals([$a['pk'] => 44.61, $b['pk'] => 31.29], $scores());

        $save($scores());
        $html = $page();
        $this->assertTrue(str_contains($html, 'value="44.61"') && str_contains($html, 'value="31.29"'), 'The new scores are not saved.');
        $this->assertFalse(str_contains($html, 'value="42.37"'), 'The old score is still there.');
        $marks = EvaluationMark::where('examination_drive_id', $this->drive->id)->get()->keyBy('student_master_pk');
        $this->assertSame('checked', $marks[$a['pk']]->remarks);
        $this->assertSame(EvaluationMark::STATUS_DRAFT, (int) $marks[$b['pk']]->status);
    }

    public function test_a_mark_moves_when_the_sheets_roll_number_is_corrected(): void
    {
        [$a, $b] = $this->ots;
        $key = $this->filters('OMR')['component'];
        $this->sheet('OMR', $a['roll'], 6.13);
        $scores = fn () => $this->actingAs($this->admin)
            ->getJson(route('admin.coe.faculty-result-entry.omr-marks', $this->filters('OMR')))->assertOk()->json('scores')[$key];
        $save = fn (array $cells) => $this->postMarks($this->admin, $this->filters('OMR') + ['marks' => [$key => $cells], 'approve' => false])->assertOk();
        $save($scores());

        // The sheet was B's: A has no score any more, so the page offers to remove A's saved mark.
        DB::table(OmrMarks::SHEETS)->where('exam_id', $this->exam('OMR'))->update(['roll_number' => $b['roll']]);
        $this->assertEquals([$b['pk'] => 6.13], $scores());

        // What the button posts on Remove: B's score, and A cleared.
        $save($scores() + [$a['pk'] => '']);
        $marks = EvaluationMark::where('examination_drive_id', $this->drive->id)->whereIn('student_master_pk', [$a['pk'], $b['pk']])
            ->pluck('marks', 'student_master_pk')->map(fn ($m) => (float) $m)->all();
        $this->assertSame([$b['pk'] => 6.13], $marks);
    }

    public function test_a_saved_mark_remembers_whether_it_came_from_the_omr_sheet(): void
    {
        if (! ResultMarksService::fromOmrEnabled()) {
            $this->markTestSkipped('Needs coe_evaluation_marks.from_omr (migration 2026_12_30_000001).');
        }
        [$a, $b, $c] = $this->ots;
        $key = $this->filters('OMR')['component'];
        $this->sheet('OMR', $a['roll'], 6);
        $this->sheet('OMR', $b['roll'], 7);
        $save = fn (array $cells, array $more) => $this->postMarks($this->admin, $this->filters('OMR') + ['marks' => [$key => $cells], 'approve' => false] + $more)->assertOk();
        $from = fn (array $ot) => (bool) EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('student_master_pk', $ot['pk'])->firstOrFail()->from_omr;
        $flagged = fn () => substr_count($this->actingAs($this->admin)
            ->get(route('admin.coe.faculty-result-entry.index', $this->filters('OMR')))->assertOk()->getContent(), 'data-omr="1"');

        // Fetched: A's mark is the sheet's. B's 9 is not its score and C has no sheet: not the sheet's, whatever is sent.
        $save([$a['pk'] => '6.00', $b['pk'] => '9', $c['pk'] => '5'], ['omr' => true]);
        $this->assertSame([true, false, false], [$from($a), $from($b), $from($c)]);
        $this->assertSame(1, $flagged());

        // A remark alone keeps it the sheet's; typing another mark makes it the faculty's.
        $save([$a['pk'] => '6.00'], ['remarks' => [$key => [$a['pk'] => 'seen']]]);
        $this->assertTrue($from($a));
        $save([$a['pk'] => '8'], []);
        $this->assertFalse($from($a));
        $this->assertSame(0, $flagged());

        // Fetched again over the typed mark: the sheet's once more.
        $save([$a['pk'] => '6.00'], ['omr' => true]);
        $this->assertTrue($from($a));
    }

    public function test_fetch_on_a_faculty_component_gives_nothing(): void
    {
        $this->sheet('FAC', $this->ots[0]['roll'], 25);

        $this->actingAs($this->admin)
            ->getJson(route('admin.coe.faculty-result-entry.omr-marks', $this->filters('FAC')))
            ->assertOk()->assertExactJson(['columns' => [], 'scores' => []]);
    }

    public function test_saving_the_components_keeps_each_rows_id(): void
    {
        $name = fn (string $c) => DB::table('component_master')->where('pk', $this->components[$c])->value('component_name');
        $row = fn (string $c, string $source) => [
            'component' => $name($c), 'max_marks' => 50, 'source' => $source, 'weightage' => 30,
            'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString(),
            'exam_mode' => 'Offline', 'exam_type' => 'MCQs',
        ];
        $save = fn (array $rows) => $this->actingAs($this->admin)
            ->putJson(route('admin.coe.examination-drive.components.save', $this->drive->id), [
                'subject_master_pk' => $this->subject, 'rows' => $rows,
            ]);
        $ids = fn () => ExaminationDriveComponentMap::where('examination_drive_id', $this->drive->id)
            ->pluck('id', 'component_master_pk')->all();

        $omrId = $this->maps['OMR']->id;

        // FAC dropped, NEW added, OMR saved again with new max marks.
        $save([['max_marks' => 40] + $row('OMR', 'OMR'), $row('NEW', 'Sargam')])->assertOk();

        $after = $ids();
        $this->assertSame($omrId, $after[$this->components['OMR']]);
        $this->assertArrayNotHasKey($this->components['FAC'], $after);
        $this->assertArrayHasKey($this->components['NEW'], $after);
        $this->assertEquals(40, ExaminationDriveComponentMap::find($omrId)->max_marks);
        $this->assertSame('OMR', ExaminationDriveComponentMap::find($omrId)->source);

        // The same component twice is refused, nothing changes.
        $save([$row('OMR', 'OMR'), $row('OMR', 'OMR')])->assertStatus(422)->assertJsonFragment(['message' => 'Each component can be added only once: '.$name('OMR').'.']);
        $this->assertSame($after, $ids());
    }

    public function test_a_sheet_matches_the_roll_number_without_its_separators(): void
    {
        [$a, $b] = $this->ots;
        // A sheet can bubble only letters and digits: "MC--001" comes back as "MC001", lower or upper case.
        $this->sheet('OMR', strtolower(\App\Services\COE\OmrMarks::rollKey($a['roll'])), 21);
        $this->sheet('OMR', $b['roll'], 22);

        $omr = $this->omrOf('OMR');
        $this->assertSame(21.0, $omr[$a['pk']]);
        $this->assertSame(22.0, $omr[$b['pk']]);
        $this->assertSame('MC001', \App\Services\COE\OmrMarks::rollKey(' mc--0/01 '));
    }

    public function test_the_mark_is_the_omr_sheets_score(): void
    {
        [$a] = $this->ots;
        // The Score of the OMR results page, not scaled to the exam's max marks:
        // +4 / -1 marking, 3 right and 7 wrong = 5 (12.5%); 12.5% of 10 would be 1.25.
        $exam = $this->exam('OMR');
        DB::table(OmrMarks::EXAMS)->where('id', $exam)->update(['max_marks' => 10]);
        DB::table(OmrMarks::SHEETS)->insert([
            'exam_id' => $exam, 'upload_name' => 'zz.jpg', 'path' => 'zz/zz.jpg', 'roll_number' => $a['roll'],
            'status' => 'verified', 'score' => 5, 'percentage' => 12.5, 'max_questions' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(5.0, $this->omrOf('OMR')[$a['pk']]);
    }
}
