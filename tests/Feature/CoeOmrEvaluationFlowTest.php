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
}
