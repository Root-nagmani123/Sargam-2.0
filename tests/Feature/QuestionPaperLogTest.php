<?php

namespace Tests\Feature;

use App\Models\CourseMaster;
use App\Models\ExaminationDrive;
use App\Models\ExaminationTypeMaster;
use App\Models\FacultyMaster;
use App\Models\QuestionPaper;
use App\Models\QuestionPaperLog;
use App\Models\SubjectMaster;
use App\Models\TermMaster;
use App\Models\User;
use App\Services\COE\QuestionPaperLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE → Question Paper Management Logs: the administrator's views, prints and
 * unfreezes are logged with who, the screen role, IP and location, and the Logs
 * screen lists them behind its own menu permission.
 */
class QuestionPaperLogTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $outsider;

    private QuestionPaper $paper;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(QuestionPaper::DISK);

        $users = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->limit(50)->get();
        $facultyPk = (int) FacultyMaster::where('active_inactive', 1)->value('pk');
        $subjectPk = SubjectMaster::where('active_inactive', 1)->value('pk');
        $typePk = ExaminationTypeMaster::value('pk');
        $termPk = TermMaster::value('pk');
        $coursePk = CourseMaster::value('pk');
        if ($users->count() < 2 || ! $facultyPk || ! $subjectPk || ! $typePk || ! $termPk || ! $coursePk) {
            $this->markTestSkipped('Users / faculty / subject / exam masters are missing.');
        }

        // The outsider: a user without the Logs permission (the first users may all hold it).
        $outsider = $users->skip(1)->first(fn (User $u) => ! $u->getAllPermissions()->contains('name', 'coe_question_paper_logs'));
        if (! $outsider) {
            $this->markTestSkipped('Every user found already holds coe_question_paper_logs.');
        }
        [$this->admin, $this->outsider] = [$users[0], $outsider];
        $this->admin->givePermissionTo(['coe_question_paper', 'coe_question_paper_logs']);   // rolled back with the test

        $drive = ExaminationDrive::create([
            'drive_name' => 'Test Log Drive',
            'examination_type_master_pk' => $typePk,
            'term_master_pk' => $termPk,
            'course_master_pk' => $coursePk,
            'phase' => '2026',
            'academic_session' => 2026,
            'status' => 1,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
            'created_date' => now(),
        ]);

        $dir = 'coe/question-papers/'.$drive->id;
        Storage::disk(QuestionPaper::DISK)->put("$dir/o.html", '<!DOCTYPE html><html><body><p>Q1 Explain.</p></body></html>');
        Storage::disk(QuestionPaper::DISK)->put("$dir/t.html", '<!DOCTYPE html><html><body><p>प्रश्न 1</p></body></html>');
        $this->paper = QuestionPaper::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'faculty_master_pk' => $facultyPk,
            'paper_code' => sprintf('QPL-%d-%03d', $drive->id, $subjectPk),
            'paper_name' => 'Log Subject',
            'deadline' => '2026-12-01',
            'original_file_path' => "$dir/o.html",
            'original_file_name' => 'o_v2.html',
            'translated_file_path' => "$dir/t.html",
            'translated_file_name' => 't_hindi.html',
            'version' => 2,
            'status' => QuestionPaper::STATUS_PUBLISHED,
        ]);
    }

    public function test_admin_view_print_and_unfreeze_are_logged(): void
    {
        $original = route('admin.coe.question-paper.original', $this->paper->id);

        $this->actingAs($this->admin)->getJson($original)->assertOk();
        $this->actingAs($this->admin)->getJson($original.'?print=1')->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.translated', $this->paper->id))->assertOk();
        // Remarks are required since 2026-11-19.
        $this->actingAs($this->admin)->postJson(route('admin.coe.question-paper.unfreeze', $this->paper->id), ['remarks' => 'Fix Q2'])->assertOk();

        $logs = QuestionPaperLog::where('question_paper_id', $this->paper->id)->orderBy('id')->get();
        $this->assertSame(
            [['Exam Paper', 'Viewed'], ['Exam Paper', 'Printed'], ['Translation', 'Viewed'], ['Exam Paper', 'Unfrozen']],
            $logs->map(fn ($l) => [$l->module, $l->action])->all()
        );
        $first = $logs->first();
        $this->assertSame(QuestionPaperLogger::ROLE_COE, $first->role);
        $this->assertSame((int) $this->admin->getAuthIdentifier(), (int) $first->user_id);
        $this->assertSame('V2', $first->detail);
        $this->assertSame('127.0.0.1', $first->ip_address);
        $this->assertSame('Internal Network', QuestionPaperLogger::location($first->ip_address));

        // A failed request (not published any more) logs nothing.
        $this->actingAs($this->admin)->postJson(route('admin.coe.question-paper.unfreeze', $this->paper->id), ['remarks' => 'Again'])->assertStatus(422);
        $this->assertSame(4, QuestionPaperLog::where('question_paper_id', $this->paper->id)->count());
    }

    public function test_logs_screen_lists_entries_behind_its_permission(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.original', $this->paper->id))->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.translated', $this->paper->id))->assertOk();

        $this->actingAs($this->outsider)->get(route('admin.coe.question-paper-logs.index'))->assertForbidden();
        $this->actingAs($this->outsider)->getJson($this->logsPage())->assertForbidden();
        $this->actingAs($this->outsider)->post(route('admin.coe.question-paper-logs.export', 'csv'))->assertForbidden();

        // The page carries the filters, not the rows (they come a page at a time).
        $this->actingAs($this->admin)->get(route('admin.coe.question-paper-logs.index'))
            ->assertOk()
            ->assertSee('Question Paper Management Logs')
            ->assertSee('<option value="Test Log Drive">', false)
            ->assertDontSee('coe-log-badge--blue">Viewed', false)
            ->assertSee('serverSide: true', false);

        $rows = $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage(['drive' => 'Test Log Drive'])));
        $this->assertCount(2, $rows);
        $this->assertSame('<span class="coe-log-badge coe-log-badge--blue">Viewed</span>', $rows[0]['action']);
        $this->assertStringContainsString($this->paper->paper_code, $rows[0]['code']);
        $this->assertSame('Internal Network', $rows[0]['location']);
        $this->assertSame(['Translation', 'Exam Paper'], array_column($rows, 'module'));   // newest first

        // Translated tab: the translation's entries only.
        $rows = $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage(['drive' => 'Test Log Drive'], 'translated')));
        $this->assertSame(['Translation'], array_column($rows, 'module'));
    }

    /**
     * Optimization report #5: the log only grows, so the screen is server-side. One page
     * at a time; Drive / Batch / Faculty / Status, search and sort run in SQL; Download
     * gives every row they leave, not just the page.
     */
    public function test_logs_come_a_page_at_a_time_filtered_searched_and_sorted_on_the_server(): void
    {
        $original = route('admin.coe.question-paper.original', $this->paper->id);
        foreach (range(1, 12) as $i) {
            $this->actingAs($this->admin)->getJson($original.($i % 4 === 0 ? '?print=1' : ''))->assertOk();   // 9 Viewed, 3 Printed
        }
        $mine = ['drive' => 'Test Log Drive'];

        // A page of 10 out of the 12, the total counted in SQL.
        $json = $this->actingAs($this->admin)->getJson($this->logsPage($mine, 'all', ['length' => 10]))->assertOk()->json();
        $this->assertSame(12, $json['recordsFiltered']);
        $this->assertGreaterThanOrEqual(12, $json['recordsTotal']);
        $this->assertCount(10, $json['data']);
        $this->assertCount(2, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine, 'all', ['start' => 10, 'length' => 10]))));

        // Status, Batch, Faculty and search narrow it; a value nobody has gives nothing.
        $this->assertCount(3, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine + ['status' => 'Printed']))));
        $this->assertCount(12, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine + ['batch' => '2026']))));
        $faculty = trim((string) FacultyMaster::where('pk', $this->paper->faculty_master_pk)->value('full_name'));
        $this->assertCount(12, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine + ['faculty' => $faculty]))));
        $this->assertCount(0, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage(['drive' => 'No Such Drive']))));
        $this->assertCount(3, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine, 'all', ['search' => ['value' => 'printed '.$this->paper->paper_code]]))));
        $this->assertCount(0, $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine, 'all', ['search' => ['value' => '100%_']]))));

        // Sorted on the server: Action ascending puts Printed first.
        $rows = $this->rowsOf($this->actingAs($this->admin)->getJson($this->logsPage($mine, 'all', ['order' => [['column' => 6, 'dir' => 'asc']]])));
        $this->assertStringContainsString('>Printed<', $rows[0]['action']);
        $this->assertStringContainsString('>Viewed<', $rows[11]['action']);

        // A page never holds more than 200 rows, whatever it asks for.
        $this->actingAs($this->admin)->getJson($this->logsPage([], 'all', ['length' => 100000]))->assertOk();

        // Download: every matching row (not one page), the visible columns, the filter line.
        $csv = $this->actingAs($this->admin)->post(
            route('admin.coe.question-paper-logs.export', 'csv').'?cols=sno,action,code',
            $mine + ['status' => 'Printed', 'scope' => 'all', 'filters' => 'Drive Name: Test Log Drive']
        )->assertOk()->streamedContent();
        $this->assertSame(3, substr_count($csv, 'Printed'));
        $this->assertStringContainsString('Question Paper Code', $csv);
        $this->assertStringNotContainsString('IP Address', $csv);
        $this->assertStringContainsString('Drive Name: Test Log Drive', $csv);

        $this->actingAs($this->admin)->post(route('admin.coe.question-paper-logs.export', 'print'), $mine)
            ->assertOk()->assertSee('Question Paper Management Logs')->assertSee($this->paper->paper_code);
    }

    /** The DataTable's page request (as its ajax sends it), with the screen's filters. */
    private function logsPage(array $filters = [], string $scope = 'all', array $extra = []): string
    {
        return route('admin.coe.question-paper-logs.index', array_merge(
            ['scope' => $scope, 'draw' => 1, 'start' => 0, 'length' => 50, 'order' => [['column' => 1, 'dir' => 'desc']]],
            $filters,
            $extra
        ));
    }

    private function rowsOf($response): array
    {
        return $response->assertOk()->json('data');
    }

    public function test_location_is_internal_or_outside_network(): void
    {
        $this->assertSame('Internal Network', QuestionPaperLogger::location('192.168.1.23'));
        $this->assertSame('Internal Network', QuestionPaperLogger::location('10.0.0.5'));
        $this->assertSame('Outside Network', QuestionPaperLogger::location('8.8.8.8'));
        $this->assertSame('-', QuestionPaperLogger::location(null));
    }
}
