<?php

namespace Tests\Feature;

use App\Models\CourseMaster;
use App\Models\ExaminationDrive;
use App\Models\ComponentMaster;
use App\Models\ExaminationDriveComponentMap;
use App\Models\ExaminationDriveFacultyMap;
use App\Models\ExaminationTypeMaster;
use App\Models\FacultyMaster;
use App\Models\Notification;
use App\Models\QuestionPaper;
use App\Models\QuestionPaperLog;
use App\Models\SubjectMaster;
use App\Models\TermMaster;
use App\Models\User;
use App\Services\COE\QuestionPaperNotifier;
use App\Services\COE\RajbhashaPaperService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE → Question Paper (administrator): every subject owed on a drive, where its
 * paper stands, the files the admin may view and print (never Rajbhasha's unsent
 * translation, never as a download), unfreeze, and delete.
 */
class AdminQuestionPaperTest extends TestCase
{
    use DatabaseTransactions;

    private const PERMISSION = 'coe_question_paper';

    private User $admin;

    private User $outsider;

    private ExaminationDrive $drive;

    /** @var array<int, int> subject pks mapped on the drive */
    private array $subjects;

    private int $facultyPk;

    /** examination_drive_component_maps.id per subject index: one paper per component. */
    private array $components = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(QuestionPaper::DISK);

        // The outsider must not already hold the permission (on the dev DB the second
        // user does), so pick the first one who doesn't.
        $candidates = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->limit(50)->get();
        $outsider = $candidates->slice(1)->first(fn (User $u) => ! $u->getAllPermissions()->contains('name', self::PERMISSION));
        $users = collect([$candidates->first(), $outsider])->filter()->values();
        $this->facultyPk = (int) FacultyMaster::where('active_inactive', 1)->value('pk');
        $this->subjects = SubjectMaster::where('active_inactive', 1)->limit(4)->pluck('pk')->all();
        $typePk = ExaminationTypeMaster::value('pk');
        $termPk = TermMaster::value('pk');
        $coursePk = CourseMaster::value('pk');
        $componentPk = ComponentMaster::value('pk');
        if ($users->count() < 2 || ! $this->facultyPk || count($this->subjects) < 4 || ! $typePk || ! $termPk || ! $coursePk || ! $componentPk) {
            $this->markTestSkipped('Users / faculty / subjects / exam masters are missing.');
        }

        [$this->admin, $this->outsider] = [$users[0], $users[1]];
        $this->admin->givePermissionTo(self::PERMISSION);   // rolled back with the test
        if ($this->outsider->getAllPermissions()->contains('name', self::PERMISSION)) {
            $this->markTestSkipped('The second user already holds '.self::PERMISSION.'.');
        }

        $this->drive = ExaminationDrive::create([
            'drive_name' => 'Test Admin Drive',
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

        foreach ($this->subjects as $i => $subjectPk) {
            ExaminationDriveFacultyMap::create([
                'examination_drive_id' => $this->drive->id,
                'subject_master_pk' => $subjectPk,
                'faculty_master_pk' => $this->facultyPk,
                'created_date' => now(),
            ]);
            $this->components[$i] = (int) ExaminationDriveComponentMap::create([
                'examination_drive_id' => $this->drive->id,
                'subject_master_pk' => $subjectPk,
                'component_master_pk' => $componentPk,
                'max_marks' => 50,
                'passing_marks' => 25,
                'source' => 'Faculty',
                'weightage' => 100,
                'created_date' => now(),
            ])->id;
        }

        // Subject 0 owes a paper (no row); 1 is uploaded, with Rajbhasha; 2 is with
        // Rajbhasha, translated but not sent; 3 is published.
        $this->paper(1, QuestionPaper::STATUS_PENDING_RAJBHASHA);
        $this->paper(2, QuestionPaper::STATUS_TRANSLATED, true);
        $this->paper(3, QuestionPaper::STATUS_PUBLISHED, true);
    }

    public function test_needs_the_menu_permission(): void
    {
        $paper = $this->paperFor(3);

        $this->actingAs($this->outsider)->get(route('admin.coe.question-paper.index'))->assertForbidden();
        $this->actingAs($this->outsider)->getJson(route('admin.coe.question-paper.original', $paper->id))->assertForbidden();
        $this->actingAs($this->outsider)->postJson(route('admin.coe.question-paper.unfreeze', $paper->id))->assertForbidden();
        $this->actingAs($this->outsider)->deleteJson(route('admin.coe.question-paper.destroy', $paper->id))->assertForbidden();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paperFor(3)->status);
    }

    public function test_lists_every_owed_subject_with_its_admin_status(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->assertOk()->getContent();

        // Uploaded goes straight to Rajbhasha; translated-not-sent is still with Rajbhasha.
        $this->assertSame('pending-faculty', $this->statusOf($html, 0));
        $this->assertSame('pending-rajbhasha', $this->statusOf($html, 1));
        $this->assertSame('pending-rajbhasha', $this->statusOf($html, 2));
        $this->assertSame('published', $this->statusOf($html, 3));
    }

    public function test_a_paper_without_a_component_is_still_listed(): void
    {
        // A paper made before papers went per component, for a subject with no component left.
        $paper = $this->paperFor(1);
        $paper->update(['examination_drive_component_map_id' => null, 'paper_code' => 'QP-LEGACY-'.$paper->id]);

        $html = $this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->assertOk()->getContent();
        $legacy = collect(explode('</tr>', $html))->first(fn ($row) => str_contains($row, '<td>QP-LEGACY-'.$paper->id.'</td>'));
        $this->assertNotNull($legacy);
        $this->assertStringContainsString('coe-state--pending-rajbhasha', $legacy);
        // Its component's row is owed again, as a new paper.
        $this->assertSame('pending-faculty', $this->statusOf($html, 1));

        // Optimization report #6: an orphan's own drive and component load only for orphans;
        // the row still names its drive and batch, and a paper whose component left the
        // subject's list still names that component.
        $moved = $this->paperFor(2);
        $componentName = (string) \App\Models\ExaminationDriveComponentMap::with('component')->find($this->components[2])?->component?->component_name;
        ExaminationDriveComponentMap::whereKey($this->components[2])->update(['subject_master_pk' => null]);   // no longer the subject's

        $rows = app(\App\Services\COE\AdminPaperService::class)->papers()->keyBy('code');
        $this->assertSame('Test Admin Drive', $rows['QP-LEGACY-'.$paper->id]['drive']);
        $this->assertSame('2026', $rows['QP-LEGACY-'.$paper->id]['batch']);
        $this->assertSame('-', $rows['QP-LEGACY-'.$paper->id]['component']);
        $this->assertSame('Test Admin Drive', $rows[$moved->paper_code]['drive']);
        $this->assertSame(trim($componentName) !== '' ? trim($componentName) : '-', $rows[$moved->paper_code]['component']);
    }

    public function test_the_cached_list_follows_every_change(): void
    {
        config(['cache.redis_backed_unified_store' => 'array']);   // the cache really on, without a Redis server
        $status = fn (int $i) => $this->statusOf($this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->assertOk()->getContent(), $i);

        $this->assertSame('published', $status(3));
        // Served from the cache: a raw edit that moves neither a modified date nor the epoch does not show yet.
        \DB::table('question_papers')->where('id', $this->paperFor(3)->id)->update(['status' => QuestionPaper::STATUS_PENDING_RAJBHASHA]);
        $this->assertSame('published', $status(3));
        // ... but the paper itself is checked in the database, never in the cache.
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.translated', $this->paperFor(3)->id))->assertNotFound();
        \DB::table('question_papers')->where('id', $this->paperFor(3)->id)->update(['status' => QuestionPaper::STATUS_PUBLISHED]);

        // A write on this screen shows on the next load.
        $this->actingAs($this->admin)->postJson(route('admin.coe.question-paper.unfreeze', $this->paperFor(3)->id), ['remarks' => 'Typo'])->assertOk();
        $this->assertSame('pending-faculty', $status(3));
        // So does a change made elsewhere (the source fingerprint).
        $this->travel(5)->seconds();   // modified_date is to the second
        QuestionPaper::whereKey($this->paperFor(1)->id)->delete();
        $this->assertSame('pending-faculty', $status(1));
    }

    public function test_the_cached_list_never_gives_one_viewer_anothers_files(): void
    {
        config(['cache.redis_backed_unified_store' => 'array']);
        $super = User::role('Super Admin')->first() ?? $this->markTestSkipped('Needs a Super Admin.');
        // Gated: an objective paper whose faculty ticked nobody, so only Super Admin may open it here.
        $this->paperFor(3)->update(['answer_key' => ['A' => ['A']], 'answer_key_viewers' => []]);
        $locked = fn (User $u) => $this->actingAs($u)->get(route('admin.coe.question-paper.index'))->assertOk()
            ->viewData('papers')->firstWhere('paper_id', $this->paperFor(3)->id);

        foreach ([1, 2] as $load) {   // filled, then served from the cache
            $this->assertNotNull($locked($super)['original_file']);
            $this->assertNull($locked($this->admin)['original_file']);
            $this->assertNotNull($locked($this->admin)['locked']);
        }
    }

    public function test_translated_tab_lists_only_papers_with_a_sent_translation(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('admin.coe.question-paper.index', ['scope' => 'translated']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($this->code(3), $html);
        foreach ([0, 1, 2] as $i) {
            $this->assertStringNotContainsString($this->code($i), $html);
        }
    }

    public function test_admin_never_gets_rajbhashas_draft(): void
    {
        // Rajbhasha's unsent translation.
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.translated', $this->paperFor(2)->id))->assertNotFound();

        // An uploaded original, and a sent / published translation.
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.original', $this->paperFor(1)->id))->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.original', $this->paperFor(2)->id))->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.original', $this->paperFor(3)->id))->assertOk();
        $this->actingAs($this->admin)->getJson(route('admin.coe.question-paper.translated', $this->paperFor(3)->id))
            ->assertOk()
            ->assertJson(['format' => 'docx', 'content' => base64_encode('hindi 3')]);
    }

    public function test_papers_are_viewed_and_printed_never_downloaded(): void
    {
        $url = route('admin.coe.question-paper.original', $this->paperFor(3)->id);

        $response = $this->actingAs($this->admin)->getJson($url)->assertOk();
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        // Opening the address in the browser gets no file.
        $this->actingAs($this->admin)->get($url)->assertNotFound();

        // Unfreeze on the published row only; Print enabled there only; no Delete or Download.
        $html = $this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->getContent();
        foreach ([0, 1, 2, 3] as $i) {
            $row = $this->rowOf($html, $i);
            $this->assertSame($i === 3, str_contains($row, 'coe-act--unfreeze'), "Unfreeze on row $i");
            $this->assertSame($i === 3 ? 2 : 0, substr_count($row, 'data-coe-print='), "Print on row $i");
            $this->assertStringNotContainsString('coe-act--del', $row);
            $this->assertStringNotContainsString('Download', $row);
        }
    }

    public function test_unfreeze_sends_a_published_paper_back_to_the_faculty(): void
    {
        $paper = $this->paperFor(3);
        $paper->update(['frozen_at' => now(), 'frozen_by' => $this->admin->pk]);

        $url = route('admin.coe.question-paper.unfreeze', $paper->id);

        // Remarks are required (blank or missing), and may be at most 500 characters.
        foreach ([[], ['remarks' => '   ']] as $body) {
            $this->actingAs($this->admin)->postJson($url, $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['remarks' => 'Enter the reason for unfreezing.']);
        }
        $this->actingAs($this->admin)->postJson($url, ['remarks' => str_repeat('a', 501)])
            ->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paperFor(3)->status);

        // Not published: refused.
        $this->actingAs($this->admin)->postJson(route('admin.coe.question-paper.unfreeze', $this->paperFor(2)->id), ['remarks' => 'Typo'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper');
        $this->assertSame(QuestionPaper::STATUS_TRANSLATED, $this->paperFor(2)->status);

        $this->actingAs($this->admin)->postJson($url, ['remarks' => '  Question 4 has the wrong marks.  '])
            ->assertOk()
            ->assertJson(['message' => 'Question paper unfrozen. It is back with the faculty for verification.']);

        $paper = $this->paperFor(3);
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertNull($paper->frozen_at);
        $this->assertNull($paper->frozen_by);
        $this->assertSame('Question 4 has the wrong marks.', $paper->unfreeze_remarks);
        $this->assertNotNull($paper->translated_file_path);   // the faculty verifies the same translation

        // Logged with the version and the reason.
        $log = QuestionPaperLog::where('question_paper_id', $paper->id)->where('action', 'Unfrozen')->sole();
        $this->assertSame(['COE', 'V'.$paper->version.' · Question 4 has the wrong marks.'], [$log->role, $log->detail]);

        $html = $this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->getContent();
        $this->assertSame('pending-faculty', $this->statusOf($html, 3));
        $this->assertStringNotContainsString('coe-act--unfreeze', $this->rowOf($html, 3));

        // Only once.
        $this->actingAs($this->admin)->postJson($url, ['remarks' => 'Again'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');
    }

    public function test_unfreeze_and_delete_ring_the_faculty_and_rajbhasha(): void
    {
        $rajbhasha = $this->outsider;
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $paper = $this->paperFor(3);

        $this->actingAs($this->admin)->postJson(route('admin.coe.question-paper.unfreeze', $paper->id), ['remarks' => 'Wrong marks.'])->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('admin.coe.question-paper.destroy', $paper->id))->assertOk();

        $subject = $paper->displayName().' ('.$paper->paper_code.')';   // "Subject — Component (code)"
        $expected = fn (string $module) => [
            [$module, 'Question Paper Reopened', 'The published question paper for '.$subject.' has been reopened and is pending verification. Remarks: Wrong marks.'],
            [$module, 'Question Paper Deleted', 'The question paper for '.$subject.' has been deleted. Please contact COE if this was unexpected.'],
        ];
        $this->assertSame($expected(QuestionPaperNotifier::MODULE_RAJBHASHA), $this->bell($rajbhasha->user_id, $paper->id));

        // The faculty, when their login is linked (employee_master_pk = user_credentials.user_id).
        $facultyUserId = (int) FacultyMaster::whereKey($this->facultyPk)->value('employee_master_pk');
        if (User::where('user_id', $facultyUserId)->exists()) {
            $this->assertSame($expected(QuestionPaperNotifier::MODULE_FACULTY), $this->bell($facultyUserId, $paper->id));
        }
        // The admin is not told of their own action.
        $this->assertSame([], $this->bell($this->admin->user_id, $paper->id));
    }

    public function test_delete_removes_the_paper_and_files_and_the_faculty_starts_over(): void
    {
        $paper = $this->paperFor(3);
        [$original, $translated] = [$paper->original_file_path, $paper->translated_file_path];

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.coe.question-paper.destroy', $paper->id))
            ->assertOk()
            ->assertJson(['message' => 'Question paper deleted.']);

        $this->assertNull($this->paperFor(3));
        $this->assertNotNull(QuestionPaper::withTrashed()->find($paper->id));   // the record stays
        Storage::disk(QuestionPaper::DISK)->assertMissing($original);
        Storage::disk(QuestionPaper::DISK)->assertMissing($translated);

        // Still listed, back with the faculty.
        $html = $this->actingAs($this->admin)->get(route('admin.coe.question-paper.index'))->getContent();
        $this->assertSame('pending-faculty', $this->statusOf($html, 3));

        $this->actingAs($this->admin)->deleteJson(route('admin.coe.question-paper.destroy', $paper->id))->assertNotFound();
    }

    private function paper(int $i, string $status, bool $translated = false): QuestionPaper
    {
        $dir = 'coe/question-papers/'.$this->drive->id;
        Storage::disk(QuestionPaper::DISK)->put("$dir/o$i.docx", "original $i");
        if ($translated) {
            Storage::disk(QuestionPaper::DISK)->put("$dir/t$i.docx", "hindi $i");
        }

        return QuestionPaper::create([
            'examination_drive_id' => $this->drive->id,
            'subject_master_pk' => $this->subjects[$i],
            'examination_drive_component_map_id' => $this->components[$i],
            'faculty_master_pk' => $this->facultyPk,
            'paper_code' => $this->code($i),
            'paper_name' => "Subject $i",
            'deadline' => '2026-12-01',
            'original_file_path' => "$dir/o$i.docx",
            'original_file_name' => $this->code($i).'_v1.docx',
            'translated_file_path' => $translated ? "$dir/t$i.docx" : null,
            'translated_file_name' => $translated ? $this->code($i).'_hindi.docx' : null,
            'version' => 1,
            'status' => $status,
        ]);
    }

    /** [module, title, message] of the question paper bell notifications user $userId got for $paperId. */
    private function bell(int $userId, int $paperId): array
    {
        return Notification::where('receiver_user_id', $userId)
            ->where('type', QuestionPaperNotifier::TYPE)->where('reference_pk', $paperId)
            ->orderBy('pk')->get()->map(fn ($n) => [$n->module_name, $n->title, $n->message])->all();
    }

    /** The badge key on the list row of subject $i (the page lists every drive, not just this one). */
    private function statusOf(string $html, int $i): ?string
    {
        return preg_match('/coe-state coe-state--([a-z-]+)/', $this->rowOf($html, $i), $m) ? $m[1] : null;
    }

    /** The list row of subject $i, as HTML. */
    private function rowOf(string $html, int $i): string
    {
        foreach (explode('</tr>', $html) as $row) {
            if (str_contains($row, '<td>'.$this->code($i).'</td>')) {
                return $row;
            }
        }

        return '';
    }

    private function paperFor(int $i): ?QuestionPaper
    {
        return QuestionPaper::where('examination_drive_component_map_id', $this->components[$i])->first();
    }

    private function code(int $i): string
    {
        $component = ExaminationDriveComponentMap::find($this->components[$i]);

        return sprintf('QP-%d-%03d-%02d', $this->drive->id, $this->subjects[$i], $component->component_master_pk);
    }
}
