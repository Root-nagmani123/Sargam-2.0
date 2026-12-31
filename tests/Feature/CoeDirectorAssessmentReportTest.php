<?php

namespace Tests\Feature;

use App\Models\COE\SignatureMaster;
use App\Models\ExaminationDrive;
use App\Models\User;
use App\Services\COE\DirectorAssessmentReport;
use App\Services\COE\DirectorAssessmentService;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE → Reports → Director's Assessment Marks on live marks. Fixture: a Director Assessment drive
 * of one subject, faculty components J /50 and D /40, and the Training Section's Director row /100.
 * Development database, in a transaction.
 */
class CoeDirectorAssessmentReportTest extends TestCase
{
    use DatabaseTransactions;

    private ExaminationDrive $drive;

    private User $admin;

    private int $subject;

    /** @var array<string, int> J, D, O => component pk */
    private array $components = [];

    /** @var list<array<string, mixed>> mapped participants */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        $cohort = DB::table('coe_participant_codes as p')
            ->join('coe_roll_number_allocations as a', fn ($j) => $j->on('a.course_master_pk', '=', 'p.course_master_pk')->on('a.batch', '=', 'p.batch'))
            ->whereNotNull('p.subject_master_pk')
            ->groupBy('p.course_master_pk', 'p.batch', 'p.subject_master_pk')->havingRaw('count(*) >= 3')
            ->first(['p.course_master_pk', 'p.batch', 'p.subject_master_pk']);
        $admin = User::role('Super Admin')->first();
        $term = DB::table('term_master')->value('pk');
        if (! $cohort || ! $admin || ! $term) {
            $this->markTestSkipped('Needs a course with 3+ participant codes, a Super Admin and a term.');
        }
        $this->admin = $admin;
        $this->subject = (int) $cohort->subject_master_pk;

        $type = DB::table('examination_type_master')->insertGetId(['exam_type_name' => 'ZZ Director Assessment '.uniqid(), 'active_inactive' => 1], 'pk');
        $this->drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Director Report Test', 'examination_type_master_pk' => $type, 'term_master_pk' => $term,
            'course_master_pk' => $cohort->course_master_pk, 'phase' => (string) $cohort->batch, 'academic_session' => $cohort->batch,
            'start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->subDay()->toDateString(),
            'status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        foreach (['J' => ['ZZ Journaling', 50], 'D' => ['ZZ Discipline', 40]] as $c => [$name, $max]) {
            $this->components[$c] = DB::table('component_master')->insertGetId(['component_name' => $name, 'active_inactive' => 1], 'pk');
            DB::table('examination_drive_component_maps')->insert([
                'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject, 'component_master_pk' => $this->components[$c],
                'max_marks' => $max, 'passing_marks' => 0, 'source' => 'Faculty', 'weightage' => 50,
            ]);
        }
        DirectorAssessmentService::ensureRows([$this->drive]);
        $this->components['O'] = (int) DB::table('component_master')->where('component_name', DirectorAssessmentService::DIRECTOR_COMPONENT)->value('pk');

        $this->ots = array_values(array_filter(app(ResultMarksService::class)->participants($this->drive), fn ($p) => ResultMarksService::isMapped($p, $this->subject)));
        if (count($this->ots) < 3) {
            $this->markTestSkipped('Needs 3+ OTs with both a roll number and a code for the subject.');
        }
    }

    /** @param float|string|null $mark 'AB' = absent */
    private function mark(int $ot, string $component, float|string $mark, int $status = 2, array $extra = []): void
    {
        DB::table('coe_evaluation_marks')->insert($extra + [
            'examination_drive_id' => $this->drive->id, 'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->components[$component], 'student_master_pk' => $this->ots[$ot]['student'],
            'marks' => $mark === 'AB' ? null : $mark, 'is_absent' => $mark === 'AB' ? 1 : 0, 'status' => $status,
        ]);
    }

    /** OT 0 complete, OT 1 complete with an absent paper, OT 2 without the Director's mark. */
    private function giveMarks(): void
    {
        $this->mark(0, 'J', 41.5, 2, ResultMarksService::moderationEnabled() ? ['moderated_marks' => 30] : []);
        $this->mark(0, 'D', 30);
        $this->mark(0, 'O', 80);
        $this->mark(1, 'J', 'AB');
        $this->mark(1, 'D', 20);
        $this->mark(1, 'O', 60);
        $this->mark(2, 'J', 40);
        $this->mark(2, 'D', 40);
        $this->mark(2, 'O', 90, 1);
    }

    private function query(array $more = []): array
    {
        return ['course' => $this->drive->course_master_pk, 'drive' => $this->drive->id] + $more;
    }

    private function page(array $more = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.coe.reports.director-assessment', $this->query($more)))->assertOk();
    }

    public function test_it_lists_the_evaluated_ots_with_the_marks_of_result_compilation(): void
    {
        $this->giveMarks();
        $response = $this->page();
        $report = $response->viewData('report');

        // The faculty's components in setup order, the Director's own mark last.
        $this->assertSame(['ZZ Journaling', 'ZZ Discipline', "Director's Overall"], array_column($report['columns'], 'name'));
        $this->assertSame(190.0, $report['max']);

        $rows = collect($report['rows'])->keyBy('roll');
        $this->assertCount(2, $rows, 'The OT whose Director mark is only a draft is not listed.');
        $this->assertSame([41.5, 30.0, 80.0], array_values($rows[$this->ots[0]['roll']]['marks']), 'Approved marks, not the moderated ones.');
        $this->assertSame(151.5, $rows[$this->ots[0]['roll']]['total']);
        $this->assertSame(['AB', 20.0, 60.0], array_values($rows[$this->ots[1]['roll']]['marks']));
        $this->assertSame(80.0, $rows[$this->ots[1]['roll']]['total']);

        // An absent paper counts 0, so the component averages add up to the total's.
        $this->assertSame([20.75, 25.0, 70.0], array_values($report['average']['marks']));
        $this->assertSame(115.75, $report['average']['total']);

        $response->assertSee('2 OTs evaluated')->assertSeeInOrder(['Course average', '20.75', '25.00', '70.00', '115.75'])
            ->assertDontSee('No. T-')->assertDontSee('Digitally signed');

        // The OT's own code, never the Unique Participant Code (confidential beside the name).
        $code = DB::table('student_master')->where('pk', $this->ots[0]['student'])->value('generated_OT_code');
        $this->assertSame(trim((string) $code), $rows[$this->ots[0]['roll']]['ot_code']);
        $response->assertDontSee($this->ots[0]['uniques'][$this->subject]);

        // Exactly Result Compilation's Evaluated Participants List.
        $compiled = $this->get(route('admin.coe.result-compilation.participants', $this->query(['subject' => $this->subject, 'status' => 'evaluated'])))->assertOk()->viewData('rows');
        $this->assertEqualsCanonicalizing(array_column($compiled, 'roll'), $rows->keys()->all());
        foreach ($compiled as $c) {
            $this->assertEquals($c['subjects'][$this->subject], $rows[$c['roll']]['total']);
        }
    }

    public function test_the_service_filter_narrows_the_rows_and_the_average(): void
    {
        $this->giveMarks();
        $services = DB::table('service_master')->whereNotNull('service_short_name')->where('service_short_name', '<>', '')->orderBy('pk')->get()->unique('service_short_name')->take(2)->values();
        foreach ([0, 1] as $i) {
            DB::table('student_master')->where('pk', $this->ots[$i]['student'])->update(['service_master_pk' => $services[$i]->pk]);
        }
        $response = $this->page(['service' => trim($services[1]->service_short_name)]);
        $this->assertSame([$this->ots[1]['roll']], array_column($response->viewData('report')['rows'], 'roll'));
        $this->assertSame(80.0, $response->viewData('report')['average']['total']);
        $response->assertSee('Average ('.trim($services[1]->service_short_name).')');

        // A value that is not on the list shows everyone.
        $this->assertCount(2, $this->page(['service' => 'no-such'])->viewData('report')['rows']);
    }

    public function test_signatures_come_from_signature_master(): void
    {
        $this->giveMarks();
        Storage::fake(SignatureMaster::DISK);
        SignatureMaster::query()->update(['active_inactive' => 0]);
        $signs = fn () => collect($this->page()->viewData('report')['signatures'])->map(fn ($s) => [$s['name'], $s['path'] !== null])->all();

        // Nothing there: blank lines (the CC still named), and the page says so.
        $this->assertSame([false, false, false], array_column($signs(), 1));
        $this->page()->assertSee('No Active signature in Signature Master for');

        $employee = function (?string $department) {
            $q = DB::table('employee_master as e')->join('department_master as d', 'd.pk', '=', 'e.department_master_pk');

            return (int) ($department ? $q->where('d.department_name', 'like', $department) : $q->where('d.department_name', 'not like', '%training%'))->value('e.pk');
        };
        $induction = $employee('%Training (Induction)%');
        $other = $employee(null);
        $faculty = DB::table('faculty_master')->whereNotNull('employee_master_pk')->whereNotIn('employee_master_pk', [$induction, $other])->first(['pk', 'employee_master_pk']);
        if (! $induction || ! $other || ! $faculty) {
            $this->markTestSkipped('Needs a Training (Induction) employee, another one and a faculty with an employee.');
        }
        DB::table('course_coordinator_master')->where('courses_master_pk', $this->drive->course_master_pk)->delete();
        DB::table('course_coordinator_master')->insert(['courses_master_pk' => $this->drive->course_master_pk, 'Coordinator_name' => $faculty->pk, 'created_date' => now(), 'Modified_date' => now()]);

        $add = function (string $designation, string $person, int $employeePk) {
            Storage::disk(SignatureMaster::DISK)->put($path = SignatureMaster::DIR.'/'.uniqid().'.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
            SignatureMaster::create(['designation_name' => $designation, 'person_name' => $person, 'employee_master_pk' => $employeePk, 'signature_path' => $path, 'active_inactive' => 1]);
        };
        $add('COE-Incharge', 'ZZ Coe', $other);
        $add('ASSISTANT ADMINISTRATIVE OFFICER', 'ZZ Aao Induction', $induction);
        // Newer rows that must not be taken: another section's AAO, and the CC under a COE alias.
        $add('ASSISTANT ADMINISTRATIVE OFFICER', 'ZZ Aao Other', $other);
        $add('DEPUTY DIRECTOR', 'ZZ Coordinator', (int) $faculty->employee_master_pk);

        $this->assertSame([['ZZ Aao Induction', true], ['ZZ Coordinator', true], ['ZZ Coe', true]], $signs());
        // The re-exam report takes the other AAO, never the Training (Induction) one.
        $add('UPPER DIVISION CLERK', 'ZZ Udc', $other);
        $this->assertSame(['ZZ Udc', 'ZZ Aao Other', 'ZZ Coe'], array_column(app(\App\Services\COE\ReportSignatures::class)->results($this->drive), 'name'));
        $this->page()->assertDontSee('No Active signature in Signature Master for')->assertSee('data:image/png;base64,', false);
    }

    public function test_pdf_and_excel_download_and_only_coe_reports_opens_it(): void
    {
        $this->giveMarks();
        $export = fn (string $format) => $this->actingAs($this->admin)->get(route('admin.coe.reports.director-assessment.export', ['format' => $format] + $this->query()));

        $this->assertStringStartsWith('%PDF', $export('pdf')->assertOk()->getContent());

        $file = $export('excel')->assertOk()->baseResponse->getFile()->getPathname();
        $cells = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(null, true, false);
        $this->assertSame(['#', 'Roll No.', 'OT Code', 'Officer Trainee', 'Service', 'ZZ Journaling /50', 'ZZ Discipline /40', "Director's Overall /100", 'Total /190'], $cells[5]);
        $this->assertSame('Total Records: 2', $cells[3][0]);
        $this->assertSame('Course average', $cells[8][3]);
        $this->assertEquals([20.75, 25, 70, 115.75], array_slice($cells[8], 5));

        $outsider = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->firstOrFail();
        $outsider->syncRoles([]);
        $outsider->syncPermissions([]);
        $this->actingAs($outsider)->get(route('admin.coe.reports.director-assessment'))->assertForbidden();
        $this->actingAs($outsider)->get(route('admin.coe.reports.director-assessment.export', 'pdf'))->assertForbidden();
    }

    public function test_max_is_written_as_on_the_design(): void
    {
        $this->assertSame(['/172.50', '/40'], [DirectorAssessmentReport::max(172.5), DirectorAssessmentReport::max(40)]);
    }
}
