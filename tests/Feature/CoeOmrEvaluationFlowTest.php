<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Omr\Models\Exam;
use Omr\Models\Sheet;
use Tests\TestCase;

/**
 * COE -> OMR Evaluation: the OMR module (Sargam-2.0/omr) runs inside Sargam: Sargam's login and
 * the coe_omr_evaluation permission, Sargam's database (exams, sheets, candidates), and a scan is
 * read during its upload (sync queue).
 */
class CoeOmrEvaluationFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::role('Super Admin')->first();
        if (! $admin || ! Schema::hasTable('exams') || ! Schema::hasTable('sheets') || ! Schema::hasTable('candidates')) {
            $this->markTestSkipped('Needs a Super Admin and the OMR tables (exams, sheets, candidates).');
        }
        $this->admin = $admin;
        Storage::fake('local');

        $this->exam = Exam::create(['name' => 'ZZ OMR Evaluation Test', 'total_questions' => 150, 'marks_correct' => 1, 'marks_wrong' => 0]);
    }

    /** A user who is not Super Admin and does not hold coe_omr_evaluation. */
    private function outsider(): ?User
    {
        foreach (User::query()->limit(200)->get() as $u) {
            if (! $u->hasRole('Super Admin') && ! $u->hasPermissionTo('coe_omr_evaluation')) {
                return $u;
            }
        }

        return null;
    }

    /** Uploads the blank LBSNAA sheet in 1 MB chunks, as the page's uploader does. */
    private function uploadBlankSheet(): \Illuminate\Testing\TestResponse
    {
        $bytes = file_get_contents(base_path('omr/resources/omr/LBSNAA_OMR_Sheet_blank.jpg'));
        $parts = str_split($bytes, (int) config('omr.chunk_size'));
        $response = null;
        foreach ($parts as $i => $part) {
            $response = $this->actingAs($this->admin)->post(route('admin.coe.omr.exams.upload.chunk', $this->exam), [
                'upload_id' => 'zztest-upload-01',
                'index' => $i,
                'total' => count($parts),
                'filename' => 'zz_blank_sheet.jpg',
                'chunk' => UploadedFile::fake()->createWithContent(sprintf('%05d.part', $i), $part),
            ], ['Accept' => 'application/json']);
        }

        return $response;
    }

    public function test_only_sargam_users_with_the_menu_permission_open_omr(): void
    {
        $this->get(route('admin.coe.omr.dashboard'))->assertRedirect();

        $outsider = $this->outsider();
        if ($outsider) {
            $this->actingAs($outsider)->get(route('admin.coe.omr.dashboard'))->assertForbidden();
        }

        $this->actingAs($this->admin)->get(route('admin.coe.omr.dashboard'))
            ->assertOk()->assertSee('OMR Evaluation')->assertSee('Exams &amp; results', false);
    }

    public function test_the_omr_pages_render_inside_sargam(): void
    {
        $this->actingAs($this->admin);
        foreach ([
            route('admin.coe.omr.exams.index'),
            route('admin.coe.omr.exams.create'),
            route('admin.coe.omr.exams.show', $this->exam),
            route('admin.coe.omr.exams.edit', $this->exam),
            route('admin.coe.omr.exams.grid', $this->exam),
            route('admin.coe.omr.exams.upload', $this->exam),
            route('admin.coe.omr.exams.candidates', $this->exam),
            route('admin.coe.omr.exams.designer', $this->exam),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('admin.coe.omr.asset', 'js/uploader.js'))->assertOk();
        $this->get(route('admin.coe.omr.asset', 'css/omr-scoped.css'))->assertOk();
        $this->get(route('admin.coe.omr.asset', '../OmrServiceProvider.php'))->assertNotFound();
    }

    public function test_an_uploaded_scan_is_read_during_the_upload(): void
    {
        $this->uploadBlankSheet()->assertOk()->assertJson(['done' => true]);

        $sheet = $this->exam->sheets()->first();
        $this->assertNotNull($sheet, 'No sheet row for the upload.');
        // read at once (sync): the blank sheet has no roll number marked, so it waits for review
        $this->assertSame('review', $sheet->status, (string) $sheet->error);
        $this->assertTrue(Storage::disk('local')->exists($sheet->path));
    }

    public function test_verifying_a_sheet_records_the_sargam_user_and_the_candidate_list_names_it(): void
    {
        $this->uploadBlankSheet()->assertOk();
        $sheet = $this->exam->sheets()->firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.coe.omr.exams.candidates.import', $this->exam), [
            'list' => "ZZ0001, Asha Verma\nZZ0002, Ravi Kumar",
            'mode' => 'replace',
        ])->assertRedirect();
        $this->assertSame(2, $this->exam->candidates()->count());

        $this->actingAs($this->admin)->put(route('admin.coe.omr.sheets.update', $sheet), [
            'roll_number' => 'ZZ0001',
            'answers' => [],
        ])->assertRedirect();

        $sheet = Sheet::findOrFail($sheet->id);
        $this->assertSame('verified', $sheet->status);
        $this->assertSame('ZZ0001', $sheet->roll_number);
        $this->assertSame('Asha Verma', $sheet->candidate_name);
        $this->assertSame((int) $this->admin->getKey(), (int) $sheet->reviewed_by);
    }

    public function test_only_the_picked_answer_key_type_changes_the_key(): void
    {
        $this->exam->update(['total_questions' => 5]);
        $this->exam->forceFill(['answer_key' => ['default' => ['A', 'C', 'B', 'D', 'A'], 'B' => ['D', 'D', 'D', 'D', 'D']]])->save();

        $html = $this->actingAs($this->admin)->get(route('admin.coe.omr.exams.edit', $this->exam))->assertOk()->getContent();
        foreach (['scan', 'input', 'csv', 'system'] as $type) {
            $this->assertStringContainsString('name="key_source" value="'.$type.'"', $html);
            $this->assertStringContainsString('data-key-section="'.$type.'"', $html);
        }
        $this->assertStringContainsString('5 of 5 answers set', $html);

        $save = fn (array $extra) => $this->actingAs($this->admin)->put(route('admin.coe.omr.exams.update', $this->exam),
            ['name' => 'ZZ OMR Evaluation Test', 'total_questions' => 6, 'marks_correct' => 1, 'marks_wrong' => 0] + $extra)
            ->assertSessionHasNoErrors();

        // System (or Scan / CSV with no file): the key stays, fitted to the new question count;
        // typed text that came along anyway is not taken.
        $save(['key_source' => 'system', 'key' => ['default' => 'BBBBBB']]);
        $this->assertEquals(['default' => ['A', 'C', 'B', 'D', 'A', ''], 'B' => ['D', 'D', 'D', 'D', 'D', '']], $this->exam->fresh()->answer_key);

        // Input: the typed boxes are the key (a series left empty has no key of its own).
        $save(['key_source' => 'input', 'key' => ['default' => 'CCCCCC']]);
        $this->assertSame(['default' => ['C', 'C', 'C', 'C', 'C', 'C']], $this->exam->fresh()->answer_key);
    }

    public function test_an_unreadable_key_sheet_is_an_error_and_keeps_the_key(): void
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->markTestSkipped('Reading a scan needs the GD extension.');
        }
        $this->exam->forceFill(['answer_key' => ['default' => array_fill(0, 150, 'A')]])->save();

        // The blank LBSNAA sheet has no answer marked: nothing to read into the key.
        $this->actingAs($this->admin)->put(route('admin.coe.omr.exams.update', $this->exam), [
            'name' => 'ZZ OMR Evaluation Test', 'total_questions' => 150, 'marks_correct' => 1, 'marks_wrong' => 0,
            'key_source' => 'scan', 'key_scan_series' => 'default',
            'key_scan' => UploadedFile::fake()->createWithContent('key.jpg', file_get_contents(base_path('omr/resources/omr/LBSNAA_OMR_Sheet_blank.jpg'))),
        ])->assertRedirect(route('admin.coe.omr.exams.edit', $this->exam))
            ->assertSessionHas('err', fn ($m) => str_contains($m, 'could not be read: no answer was found') && str_contains($m, 'The key was not changed.'))
            ->assertSessionHas('ok', fn ($m) => ! str_contains($m, 'Answer key uploaded'));

        $exam = $this->exam->fresh();
        $this->assertSame(array_fill(0, 150, 'A'), $exam->answer_key['default']);
        $this->assertNull($exam->key_scan_path);
    }

    public function test_a_scan_of_another_layout_is_refused_at_upload_and_a_failed_sheet_can_take_its_design(): void
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->markTestSkipped('Reading a scan needs the GD extension.');
        }
        $design = \Omr\Services\SheetDesign::newDefaults();
        $built = (new \Omr\Services\SheetDesign())->build($design);
        $custom = fn () => $this->exam->forceFill(['sheet_design' => $design, 'sheet_template' => $built['template'], 'total_questions' => $built['questions']])->save();

        // Upload: this exam has its own design and the scan is the standard sheet: refused at once, nothing kept.
        $custom();
        $this->uploadBlankSheet()->assertStatus(422)
            ->assertJson(['message' => 'Not this exam’s OMR sheet: it is the standard LBSNAA sheet, but this exam uses its own sheet design. Use this exam’s printed sheets, or switch this exam to the standard sheet first, then upload again.']);
        $this->assertSame(0, $this->exam->sheets()->count());

        // A sheet that fails later (read again after the design changed) names the layout, and its page
        // offers to take it.
        $this->exam->forceFill(['sheet_design' => null, 'sheet_template' => null, 'total_questions' => 150])->save();
        $this->uploadBlankSheet()->assertOk();
        $sheet = $this->exam->sheets()->first();
        $custom();
        $this->actingAs($this->admin)->post(route('admin.coe.omr.exams.reprocess-failed', $this->exam));
        \Omr\Models\Sheet::whereKey($sheet->id)->update(['status' => 'pending']);
        \Omr\Jobs\ProcessOmrSheet::dispatch($sheet->id);
        $sheet->refresh();
        $this->assertSame('failed', $sheet->status);
        $this->assertStringContainsString('lines up with the standard LBSNAA sheet', (string) $sheet->error);
        $this->assertSame(['standard' => true], $sheet->printedForOtherLayout());
        $this->actingAs($this->admin)->get(route('admin.coe.omr.sheets.show', $sheet))->assertOk()
            ->assertSee('Use the standard LBSNAA sheet for this exam');

        $this->actingAs($this->admin)->post(route('admin.coe.omr.exams.adopt-design', $this->exam), ['from' => 'standard'])
            ->assertRedirect(route('admin.coe.omr.exams.show', $this->exam))
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '1 failed sheets read again'));
        $this->assertFalse($this->exam->fresh()->hasCustomSheet());
        $this->assertSame('review', $sheet->fresh()->status);
    }

    public function test_the_results_page_and_export_leave_out_marks_and_result_unless_switched_on(): void
    {
        $this->exam->forceFill(['total_questions' => 5, 'max_marks' => 90, 'passing_marks' => 60, 'answer_key' => ['default' => ['A', 'B', 'C', 'D', 'A']]])->save();
        $this->exam->sheets()->create(['upload_name' => 'zz.jpg', 'path' => 'zz/zz.jpg', 'candidate_name' => 'ZZ Candidate', 'roll_number' => 'ZZ001',
            'status' => 'verified', 'correct' => 5, 'score' => 5, 'percentage' => 100, 'max_questions' => 5]);
        $export = fn () => $this->actingAs($this->admin)->get(route('admin.coe.omr.exams.export.summary', $this->exam))->streamedContent();

        // Off (default): marks go to Result Entry; Pass / Fail comes later from Merit & Ranking.
        $html = $this->actingAs($this->admin)->get(route('admin.coe.omr.exams.show', $this->exam))->assertOk()->getContent();
        $this->assertStringNotContainsString('Marks /90', $html);
        $this->assertStringNotContainsString('<th>Result</th>', $html);
        $this->assertStringNotContainsString('pass 60 of 90', $html);
        $csv = $export();
        $this->assertStringNotContainsString('Result', strtok($csv, "\n"));
        $this->assertStringContainsString('ZZ Candidate', $csv);

        config(['omr.show_marks_and_result' => true]);
        $html = $this->actingAs($this->admin)->get(route('admin.coe.omr.exams.show', $this->exam))->getContent();
        $this->assertStringContainsString('Marks /90', $html);
        $this->assertStringContainsString('<th>Result</th>', $html);
        $this->assertStringContainsString('"Passing marks",Result', strtok($export(), "\n"));
    }
}
