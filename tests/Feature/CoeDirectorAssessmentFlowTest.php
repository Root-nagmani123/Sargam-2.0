<?php

namespace Tests\Feature;

use App\Models\COE\EvaluationMark;
use App\Services\COE\CourseParticipants;
use App\Services\COE\DirectorAssessmentService;
use App\Services\COE\ReexamMarksheetService;
use App\Services\COE\ReexamService;
use App\Services\COE\ReexamTabulationReport;
use App\Services\COE\ResultMarksService;
use App\Models\COE\Reexam;
use App\Models\COE\ReexamCandidate;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE → Evaluation & Marks: the Director Assessment, end to end. The faculty approve their
 * marks first; the Training Section reviews each mapped OT (faculty marks read-only) and
 * enters the Director's overall marks and remarks → Send to COE (once every faculty mark of
 * the OT is approved) locks them and tells COE and the OTs → they count as part B
 * of Merit & Ranking. Development database, in a transaction.
 *
 * Fixture: one Active, CC-approved "Director Assessment" drive on a course with
 * Unique Participant Codes; one subject with
 *   D  "Discipline"         max 50, faculty F (subject owner)
 *   O  "Director's Overall" max 50, the Training Section's
 */
class CoeDirectorAssessmentFlowTest extends TestCase
{
    use DatabaseTransactions;
    use Concerns\MarksExamAttendance;

    private ExaminationDrive $drive;

    private User $admin;

    private User $faculty;

    private User $ti;

    private int $subject;

    /** @var array<string, int> component pks: D, O */
    private array $components = [];

    /** @var list<array{pk:int, code:string}> */
    private array $ots = [];

    /** @var array<int, array> every participant of the drive, mapped or not */
    private array $participants = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Mapped OTs only: a course + batch with roll numbers, and a subject with 3+ codes there.
        $cohort = DB::table('coe_participant_codes as p')
            ->join('coe_roll_number_allocations as a', fn ($j) => $j->on('a.course_master_pk', '=', 'p.course_master_pk')->on('a.batch', '=', 'p.batch'))
            ->whereNotNull('p.subject_master_pk')
            ->groupBy('p.course_master_pk', 'p.batch', 'p.subject_master_pk')->havingRaw('count(*) >= 3')
            ->first(['p.course_master_pk', 'p.batch', 'p.subject_master_pk']);
        $faculty = DB::table('faculty_master as f')
            ->join('user_credentials as u', 'u.user_id', '=', 'f.employee_master_pk')
            ->first(['f.pk', 'u.pk as user_pk']);
        $admin = User::role('Super Admin')->first();
        // The Training Section user: any login that is not a faculty row and not the admin.
        $ti = User::whereNotIn('user_id', DB::table('faculty_master')->whereNotNull('employee_master_pk')->select('employee_master_pk'))
            ->when($admin, fn ($q) => $q->where('pk', '<>', $admin->pk))
            ->where('user_category', '<>', 'S')->first();
        $subject = $cohort->subject_master_pk ?? null;
        $term = DB::table('term_master')->value('pk');

        if (! $cohort || ! $faculty || ! $admin || ! $ti || ! $subject || ! $term) {
            $this->markTestSkipped('Needs a course with 3+ participant codes, a faculty with a login, a Super Admin, another staff login, a subject and a term.');
        }

        $this->admin = $admin;
        $this->subject = (int) $subject;

        $make = fn (string $permission) => Role::create(['name' => 'ZZ DA Test '.uniqid(), 'guard_name' => 'web'])
            ->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        $this->faculty = User::findOrFail($faculty->user_pk)->assignRole($make('coe_faculty_result_entry'));
        $this->ti = $ti->assignRole($make('coe_evaluation_marks'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $type = DB::table('examination_type_master')->insertGetId(['exam_type_name' => 'ZZ Director Assessment '.uniqid(), 'active_inactive' => 1], 'pk');
        $this->components['D'] = DB::table('component_master')->insertGetId(['component_name' => 'ZZ DA Discipline '.uniqid(), 'active_inactive' => 1], 'pk');

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Director Assessment Test',
            'examination_type_master_pk' => $type,
            'term_master_pk' => $term,
            'course_master_pk' => $cohort->course_master_pk,
            'phase' => (string) $cohort->batch,
            'academic_session' => $cohort->batch,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);

        // The drive's OTs as Evaluation & Marks lists them: mapped ones (roll number + this subject's code).
        $this->participants = app(\App\Services\COE\ResultMarksService::class)->participants($this->drive);
        $this->ots = array_values(array_map(fn ($p) => ['pk' => (int) $p['student'], 'code' => (string) $p['uniques'][$this->subject]],
            array_filter($this->participants, fn ($p) => isset($p['uniques'][$this->subject]) && $p['roll'] !== null)));
        if (count($this->ots) < 3) {
            $this->markTestSkipped('Needs 3+ OTs with both a roll number and a code for the subject.');
        }

        DB::table('examination_drive_faculty_maps')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject, 'faculty_master_pk' => $faculty->pk,
        ]);
        $map = fn (string $c, string $source, ?int $facultyPk) => [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->components[$c], 'faculty_master_pk' => $facultyPk,
            'max_marks' => 50, 'passing_marks' => 0, 'source' => $source, 'weightage' => 50,
        ];
        DB::table('examination_drive_component_maps')->insert([$map('D', 'Faculty', $faculty->pk)]);
        // The system adds the subject's Director row (Training Section, /100) once approved.
        DirectorAssessmentService::ensureRows([$this->drive]);
        $this->components['O'] = (int) DB::table('component_master')->where('component_name', DirectorAssessmentService::DIRECTOR_COMPONENT)->value('pk');
    }

    private function key(string $c): string
    {
        return $this->drive->id.':'.$this->subject.':'.$this->components[$c];
    }

    private function sheet(array $query = [])
    {
        return $this->actingAs($this->ti)
            ->get(route('admin.coe.evaluation-marks.index', ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id] + $query))
            ->assertOk();
    }

    private function saveAs(User $user, array $body)
    {
        return $this->actingAs($user)->postJson(route('admin.coe.evaluation-marks.save'), $body);
    }

    /** One OT's Director cell: [key => [student => value]]. */
    private function cell(int $ot, string $value): array
    {
        return [$this->key('O') => [$this->ots[$ot]['pk'] => $value]];
    }

    /** The faculty enter and approve Discipline for every OT. */
    private function facultyApproves(string $value = '40'): void
    {
        $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk,
            'marks' => [$this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => $value])->all()],
            'approve' => true,
        ])->assertOk();
    }

    private function mark(int $ot): ?EvaluationMark
    {
        return EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['O'])
            ->where('student_master_pk', $this->ots[$ot]['pk'])->first();
    }

    public function test_the_director_component_is_the_training_sections_not_the_facultys(): void
    {
        // Faculty Result Entry offers only Discipline.
        $entry = $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertSame([$this->key('D')], array_column($entry->viewData('columns'), 'key'));

        // Evaluation & Marks: one row per OT on the Director component, Discipline beside it.
        $page = $this->sheet();
        $rows = $page->viewData('rows');
        $this->assertSame(array_column($this->ots, 'pk'), array_column($rows, 'student'));
        $this->assertSame([$this->key('O')], array_values(array_unique(array_column($rows, 'key'))));
        // Discipline shown read-only beside it, not approved yet: the row waits for the faculty.
        $this->assertSame(['component', 'state'], array_keys(array_intersect_key($rows[0]['faculty'][0], ['component' => 1, 'state' => 1])));
        $this->assertSame('missing', $rows[0]['faculty'][0]['state']);
        $this->assertFalse($rows[0]['faculty_ready']);
        $this->assertSame(count($this->ots), $page->viewData('pendingCount'));
        $page->assertSee('Director assessment · Reviewer')->assertSee('Review profile')->assertSee('Examination')
            ->assertSee('Waiting for faculty marks')
            // Figma: one column per faculty component, Source / faculty, Faculty remarks, attendance.
            ->assertSee($rows[0]['faculty'][0]['component'])->assertSee('Source /<br>faculty', false)
            ->assertSee('Faculty remarks')->assertSee('Course /<br>subject', false)->assertSee('Not entered');
        $this->assertSame(['Present', ['Faculty']], [$rows[0]['attendance'], $rows[0]['sources']]);

        // Once the faculty approve, the row shows their marks and may be sent.
        // Tester, 2026-12-02: OT 0 absent on Discipline shows "Absent" in that component's cell,
        // the Director input is never pre-filled with "AB", and the header carries the max.
        $discipline = collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all();
        $discipline[$this->ots[0]['pk']] = 'AB';
        $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk, 'marks' => [$this->key('D') => $discipline], 'approve' => true,
        ])->assertOk();
        $page = $this->sheet()->assertSee('da-fac is-absent', false)->assertDontSee('placeholder="AB"', false)
            ->assertSee(e($rows[0]['faculty'][0]['component']).'<br>/50', false);
        $this->assertTrue($page->viewData('rows')[0]['faculty'][0]['absent']);
        DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['D'])->delete();
        $this->facultyApproves('40');
        $row = $this->sheet()->viewData('rows')[0];
        $this->assertSame(['approved', 40.0], [$row['faculty'][0]['state'], (float) $row['faculty'][0]['value']]);
        $this->assertTrue($row['faculty_ready']);
    }

    /**
     * Tester (2026-12-03): a Director drive's component is never told by its name. Two components
     * called "Director…" (as on staging drive 76) are the faculty's like any other: entered on
     * Result Entry, final on Approve. The Training Section gives the Director's own mark on the
     * system's Director row (Evaluation Through = Training Section, /100): one row per OT, one
     * Director column, the faculty components read-only beside it; results count both.
     */
    public function test_director_named_components_are_the_facultys_and_the_ti_gives_one_mark_out_of_100(): void
    {
        $facultyPk = DB::table('examination_drive_component_maps')->where('id', $this->mapId('D'))->value('faculty_master_pk');
        foreach (['A' => ['ZZ Director Assisment ', 75], 'B' => ['ZZ Director Assessment - discussion ', 15]] as $c => [$name, $max]) {
            $this->components[$c] = DB::table('component_master')->insertGetId(['component_name' => $name.uniqid(), 'active_inactive' => 1], 'pk');
            DB::table('examination_drive_component_maps')->insert([
                'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
                'component_master_pk' => $this->components[$c], 'faculty_master_pk' => $facultyPk,
                'max_marks' => $max, 'passing_marks' => 0, 'source' => 'Faculty', 'weightage' => 10,
            ]);
        }

        // Setup never shows the Director row; results do.
        $this->assertSame(3, \App\Models\ExaminationDriveComponentMap::where('examination_drive_id', $this->drive->id)->count());
        $director = \App\Models\ExaminationDriveComponentMap::withoutGlobalScope(\App\Models\ExaminationDriveComponentMap::HIDE_DIRECTOR)
            ->where('examination_drive_id', $this->drive->id)->where('source', 'Training Section')->sole();
        $this->assertSame([100.0, $this->components['O']], [(float) $director->max_marks, (int) $director->component_master_pk]);

        // Faculty Result Entry offers the faculty's three components, not the Director row.
        $entry = $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $keys = array_column($entry->viewData('columns'), 'key');
        $this->assertEqualsCanonicalizing([$this->key('D'), $this->key('A'), $this->key('B')], array_values(array_filter($keys, fn ($k) => str_starts_with($k, $this->drive->id.':'))));

        // The faculty approve them: final at once (no reviewer step any more).
        $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk,
            'marks' => [
                $this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all(),
                $this->key('A') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '60'])->all(),
                $this->key('B') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '12'])->all(),
            ],
            'approve' => true,
        ])->assertOk();
        $a = EvaluationMark::where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['A'])->first();
        $this->assertSame(EvaluationMark::STATUS_APPROVED, $a->status);
        $this->assertTrue($a->isApproved());

        // Evaluation & Marks: one row per OT on the Director row, every faculty component beside it.
        $sheet = $this->sheet();
        $rows = collect($sheet->viewData('rows'))->where('drive_id', $this->drive->id)->values();
        $this->assertCount(count($this->ots), $rows);
        $this->assertSame([$this->key('O')], $rows->pluck('key')->unique()->values()->all());
        $this->assertSame(100.0, (float) $rows[0]['max']);
        $this->assertCount(3, $rows[0]['faculty']);
        $this->assertTrue($rows[0]['faculty_ready']);
        $html = $sheet->getContent();
        $this->assertSame(1, substr_count($html, 'class="da-dir-head"'));
        $this->assertSame(count($this->ots), substr_count($html, 'da-mark"'));
        $sheet->assertSee('Director<br>/100', false);

        // The TI sends the Director's mark; Compilation counts the faculty marks and it.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '85'), 'remarks' => $this->cell(0, 'Excellent.'),
            'send' => [$this->key('O').'|'.$this->ots[0]['pk']]])->assertOk();
        $this->assertTrue($this->mark(0)->isApproved());
        $this->assertSame(85.0, (float) $this->mark(0)->marks);
        $this->assertFalse($this->compilationRow()['director']);

        // Result Compilation (tester, staging): one Director Remarks column per subject, beside the
        // Director row; the faculty's "Director…" papers have none and are "by Faculty".
        $list = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject, 'status' => 'evaluated',
        ]))->assertOk()->assertSee('Excellent.')->assertDontSee('reviewed by Training Section');
        $this->assertSame(1, substr_count($list->getContent(), 'Director Remarks</th>'));

        // Merit & Ranking (tester: "component marks is not appearing"): each component's mark
        // before the Director Assessment total.
        $merit = $this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index', [
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id,
        ]))->assertOk();
        $this->assertSame(
            [$this->key('D'), $this->key('A'), $this->key('B'), $this->key('O')],
            array_keys($merit->viewData('components')['b'])
        );
        $row = collect($merit->viewData('rows'))->firstWhere('student', $this->ots[0]['pk']);
        $this->assertSame([40.0, 60.0, 12.0, 85.0], array_values(array_map(fn ($k) => $row['marks'][$k],
            [$this->key('D'), $this->key('A'), $this->key('B'), $this->key('O')])));
        $this->assertSame(197.0, $row['director']);
        $merit->assertSee('Director&#039;s Assessment (Training Section)', false)->assertSee('60.00');
    }

    /**
     * Decided 2027-01-01: a Director Assessment drive has marks, a total and a rank only. No Pass / Fail, whoever
     * gave the low mark, and no re-exam: no button on the drive list, and the server refuses one.
     */
    public function test_a_director_drive_has_no_pass_or_fail_and_no_reexam(): void
    {
        [$low, $failed, $absent] = $this->threeOts();
        $this->evaluate([$failed => '10', $absent => 'AB'], [$low => '34', $failed => '90']);
        $at = ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id];

        // ?status=Fail is ignored: there is nothing to filter on.
        $page = $this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index', $at + ['status' => 'Fail']))->assertOk()
            ->assertSee('No Pass / Fail and no re-exam')->assertDontSee('Pass: at least')->assertDontSee('coe-state coe-state--', false);
        $this->assertSame([], $page->viewData('statuses'));
        $rows = collect($page->viewData('rows'))->keyBy('student');
        $this->assertCount(count($this->ots), $rows);
        $this->assertSame([[ResultMarksService::NO_RESULT, []]], $rows->map(fn ($r) => [$r['result'], $r['failed']])->unique()->values()->all());
        // Every mark still counts in the total and the rank: 10 + 90, AB + 80, 40 + 34.
        $this->assertSame([[100.0, 100.0], [80.0, 80.0], [74.0, 74.0]],
            array_map(fn ($ot) => [$rows[$ot]['director'], $rows[$ot]['grand']], [$failed, $absent, $low]));
        $this->assertTrue($rows[$failed]['rank'] < $rows[$absent]['rank'] && $rows[$absent]['rank'] < $rows[$low]['rank']);

        if (! ReexamService::enabled()) {
            return;
        }
        $this->openForReexam();
        // The buttons of the drive's row on the list.
        $buttons = fn () => collect($this->getJson(route('admin.coe.examination-drive.index', ['draw' => 1, 'start' => 0, 'length' => -1]),
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->pluck('actions')
            ->first(fn ($html) => str_contains($html, 'examination-drive/'.$this->drive->id.'/coordinates'));
        $this->assertStringNotContainsString('coe-act--reexam', $buttons());
        $this->getJson(route('admin.coe.examination-drive.reexam.ready', ['ids' => [$this->drive->id]]))->assertOk()->assertExactJson(['ready' => []]);
        $this->getJson(route('admin.coe.examination-drive.reexam.show', $this->drive->id))->assertOk()
            ->assertJson(['ready' => false, 'message' => 'A Director Assessment drive has no re-exam.', 'rows' => []]);
        $this->postJson(route('admin.coe.examination-drive.reexam.store', $this->drive->id), ['keys' => [$this->subject.':'.$failed],
            'start_date' => now()->subDays(3)->toDateString(), 'end_date' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJson(['message' => 'A Director Assessment drive has no re-exam.']);
        $this->assertSame(0, Reexam::where('main_drive_id', $this->drive->id)->count());

        // It is the drive's type that decides: with the same marks another drive has both.
        $this->drive->update(['examination_type_master_pk' => DB::table('examination_type_master')->where('exam_type_name', 'not like', '%director%')->value('pk')]);
        $this->assertStringContainsString('coe-act--reexam', $buttons());
        $rows = collect(app(ResultMarksService::class)->merit('active', $at['course'], $at['drive'])['rows'])->keyBy('student');
        $this->assertSame('Fail', $rows[$failed]['result']);
    }

    /**
     * A re-exam made on a Director drive before 2027-01-01 stays as it is ("Rehne do"): the faculty component only,
     * the main Director's mark kept in the totals, and Merit's Re-exam filter, the re-exam result, its marksheet and
     * the tabulation report agree.
     */
    public function test_a_director_drives_old_reexam_stays_as_it_is(): void
    {
        if (! ReexamService::enabled()) {
            $this->markTestSkipped('Needs the re-exam tables.');
        }
        [$absent, $failed, $other] = $this->threeOts();
        $this->evaluate([$absent => 'AB', $failed => '10'], [$absent => '45', $failed => '45']);
        $re = $this->oldReexam([$absent => ReexamCandidate::REASON_ABSENT, $failed => ReexamCandidate::REASON_FAILED]);

        // The Training Section has nothing to enter on it, and no Director row is added; one added before is left out.
        $listed = collect($this->actingAs($this->ti)->get(route('admin.coe.evaluation-marks.index', ['drive' => $re->id]))->assertOk()->viewData('rows'));
        $this->assertSame([], $listed->where('drive_id', $re->id)->all());
        $this->assertSame(1, ExaminationDriveComponentMap::withoutGlobalScopes()->where('examination_drive_id', $re->id)->count());
        DB::table('examination_drive_component_maps')->insert([
            'examination_drive_id' => $re->id, 'subject_master_pk' => $this->subject, 'component_master_pk' => $this->components['O'],
            'max_marks' => 100, 'passing_marks' => 50, 'source' => ExaminationDriveComponentMap::DIRECTOR_SOURCE, 'weightage' => 0,
        ]);
        $this->assertCount(1, ExaminationDrive::with(ExaminationDrive::resultRelations())->find($re->id)->componentMaps);

        // Notify for Pending on the re-exam: the faculty only.
        $notified = app(ResultMarksService::class)->notifyPending($this->drive->course_master_pk, null, null, (int) $re->id);
        $this->assertSame([2, 0], [$notified['pending'], $notified['ti_notified']]);

        $this->postMarks($this->faculty, ['course' => $this->drive->course_master_pk, 'approve' => true,
            'marks' => [$re->id.':'.$this->subject.':'.$this->components['D'] => [$absent => '30', $failed => '10']]])->assertOk();

        $merit = collect(app(ResultMarksService::class)->reexamMerit('active', (int) $re->id, true)['rows'])->keyBy('student');
        $this->assertSame([75.0, 75.0, 'Pass'], [$merit[$absent]['director'], $merit[$absent]['grand'], $merit[$absent]['result']], '30 + the main 45');
        $this->assertSame([55.0, 55.0, 'Fail'], [$merit[$failed]['director'], $merit[$failed]['grand'], $merit[$failed]['result']], 'failed again');
        $this->assertSame([45.0, ResultMarksService::NO_RESULT], [$merit[$absent]['reexam']['director'], $merit[$absent]['reexam']['result']], 'what the main merit shows');
        $this->assertSame([null, ResultMarksService::NO_RESULT], [$merit[$other]['reexam'], $merit[$other]['result']], 'not on the re-exam');
        $this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index', ['reexam' => $re->id]))->assertOk()
            ->assertSee('Main 45.00')->assertSee('Pass: at least')->assertDontSee('No Pass / Fail and no re-exam');

        $expected = [$absent => 'Pass', $failed => 'Fail'];
        $ots = app(ReexamService::class)->result($re->fresh())['ots'];
        $this->assertEquals($expected, array_map(fn ($ot) => $ot['result'], $ots));
        $link = Reexam::where('reexam_drive_id', $re->id)->value('id');
        $this->assertEquals($expected, array_column(app(ReexamMarksheetService::class)->reexamRows((string) $link), 'result', 'code'));
        $report = collect(app(ReexamTabulationReport::class)->page($this->drive->course_master_pk, (int) $re->id)['report']['rows'])->keyBy('roll');
        foreach ($expected as $pk => $result) {
            $row = $report[$ots[$pk]['roll']];
            $this->assertSame([$merit[$pk]['grand'], strtoupper($result)], [$row['total'], $row['result']]);
        }

        // No Re-exam 2.
        $this->assertSame('A Director Assessment drive has no re-exam.', app(ReexamService::class)->sheet($this->drive->fresh())['message']);
    }

    /** Three mapped OTs, none of a Bhutan service (those pass at 25%). @return int[] */
    private function threeOts(): array
    {
        $ots = array_column(array_slice($this->ots, 0, 3), 'pk');
        DB::table('student_master')->whereIn('pk', $ots)->update([
            'service_master_pk' => DB::table('service_master')->whereNotIn('service_short_name', ResultMarksService::BHUTAN_SERVICES)->value('pk'),
        ]);

        return $ots;
    }

    /** Every OT's marks approved: Discipline /50 by the faculty (else 40), then the Director's /100 (else 80), by student pk. */
    private function evaluate(array $discipline, array $director): void
    {
        $this->postMarks($this->faculty, ['course' => $this->drive->course_master_pk, 'approve' => true,
            'marks' => [$this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => $discipline[$o['pk']] ?? '40'])->all()]])->assertOk();
        foreach ($this->ots as $i => $ot) {
            $this->saveAs($this->ti, ['marks' => $this->cell($i, $director[$ot['pk']] ?? '80'), 'remarks' => $this->cell($i, 'Fine.'),
                'send' => [$this->key('O').'|'.$ot['pk']]])->assertOk();
        }
    }

    /** The main drive over four days ago, the course open wide: a re-exam may sit in between. */
    private function openForReexam(): void
    {
        DB::table('examination_drives')->where('id', $this->drive->id)->update(['end_date' => now()->subDays(4)->toDateString()]);
        DB::table('course_master')->where('pk', $this->drive->course_master_pk)
            ->update(['start_year' => now()->subYear()->toDateString(), 'end_date' => now()->addYears(2)->toDateString()]);
    }

    /**
     * Re-exam 1 of the Director drive as it was made before 2027-01-01: a copy with its faculty component, held two
     * days ago, approved by the CC.
     *
     * @param  array<int, int>  $students  student pk => ReexamCandidate::REASON_*
     */
    private function oldReexam(array $students): ExaminationDrive
    {
        $this->openForReexam();
        $re = $this->drive->replicate()->fill(['drive_name' => 'ZZ Director Assessment Test — Re-exam 1',
            'start_date' => now()->subDays(3)->toDateString(), 'end_date' => now()->subDay()->toDateString()]);
        $re->save();
        ExaminationDriveComponentMap::where('examination_drive_id', $this->drive->id)->get()->each(fn ($map) => $map->replicate()
            ->forceFill(['examination_drive_id' => $re->id, 'exam_date' => now()->subDays(2)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString()])->save());
        $link = Reexam::create(['main_drive_id' => $this->drive->id, 'reexam_drive_id' => $re->id, 'reexam_no' => 1, 'created_at' => now()]);
        foreach ($students as $pk => $reason) {
            ReexamCandidate::create(['reexam_id' => $link->id, 'subject_master_pk' => $this->subject, 'student_master_pk' => $pk, 'reason' => $reason, 'score_percent' => 0]);
        }

        return $re;
    }

    public function test_draft_then_send_to_coe_needs_marks_remarks_and_the_faculty_marks(): void
    {
        $cell = $this->key('O').'|'.$this->ots[0]['pk'];

        // Quick entry saves a draft.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '42.5')])->assertOk()->assertJson(['saved' => 1]);
        $this->assertSame([42.5, EvaluationMark::STATUS_DRAFT], [$this->mark(0)->marks, $this->mark(0)->status]);
        $this->assertNull($this->mark(0)->evaluated_by_faculty_pk);

        // Out of range / not a number: nothing saved.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '101')])->assertStatus(422)->assertJsonPath('errors.'.$cell, fn ($m) => str_contains($m, '0 to 100'));
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '4.555')])->assertStatus(422);
        $this->assertSame(42.5, $this->mark(0)->fresh()->marks);

        // Faculty first (2026-12-01): not sent while Discipline is not approved, though the draft saved.
        $this->saveAs($this->ti, ['remarks' => $this->cell(0, 'Consistent and well prepared.'), 'send' => [$cell]])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'faculty marks are not all approved'));
        $this->assertSame([EvaluationMark::STATUS_DRAFT, null], [$this->mark(0)->status, $this->mark(0)->remarks], 'all or nothing');
        $this->facultyApproves();

        // Remarks are required to send.
        $this->saveAs($this->ti, ['send' => [$cell]])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'remarks'));
        $this->assertSame(EvaluationMark::STATUS_DRAFT, $this->mark(0)->status);

        $this->saveAs($this->ti, ['remarks' => $this->cell(0, 'Consistent and well prepared.'), 'send' => [$cell]])
            ->assertOk()->assertJson(['sent' => 1]);
        $m = $this->mark(0);
        $this->assertSame([EvaluationMark::STATUS_APPROVED, 'Consistent and well prepared.', (int) $this->ti->user_id],
            [$m->status, $m->remarks, (int) $m->approved_by]);

        // Locked once sent.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '10')])->assertStatus(422);
        $this->assertSame(42.5, $this->mark(0)->fresh()->marks);

        $page = $this->sheet(['tab' => 'completed']);
        $this->assertSame(1, $page->viewData('completedCount'));
        $page->assertSee('Sent to COE');
    }

    public function test_the_cached_sheet_follows_every_change(): void
    {
        $row = fn (int $ot) => collect($this->sheet()->viewData('rows'))
            ->first(fn ($r) => $r['key'] === $this->key('O') && $r['student'] === $this->ots[$ot]['pk']);

        // First load fills the cache, the second is served from it.
        $this->assertFalse($row(0)['faculty_ready']);
        $this->assertNull($row(0)['marks']);

        // A save here bumps the epoch: the draft shows on the next load.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '42.5')])->assertOk();
        $this->assertSame(42.5, (float) $row(0)['marks']);

        // Faculty Result Entry (another screen) bumps it too: the faculty marks are in.
        $this->facultyApproves();
        $this->assertTrue($row(0)['faculty_ready']);

        // A column whose exam ends later today opens at that minute, with no write in between.
        DB::table('examination_drive_component_maps')->where('id', $this->mapId('O'))
            ->update(['proposed_end_at' => now()->addMinutes(2), 'modified_date' => now()]);
        // The slot is set by CC approval (Examination Drive), which bumps this cache; a raw edit does not.
        \App\Http\Controllers\Admin\COE\DirectorAssessmentController::bumpIndexCache('evaluation_marks');
        $this->assertNull($row(0), 'not open before its exam ends');
        $this->travel(3)->minutes();
        $this->assertNotNull($row(0), 'open once its exam is over');
    }

    public function test_approve_sends_only_complete_rows_all_or_nothing(): void
    {
        $this->facultyApproves();
        $cells = fn (array $i) => array_map(fn ($n) => $this->key('O').'|'.$this->ots[$n]['pk'], $i);
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '30') + [], 'remarks' => $this->cell(0, 'Good.')])->assertOk();
        $this->saveAs($this->ti, ['marks' => $this->cell(1, '35')])->assertOk();

        // OT 1 has no remarks: neither is sent.
        $this->saveAs($this->ti, ['send' => $cells([0, 1])])->assertStatus(422)
            ->assertJsonStructure(['errors' => [$cells([1])[0]]]);
        $this->assertSame(EvaluationMark::STATUS_DRAFT, $this->mark(0)->status);

        $this->saveAs($this->ti, ['remarks' => $this->cell(1, 'Steady.'), 'send' => $cells([0, 1])])->assertOk()->assertJson(['sent' => 2]);
    }

    public function test_sent_director_marks_count_as_part_b_of_merit(): void
    {
        $this->facultyApproves('40');
        foreach (array_keys($this->ots) as $i) {
            $this->saveAs($this->ti, [
                'marks' => $this->cell($i, '45'), 'remarks' => $this->cell($i, 'Fine.'),
                'send' => [$this->key('O').'|'.$this->ots[$i]['pk']],
            ])->assertOk();
        }
        // Marks Moderation: the Director component's evaluator is the Training Section.
        $moderation = collect(app(\App\Services\COE\ResultMarksService::class)->moderationSheet('active'))
            ->firstWhere('key', $this->key('O').'|'.$this->ots[0]['pk']);
        $this->assertSame('Training Section', $moderation['evaluator']);

        DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->drive->id)
            ->update(['moderated_marks' => DB::raw('marks'), 'moderated_by' => $this->admin->user_id, 'moderated_at' => now()]);

        $rows = collect($this->actingAs($this->admin)
            // Merit is drive-wise: this drive's ranking (the course may hold other drives).
            ->get(route('admin.coe.merit-ranking.index', ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id]))->assertOk()
            ->viewData('rows'))->keyBy('student');
        $this->assertSame([85.0, 85.0], [$rows[$this->ots[0]['pk']]['director'], $rows[$this->ots[0]['pk']]['grand']]);
    }

    public function test_ot_profile_shows_the_review_with_previous_and_next(): void
    {
        $url = fn (int $i) => route('admin.coe.evaluation-marks.review', [
            'key' => $this->key('O'), 'student' => $this->ots[$i]['pk'],
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id,
        ]);
        $page = $this->actingAs($this->ti)->get($url(1))->assertOk()
            ->assertSee('Director’s overall assessment', false)->assertSee('Notices &amp; memos', false)
            ->assertSee('Pending TI review')->assertSee('Faculty assessment')->assertSee('Waiting for faculty')->assertSee('Send to COE');
        $this->assertSame($this->ots[0]['pk'], $page->viewData('prev')['student']);
        $this->assertSame($this->ots[2]['pk'], $page->viewData('next')['student']);
        $this->assertSame(2, $page->viewData('position'));

        // Sent to COE, it leaves Pending, yet reopened from there Previous / Next still move on.
        $this->facultyApproves();
        $this->saveAs($this->ti, ['marks' => $this->cell(1, '30'), 'remarks' => $this->cell(1, 'Fine.'),
            'send' => [$this->key('O').'|'.$this->ots[1]['pk']]])->assertOk();
        $page = $this->actingAs($this->ti)->get($url(1))->assertOk()->assertSee('Sent to COE');
        $this->assertSame([$this->ots[0]['pk'], $this->ots[2]['pk']],
            [$page->viewData('prev')['student'], $page->viewData('next')['student']]);

        $this->actingAs($this->ti)->get(route('admin.coe.evaluation-marks.review', ['key' => '1:2:3', 'student' => 1]))->assertNotFound();
        $this->actingAs($this->ti)->get(route('admin.coe.evaluation-marks.review', ['key' => $this->key('D'), 'student' => $this->ots[0]['pk']]))->assertNotFound();
    }

    public function test_only_holders_of_the_permission_may_open_it(): void
    {
        $this->actingAs($this->faculty)->get(route('admin.coe.evaluation-marks.index'))->assertForbidden();
        $this->saveAs($this->faculty, ['marks' => $this->cell(0, '10')])->assertForbidden();
        $this->assertNull($this->mark(0));

        // A faculty column cannot be written through this screen.
        $this->saveAs($this->ti, ['marks' => [$this->key('D') => [$this->ots[0]['pk'] => '10']]])->assertStatus(422);
    }

    private function mapId(string $c): int
    {
        return (int) DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components[$c])->value('id');
    }

    public function test_it_lists_every_course_by_default_and_filters_by_subject(): void
    {
        // No course: every course's Director assessments, ours among them.
        $page = $this->actingAs($this->ti)->get(route('admin.coe.evaluation-marks.index'))->assertOk()
            ->assertSee('All Courses')->assertSee('All Subjects');
        $this->assertNull($page->viewData('coursePk'));
        $this->assertContains($this->key('O'), array_column($page->viewData('rows'), 'key'));
        $this->assertArrayHasKey($this->subject, $page->viewData('subjects'));

        // Subject filter: that subject's rows only.
        $page = $this->sheet(['subject' => $this->subject]);
        $this->assertSame($this->subject, $page->viewData('subjectPk'));
        $this->assertSame([$this->key('O')], array_values(array_unique(array_column($page->viewData('rows'), 'key'))));
    }

    public function test_only_mapped_ots_are_listed_and_can_be_given_marks(): void
    {
        // An OT loses this subject's code: no longer listed, and marks for them are refused.
        DB::table('coe_participant_codes')->where('course_master_pk', $this->drive->course_master_pk)
            ->where('subject_master_pk', $this->subject)->where('student_master_pk', $this->ots[0]['pk'])->delete();

        $rows = $this->sheet()->viewData('rows');
        $this->assertNotContains($this->ots[0]['pk'], array_column($rows, 'student'));
        $this->assertSame($this->ots[1]['code'], collect($rows)->firstWhere('student', $this->ots[1]['pk'])['code']);
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '30')])->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Unique Participant Code'));
        $this->assertNull($this->mark(0));
    }

    public function test_the_list_takes_director_remarks_and_approves_with_them(): void
    {
        $this->sheet()->assertSee('Director remarks')->assertSee('da-note', false);

        // Remarks typed on the list save a draft on their own.
        $this->saveAs($this->ti, ['remarks' => $this->cell(0, 'Sincere.')])->assertOk()->assertJson(['saved' => 1]);
        $this->assertSame('Sincere.', $this->mark(0)->remarks);

        // Approve from the list: marks + remarks (one common remark) sent together.
        $this->facultyApproves();
        $cells = array_map(fn ($n) => $this->key('O').'|'.$this->ots[$n]['pk'], [0, 1]);
        $this->saveAs($this->ti, [
            'marks' => [$this->key('O') => [$this->ots[0]['pk'] => '40', $this->ots[1]['pk'] => '41']],
            'remarks' => $this->cell(1, 'Good conduct.'),
            'send' => $cells,
        ])->assertOk()->assertJson(['sent' => 2]);
        $this->assertSame(['Sincere.', 'Good conduct.'], [$this->mark(0)->remarks, $this->mark(1)->remarks]);
    }

    public function test_notices_and_memos_always_show(): void
    {
        $this->sheet()->assertSee('Notice')->assertSee('Memo');
    }

    public function test_send_to_coe_tells_coe_and_the_ots(): void
    {
        $coe = User::role('COE')->first();
        if (! $coe) {
            $this->markTestSkipped('Needs a user with the COE role.');
        }
        $this->faculty->assignRole(Role::create(['name' => 'ZZ DA COE '.uniqid(), 'guard_name' => 'web'])
            ->givePermissionTo(Permission::firstOrCreate(['name' => 'coe_result_compilation', 'guard_name' => 'web'])));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->facultyApproves();
        $since = now()->subSecond();
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '40'), 'remarks' => $this->cell(0, 'Fine.'),
            'send' => [$this->key('O').'|'.$this->ots[0]['pk']]])->assertOk();

        $toCoe = DB::table('notifications')->where('type', 'coe_marks_given')->where('module_name', 'ResultCompilationPaper')
            ->where('receiver_user_id', $coe->user_id)->where('created_at', '>=', $since)
            ->where('message', 'like', '%sent the Director assessment%')->first();
        $this->assertNotNull($toCoe);
        $this->assertStringContainsString('sent the Director assessment', $toCoe->message);
        // The bell opens Result Compilation on that paper, "by" the Training Section.
        $url = app(\App\Services\NotificationService::class)->getRedirectUrl((int) $toCoe->pk);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('Training Section (Director Assessment)', $q['faculty'] ?? null);
        $this->assertSame((int) $toCoe->reference_pk, (int) DB::table('examination_drive_component_maps')
            ->where('examination_drive_id', $q['drive'])->where('subject_master_pk', $q['subject'])
            ->where('component_master_pk', $q['component'])->value('id'));

        // Also anyone who may open Result Compilation (a COE role made in the UI under another name).
        $this->assertTrue(DB::table('notifications')->where('module_name', 'ResultCompilationPaper')
            ->where('receiver_user_id', $this->faculty->user_id)->where('created_at', '>=', $since)->exists());

        $hasLogin = DB::table('user_credentials')->where('user_category', 'S')->where('user_id', $this->ots[0]['pk'])->exists();
        $this->assertSame($hasLogin, DB::table('notifications')->where('type', 'coe_marks_given')->where('module_name', 'COE')
            ->where('receiver_user_id', $this->ots[0]['pk'])->where('created_at', '>=', $since)
            ->where('message', 'like', '%Director assessment%')->exists());
    }

    public function test_notify_for_pending_reminds_the_training_section(): void
    {
        $this->facultyApproves();
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '40'), 'remarks' => $this->cell(0, 'Fine.'),
            'send' => [$this->key('O').'|'.$this->ots[0]['pk']]])->assertOk();

        $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subject, 'drive' => $this->drive->id,
        ])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Training Section'));

        $bell = DB::table('notifications')->where('type', 'coe_result_entry')->where('module_name', 'DirectorAssessmentPending')
            ->where('receiver_user_id', $this->ti->user_id)->where('reference_pk', $this->mapId('O'))->latest('pk')->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString(\App\Services\COE\ResultMarksService::otCount(count($this->ots) - 1), $bell->message);
        $this->assertStringNotContainsString($this->ots[0]['code'].',', $bell->message, 'the sent OT is not pending');
        $this->assertStringContainsString($this->ots[1]['code'], $bell->message);
        $this->assertSame(
            route('admin.coe.evaluation-marks.index', ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject]),
            app(\App\Services\NotificationService::class)->getRedirectUrl((int) $bell->pk)
        );
    }

    /**
     * Tester, 2026-12-03: a Director component evaluated through Faculty, not yet approved by the
     * faculty: Notify for Pending reminded the faculty only. The Training Section reviews after
     * them, so it is told too ("the faculty's marks are still pending").
     */
    public function test_notify_for_pending_tells_the_training_section_what_waits_for_faculty(): void
    {
        DB::table('examination_drive_component_maps')
            ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['O'])
            ->update(['source' => 'Faculty', 'faculty_master_pk' => DB::table('examination_drive_component_maps')
                ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['D'])->value('faculty_master_pk')]);
        $since = now()->subSecond();

        $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subject, 'drive' => $this->drive->id,
        ])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Training Section'));

        $bell = DB::table('notifications')->where('type', 'coe_result_entry')->where('title', 'Director Assessment Pending')
            ->where('receiver_user_id', $this->ti->user_id)->where('created_at', '>=', $since)->latest('pk')->first();
        $this->assertNotNull($bell, 'the Training Section is reminded');
        $this->assertStringContainsString("the faculty's marks are still pending", $bell->message);
        $this->assertStringContainsString($this->ots[0]['code'], $bell->message);
    }

    public function test_the_training_section_is_told_once_the_faculty_marks_are_in(): void
    {
        $bells = fn () => DB::table('notifications')->where('type', 'coe_result_entry')
            ->where('module_name', 'DirectorAssessmentReady')->where('reference_pk', $this->mapId('O'))
            ->where('receiver_user_id', $this->ti->user_id);
        $director = app(\App\Services\COE\DirectorAssessmentService::class);

        // Column open but no faculty marks yet (CC approval / the daily run): no bell.
        $director->notifyReady($this->drive->id);
        $this->assertSame(0, $bells()->count());

        // A draft is not enough either: the faculty's Approve is what tells the TI.
        $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk,
            'marks' => [$this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all()],
        ])->assertOk();
        $this->assertSame(0, $bells()->count());

        $this->facultyApproves();
        $bell = $bells()->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString('The faculty marks are in', $bell->message);
        $this->assertStringContainsString(count($this->ots).' OTs to assess', $bell->message);
        $this->assertSame(
            route('admin.coe.evaluation-marks.index', ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject]),
            app(\App\Services\NotificationService::class)->getRedirectUrl((int) $bell->pk)
        );

        // The daily run afterwards sends nothing new (once per subject).
        $director->notifyReady($this->drive->id);
        $this->assertSame(1, $bells()->count());
    }

    public function test_each_faculty_approve_that_completes_ots_tells_the_training_section(): void
    {
        $bells = fn () => DB::table('notifications')->where('type', 'coe_result_entry')
            ->where('module_name', 'DirectorAssessmentReady')->where('reference_pk', $this->mapId('O'))
            ->where('receiver_user_id', $this->ti->user_id)->orderBy('pk');
        $facultyPk = DB::table('examination_drive_component_maps')->where('id', $this->mapId('D'))->value('faculty_master_pk');
        $this->components['E'] = DB::table('component_master')->insertGetId(['component_name' => 'ZZ DA Essay '.uniqid(), 'active_inactive' => 1], 'pk');
        DB::table('examination_drive_component_maps')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->components['E'], 'faculty_master_pk' => $facultyPk,
            'max_marks' => 20, 'passing_marks' => 0, 'source' => 'Faculty', 'weightage' => 10,
        ]);
        $all = fn () => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '10'])->all();

        $approve = fn (string $c) => $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subject, 'component' => $this->key($c),
            'marks' => [$this->key($c) => $all()], 'approve' => true,
        ])->assertOk();

        // One of two faculty papers approved (its own Component filter): nobody is ready yet.
        $approve('D');
        $this->assertSame(0, $bells()->count());

        // The second paper approved: every OT is ready, one bell names them.
        $approve('E');
        $this->assertSame(1, $bells()->count());
        $this->assertStringContainsString(count($this->ots).' OTs to assess', $bells()->first()->message);
    }

    /** Result Compilation's row for this drive × subject. */
    /** Result Compilation's row for this drive × subject, counted on one component only. */
    private function compilationRowFor(string $c): array
    {
        $approved = EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components[$c])->get()->filter->isApproved()->count();

        return ['approved' => $approved];
    }

    private function compilationRow(): array
    {
        return collect($this->actingAs($this->admin)->get(route('admin.coe.result-compilation.index'))->assertOk()->viewData('rows'))
            ->first(fn ($r) => $r['drive_id'] === (int) $this->drive->id && $r['subject_pk'] === $this->subject);
    }

    public function test_compilation_counts_a_director_paper_for_mapped_ots_only(): void
    {
        // One OT of the course has no code for the subject (cannot be assessed). The faculty
        // approve Discipline for the others, so only the Director's mark is pending.
        DB::table('coe_participant_codes')->where('course_master_pk', $this->drive->course_master_pk)
            ->where('subject_master_pk', $this->subject)->where('student_master_pk', $this->ots[0]['pk'])->delete();
        $mapped = array_slice($this->ots, 1);
        $this->postMarks($this->faculty, [
            'course' => $this->drive->course_master_pk,
            'marks' => [$this->key('D') => collect($mapped)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all()],
            'approve' => true,
        ])->assertOk();

        $row = $this->compilationRow();
        $this->assertSame([count($mapped), count($mapped), 0], [$row['total'], $row['pending'], $row['approved']]);

        foreach (array_keys($mapped) as $i) {
            $pk = $mapped[$i]['pk'];
            $this->saveAs($this->ti, ['marks' => [$this->key('O') => [$pk => '40']], 'remarks' => [$this->key('O') => [$pk => 'Fine.']],
                'send' => [$this->key('O').'|'.$pk]])->assertOk();
        }
        $row = $this->compilationRow();
        $this->assertSame(0, $row['pending'], 'the OT without a code is not owed a Director mark');
        $this->assertSame(count($mapped), $row['approved']);
        // Faculty marks + the Director's: the row is not Director-only; both givers are named.
        $this->assertFalse($row['director']);
        $this->assertContains('Training Section (Director Assessment)', $row['given_by']);
        $this->assertGreaterThan(1, count($row['given_by']));

        $pending = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject, 'status' => 'pending',
        ]))->assertOk()->viewData('rows');
        $this->assertSame([], $pending);
    }

    public function test_compilation_names_who_gives_marks_and_shows_the_directors_remarks(): void
    {
        $this->facultyApproves();
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '44'), 'remarks' => $this->cell(0, 'Leads from the front.'),
            'send' => [$this->key('O').'|'.$this->ots[0]['pk']]])->assertOk();

        $row = $this->compilationRow();
        $this->assertContains('Training Section (Director Assessment)', $row['given_by']);
        $this->assertCount(2, $row['given_by'], 'the subject faculty, then the Training Section');

        $page = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject, 'status' => 'evaluated',
        ]))->assertOk()->assertSee('Director Remarks')->assertSee('Leads from the front.')->assertSee('by Training Section')
            ->assertSee($this->ots[0]['code']);
        $this->assertSame([$this->ots[0]['pk']], array_column($page->viewData('rows'), 'student'));
    }
}
