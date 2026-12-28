<?php

namespace Tests\Feature;

use App\Models\COE\EvaluationMark;
use App\Models\ExaminationDrive;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE → Result Management, end to end: who may enter which marks (subject faculty
 * vs a component evaluator limited to their codes), validation, draft save,
 * Save & Approve and its lock, the CC-approval gate, Result Compilation counts and
 * average, the participants lists, and Notify for Pending. Development database,
 * in a transaction.
 *
 * Fixture: one Active, CC-approved drive on a course that has Unique Participant Codes.
 *   Subject A (owner faculty F1): component X (max 50), component Y (max 30; evaluator F2
 *                                 with the first 3 codes)
 *   Subject B (owner faculty F3): component Z (max 20)
 */
class CoeResultManagementFlowTest extends TestCase
{
    use DatabaseTransactions;
    use Concerns\MarksExamAttendance;

    private ExaminationDrive $drive;

    private Role $role;

    private User $admin;

    /** @var array<int, User> faculty index (1..3) => login */
    private array $faculty = [];

    /** @var array<int, string> faculty index => trimmed full name */
    private array $names = [];

    private int $subjectA;

    private int $subjectB;

    /** @var array<string, int> component pks: X, Y, Z */
    private array $components = [];

    /** @var list<array{pk:int, code:string}> participants in code order */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        $cohort = DB::table('coe_participant_codes')
            ->groupBy('course_master_pk', 'batch')->havingRaw('count(*) >= 5')
            ->first(['course_master_pk', 'batch']);
        $faculty = DB::table('faculty_master as f')
            ->join('user_credentials as u', 'u.user_id', '=', 'f.employee_master_pk')
            ->select('f.pk', 'f.full_name', 'u.pk as user_pk')
            ->groupBy('f.pk', 'f.full_name', 'u.pk')
            ->limit(3)->get();
        $admin = User::role('Super Admin')->first();
        $subjects = DB::table('subject_master')->orderBy('pk')->limit(2)->pluck('pk');
        $term = DB::table('term_master')->value('pk');
        $examType = DB::table('examination_type_master')->value('pk');

        if (! $cohort || $faculty->count() < 3 || ! $admin || $subjects->count() < 2 || ! $term || ! $examType) {
            $this->markTestSkipped('Needs a course with 5+ participant codes, 3 faculty with logins, a Super Admin, 2 subjects, a term and an exam type.');
        }

        $this->admin = $admin;
        [$this->subjectA, $this->subjectB] = [(int) $subjects[0], (int) $subjects[1]];

        // Through a role, as Roles & Permissions grants it (model_has_permissions on the
        // dev database is keyed on permission_id alone, so a direct grant fits one user).
        $permission = Permission::firstOrCreate(['name' => 'coe_faculty_result_entry', 'guard_name' => 'web']);
        $this->role = Role::create(['name' => 'ZZ Result Entry Test '.uniqid(), 'guard_name' => 'web'])->givePermissionTo($permission);
        foreach ($faculty->values() as $i => $f) {
            $this->faculty[$i + 1] = User::findOrFail($f->user_pk)->assignRole($this->role);
            $this->names[$i + 1] = trim($f->full_name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['X', 'Y', 'Z'] as $c) {
            $this->components[$c] = DB::table('component_master')->insertGetId(['component_name' => 'ZZ RM Test '.$c.' '.uniqid(), 'active_inactive' => 1], 'pk');
        }

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Result Mgmt Test',
            'examination_type_master_pk' => $examType,
            'term_master_pk' => $term,
            'course_master_pk' => $cohort->course_master_pk,
            'phase' => (string) $cohort->batch,
            'academic_session' => $cohort->batch,
            // The exam is over: marks exist only after it.
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);

        $this->ots = DB::table('coe_participant_codes')
            ->where('course_master_pk', $cohort->course_master_pk)->where('batch', $cohort->batch)
            ->get(['student_master_pk as pk', 'unique_code as code'])
            ->map(fn ($r) => ['pk' => (int) $r->pk, 'code' => trim($r->code)])
            ->sort(fn ($a, $b) => \App\Services\COE\ResultMarksService::compareOtCodes($a['code'], $b['code']))
            ->values()->all();

        $fpk = $faculty->pluck('pk')->values();
        DB::table('examination_drive_faculty_maps')->insert([
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectA, 'faculty_master_pk' => $fpk[0]],
            ['examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subjectB, 'faculty_master_pk' => $fpk[2]],
        ]);
        $map = fn (int $subject, string $c, float $max, ?int $facultyPk, ?array $uniqueCodes = null) => [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $subject,
            'component_master_pk' => $this->components[$c], 'faculty_master_pk' => $facultyPk,
            'max_marks' => $max, 'passing_marks' => 0, 'source' => 'Faculty', 'weightage' => 50,
            'faculty_unique_codes' => $uniqueCodes ? json_encode($uniqueCodes) : null,
        ];
        DB::table('examination_drive_component_maps')->insert([
            $map($this->subjectA, 'X', 50, $fpk[0]),
            $map($this->subjectA, 'Y', 30, $fpk[1], [$this->names[2] => array_column(array_slice($this->ots, 0, 3), 'code')]),
            $map($this->subjectB, 'Z', 20, $fpk[2]),
        ]);
        // Y: faculty 2 evaluates the first three OTs; faculty 1 (subject A's owner) is also a
        // sub-coordinator with no codes, i.e. every OT. Only evaluators enter marks (2026-12-21).
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Y'])->update(['sub_faculty_names' => json_encode([$this->names[1]])]);
    }

    private function key(int $subject, string $c): string
    {
        return $this->drive->id.':'.$subject.':'.$this->components[$c];
    }

    private function save(int $who, array $marks, bool $approve = false, ?int $subject = null)
    {
        $this->attendFor($marks);

        return $this->actingAs($this->faculty[$who])->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk,
            'subject' => $subject,
            'marks' => $marks,
            'approve' => $approve,
        ]);
    }

    /** Every OT of the course in one column, all with the same value. */
    private function fill(string $key, string $value, ?array $only = null): array
    {
        return [$key => collect($only ?? $this->ots)->mapWithKeys(fn ($o) => [$o['pk'] => $value])->all()];
    }

    /** One approved mark straight in the table, so a subject reaches Result Compilation. */
    private function approveOne(int $subject, string $c, float $marks = 10): void
    {
        DB::table('coe_evaluation_marks')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $subject,
            'component_master_pk' => $this->components[$c], 'student_master_pk' => $this->ots[0]['pk'],
            'marks' => $marks, 'status' => EvaluationMark::STATUS_APPROVED,
        ]);
    }

    /** Marks Moderation done on the drive, with each moderated mark equal to the approved one. */
    private function moderateAll(): void
    {
        DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->drive->id)
            ->where('status', EvaluationMark::STATUS_APPROVED)->where('is_absent', 0)
            ->update(['moderated_marks' => DB::raw('marks'), 'moderated_by' => $this->admin->user_id, 'moderated_at' => now()]);
    }

    private function compilationRow(int $subject): ?array
    {
        $rows = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.index'))
            ->assertOk()->viewData('rows');

        // One row per examination drive × subject.
        return collect($rows)->first(fn ($r) => ($r['drive_id'] ?? null) === (int) $this->drive->id && $r['subject_pk'] === $subject);
    }

    public function test_subject_faculty_sees_every_participant_and_evaluator_only_their_codes(): void
    {
        $owner = $this->actingAs($this->faculty[1])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertSame([$this->key($this->subjectA, 'X'), $this->key($this->subjectA, 'Y')], array_column($owner->viewData('columns'), 'key'));
        $this->assertCount(count($this->ots), $owner->viewData('rows'));

        $evaluator = $this->actingAs($this->faculty[2])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertSame([$this->key($this->subjectA, 'Y')], array_column($evaluator->viewData('columns'), 'key'));
        $this->assertSame(array_column(array_slice($this->ots, 0, 3), 'pk'), array_keys($evaluator->viewData('rows')));
        // Tutor Name is the evaluator assigned to the OT.
        $this->assertSame([$this->names[2]], $evaluator->viewData('rows')[$this->ots[0]['pk']]['tutors']);
    }

    /** Tester 2026-12-21: only a component's evaluating faculty enter its marks, not the subject's owner. */
    public function test_the_subject_owner_enters_only_the_components_they_evaluate(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $sheet = fn () => $this->actingAs($this->faculty[1])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();

        // Faculty 1 owns subject A and evaluates X, and (as a sub-coordinator) Y.
        $this->assertSame([$x, $y], array_column($sheet()->viewData('columns'), 'key'));

        // Taken off Y as an evaluator: still the subject's owner, but Y is gone and cannot be saved.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Y'])->update(['sub_faculty_names' => null]);
        $this->assertSame([$x], array_column($sheet()->viewData('columns'), 'key'));
        $this->save(1, $this->fill($y, '5'))->assertStatus(422);
        $this->assertFalse(EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Y'])->exists());
    }

    public function test_marks_entry_is_closed_until_the_cc_approves_the_drive(): void
    {
        $this->drive->update(['cc_status' => ExaminationDrive::CC_PENDING]);

        $page = $this->actingAs($this->faculty[1])->get(route('admin.coe.faculty-result-entry.index'))->assertOk();
        $this->assertSame([], $page->viewData('columns'));
        $this->save(1, $this->fill($this->key($this->subjectA, 'X'), '10'))->assertStatus(403);
    }

    public function test_a_component_shows_only_once_its_exam_is_over(): void
    {
        // Z's exam is tomorrow: not in Result Entry, not in Result Compilation.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Z'])
            ->update(['exam_date' => now()->addDay()->toDateString()]);

        $this->approveOne($this->subjectA, 'X');
        $this->approveOne($this->subjectB, 'Z');

        $page = $this->actingAs($this->faculty[3])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $this->assertSame([], $page->viewData('columns'));
        $this->assertNull($this->compilationRow($this->subjectB));
        $this->assertNotNull($this->compilationRow($this->subjectA));

        // The day it ends, it opens.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Z'])
            ->update(['exam_date' => now()->toDateString()]);
        $this->assertNotNull($this->compilationRow($this->subjectB));
    }

    public function test_compilation_says_why_nobody_can_enter_the_marks(): void
    {
        $this->approveOne($this->subjectA, 'X');
        $this->approveOne($this->subjectB, 'Z');
        $this->assertNull($this->compilationRow($this->subjectA)['blocker']);

        DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectB)->delete();
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectB)->update(['faculty_master_pk' => null]);
        $this->assertSame('No faculty mapped to this subject', $this->compilationRow($this->subjectB)['blocker']);

        $this->drive->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        $this->assertSame('Waiting for Course Coordinator approval', $this->compilationRow($this->subjectA)['blocker']);
    }

    public function test_save_validates_and_refuses_cells_that_are_not_yours(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $first = $this->ots[0]['pk'];

        $this->save(1, [$x => [$first => '50.5']])->assertStatus(422)->assertJsonStructure(['errors' => ["{$x}|{$first}"]]);
        $this->save(1, [$x => [$first => '1.234']])->assertStatus(422);
        $this->save(1, [$x => [$first => 'abc']])->assertStatus(422);
        // F2 evaluates Y for the first 3 only; X and the 4th OT are not theirs.
        $this->save(2, [$x => [$first => '10']])->assertStatus(422);
        $this->save(2, [$y => [$this->ots[3]['pk'] => '10']])->assertStatus(422);
        // A subject that is not theirs on the course.
        $this->save(2, [], false, $this->subjectB)->assertStatus(403);

        $this->assertSame(0, EvaluationMark::where('examination_drive_id', $this->drive->id)->count());
    }

    public function test_draft_save_then_approve_locks_the_marks(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        [$first, $second] = [$this->ots[0]['pk'], $this->ots[1]['pk']];

        $this->save(1, [$x => [$first => '40', $second => 'ab']])->assertOk();
        $marks = EvaluationMark::where('examination_drive_id', $this->drive->id)->get()->keyBy('student_master_pk');
        $this->assertSame(40.0, $marks[$first]->marks);
        $this->assertTrue($marks[$second]->is_absent);
        $this->assertNull($marks[$second]->marks);
        $this->assertSame(EvaluationMark::STATUS_DRAFT, $marks[$first]->status);

        // Clearing a draft cell deletes it.
        $this->save(1, [$x => [$first => '']])->assertOk();
        $this->assertFalse(EvaluationMark::where('examination_drive_id', $this->drive->id)->where('student_master_pk', $first)->exists());

        // Approval needs every cell of an OT whose attendance is marked filled (Y's OTs are marked
        // present on Attendance Records, their marks empty), and writes nothing otherwise.
        $this->attendFor($this->fill($y, ''));
        $this->save(1, $this->fill($x, '30'), true)->assertStatus(422);
        $this->assertSame(0, EvaluationMark::where('examination_drive_id', $this->drive->id)->where('status', EvaluationMark::STATUS_APPROVED)->count());
        $this->assertSame(1, EvaluationMark::where('examination_drive_id', $this->drive->id)->count());

        $this->save(1, $this->fill($x, '30') + $this->fill($y, '20'), true)->assertOk();
        $this->assertSame(2 * count($this->ots), EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('status', EvaluationMark::STATUS_APPROVED)->whereNotNull('approved_at')->count());

        // Approved marks are locked: a later save leaves them alone.
        $this->save(1, [$x => [$first => '1']])->assertOk();
        $this->assertSame(30.0, EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['X'])->where('student_master_pk', $first)->value('marks') + 0.0);
    }

    public function test_attendance_comes_from_attendance_records_and_unmarked_ots_take_no_marks(): void
    {
        $x = $this->key($this->subjectA, 'X');
        [$present, $absent, $unmarked] = [$this->ots[0]['pk'], $this->ots[1]['pk'], $this->ots[2]['pk']];
        $post = fn (array $marks, bool $approve = false) => $this->actingAs($this->faculty[1])
            ->postJson(route('admin.coe.faculty-result-entry.save'), [
                'course' => $this->drive->course_master_pk, 'component' => $x, 'marks' => $marks, 'approve' => $approve,
            ]);
        $mark = fn (int $ot) => EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['X'])->where('student_master_pk', $ot)->first();

        // COE marks it on Attendance Records: one Present, one Absent, the third not at all.
        $this->coeAttendance([$x => [$present => 'present', $absent => 'absent']])->assertOk()->assertJson(['saved' => 2]);

        $entries = collect($this->actingAs($this->faculty[1])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk, 'component' => $x]))
            ->assertOk()->assertSee('Not marked')->assertSee('Attendance Records')
            ->assertSee('placeholder="Attendance not marked"', false)->viewData('entries'))->keyBy('student');
        $this->assertSame(['present', 'absent', null], [
            $entries[$present]['attendance'], $entries[$absent]['attendance'], $entries[$unmarked]['attendance'],
        ]);

        // AB only from Attendance Records: refused for a present or not-marked OT.
        $post([$x => [$present => 'AB']])->assertStatus(422)->assertJsonStructure(['errors' => ["{$x}|{$present}"]]);
        $post([$x => [$unmarked => 'AB']])->assertStatus(422)->assertJsonStructure(['errors' => ["{$x}|{$unmarked}"]]);

        // Not marked on Attendance Records: no marks (tester 2026-12-21; was a draft), nothing saved.
        $post([$x => [$unmarked => '12']])->assertStatus(422)->assertJsonStructure(['errors' => ["{$x}|{$unmarked}"]]);
        $this->assertNull($mark($unmarked));

        // Marks typed for an absent OT are saved as AB; any save also gives AB to absent OTs not sent.
        $post([$x => [$absent => '25']])->assertOk();
        $this->assertTrue($mark($absent)->is_absent);
        $this->assertNull($mark($absent)->marks);

        // Approve: the present and absent OTs are locked; the not-marked one is left out.
        $res = $post([$x => [$present => '40']], true)->assertOk()->json();
        $this->assertGreaterThanOrEqual(1, $res['held']);
        $this->assertSame(EvaluationMark::STATUS_APPROVED, $mark($present)->status);
        $this->assertSame(EvaluationMark::STATUS_APPROVED, $mark($absent)->status);
        $this->assertNull($mark($unmarked));

        // Approved marks lock the attendance: COE can no longer change it (nothing is saved).
        $this->coeAttendance([$x => [$absent => 'present', $unmarked => 'present']])
            ->assertStatus(422)->assertJsonStructure(['errors' => ["{$x}|{$absent}"]]);
        $this->assertDatabaseMissing('coe_exam_attendance', ['examination_drive_id' => $this->drive->id, 'student_master_pk' => $unmarked]);

        // Once COE marks the last one, the faculty enters and approves it.
        $this->coeAttendance([$x => [$unmarked => 'present']])->assertOk();
        $post([$x => [$unmarked => '12']], true)->assertOk();
        $this->assertSame(12.0, $mark($unmarked)->marks);
        $this->assertSame(EvaluationMark::STATUS_APPROVED, $mark($unmarked)->status);
    }

    public function test_attendance_records_lists_only_the_ots_given_to_the_components_faculty(): void
    {
        $y = $this->key($this->subjectA, 'Y');
        $x = $this->key($this->subjectA, 'X');
        $this->coeRole();
        $rows = fn () => collect($this->actingAs($this->admin)->get(route('admin.coe.attendance-records.index', [
            'tab' => $this->tab(), 'course' => $this->drive->course_master_pk,
        ]))->assertOk()->viewData('rows'));
        $withRoll = $rows()->where('key', $x)->filter(fn ($r) => trim((string) ($r['roll'] ?? '')) !== '')->take(3)->values();
        if ($withRoll->count() < 3) {
            $this->markTestSkipped('Fewer than three OTs of the fixture course hold a roll number.');
        }

        // Y given to faculty 2 alone, on three roll numbers (no sub-coordinator taking every OT).
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Y'])->update([
                'sub_faculty_names' => null, 'faculty_unique_codes' => null,
                'faculty_codes' => json_encode([$this->names[2] => $withRoll->pluck('roll')->all()]),
            ]);
        $sheet = $rows();

        $this->assertEqualsCanonicalizing($withRoll->pluck('student')->map(fn ($s) => (int) $s)->all(),
            $sheet->where('key', $y)->pluck('student')->map(fn ($s) => (int) $s)->all());
        // X's faculty was given no codes: every OT.
        $this->assertCount(count(array_unique(array_column($this->ots, 'pk'))), $sheet->where('key', $x));
        // An OT not given to Y's faculty cannot be marked on Y.
        $other = $sheet->where('key', $x)->pluck('student')->map(fn ($s) => (int) $s)
            ->diff($withRoll->pluck('student')->map(fn ($s) => (int) $s))->first();
        $this->coeAttendance([$y => [$other => 'present']])->assertStatus(422);
        $this->coeAttendance([$y => [(int) $withRoll[0]['student'] => 'present']])->assertOk()->assertJson(['saved' => 1]);
    }

    public function test_attendance_records_filters_answer_as_json_without_a_page_reload(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $this->coeRole();
        $json = $this->actingAs($this->admin)->getJson(route('admin.coe.attendance-records.index', [
            'tab' => $this->tab(), 'course' => $this->drive->course_master_pk, 'drive' => $this->drive->id, 'component' => $x,
        ]))->assertOk()->assertJsonStructure(['html', 'options' => ['course', 'drive', 'subject', 'component'], 'selected', 'editable', 'notMarked', 'title']);

        $this->assertSame([(string) $this->drive->course_master_pk, (string) $this->drive->id, $x],
            [$json->json('selected.course'), $json->json('selected.drive'), $json->json('selected.component')]);
        // Options are [value, label] pairs, the course's drives among them.
        $this->assertContains((string) $this->drive->id, array_column($json->json('options.drive'), 0));
        // One <tr> per OT of the paper, each with its paper + OT radio name.
        $this->assertSame(count(array_unique(array_column($this->ots, 'pk'))), substr_count($json->json('html'), '<tr '));
        $this->assertStringContainsString('name="a'.$x.'-'.$this->ots[0]['pk'].'"', $json->json('html'));
        $this->assertSame(substr_count($json->json('html'), '<tr '), $json->json('notMarked'));
    }

    public function test_coe_marks_attendance_on_attendance_records(): void
    {
        $x = $this->key($this->subjectA, 'X');
        [$a, $b] = [$this->ots[0]['pk'], $this->ots[1]['pk']];
        $this->coeRole();
        $page = fn (array $q = []) => $this->actingAs($this->admin)
            ->get(route('admin.coe.attendance-records.index', ['tab' => $this->tab()] + $q))->assertOk();

        // Every OT of every paper of the drive, one row each, none marked yet.
        $rows = collect($page(['course' => $this->drive->course_master_pk])->viewData('rows'))->where('key', $x);
        $this->assertCount(count($this->ots), $rows);
        $this->assertNull($rows->firstWhere('student', $a)['status']);
        $this->assertFalse($rows->firstWhere('student', $a)['locked']);

        // Saved with remarks, then changed; only what is sent changes.
        $this->coeAttendance([$x => [$a => 'present', $b => 'absent']], [$x => [$b => 'Medical certificate']])->assertOk()->assertJson(['saved' => 2]);
        $this->coeAttendance([$x => [$a => 'absent']])->assertOk()->assertJson(['saved' => 1]);
        $this->coeAttendance([$x => [$a => 'absent']])->assertOk()->assertJson(['saved' => 0]);
        $rows = collect($page(['course' => $this->drive->course_master_pk, 'component' => $x])->viewData('rows'))->keyBy('student');
        $this->assertSame(['absent', 'absent', 'Medical certificate'], [$rows[$a]['status'], $rows[$b]['status'], $rows[$b]['remarks']]);
        // Result Entry shows COE's attendance remarks (read-only, tester 2026-12-21).
        $entries = collect($this->actingAs($this->faculty[1])->get(route('admin.coe.faculty-result-entry.index', [
            'course' => $this->drive->course_master_pk, 'component' => $x,
        ]))->assertOk()->assertSee('Attendance Remarks')->viewData('entries'))->keyBy('student');
        $this->assertSame(['', 'Medical certificate'], [$entries[$a]['attendance_remarks'], $entries[$b]['attendance_remarks']]);

        // Remarks alone, a value other than Present / Absent, or an OT not on the paper: nothing saved.
        $this->coeAttendance([], [$x => [$this->ots[2]['pk'] => 'late']])->assertStatus(422);
        $this->coeAttendance([$x => [$this->ots[2]['pk'] => 'late']])->assertStatus(422);
        $this->coeAttendance([$x => [999999999 => 'present']])->assertStatus(422);
        $this->assertDatabaseMissing('coe_exam_attendance', ['examination_drive_id' => $this->drive->id, 'student_master_pk' => $this->ots[2]['pk']]);

        // A paper whose exam day has not come is not listed, and cannot be saved.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('component_master_pk', $this->components['Z'])->update(['exam_date' => now()->addDays(3)->toDateString()]);
        $z = $this->key($this->subjectB, 'Z');
        $this->assertNotContains($z, collect($page(['course' => $this->drive->course_master_pk])->viewData('rows'))->pluck('key')->unique());
        $this->coeAttendance([$z => [$a => 'present']])->assertStatus(422);

        // Examination Drive filter: the course's drives are offered; picking one keeps only its papers.
        $view = $page(['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id]);
        $this->assertArrayHasKey((int) $this->drive->id, $view->viewData('drives'));
        $this->assertSame((int) $this->drive->id, $view->viewData('driveId'));
        $this->assertSame([(int) $this->drive->id], collect($view->viewData('columns'))->pluck('drive_id')->map(fn ($d) => (int) $d)->unique()->values()->all());
        $this->actingAs($this->admin)->postJson(route('admin.coe.attendance-records.save'), [
            'tab' => $this->tab(), 'course' => $this->drive->course_master_pk, 'drive' => 999999999, 'status' => [$x => [$a => 'present']],
        ])->assertStatus(422);

        // Only holders of coe_attendance_records (a faculty without it is refused).
        $this->actingAs($this->faculty[1])->get(route('admin.coe.attendance-records.index'))->assertForbidden();
    }

    /** COE's Save Attendance Details on Attendance Records (the course's tab and course). */
    private function coeAttendance(array $status, array $remarks = [])
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.attendance-records.save'), [
            'tab' => $this->tab(), 'course' => $this->drive->course_master_pk, 'status' => $status, 'remarks' => $remarks,
        ]);
    }

    /** The fixture course's tab on Attendance Records. */
    private function tab(): string
    {
        return \App\Models\CourseMaster::activeRunning()->where('pk', $this->drive->course_master_pk)->exists() ? 'active' : 'archived';
    }

    private function coeRole(): void
    {
        Permission::firstOrCreate(['name' => 'coe_attendance_records', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_approving_marks_notifies_each_ot_with_a_login(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $absent = $this->ots[0]['pk'];
        $since = now()->subSecond();
        // The OT's bell (module COE), not the COE users' one of the same type.
        $sent = fn () => DB::table('notifications')->where('type', \App\Services\COE\ResultMarksService::MARKS_GIVEN_TYPE)
            ->where('module_name', 'COE')->where('created_at', '>=', $since)->pluck('receiver_user_id')->map(fn ($id) => (int) $id)->all();

        // A draft is not announced.
        $this->save(1, [$x => [$absent => 'ab']])->assertOk();
        $this->assertSame([], $sent());

        $this->save(1, [$x => [$absent => 'ab'] + $this->fill($x, '30')[$x]] + $this->fill($y, '20'), true)->assertOk();
        $approved = EvaluationMark::where('examination_drive_id', $this->drive->id)
            ->where('status', EvaluationMark::STATUS_APPROVED)->where('is_absent', false)
            ->pluck('student_master_pk')->map(fn ($pk) => (int) $pk)->all();
        $withLogin = DB::table('user_credentials')->where('user_category', 'S')->whereIn('user_id', $approved)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($withLogin === []) {
            $this->markTestSkipped('No OT of the fixture has a login.');
        }

        // One bell per approved (present) mark of an OT with a login; none for the absent paper.
        $expected = [];
        foreach (EvaluationMark::where('examination_drive_id', $this->drive->id)->where('status', EvaluationMark::STATUS_APPROVED)
            ->where('is_absent', false)->whereIn('student_master_pk', $withLogin)->get() as $m) {
            $expected[] = (int) $m->student_master_pk;
        }
        $this->assertEqualsCanonicalizing($expected, $sent());
    }

    public function test_compilation_counts_average_and_participant_lists(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $n = count($this->ots);

        // Every subject of the drive is listed before any mark is in; a draft is not an evaluation.
        $row = $this->compilationRow($this->subjectA);
        $this->assertSame([0, $n, 80.0, null], [$row['approved'], $row['pending'], $row['max'], $row['average']]);
        $this->save(1, [$x => [$this->ots[0]['pk'] => '10']])->assertOk();
        $this->assertSame(0, $this->compilationRow($this->subjectA)['approved']);

        // F2 approves Y for their 3: nobody fully evaluated yet (X is a draft).
        $three = array_slice($this->ots, 0, 3);
        $this->save(2, $this->fill($y, '15', $three), true)->assertOk();
        $row = $this->compilationRow($this->subjectA);
        $this->assertSame([0, $n, 80.0, null], [$row['approved'], $row['pending'], $row['max'], $row['average']]);

        // Only approved marks are shown: the first OT's draft X (10) is blank and not in the total.
        $pending = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectA, 'status' => 'pending',
        ]))->assertOk();
        $first = $pending->viewData('rows')[0];
        $this->assertSame([null, 15.0], [$first['marks'][$x], $first['subjects'][$this->subjectA]]);

        // F1 owns subject A, so approving needs Y for the other OTs too; F2's 3 are locked.
        $this->save(1, $this->fill($x, '25'), true)->assertStatus(422);
        $this->save(1, $this->fill($x, '25') + $this->fill($y, '5', array_slice($this->ots, 3)), true)->assertOk();
        $row = $this->compilationRow($this->subjectA);
        $this->assertSame([$n, 0], [$row['approved'], $row['pending']]);
        // First 3: 25 + 15 = 40 each; the rest: 25 + 5 = 30 each.
        $this->assertSame(round((3 * 40 + ($n - 3) * 30) / $n / 80 * 100, 1), $row['average']);

        // Subject B: nothing approved yet, still listed with everyone pending.
        $this->assertSame([0, $n], [$this->compilationRow($this->subjectB)['approved'], $this->compilationRow($this->subjectB)['pending']]);

        $evaluated = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectA, 'status' => 'evaluated',
        ]))->assertOk();
        $this->assertCount($n, $evaluated->viewData('rows'));
        $this->assertSame(40.0, $evaluated->viewData('rows')[0]['subjects'][$this->subjectA]);
        $this->assertSame(30.0, $evaluated->viewData('rows')[3]['subjects'][$this->subjectA]);

        $pendingWholeCourse = $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'status' => 'pending',
        ]))->assertOk();
        // Subject B has no approved marks, so everyone is still pending on the course.
        $this->assertCount($n, $pendingWholeCourse->viewData('rows'));

        // A row opens its own drive only (?drive=).
        $this->actingAs($this->admin)->get(route('admin.coe.result-compilation.participants', [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectA, 'status' => 'evaluated', 'drive' => $this->drive->id,
        ]))->assertOk()->assertViewHas('drive', (int) $this->drive->id);
    }

    public function test_notify_for_pending_reaches_the_responsible_faculty(): void
    {
        $before = DB::table('notifications')->where('type', 'coe_result_entry')->count();

        $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectB,
        ])->assertOk();

        $sent = DB::table('notifications')->where('type', 'coe_result_entry')->orderByDesc('pk')
            ->limit(DB::table('notifications')->where('type', 'coe_result_entry')->count() - $before)
            ->pluck('receiver_user_id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([(int) $this->faculty[3]->user_id], $sent, 'Only subject B\'s faculty');

        // Everything approved on subject B -> nothing pending to notify.
        $this->save(3, $this->fill($this->key($this->subjectB, 'Z'), '18'), true)->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectB,
        ])->assertStatus(422);
    }

    public function test_notify_for_pending_tells_each_faculty_their_pending_ots(): void
    {
        $z = $this->key($this->subjectB, 'Z');
        $ots = array_values(array_unique(array_column($this->ots, 'pk')));
        // A draft still counts as pending (only Approve clears it).
        $this->save(3, [$z => [$ots[0] => '18']])->assertOk();
        $since = now()->subSecond();

        $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectB,
        ])->assertOk();

        $bell = DB::table('notifications')->where('type', 'coe_result_entry')->where('created_at', '>=', $since)
            ->where('receiver_user_id', $this->faculty[3]->user_id)->first();
        $this->assertNotNull($bell);
        // One paper: the bell is about that component and opens its sheet.
        $map = DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectB)->value('id');
        $this->assertSame(\App\Services\COE\ResultMarksService::PENDING_MODULE, $bell->module_name);
        $this->assertSame((int) $map, (int) $bell->reference_pk);
        $this->assertStringContainsString('marks are pending for '.count($ots).' OTs', $bell->message);
        $this->assertStringContainsString('ZZ Result Mgmt Test', $bell->message);
        $url = app(\App\Services\NotificationService::class)->getRedirectUrl((int) $bell->pk);
        $this->assertStringContainsString('component='.urlencode($z), $url);
    }

    public function test_notify_for_pending_says_why_nothing_can_be_sent(): void
    {
        $notify = fn () => $this->actingAs($this->admin)->postJson(route('admin.coe.result-compilation.notify'), [
            'course' => $this->drive->course_master_pk, 'subject' => $this->subjectB,
        ]);

        // A paper not held yet: no reminder, and the reply says when it is.
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectB)->update(['exam_date' => now()->addDays(3)->toDateString()]);
        $notify()->assertStatus(422)->assertJsonFragment(['message' => 'No faculty can be reminded yet. '
            .collect($notify()->json('reasons'))->implode(' ')])
            ->assertJsonPath('reasons.0', fn ($r) => str_contains($r, 'the exam is not over yet (exam on '.now()->addDays(3)->format('d/m/Y').')'));

        // A drive still waiting at the CC: named as such.
        $this->drive->update(['cc_status' => ExaminationDrive::CC_PENDING]);
        $notify()->assertStatus(422)
            ->assertJsonPath('reasons.0', 'ZZ Result Mgmt Test: waiting for Course Coordinator approval; marks entry opens once it is approved.');
    }

    public function test_approving_marks_notifies_coe(): void
    {
        $coe = \App\Models\User::role('COE')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($coe === []) {
            $this->markTestSkipped('No user holds the COE role.');
        }
        $since = now()->subSecond();
        $z = $this->key($this->subjectB, 'Z');

        $this->save(3, $this->fill($z, '18'))->assertOk();
        $bells = fn () => DB::table('notifications')->where('type', \App\Services\COE\ResultMarksService::MARKS_GIVEN_TYPE)
            ->where('module_name', \App\Services\COE\ResultMarksService::COE_APPROVED_PAPER_MODULE)->where('created_at', '>=', $since);
        $this->assertSame(0, $bells()->count(), 'A draft is not announced');

        $this->save(3, $this->fill($z, '18'), true)->assertOk();
        $coe = array_values(array_diff($coe, [(int) $this->faculty[3]->user_id]));
        $this->assertEqualsCanonicalizing($coe, $bells()->pluck('receiver_user_id')->map(fn ($id) => (int) $id)->all());
        // $this->ots lists an OT once per subject code: count the OTs.
        $this->assertStringContainsString(count(array_unique(array_column($this->ots, 'pk'))).' OTs', (string) $bells()->value('message'));

        // Clicking it lands on Result Compilation filtered on that course, subject, component and faculty.
        $url = app(\App\Services\NotificationService::class)->getRedirectUrl((int) $bells()->value('pk'));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        [$driveId, $subjectPk, $componentPk] = array_map('intval', explode(':', $z));
        $this->assertSame([$driveId, $subjectPk, $componentPk], [(int) $q['drive'], (int) $q['subject'], (int) $q['component']]);
        $preset = $this->actingAs($this->admin)->get($url)->assertOk()->viewData('preset');
        $row = collect($this->actingAs($this->admin)->get(route('admin.coe.result-compilation.index'))->viewData('rows'))
            ->first(fn ($r) => $r['drive_id'] === $driveId && $r['subject_pk'] === $subjectPk);
        $this->assertSame($row['course'], $preset['course']);
        $this->assertSame($row['subject'], $preset['subject']);
        $this->assertSame($driveId, $preset['drive']);
        $this->assertContains($preset['component'], $row['components']);
        $name = trim((string) DB::table('faculty_master')->where('employee_master_pk', $this->faculty[3]->user_id)->value('full_name'));
        $this->assertSame($name !== '' && in_array($name, $row['given_by'], true) ? $name : null, $preset['faculty']);
    }

    public function test_sheet_lists_one_row_per_ot_and_component_split_into_pending_and_completed(): void
    {
        $y = $this->key($this->subjectA, 'Y');
        $three = array_slice($this->ots, 0, 3);
        $page = fn () => $this->actingAs($this->faculty[2])
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $this->drive->course_master_pk]))->assertOk();

        $entries = $page()->viewData('entries');
        $this->assertSame(array_column($three, 'code'), array_column($entries, 'code'));
        // Every Component filter option names its drive, also a component held once (tester 2026-12-04).
        $components = $page()->viewData('components');
        $this->assertNotEmpty($components);
        foreach ($components as $label) {
            $this->assertStringContainsString(' · ', $label);
        }
        $this->assertStringEndsWith(' · '.$this->drive->drive_name, $components[$y]);
        $this->assertSame([$y], array_values(array_unique(array_column($entries, 'key'))));
        $this->assertSame([3, 0], [$page()->viewData('pendingCount'), $page()->viewData('completedCount')]);

        $this->save(2, $this->fill($y, '15', $three), true)->assertOk();
        $this->assertSame([0, 3], [$page()->viewData('pendingCount'), $page()->viewData('completedCount')]);
        $this->actingAs($this->faculty[2])->get(route('admin.coe.faculty-result-entry.index', [
            'course' => $this->drive->course_master_pk, 'tab' => 'completed',
        ]))->assertOk()->assertSee('Completed: 3')->assertSee('Evaluation &amp; Marks Entry', false);
    }

    /** 2026-12-28: the component's Topic (typed at drive setup) shows wherever its marks do. */
    public function test_the_components_topic_shows_on_the_result_screens(): void
    {
        DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)
            ->where('subject_master_pk', $this->subjectA)->update(['topic' => 'ZZ Land & Reforms']);
        $course = $this->drive->course_master_pk;
        $html = 'ZZ Land &amp; Reforms';
        $this->coeRole();
        $x = $this->key($this->subjectA, 'X');

        $this->actingAs($this->faculty[1])->get(route('admin.coe.faculty-result-entry.index', ['course' => $course, 'component' => $x]))
            ->assertOk()->assertSee('<td>'.$html.'</td>', false);
        $this->actingAs($this->admin)->get(route('admin.coe.attendance-records.index', ['tab' => $this->tab(), 'course' => $course, 'component' => $x]))
            ->assertOk()->assertSee('<td>'.$html.'</td>', false);
        // Moderation lists a component once it has marks.
        $this->attendFor([$x => [$this->ots[0]['pk'] => '10']]);
        $this->save(1, [$x => [$this->ots[0]['pk'] => '10']])->assertOk();
        $this->actingAs($this->admin)->get(route('admin.coe.marks-moderation.index'))->assertOk()->assertSee($html, false);
        $this->assertContains('ZZ Land & Reforms', array_map(fn ($t) => last(explode(': ', $t)), $this->compilationRow($this->subjectA)['topics']));
        $this->get(route('admin.coe.result-compilation.index'))->assertOk()->assertSee($html, false);
        $this->get(route('admin.coe.result-compilation.participants', ['course' => $course, 'subject' => $this->subjectA, 'status' => 'pending']))
            ->assertOk()->assertSee('Topic: '.$html, false);
        $this->get(route('admin.coe.merit-ranking.index', ['course' => $course, 'drive' => $this->drive->id]))
            ->assertOk()->assertSee('Topic: '.$html, false);
    }

    public function test_result_entry_has_an_examination_drive_filter(): void
    {
        $id = (int) $this->drive->id;
        $view = $this->actingAs($this->faculty[1])->get(route('admin.coe.faculty-result-entry.index', [
            'course' => $this->drive->course_master_pk, 'drive' => $id,
        ]))->assertOk();
        $this->assertArrayHasKey($id, $view->viewData('drives'));
        $this->assertSame($id, $view->viewData('driveId'));
        $this->assertSame([$id], collect($view->viewData('columns'))->pluck('drive_id')->map(fn ($d) => (int) $d)->unique()->values()->all());
        // Exam Date column and its filter (tester 2026-12-21).
        $view->assertSee('<th scope="col">Exam Date</th>', false)->assertSee('id="rreFilterExamDate"', false);
        $day = collect($view->viewData('entries'))->pluck('exam_day')->filter()->first();
        if ($day) {
            $view->assertSee('data-exam-date="'.$day.'"', false)->assertSee(\Carbon\Carbon::parse($day)->format('d/m/Y'));
        }
        // Filters swap #rrePage in place (no page reload, tester 2026-12-21): the sheet and its
        // config (the filters the script saves with) are in it.
        $view->assertSee('<div id="rrePage">', false)->assertSee('id="rreConfig"', false);
        preg_match('#<script type="application/json" id="rreConfig">(.*?)</script>#s', $view->getContent(), $m);
        $config = json_decode($m[1] ?? 'null', true);
        $this->assertSame(['course' => (int) $this->drive->course_master_pk, 'drive' => $id], $config['filters'] ?? null);
        $this->assertSame('pending', $config['tab'] ?? null);

        // A drive not on the faculty's sheet: listed as All, and Save refuses it.
        $this->assertNull($this->actingAs($this->faculty[1])->get(route('admin.coe.faculty-result-entry.index', [
            'course' => $this->drive->course_master_pk, 'drive' => 999999999,
        ]))->viewData('driveId'));
        $this->actingAs($this->faculty[1])->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk, 'drive' => 999999999, 'marks' => [],
        ])->assertForbidden();
    }

    public function test_the_sheet_shows_what_generate_unique_code_chose_for_the_faculty(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('coe_participant_code_display')) {
            $this->markTestSkipped('Needs migration 2026_12_03_000001_create_coe_participant_code_display_table.');
        }
        $course = (int) $this->drive->course_master_pk;
        $page = fn () => $this->actingAs($this->admin)
            ->get(route('admin.coe.faculty-result-entry.index', ['course' => $course, 'subject' => $this->subjectA]))->assertOk();

        // Every OT of the fixture gets a subject-A code (the cohort's codes may be another subject's).
        $batch = (int) $this->drive->academic_session;
        foreach (array_values(array_unique(array_column($this->ots, 'pk'))) as $i => $pk) {
            DB::table('coe_participant_codes')->updateOrInsert(
                ['course_master_pk' => $course, 'batch' => $batch, 'subject_master_pk' => $this->subjectA, 'student_master_pk' => $pk],
                ['unique_code' => 'ZZD'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'status' => 1]
            );
        }

        // Nothing chosen: no extra columns.
        DB::table('coe_participant_code_display')->where('course_master_pk', $course)->delete();
        $this->assertSame([], $page()->viewData('displayColumns'));

        // OT Code + User Name ticked for subject A on the drive's batch.
        DB::table('coe_participant_code_display')->insert([
            'course_master_pk' => $course, 'batch' => (int) $this->drive->academic_session,
            'subject_master_pk' => $this->subjectA,
            'show_ot_code' => 1, 'show_roll_number' => 0, 'show_ot_name' => 0, 'show_user_name' => 1,
        ]);
        $response = $page();
        $this->assertSame(['ot_code' => 'OT Code', 'user_name' => 'User Name'], $response->viewData('displayColumns'));
        $response->assertSee('<th scope="col">OT Code</th>', false)->assertDontSee('<th scope="col">Roll Number</th>', false);

        $checked = 0;
        foreach ($response->viewData('entries') as $e) {
            $hasCode = DB::table('coe_participant_codes')->where([
                'course_master_pk' => $course, 'subject_master_pk' => $this->subjectA,
                'student_master_pk' => $e['student'], 'batch' => (int) $this->drive->academic_session,
            ])->exists();
            if (! $hasCode) {
                $this->assertSame([], $e['display']);
                continue;
            }
            $this->assertSame(['ot_code', 'user_name'], array_keys($e['display']));
            $this->assertSame(
                trim((string) DB::table('student_master')->where('pk', $e['student'])->value('generated_OT_code')),
                $e['display']['ot_code']
            );
            $checked++;
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_remarks_are_saved_only_once_the_column_exists(): void
    {
        $y = $this->key($this->subjectA, 'Y');
        $first = $this->ots[0]['pk'];

        $this->actingAs($this->faculty[2])->postJson(route('admin.coe.faculty-result-entry.save'), [
            'course' => $this->drive->course_master_pk,
            'marks' => [$y => [$first => '12']],
            'remarks' => [$y => [$first => 'Strong analytical response']],
        ])->assertOk();

        $mark = EvaluationMark::where('examination_drive_id', $this->drive->id)->where('student_master_pk', $first)->firstOrFail();
        $this->assertSame(12.0, $mark->marks);
        if (\App\Services\COE\ResultMarksService::remarksEnabled()) {
            $this->assertSame('Strong analytical response', $mark->remarks);
        } else {
            $this->assertNull($mark->remarks);
        }
    }

    public function test_template_is_the_pending_table_and_import_saves_drafts_all_or_nothing(): void
    {
        $course = ['course' => $this->drive->course_master_pk];
        $entries = $this->actingAs($this->faculty[2])
            ->get(route('admin.coe.faculty-result-entry.index', $course))->assertOk()->viewData('entries');
        [$a, $b, $c] = array_map(fn ($e) => [$e['code'], $e['course'], $e['subject'].' — '.$e['component']], $entries);
        $csv = fn (array $rows) => \Illuminate\Http\UploadedFile::fake()->createWithContent('marks.csv',
            "OT Unique Code,Course,Subject / Component,Attendance,Marks / 30\n"
            .implode("\n", array_map(fn ($r) => implode(',', array_map(fn ($v) => '"'.$v.'"', $r)), $rows))."\n");
        $import = fn (array $rows) => $this->actingAs($this->faculty[2])
            ->post(route('admin.coe.faculty-result-entry.import'), $course + ['file' => $csv($rows)], ['Accept' => 'application/json']);

        // The template is the table on screen: same columns, every pending row.
        $download = $this->actingAs($this->faculty[2])
            ->get(route('admin.coe.faculty-result-entry.template', $course))->assertOk()->assertDownload();
        $sheet = \Maatwebsite\Excel\Facades\Excel::toArray(new class {}, $download->baseResponse->getFile()->getPathname(), null, \Maatwebsite\Excel\Excel::XLSX)[0];
        $this->assertSame(['OT Unique Code', 'Course', 'Subject / Component', 'Topic', 'Attendance', 'Marks / 30'], array_slice($sheet[0], 0, 6));
        $this->assertSame(array_column($entries, 'code'), array_column(array_slice($sheet, 1), 0));

        // A row that is not on the sheet: the whole file is refused.
        $import([[...$a, 'Present', 20], [$this->ots[3]['code'], $a[1], $a[2], 'Present', 20]])
            ->assertStatus(422)->assertJsonStructure(['failures']);
        // Over the max: refused by the same rules as the sheet, reported by row.
        $import([[...$a, 'Present', 31]])->assertStatus(422)
            ->assertJsonFragment(['failures' => ['Row 2: Enter marks from 0 to 30 (up to 2 decimals), or AB for absent.']]);
        $this->assertSame(0, EvaluationMark::where('examination_drive_id', $this->drive->id)->count());

        // Attendance comes from Attendance Records, not the file: the second OT is absent there,
        // so it gets AB though the file says Present.
        [$pa, $pb, $pc] = array_column($entries, 'student');
        $this->attendOne($entries[0]['key'], $pa, '1');
        $this->attendOne($entries[1]['key'], $pb, '3');
        $import([[...$a, 'Present', 20], [...$b, 'Present', ''], [...$c, 'Absent', '']])->assertOk();
        $marks = EvaluationMark::where('examination_drive_id', $this->drive->id)->get()->keyBy('student_master_pk');
        $this->assertSame([20.0, true, false], [$marks[$pa]->marks, $marks[$pb]->is_absent, isset($marks[$pc])]);
        $this->assertSame(EvaluationMark::STATUS_DRAFT, $marks[$pa]->status);
    }

    public function test_merit_ranks_fully_evaluated_ots_with_shared_ranks_and_service_pass_marks(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $z = $this->key($this->subjectB, 'Z');
        [$o0, $o1, $o2] = array_column(array_slice($this->ots, 0, 3), 'pk');
        // Pass needs Grand Total >= 20 on every OT's service.
        $services = DB::table('student_master')->whereIn('pk', array_column($this->ots, 'pk'))
            ->whereNotNull('service_master_pk')->distinct()->pluck('service_master_pk');
        foreach ($services as $service) {
            DB::table('service_passing_marks_master')->updateOrInsert(
                ['service_master_pk' => $service], ['passing_marks' => 20, 'active_inactive' => 1]);
        }
        $merit = fn () => $this->actingAs($this->admin)
            ->get(route('admin.coe.merit-ranking.index', ['course' => $this->drive->course_master_pk]))->assertOk();

        $this->save(1, [$x => [$o0 => '40', $o1 => '40'] + $this->fill($x, '10')[$x]] + $this->fill($y, '5'), true)->assertOk();
        // Subject B is not evaluated yet: nobody is ranked.
        $this->assertSame([], $merit()->viewData('rows'));
        $this->assertSame(count($this->ots), $merit()->viewData('pending'));

        $this->save(3, [$z => [$o2 => 'AB'] + $this->fill($z, '10')[$z]], true)->assertOk();
        // Every mark approved, none moderated yet: everybody is ranked already (moderation not waited for).
        $this->assertCount(count($this->ots), $merit()->viewData('rows'));
        $this->assertSame(0, $merit()->viewData('pending'));

        $this->moderateAll();
        $page = $merit();
        $rows = collect($page->viewData('rows'))->keyBy('student');
        $this->assertSame(0, $page->viewData('pending'));
        $this->assertCount(count($this->ots), $rows);

        // Only the subjects the drive holds are columns, each with its drive max; Total (A) is theirs.
        $subjects = $page->viewData('subjects');
        $this->assertCount(2, $subjects);
        $this->assertSame([], array_filter($subjects, fn ($s) => $s['columns'] === []));
        $this->assertSame(100.0, array_sum(array_column($subjects, 'max')));
        $this->assertSame(100.0, $page->viewData('maxA'));
        $this->assertSame($page->viewData('maxA') + $page->viewData('maxB'), $page->viewData('max'));
        $this->assertSame(\App\Services\COE\CourseParticipants::plainName($this->drive->drive_name) ?: 'Examination Drive #'.$this->drive->id, $rows[$o0]['drive']);
        // No Director Assessment drive: no Part B column, Grand Total = Total (A); no ICT / Hindi subject: no column.
        $this->assertSame([false, 0.0, 100.0], [$page->viewData('hasDirector'), $page->viewData('maxB'), $page->viewData('max')]);
        $page->assertDontSee('Director Assessment');
        $this->assertSame([], $page->viewData('qualifying'));
        $this->assertSame([55.0, null, ['ICT' => null, 'Hindi' => null]], [$rows[$o0]['total_a'], $rows[$o0]['director'], $rows[$o0]['qualifying']]);
        $this->assertCount(count($subjects), $rows[$o0]['subjects']);

        // 40 + 5 + 10 = 55 twice: both rank 1, the next is 3.
        $this->assertSame([1, 55.0, 'Pass'], [$rows[$o0]['rank'], $rows[$o0]['grand'], $rows[$o0]['result']]);
        $this->assertSame([1, 55.0, 'Pass'], [$rows[$o1]['rank'], $rows[$o1]['grand'], $rows[$o1]['result']]);
        // Absent on Z counts 0: 10 + 5 = 15, under the service's 20.
        $this->assertSame([15.0, 'Fail'], [$rows[$o2]['grand'], $rows[$o2]['result']]);
        if (count($this->ots) > 3) {
            $this->assertSame([3, 25.0, 'Pass'], [$rows[$this->ots[3]['pk']]['rank'], $rows[$this->ots[3]['pk']]['grand'], $rows[$this->ots[3]['pk']]['result']]);
        }
        $this->assertSame(count($this->ots), $rows[$o2]['rank']);
    }

    public function test_merit_splits_director_assessment_and_qualifying_papers_out_of_total_a(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $z = $this->key($this->subjectB, 'Z');
        [$o0] = array_column($this->ots, 'pk');
        // Subject B is ICT: shown on its own, not added up.
        DB::table('subject_master')->where('pk', $this->subjectB)->update(['sub_short_name' => 'ICT']);

        $this->save(1, [$x => [$o0 => '40'] + $this->fill($x, '10')[$x]] + $this->fill($y, '5'), true)->assertOk();
        $this->save(3, $this->fill($z, '12'), true)->assertOk();
        $this->moderateAll();

        $merit = fn () => $this->actingAs($this->admin)
            ->get(route('admin.coe.merit-ranking.index', ['course' => $this->drive->course_master_pk]))->assertOk();
        $row = collect($merit()->viewData('rows'))->keyBy('student')[$o0];
        $this->assertSame([45.0, null, 45.0, 12.0], [$row['total_a'], $row['director'], $row['grand'], $row['qualifying']['ICT']]);
        $this->assertSame(20.0, $merit()->viewData('qualifying')['ICT']);

        // The same drive as a Director Assessment: everything is B.
        $type = DB::table('examination_type_master')->insertGetId(['exam_type_name' => 'Director Assessment', 'active_inactive' => 1], 'pk');
        $this->drive->update(['examination_type_master_pk' => $type]);
        $page = $merit();
        $row = collect($page->viewData('rows'))->keyBy('student')[$o0];
        $this->assertSame([0.0, 57.0, 57.0], [$row['total_a'], $row['director'], $row['grand']]);
        $this->assertSame(100.0, $page->viewData('maxB'));
    }

    public function test_merit_all_courses_ranks_each_course_within_itself(): void
    {
        $x = $this->key($this->subjectA, 'X');
        $y = $this->key($this->subjectA, 'Y');
        $z = $this->key($this->subjectB, 'Z');
        $this->save(1, $this->fill($x, '10') + $this->fill($y, '5'), true)->assertOk();
        $this->save(3, $this->fill($z, '10'), true)->assertOk();
        $this->moderateAll();

        // Opened from the menu: the first course. "All" (course= empty) lists every course.
        $this->assertNotNull($this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index'))->assertOk()->viewData('coursePk'));
        $page = $this->actingAs($this->admin)->get(route('admin.coe.merit-ranking.index', ['course' => '']))->assertOk()->assertSee('>All</option>', false);
        $this->assertNull($page->viewData('coursePk'));
        $mine = collect($page->viewData('rows'))->where('student', $this->ots[0]['pk'])->first();
        // Everyone on the test drive has 25: all share rank 1 within their course.
        $this->assertSame([1, 25.0], [$mine['rank'], $mine['grand']]);
    }

    public function test_faculty_without_the_permission_is_refused(): void
    {
        // Off every role (the Faculty role holds it too); rolled back with the test.
        DB::table('role_has_permissions')
            ->where('permission_id', Permission::findByName('coe_faculty_result_entry', 'web')->id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->faculty[1]->fresh())->get(route('admin.coe.faculty-result-entry.index'))->assertForbidden();
    }
}
