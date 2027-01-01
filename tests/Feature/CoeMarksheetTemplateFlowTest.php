<?php

namespace Tests\Feature;

use App\Models\COE\Marksheet;
use App\Models\ExaminationDrive;
use App\Models\User;
use App\Services\COE\MarksheetService;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Marksheet templates (2026-12-08): the course name picks the printed layout, FC / Phase-I /
 * Phase-II as the LBSNAA marksheets, every other course the dummy (general) one. On FC /
 * Phase-I / Phase-II the course's Director Assessment drive goes on its subject drive's marksheet.
 *
 * Fixture: a course with roll numbers, renamed in the transaction; a subject drive (A: X 50 +
 * Y 30, B: Z 20) and a Director Assessment drive (A: W 50, plus the system's Director row /100),
 * every mark approved straight in coe_evaluation_marks.
 */
class CoeMarksheetTemplateFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $course;

    private ExaminationDrive $drive;

    private ExaminationDrive $director;

    /** @var int[] */
    private array $ots = [];

    public function test_the_course_name_picks_the_template(): void
    {
        $cases = [
            '100th Foundation Course' => 'fc',
            'FC-100 2025' => 'fc',
            'IAS Professional Course Phase-I 2025 Batch' => 'phase1',
            'Phase-I 2025' => 'phase1',
            'Phase-II 2023' => 'phase2',
            'Phase-II-2024' => 'phase2',
            'Phase-III 2025' => 'dummy',
            '24th Mid-Career Programme Phase-III 2026' => 'dummy',
            'Phase-IV 2025 II' => 'dummy',
            '17th Round of MCTP PHase V' => 'dummy',
            'In Service Training Programme on Municipal Governance for Administrators' => 'dummy',
        ];
        foreach ($cases as $name => $template) {
            $this->assertSame($template, MarksheetService::templateFor($name), $name);
        }
        $this->assertSame('fc', MarksheetService::templateFor('Some course', 'FC100'));
        // The full name decides over the short name.
        $this->assertSame('fc', MarksheetService::templateFor('101st Foundation Course', 'TEST-PHASE-III'));
        $this->assertSame('admin.coe.marksheet.templates.dummy', MarksheetService::templateView([]));

        // The 2024 / 2025 marksheets are Compared By an Assistant.
        $this->assertSame('AAO', MarksheetService::signatoryOf('Assistant'));
        $this->assertSame('Controller of Examinations', MarksheetService::signedAsLabel(null, 'COE'));
        $this->assertSame('Upper Division Clerk', MarksheetService::signedAsLabel(null, 'UDC'));
    }

    public function test_an_fc_marksheet_carries_the_director_assessment_of_its_course(): void
    {
        $this->fixture('ZZ 999th Foundation Course');

        $rows = $this->rows();
        $this->assertSame([], $rows->where('sheet_key', (string) $this->director->id)->all(), 'the Director drive has no marksheet of its own');
        $mine = $rows->where('sheet_key', (string) $this->drive->id);
        $this->assertCount(count($this->ots), $mine);

        $row = $mine->first();
        $this->assertSame('fc', $row['template']);
        $this->assertSame([['name' => $row['summary']['subjects'][0]['name'], 'max' => 80.0, 'obtained' => 60.0], ['name' => $row['summary']['subjects'][1]['name'], 'max' => 20.0, 'obtained' => 15.0]], $row['summary']['subjects']);
        $this->assertSame(['max' => 100.0, 'obtained' => 75.0], $row['summary']['total']);
        $this->assertSame(['max' => 150.0, 'obtained' => 120.0], $row['summary']['director']);
        $this->assertSame(['max' => 250.0, 'obtained' => 195.0], $row['summary']['grand']);
        $this->assertSame(195.0, $row['grand']);
        $this->assertSame('Pass', $row['result']);

        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $row['code']]))
            ->assertOk()
            ->assertSee('MARKS-SHEET')->assertSee('Name of the Probationer')->assertSee('Service:')
            ->assertSee('TOTAL:')->assertSee("Director's Assessment", false)->assertSee('GRAND TOTAL:')
            ->assertSee('195.00')
            // No drive holds Hindi / ICT: no row for them (2026-12-22).
            ->assertDontSee('Hindi (Qualifying)')->assertDontSee('>ICT<', false)
            ->assertSee('Pass marks 50% in each subject')->assertDontSee('Remarks:');
    }

    /** A qualifying paper prints only when the drive holds it, with its own max (2026-12-22). */
    public function test_a_qualifying_paper_prints_only_when_the_drive_holds_it(): void
    {
        $this->fixture('ZZ 999th Foundation Course');
        // A subject merit reads as the Hindi paper (name "Hindi"), made in the transaction.
        $hindi = DB::table('subject_master')->insertGetId(['subject_name' => 'Hindi', 'sub_short_name' => 'ZZH'.uniqid(), 'active_inactive' => 1], 'pk');
        $component = DB::table('component_master')->insertGetId(['component_name' => 'ZZ Template H '.uniqid(), 'active_inactive' => 1], 'pk');
        DB::table('examination_drive_component_maps')->insert([
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $hindi, 'component_master_pk' => $component,
            'max_marks' => 40, 'passing_marks' => 0, 'source' => 'Sargam 2.0', 'weightage' => 0,
            'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString(),
        ]);
        DB::table('coe_evaluation_marks')->insert(array_map(fn ($pk) => [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $hindi, 'component_master_pk' => $component,
            'student_master_pk' => $pk, 'marks' => 33, 'is_absent' => 0, 'status' => 2, 'created_date' => now(),
        ], $this->ots));

        $row = $this->rows()->where('sheet_key', (string) $this->drive->id)->first();
        $this->assertSame(40.0, $row['summary']['qualifying']['Hindi']['max']);
        $this->assertNull($row['summary']['qualifying']['ICT']['max']);

        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $row['code']]))
            ->assertOk()->assertSee('Hindi (Qualifying)')->assertSee('33.00')->assertDontSee('>ICT<', false);
    }

    public function test_the_marksheet_waits_for_the_ots_director_assessment(): void
    {
        $this->fixture('ZZ 999th Foundation Course');
        $late = $this->ots[0];
        DB::table('coe_evaluation_marks')->where('examination_drive_id', $this->director->id)
            ->where('student_master_pk', $late)->update(['status' => 1]);

        $mine = $this->rows()->where('sheet_key', (string) $this->drive->id);
        $this->assertCount(count($this->ots) - 1, $mine);
        $this->assertNull($mine->firstWhere('code', (string) $late));
    }

    public function test_phase_one_prints_the_cadre(): void
    {
        $this->fixture('ZZ IAS Professional Course Phase-I 2099 Batch');
        $row = $this->rows()->where('sheet_key', (string) $this->drive->id)->first();
        $this->assertSame('phase1', $row['template']);
        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $row['code']]))
            ->assertOk()->assertSee('Cadre:')->assertDontSee('Computer Module (Qualifying)')->assertSee('GRAND TOTAL:');
    }

    public function test_other_courses_keep_the_dummy_layout_and_the_director_drive_its_own_marksheet(): void
    {
        $this->fixture('ZZ Phase-III 2099');
        $rows = $this->rows();
        $row = $rows->where('sheet_key', (string) $this->drive->id)->first();
        $this->assertSame('dummy', $row['template']);
        $this->assertSame(75.0, $row['grand']);
        $this->assertCount(count($this->ots), $rows->where('sheet_key', (string) $this->director->id));
        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $row['code']]))
            ->assertOk()->assertSee('Note: Qualifying marks is '.(float) $row['pass_percent'].'% in each subject.')->assertDontSee('Remarks:')->assertSee('Grand Total');
    }

    public function test_phase_two_takes_the_published_foundation_course_marksheet(): void
    {
        $this->fixture('ZZ 999th Foundation Course');
        $fc = $this->rows()->where('sheet_key', (string) $this->drive->id)->first();
        $ot = (int) $fc['code'];

        // The OT's FC marksheet, published (as verify() freezes it), on another sheet.
        $snapshot = array_replace($fc, ['sheet_key' => (string) $this->director->id]);
        $snapshot['summary']['total'] = ['max' => 450.0, 'obtained' => 356.81];
        $snapshot['summary']['director'] = ['max' => 172.5, 'obtained' => 140.46];
        Marksheet::create([
            'course_master_pk' => $this->course, 'examination_drive_id' => $this->director->id, 'student_master_pk' => $ot,
            'serial' => 9999, 'marksheet_number' => 'MS/ZZTEST/2099/9999', 'generated_at' => now(), 'created_date' => now(),
        ])->forceFill(['status' => Marksheet::STATUS_PUBLISHED, 'published_at' => now(), 'snapshot' => $snapshot])->save();

        DB::table('course_master')->where('pk', $this->course)->update(['course_name' => 'ZZ Phase-II 2099']);
        $row = $this->rows()->where('sheet_key', (string) $this->drive->id)->firstWhere('code', (string) $ot);
        $this->assertSame('phase2', $row['template']);
        $this->assertEquals(['max' => 450, 'obtained' => 356.81], $row['earlier']['fc']['final']);

        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $ot]))
            ->assertOk()->assertSee('Foundation Course')->assertSee('District Training')->assertSee('U.P.S.C. Marks')
            ->assertSee('356.81')->assertSee('140.46')->assertSee('172.50')
            ->assertSee('Blank cells are not held in Sargam');
    }

    /** "*" beside the marks not qualified and the note below, on every template (2026-12-30). */
    /**
     * @dataProvider starredLayouts
     *
     * @param  string[]  $starred
     * @param  string[]  $plain
     * @param  string[]  $severalStarred
     * @param  string[]  $severalPlain
     */
    public function test_a_failed_subject_is_starred_with_the_did_not_qualify_note(string $course, array $starred, array $plain, array $severalStarred, array $severalPlain): void
    {
        $this->fixture($course);
        [$one, $several, $pass] = $this->ots;
        $maps = DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->drive->id)->orderBy('id')->get();
        $mark = fn (int $drive, $map, int $ot, float $marks) => DB::table('coe_evaluation_marks')
            ->where(['examination_drive_id' => $drive, 'subject_master_pk' => $map->subject_master_pk, 'component_master_pk' => $map->component_master_pk, 'student_master_pk' => $ot])
            ->update(['marks' => $marks]);
        // Not a Bhutan service (25%).
        DB::table('student_master')->whereIn('pk', [$one, $several, $pass])->update([
            'service_master_pk' => DB::table('service_master')->whereNotIn('service_short_name', ResultMarksService::BHUTAN_SERVICES)->value('pk'),
        ]);
        // Y 10 / 30 is failed though the subject's total (50 / 80) is above 50%.
        $mark($this->drive->id, $maps[1], $one, 10);
        // Both subjects, and low in the Director's Assessment (not starred, 2027-01-01).
        $mark($this->drive->id, $maps[1], $several, 10);
        $mark($this->drive->id, $maps[2], $several, 5);
        $w = DB::table('examination_drive_component_maps')->where('examination_drive_id', $this->director->id)->where('source', 'Faculty')->first();
        $mark($this->director->id, $w, $several, 10);

        $page = fn (int $ot) => $this->actingAs($this->admin)
            ->get(route('admin.coe.marksheet.show', ['sheet' => $this->drive->id, 'ot' => $ot]))->assertOk();
        $mine = $this->rows()->where('sheet_key', (string) $this->drive->id)->keyBy('code');
        $this->assertSame(['Fail', 'Fail', 'Pass'], [$mine[$one]['result'], $mine[$several]['result'], $mine[$pass]['result']]);

        $check = function (int $ot, array $starred, array $plain) use ($page) {
            $response = $page($ot)->assertSee('* Did not qualify');
            foreach ($starred as $mark) {
                $response->assertSee('<td class="ms-num ms-fail">'.$mark.' *<', false);
            }
            foreach ($plain as $mark) {
                $response->assertSee('>'.$mark.'<', false)->assertDontSee('>'.$mark.' *<', false);
            }
        };
        $check($one, $starred, $plain);
        $check($several, $severalStarred, $severalPlain);
        $page($pass)->assertDontSee('.00 *')->assertDontSee('Did not qualify');
        $this->get(route('admin.coe.marksheet.download', ['sheet' => $this->drive->id, 'ot' => $one]))->assertOk();
    }

    /**
     * The Director's Assessment counts in the total only (2027-01-01), however low its marks, the faculty's or the
     * Director's: the marksheet stays Pass with no "*". A marksheet of its own shows "-", and no qualifying marks.
     *
     * @dataProvider layouts
     */
    public function test_the_director_assessment_neither_fails_nor_stars_a_marksheet(string $course, bool $ownSheet): void
    {
        $this->fixture($course);
        $ot = $this->ots[0];
        // W 10 / 50 from the faculty, 20 / 100 from the Director.
        foreach ([40 => 10, 80 => 20] as $from => $to) {
            DB::table('coe_evaluation_marks')->where(['examination_drive_id' => $this->director->id, 'student_master_pk' => $ot, 'marks' => $from])->update(['marks' => $to]);
        }

        // On a general course the Director drive has its own marksheet; else it is a line of the subject drive's.
        $drive = $ownSheet ? $this->director : $this->drive;
        $row = $this->rows()->where('sheet_key', (string) $drive->id)->firstWhere('code', (string) $ot);
        $result = $ownSheet ? ResultMarksService::NO_RESULT : 'Pass';
        $this->assertSame([$result, 30.0, $ownSheet ? 30.0 : 105.0], [$row['result'], $row['summary']['director']['obtained'], $row['grand']]);
        $sheet = ['sheet' => $drive->id, 'ot' => $ot];
        $page = $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', $sheet))
            ->assertOk()->assertSee($ownSheet ? '20.00' : '30.00')->assertDontSee('.00 *')->assertDontSee('Did not qualify');
        if ($ownSheet) {
            $page->assertSee('Result: <strong>-</strong>', false)->assertDontSee('Qualifying marks is');
            $this->get(route('admin.coe.marksheet.download', $sheet))->assertOk();
            $this->get(route('admin.coe.marksheet-generation.index'))->assertOk();
        }
    }

    /** Layout => course name, whether the Director drive has a marksheet of its own. */
    public function layouts(): array
    {
        return [
            'FC' => ['ZZ 999th Foundation Course', false],
            'Phase-I' => ['ZZ IAS Professional Course Phase-I 2099 Batch', false],
            'Phase-II' => ['ZZ Phase-II 2099', false],
            'general' => ['ZZ Phase-III 2099', true],
        ];
    }

    /** Layout => course name, marks starred / plain for one failed subject, then for several. */
    public function starredLayouts(): array
    {
        return [
            'FC' => ['ZZ 999th Foundation Course', ['50.00'], ['15.00', '65.00', '120.00'], ['50.00', '5.00'], ['90.00']],
            'Phase-I' => ['ZZ IAS Professional Course Phase-I 2099 Batch', ['50.00'], ['15.00', '65.00', '120.00'], ['50.00', '5.00'], ['90.00']],
            // Phase-II: District Training (subject total) and Academy Assessment (Director).
            'Phase-II' => ['ZZ Phase-II 2099', ['65.00'], ['120.00'], ['55.00'], ['90.00']],
            // General: beside the component; the Director drive has its own marksheet.
            'general' => ['ZZ Phase-III 2099', ['10.00'], ['40.00', '15.00', '65.00'], ['10.00', '5.00'], []],
        ];
    }

    /** View Marksheet → Download is the PDF of the marksheet; Print is its own button (2026-12-09). */
    public function test_view_marksheet_downloads_the_marksheet_as_a_pdf(): void
    {
        $this->fixture('ZZ 999th Foundation Course');
        $row = $this->rows()->where('sheet_key', (string) $this->drive->id)->first();
        $params = ['sheet' => $this->drive->id, 'ot' => $row['code']];
        $pdfUrl = route('admin.coe.marksheet.download', $params);

        $this->actingAs($this->admin)->get(route('admin.coe.marksheet.show', $params))->assertOk()
            ->assertSee($pdfUrl, false)->assertSee('bi-printer', false);

        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('attachment; filename="Marksheet_', $pdf->headers->get('Content-Disposition'));

        // A marksheet that does not exist gives nothing.
        $this->get(route('admin.coe.marksheet.download', ['sheet' => $this->drive->id, 'ot' => 999999999]))->assertNotFound();
    }

    /* ───────────── Fixture ───────────── */

    /** The marksheet rows of both tabs, from a fresh service. */
    private function rows(): \Illuminate\Support\Collection
    {
        $service = app(MarksheetService::class);

        return collect(array_merge($service->rows('active'), $service->rows('archived')));
    }

    private function fixture(string $courseName): void
    {
        if (! MarksheetService::enabled()) {
            $this->markTestSkipped('Needs the coe_marksheets table.');
        }
        $cohort = DB::table('coe_roll_number_allocations as a')
            ->join('coe_roll_numbers as r', 'r.roll_number_allocation_pk', '=', 'a.pk')
            ->groupBy('a.pk', 'a.course_master_pk', 'a.batch')->havingRaw('count(*) >= 3')
            ->first(['a.pk', 'a.course_master_pk', 'a.batch']);
        $admin = User::role('Super Admin')->first();
        $subjects = DB::table('subject_master')->orderBy('pk')->limit(2)->pluck('pk')->map(fn ($v) => (int) $v)->all();
        $term = DB::table('term_master')->value('pk');
        $written = DB::table('examination_type_master')->where('exam_type_name', 'not like', '%director%')->value('pk');
        if (! $cohort || ! $admin || count($subjects) < 2 || ! $term || ! $written) {
            $this->markTestSkipped('Needs a course with 3+ roll numbers, a Super Admin, 2 subjects, a term and an exam type.');
        }
        $this->admin = $admin;
        $this->course = (int) $cohort->course_master_pk;
        [$a, $b] = $subjects;

        DB::table('course_master')->where('pk', $this->course)->update(['course_name' => $courseName]);
        // Only these drives on the course, and no marksheet of it yet.
        ExaminationDrive::where('course_master_pk', $this->course)->update(['status' => ExaminationDrive::STATUS_CLOSED]);
        Marksheet::where('course_master_pk', $this->course)->delete();

        $director = DB::table('examination_type_master')->insertGetId(['exam_type_name' => 'ZZ Director Assessment '.uniqid(), 'active_inactive' => 1], 'pk');
        $component = fn (string $c) => DB::table('component_master')->insertGetId(['component_name' => 'ZZ Template '.$c.' '.uniqid(), 'active_inactive' => 1], 'pk');
        $components = ['X' => $component('X'), 'Y' => $component('Y'), 'Z' => $component('Z'), 'W' => $component('W')];

        $drive = fn (string $name, int $type) => ExaminationDrive::create([
            'drive_name' => $name, 'examination_type_master_pk' => $type, 'term_master_pk' => $term,
            'course_master_pk' => $this->course, 'phase' => (string) $cohort->batch, 'academic_session' => $cohort->batch,
            'start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        $this->drive = $drive('ZZ Template Subjects', (int) $written);
        $this->director = $drive('ZZ Template Director', (int) $director);

        $map = fn (ExaminationDrive $d, int $subject, string $c, float $max, string $source = 'Sargam 2.0') => [
            'examination_drive_id' => $d->id, 'subject_master_pk' => $subject, 'component_master_pk' => $components[$c],
            'max_marks' => $max, 'passing_marks' => 0, 'source' => $source, 'weightage' => 0,
            'exam_date' => now()->subDays(3)->toDateString(), 'exam_end_date' => now()->subDays(2)->toDateString(),
        ];
        DB::table('examination_drive_component_maps')->insert([
            $map($this->drive, $a, 'X', 50), $map($this->drive, $a, 'Y', 30), $map($this->drive, $b, 'Z', 20),
            $map($this->director, $a, 'W', 50, 'Faculty'),
        ]);

        $this->ots = DB::table('coe_roll_numbers')->where('roll_number_allocation_pk', $cohort->pk)
            ->pluck('student_master_pk')->map(fn ($pk) => (int) $pk)->all();
        // Per-subject codes: a Director paper is owed by mapped OTs only (roll number + the subject's code).
        DB::table('coe_participant_codes')->where('course_master_pk', $this->course)->delete();
        $codes = [];
        foreach ([$a => 'TA', $b => 'TB'] as $subject => $prefix) {
            foreach ($this->ots as $i => $pk) {
                $codes[] = ['student_master_pk' => $pk, 'course_master_pk' => $this->course, 'subject_master_pk' => $subject,
                    'batch' => $cohort->batch, 'unique_code' => $prefix.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'status' => 1];
            }
        }
        DB::table('coe_participant_codes')->insert($codes);

        // Merit adds the Director row (/100) to the CC-approved Director drive.
        app(ResultMarksService::class)->meritSheets('active');

        $marks = ['X' => 40, 'Y' => 20, 'Z' => 15, 'W' => 40];
        $rows = DB::table('examination_drive_component_maps')->whereIn('examination_drive_id', [$this->drive->id, $this->director->id])->get();
        $insert = [];
        foreach ($rows as $r) {
            $c = array_search((int) $r->component_master_pk, $components, true);
            foreach ($this->ots as $pk) {
                $insert[] = [
                    'examination_drive_id' => $r->examination_drive_id, 'subject_master_pk' => $r->subject_master_pk,
                    'component_master_pk' => $r->component_master_pk, 'student_master_pk' => $pk,
                    // The Director row (/100): 80.
                    'marks' => $c === false ? 80 : $marks[$c], 'is_absent' => 0, 'status' => 2, 'created_date' => now(),
                ];
            }
        }
        DB::table('coe_evaluation_marks')->insert($insert);
        $this->assertSame(1, $rows->where('examination_drive_id', $this->director->id)->where('source', 'Training Section')->count(), 'the Director row was added');
    }
}
