<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\COE\CoeReportController;
use App\Models\COE\EvaluationMark;
use App\Models\ExaminationDrive;
use App\Models\User;
use App\Services\COE\CoeReportData;
use App\Services\COE\ReexamService;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE › Reports (design pages, 2026-12-21): every page renders for a holder of coe_reports,
 * nobody else gets in, and the sums the views work out match the Figma figures.
 * Development database, in a transaction.
 */
class CoeReportsPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('Needs a non-Super-Admin user.');
        }
        $this->user = $user;
        $role = Role::create(['name' => 'ZZ Reports Test '.uniqid(), 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grant(): void
    {
        Permission::firstOrCreate(['name' => 'coe_reports', 'guard_name' => 'web']);
        $this->user->roles->first()->givePermissionTo('coe_reports');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->refresh();
    }

    public function test_without_coe_reports_every_page_is_refused(): void
    {
        $this->actingAs($this->user)->get(route('admin.coe.reports.index'))->assertForbidden();
        $this->actingAs($this->user)->get(route('admin.coe.reports.show', 'final-tabulation'))->assertForbidden();
    }

    public function test_every_report_page_renders(): void
    {
        $this->grant();

        $this->actingAs($this->user)->get(route('admin.coe.reports.index'))
            ->assertOk()->assertSee('COE Reports')->assertSee('Generate all (ZIP)')
            ->assertSee(route('admin.coe.reports.show', 'final-tabulation'))
            // The Duty Pay pages live in their own section now (Setup › COE › Duty Pay).
            ->assertDontSee(route('admin.coe.reports.index').'/invigilation-duty');
        foreach (['honorarium', 'invigilation-duty', 'duty-pay-settings'] as $gone) {
            $this->actingAs($this->user)->get('/admin/coe/reports/'.$gone)->assertNotFound();
        }

        foreach (CoeReportController::REPORTS as $slug => [$title]) {
            $this->actingAs($this->user)->get(route('admin.coe.reports.show', $slug))
                ->assertOk()->assertSee($title);
        }

        $this->actingAs($this->user)->get('/admin/coe/reports/no-such-report')->assertNotFound();
    }

    public function test_the_worked_out_figures_match_the_design(): void
    {
        $this->grant();
        $get = fn ($slug) => $this->actingAs($this->user)->get(route('admin.coe.reports.show', $slug));

        // Ranked on the summed Grand Total: Arjun 1994.00, Ishita 1965.00, Kabir 1911.00, Vikram 1836.50.
        $get('inter-se-seniority')->assertSeeInOrder(['Arjun Pillai', '1994.00', 'Ishita Rao', '1965.00', 'Kabir Malhotra', '1911.00', 'Vikram Joshi', '1836.50']);
    }

    /** An Active subject drive with ranked OTs, or skip. */
    private function driveWithMarks(): ExaminationDrive
    {
        $drives = ReexamService::excludeFrom(ExaminationDrive::where('status', ExaminationDrive::STATUS_ACTIVE)
            ->whereIn('id', EvaluationMark::select('examination_drive_id')))->whereHas('course')->orderByDesc('id')->get();
        foreach ($drives as $drive) {
            if (! ResultMarksService::isDirectorAssessment($drive) && $this->merit($drive)['rows'] !== []) {
                return $drive;
            }
        }
        $this->markTestSkipped('Needs an Active drive with ranked OTs.');
    }

    private function merit(ExaminationDrive $drive): array
    {
        $merit = app(ResultMarksService::class)->merit('active', (int) $drive->course_master_pk, (int) $drive->id);

        return isset($merit['drives'][$drive->id]) ? $merit : ['rows' => [], 'pending' => 0];
    }

    /** Take the approval off one mark of the student on the drive. */
    private function unapprove(ExaminationDrive $drive, int $student): EvaluationMark
    {
        $mark = EvaluationMark::where('examination_drive_id', $drive->id)->where('student_master_pk', $student)->firstOrFail();
        \DB::table($mark->getTable())->where($mark->getKeyName(), $mark->getKey())->update(['status' => 0]);

        return $mark;
    }

    public function test_final_tabulation_shows_every_ot_with_merits_marks_in_merit_order(): void
    {
        $drive = $this->driveWithMarks();
        $merit = $this->merit($drive);
        $report = app(CoeReportData::class);
        $data = $report->tabulation($drive, null);

        $this->assertSame(count($merit['rows']) + $merit['pending'], $data['total']);
        foreach ($merit['rows'] as $i => $row) {
            $this->assertSame($row['student'], $data['rows'][$i]['student']);
            $this->assertEqualsWithDelta($row['grand'] + array_sum($row['qualifying']),
                array_sum(array_filter($data['rows'][$i]['marks'], 'is_float')), 0.01);
        }
        $codes = \DB::table('student_master')->whereIn('pk', array_column($data['rows'], 'student'))->pluck('generated_OT_code', 'pk');
        foreach ([...$data['rows'], ...$report->breakup($drive)['rows']] as $r) {
            $this->assertSame(trim((string) $codes[$r['student']]), $r['code'], 'The OT Code, not the Unique Participant Code.');
        }
        if ($data['services']) {
            $only = $report->tabulation($drive, $data['services'][0]);
            $this->assertSame([$data['services'][0]], array_values(array_unique(array_column($only['rows'], 'service'))));
        }

        // An unapproved mark is not shown, and its OT stays on the list.
        $student = $data['rows'][0]['student'];
        $mark = $this->unapprove($drive, $student);
        $after = $report->tabulation($drive, null);
        $this->assertNull(collect($after['rows'])->firstWhere('student', $student)['marks'][$mark->columnKey()]);
        $this->assertSame($data['total'], $after['total']);
        $this->assertSame($data['locked'] - 1, $after['locked']);
    }

    public function test_subject_breakup_ranks_on_subjects_plus_directors_assessment(): void
    {
        $drive = $this->driveWithMarks();
        $merit = array_column($this->merit($drive)['rows'], null, 'student');
        $data = app(CoeReportData::class)->breakup($drive);
        $ranked = array_values(array_filter($data['rows'], fn ($r) => $r['rank'] !== null));
        if ($ranked === []) {
            $this->markTestSkipped('Needs an OT with every mark of the course approved.');
        }

        $previous = INF;
        foreach ($ranked as $r) {
            $this->assertEqualsWithDelta($merit[$r['student']]['total_a'], array_sum($r['subjects']), 0.01);
            $this->assertEqualsWithDelta($r['total_a'] + ($r['director'] ?? 0), $r['grand'], 0.01);
            $this->assertLessThanOrEqual($previous, $r['grand']);
            $previous = $r['grand'];
        }
        $this->assertSame(1, $ranked[0]['rank']);

        $this->unapprove($drive, $ranked[0]['student']);
        $row = collect(app(CoeReportData::class)->breakup($drive)['rows'])->firstWhere('student', $ranked[0]['student']);
        $this->assertNull($row['rank']);
        $this->assertNull($row['grand']);
        $this->assertNull($row['result']);
    }

    public function test_subject_breakup_adds_the_courses_directors_assessment_and_ranks_on_it(): void
    {
        $type = \DB::table('examination_type_master')->where('exam_type_name', 'like', '%director%')->value('pk');
        $drive = $this->driveWithMarks();
        $subject = (int) \DB::table('examination_drive_component_maps')->where('examination_drive_id', $drive->id)->value('subject_master_pk');
        $mapped = array_values(array_filter($this->merit($drive)['rows'], fn ($r) => $r['roll'] !== null));
        if (! $type || count($mapped) < 3) {
            $this->markTestSkipped('Needs a Director examination type and a drive with three ranked OTs.');
        }
        // A Director's paper is owed only by OTs holding the subject's Unique Participant Code.
        \DB::table('coe_participant_codes')->where('course_master_pk', $drive->course_master_pk)->delete();
        foreach ($mapped as $i => $r) {
            \DB::table('coe_participant_codes')->insert(['student_master_pk' => $r['student'], 'course_master_pk' => $drive->course_master_pk,
                'subject_master_pk' => $subject, 'batch' => (int) $drive->academic_session, 'unique_code' => 'ZZ'.$i]);
        }

        $director = $drive->replicate();
        $director->forceFill(['drive_name' => 'ZZ Director', 'examination_type_master_pk' => $type, 'cc_status' => null])->save();
        // The course's own Director drives, if any, are put aside: B is this one alone.
        ExaminationDrive::where('course_master_pk', $drive->course_master_pk)->where('id', '<>', $director->id)
            ->whereHas('examinationType', fn ($q) => $q->where('exam_type_name', 'like', '%director%'))
            ->update(['status' => ExaminationDrive::STATUS_DRAFT]);
        $component = \DB::table('examination_drive_component_maps')->where('examination_drive_id', $drive->id)->value('component_master_pk');
        \DB::table('examination_drive_component_maps')->insert(['examination_drive_id' => $director->id, 'subject_master_pk' => $subject,
            'component_master_pk' => $component, 'max_marks' => 172.5, 'passing_marks' => 86.25, 'source' => 'Faculty', 'weightage' => 0, 'exam_date' => '2026-01-01', 'exam_end_date' => '2026-01-01']);
        [$first, $waits, $last] = [$mapped[0], $mapped[1], end($mapped)];
        foreach ($mapped as $r) {
            // The last of the merit gets 150, the first 20 (below 50%), one is not approved, the rest 100.
            $value = match ($r['student']) { $last['student'] => 150, $first['student'] => 20, default => 100 };
            $mark = EvaluationMark::where('examination_drive_id', $drive->id)->where('student_master_pk', $r['student'])->firstOrFail()->replicate();
            $mark->forceFill(['examination_drive_id' => $director->id, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
                'marks' => $value, 'is_absent' => 0, 'status' => $r['student'] === $waits['student'] ? 0 : EvaluationMark::STATUS_APPROVED]);
            if (array_key_exists('moderated_marks', $mark->getAttributes())) {
                $mark->moderated_marks = null;
            }
            $mark->save();
        }

        $data = app(CoeReportData::class)->breakup($drive);
        $row = fn ($r) => collect($data['rows'])->firstWhere('student', $r['student']);
        $this->assertSame(172.5, $data['maxB']);
        $this->assertSame($data['maxA'] + 172.5, $data['max']);
        $this->assertSame(150.0, $row($last)['director']);
        $this->assertEqualsWithDelta($last['total_a'] + 150, $row($last)['grand'], 0.01);
        $this->assertLessThan($row($first)['rank'], $row($last)['rank'], 'Ranked on A + B.');
        // $first has 20 of 172.50: added to the Grand Total, it fails nobody (2027-01-01).
        $this->assertContains('Pass', array_column($mapped, 'result'));
        foreach (array_filter($mapped, fn ($r) => $r['student'] !== $waits['student']) as $r) {
            $this->assertSame($r['result'], $row($r)['result'], 'Pass / Fail is the subject drive\'s.');
        }
        $this->assertNull($row($waits)['rank'], 'Not ranked until the Director\'s Assessment is approved.');
        $this->assertNull($row($waits)['grand']);
        // It is folded in, not offered as an examination of its own.
        $this->assertArrayNotHasKey($director->id, app(CoeReportData::class)->filters((int) $drive->course_master_pk, null, false)['drives']);
    }

    public function test_live_reports_show_no_sample_data_and_download(): void
    {
        $drive = $this->driveWithMarks();
        foreach (CoeReportController::LIVE as $slug) {
            $this->actingAs($this->user)->get(route('admin.coe.reports.export', [$slug, 'pdf', 'drive' => $drive->id]))->assertForbidden();
        }
        $this->grant();
        foreach (CoeReportController::LIVE as $slug) {
            $this->actingAs($this->user)->get(route('admin.coe.reports.show', [$slug, 'drive' => $drive->id]))
                ->assertOk()->assertSee('<th>#</th>', false)->assertDontSee('<th>Rank</th>', false)->assertSee('value="'.$drive->id.'" selected', false)
                ->assertDontSee('Kerry Anderson')->assertDontSee('FC101-014')->assertDontSee('data-rep-soon><i', false);
            $pdf = $this->actingAs($this->user)->get(route('admin.coe.reports.export', [$slug, 'pdf', 'drive' => $drive->id]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
            $this->actingAs($this->user)->get(route('admin.coe.reports.export', [$slug, 'excel', 'drive' => $drive->id]))
                ->assertOk()->assertDownload();
        }
        $this->actingAs($this->user)->get('/admin/coe/reports/final-marksheet/export/pdf')->assertNotFound();
        // A drive that does not exist falls back to one that does.
        $this->actingAs($this->user)->get(route('admin.coe.reports.show', ['final-tabulation', 'drive' => 999999999]))->assertOk();
    }
}
