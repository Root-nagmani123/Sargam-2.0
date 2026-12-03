<?php

namespace Tests\Feature;

use App\Models\COE\EvaluationMark;
use App\Services\COE\CourseParticipants;
use App\Models\ExaminationDrive;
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
        $this->components['O'] = DB::table('component_master')->insertGetId(['component_name' => "ZZ Director's Overall ".uniqid(), 'active_inactive' => 1], 'pk');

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
        DB::table('examination_drive_component_maps')->insert([$map('D', 'Faculty', $faculty->pk), $map('O', 'Sargam 2.0', null)]);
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
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-result-entry.save'), [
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
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-result-entry.save'), [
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
     * Flow (2026-12-01): a Director component with Evaluation Through = Faculty → the faculty
     * enter and approve it on Result Entry → the Training Section reviews it on Evaluation &
     * Marks (keeps or corrects the mark, adds remarks) and sends it to COE → moderation.
     */
    public function test_a_faculty_evaluated_director_component_goes_faculty_then_reviewer_then_coe(): void
    {
        DB::table('examination_drive_component_maps')
            ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['O'])
            ->update(['source' => 'Faculty', 'faculty_master_pk' => DB::table('examination_drive_component_maps')
                ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['D'])->value('faculty_master_pk')]);
        $cell = fn (int $i) => $this->key('O').'|'.$this->ots[$i]['pk'];

        $entry = $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertSame([$this->key('D'), $this->key('O')], array_column($entry->viewData('columns'), 'key'));

        // Mapped OTs only (roll number + the subject's code): an unmapped participant is not
        // offered for it, though Discipline still lists them.
        $columns = collect($entry->viewData('columns'))->keyBy('key');
        $mapped = array_column($this->ots, 'pk');
        $this->assertEqualsCanonicalizing($mapped, $columns[$this->key('O')]['students']);
        $unmapped = array_diff(array_keys($this->participants), $mapped);
        if ($unmapped !== []) {
            $this->assertSame([], array_values(array_intersect($unmapped, $columns[$this->key('O')]['students'])));
            $this->assertNotEmpty(array_intersect($unmapped, $columns[$this->key('D')]['students']));
        }

        // Before the faculty approve, the reviewer sees the OT but cannot touch the mark.
        $rows = collect($this->sheet()->viewData('rows'))->where('drive_id', $this->drive->id)->values();
        $this->assertCount(count($this->ots), $rows);
        $this->assertTrue($rows[0]['reviewed']);
        $this->assertFalse($rows[0]['faculty_ready']);
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '30')])->assertStatus(422)
            ->assertJsonPath('errors.'.$cell(0), fn ($m) => str_contains($m, 'not approved this mark yet'));
        $this->assertNull($this->mark(0));

        // 1. The faculty approve: locked for them, not final (waits for the reviewer).
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk,
            'marks' => [
                $this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all(),
                $this->key('O') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '35'])->all(),
            ],
            'approve' => true,
        ])->assertOk();
        $m = $this->mark(0);
        $this->assertSame([35.0, EvaluationMark::STATUS_FACULTY_APPROVED], [(float) $m->marks, $m->status]);
        $this->assertFalse($m->isApproved());
        $this->assertTrue($m->isLocked());
        $this->assertNotNull($m->evaluated_by_faculty_pk);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-result-entry.index', [
            'course' => $this->drive->course_master_pk, 'tab' => 'completed']))->assertOk();
        // COE does not count it yet.
        $this->assertSame(0, $this->compilationRowFor('O')['approved'] ?? 0);

        // 2. The reviewer gives their own marks and remarks: the faculty's are kept apart.
        $row = collect($this->sheet()->viewData('rows'))->firstWhere('student', $this->ots[0]['pk']);
        $this->assertTrue($row['faculty_ready']);
        $this->assertNull($row['marks'], 'the reviewer starts from their own (empty) marks');
        $this->assertSame(35.0, (float) collect($row['faculty'])->firstWhere('component', $row['component'])['value']);
        // Their remarks are required to send.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '45'), 'send' => [$cell(0)]])->assertStatus(422)
            ->assertJsonPath('errors.'.$cell(0), fn ($m) => str_contains($m, 'remarks'));
        $this->assertNull($this->mark(0)->review_marks, 'all or nothing');
        $this->saveAs($this->ti, [
            'marks' => [$this->key('O') => [$this->ots[0]['pk'] => '45', $this->ots[1]['pk'] => '33.5']],
            'remarks' => [$this->key('O') => [$this->ots[0]['pk'] => 'Outstanding.', $this->ots[1]['pk'] => 'Average.']],
            'send' => [$cell(0), $cell(1)],
        ])->assertOk()->assertJson(['sent' => 2]);
        $m = $this->mark(0);
        $this->assertSame([35.0, 45.0, 'Outstanding.', EvaluationMark::STATUS_APPROVED],
            [(float) $m->marks, (float) $m->review_marks, $m->review_remarks, $m->status], "the faculty's 35 is kept");
        $this->assertSame(45.0, $m->resultSource(), 'results count the reviewer\'s marks');
        $this->assertNotNull($m->evaluated_by_faculty_pk, 'still the faculty\'s evaluation');

        // 3. Final now: COE counts it (moderation / merit follow).
        $this->assertSame(2, $this->compilationRowFor('O')['approved']);

        // COE sees the reviewer's remarks (not the faculty's) on the Participants List, and the
        // Compilation row links there (tester, 2026-12-03).
        $this->assertTrue($this->compilationRow()['director_remarks']);
        $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.index'))->assertOk()->assertSee('View Director remarks');
        $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject, 'status' => 'evaluated',
        ]))->assertOk()->assertSee('Director Remarks')->assertSee('Outstanding.')->assertSee('Average.')
            ->assertSee('Faculty, reviewed by Training Section');
    }

    /**
     * 2026-12-01: a Director Assessment drive gets a re-exam once Merit & Ranking shows every
     * OT who sits it with Pass / Fail; its OTs are absent / failed ones, and the re-exam drive's
     * Director paper is reviewed on Evaluation & Marks for its candidates only.
     */
    /**
     * Tester (2026-12-03): two faculty-evaluated Director papers on one drive listed every OT twice.
     * Each paper waits only for its own faculty (+ the plain faculty components), and the list shows
     * one row per OT with a Director input per paper.
     */
    public function test_two_director_papers_each_show_only_their_own_faculty_marks(): void
    {
        $facultyPk = DB::table('examination_drive_component_maps')
            ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['D'])->value('faculty_master_pk');
        $this->components['X'] = DB::table('component_master')->insertGetId(['component_name' => 'ZZ Director Discussion '.uniqid(), 'active_inactive' => 1], 'pk');
        DB::table('examination_drive_component_maps')
            ->where('examination_drive_id', $this->drive->id)->where('component_master_pk', $this->components['O'])
            ->update(['source' => 'Faculty', 'faculty_master_pk' => $facultyPk]);

        // The faculty approve Discipline and the Overall paper.
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk,
            'marks' => [
                $this->key('D') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '40'])->all(),
                $this->key('O') => collect($this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => '30'])->all(),
            ],
            'approve' => true,
        ])->assertOk();
        // Then the Discussion paper is added (not approved by its faculty).
        DB::table('examination_drive_component_maps')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->components['X'], 'faculty_master_pk' => $facultyPk,
            'max_marks' => 15, 'passing_marks' => 0, 'source' => 'Faculty', 'weightage' => 10,
        ]);

        $sheet = $this->sheet();
        $rows = collect($sheet->viewData('rows'))->where('drive_id', $this->drive->id);
        $name = fn (string $c) => CourseParticipants::plainName(DB::table('component_master')->where('pk', $this->components[$c])->value('component_name'));
        foreach (['O' => 'X', 'X' => 'O'] as $own => $other) {
            $mine = $rows->where('key', $this->key($own));
            $this->assertCount(count($this->ots), $mine);
            foreach ($mine as $r) {
                $this->assertEqualsCanonicalizing([$name('D'), $name($own)], array_column($r['faculty'], 'component'));
            }
        }
        // The Overall paper is ready; the Discussion still waits for its own faculty only.
        $this->assertTrue($rows->where('key', $this->key('O'))->every(fn ($r) => $r['faculty_ready']));
        $this->assertTrue($rows->where('key', $this->key('X'))->every(fn ($r) => ! $r['faculty_ready']
            && \App\Services\COE\DirectorAssessmentService::facultyWaiting($r) === $name('X')));
        // One row per OT (as the Figma), with a Director column per paper.
        $html = $sheet->getContent();
        $this->assertSame(count($this->ots), substr_count($html, 'form-check-input da-check"'));
        $this->assertSame(2, substr_count($html, 'class="da-dir-head"'));
        $this->assertSame(2 * count($this->ots), substr_count($html, 'da-mark"'));
        $sheet->assertSee('Director<br>'.e($name('X')).'<br>/15', false);
    }

    public function test_a_director_drive_gets_a_reexam_once_merit_shows_pass_or_fail(): void
    {
        if (! \App\Services\COE\ReexamService::enabled()) {
            $this->markTestSkipped('Needs the re-exam tables.');
        }
        $reexams = app(\App\Services\COE\ReexamService::class);
        $absentOt = $this->ots[0]['pk'];

        // Not before the results are in.
        $this->assertFalse($reexams->sheet($this->drive->fresh())['ready']);

        // Faculty: Discipline for every participant (OT 0 absent); the TI sends every mapped OT's Director marks.
        $discipline = collect(array_keys($this->participants))->mapWithKeys(fn ($pk) => [$pk => '40'])->all();
        $discipline[$absentOt] = 'AB';
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk, 'marks' => [$this->key('D') => $discipline], 'approve' => true,
        ])->assertOk();
        foreach (array_keys($this->ots) as $i) {
            $this->saveAs($this->ti, ['marks' => $this->cell($i, '45'), 'remarks' => $this->cell($i, 'Fine.'),
                'send' => [$this->key('O').'|'.$this->ots[$i]['pk']]])->assertOk();
        }

        // Merit shows Pass / Fail for everyone who sits it, so the re-exam opens; OT 0 (absent) is a candidate.
        $sheet = $reexams->sheet($this->drive->fresh());
        $this->assertTrue($sheet['ready'], (string) ($sheet['message'] ?? ''));
        $candidate = $this->subject.':'.$absentOt;
        $row = collect($sheet['rows'])->firstWhere('key', $candidate);
        $this->assertNotNull($row);
        $this->assertSame(\App\Models\COE\ReexamCandidate::REASON_ABSENT, $row['reason']);

        $created = $reexams->create($this->drive->fresh(), $this->admin, [$candidate],
            now()->subDays(3)->toDateString(), now()->subDay()->toDateString(), null);
        $re = $created['drive'];
        $this->assertTrue(\App\Services\COE\ResultMarksService::isDirectorAssessment($re->fresh('examinationType')));
        $this->assertSame(2, DB::table('examination_drive_component_maps')->where('examination_drive_id', $re->id)->count());

        // Dated, CC-approved and over: the reviewer sees the re-exam's candidate only.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $re->id)
            ->update(['exam_date' => now()->subDays(2)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString()]);
        DB::table('examination_drives')->where('id', $re->id)->update(['cc_status' => ExaminationDrive::CC_APPROVED]);
        $rows = collect($this->actingAs($this->ti)->get(route('admin.coe.evaluation-marks.index', ['drive' => $re->id]))
            ->assertOk()->viewData('rows'))->where('drive_id', $re->id);
        $this->assertSame([$absentOt], $rows->pluck('student')->unique()->values()->all());
    }

    public function test_draft_then_send_to_coe_needs_marks_remarks_and_the_faculty_marks(): void
    {
        $cell = $this->key('O').'|'.$this->ots[0]['pk'];

        // Quick entry saves a draft.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '42.5')])->assertOk()->assertJson(['saved' => 1]);
        $this->assertSame([42.5, EvaluationMark::STATUS_DRAFT], [$this->mark(0)->marks, $this->mark(0)->status]);
        $this->assertNull($this->mark(0)->evaluated_by_faculty_pk);

        // Out of range / not a number: nothing saved.
        $this->saveAs($this->ti, ['marks' => $this->cell(0, '51')])->assertStatus(422)->assertJsonPath('errors.'.$cell, fn ($m) => str_contains($m, '0 to 50'));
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

    public function test_the_training_section_is_told_once_a_subject_is_ready(): void
    {
        $bells = fn () => DB::table('notifications')->where('type', 'coe_result_entry')
            ->where('module_name', 'DirectorAssessmentReady')->where('reference_pk', $this->mapId('O'));

        // No faculty marks needed: ready as soon as the Director column is open.
        app(\App\Services\COE\DirectorAssessmentService::class)->notifyReady($this->drive->id);

        $bell = $bells()->where('receiver_user_id', $this->ti->user_id)->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString('Director assessment is ready', $bell->message);
        $this->assertStringContainsString(count($this->ots).' OTs to assess', $bell->message);
        $this->assertSame(
            route('admin.coe.evaluation-marks.index', ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'subject' => $this->subject]),
            app(\App\Services\NotificationService::class)->getRedirectUrl((int) $bell->pk)
        );

        // Once per subject: running it again (the daily command) sends nothing new.
        $before = $bells()->count();
        app(\App\Services\COE\DirectorAssessmentService::class)->notifyReady($this->drive->id);
        $this->assertSame($before, $bells()->count());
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
        // Director-only subject; one OT of the course has no code for it (cannot be assessed).
        DB::table('examination_drive_component_maps')->where('id', $this->mapId('D'))->delete();
        DB::table('coe_participant_codes')->where('course_master_pk', $this->drive->course_master_pk)
            ->where('subject_master_pk', $this->subject)->where('student_master_pk', $this->ots[0]['pk'])->delete();
        $mapped = array_slice($this->ots, 1);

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
        $this->assertTrue($row['director']);
        $this->assertSame(['Training Section (Director Assessment)'], $row['given_by']);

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
