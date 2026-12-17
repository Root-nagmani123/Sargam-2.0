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
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE → My Question Paper (Rajbhasha) and the faculty's verification:
 * an added paper is translated in the editor, sent for approval, and the
 * faculty freezes it (OTP) to publish. Hits the real routes.
 */
class RajbhashaQuestionPaperTest extends TestCase
{
    use DatabaseTransactions;

    /** A translation as written in the editor. */
    private const HINDI = '<h4>लघु उत्तरीय प्रश्न</h4><p>1. लोक प्रशासन को परिभाषित कीजिए।</p>';

    private User $faculty;

    private User $rajbhasha;

    private User $outsider;

    private ExaminationDriveFacultyMap $map;

    /** The subject's component on the drive: the faculty's list id for its paper (one paper per component). */
    private int $paperId;

    private QuestionPaper $paper;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(QuestionPaper::DISK);

        $this->faculty = User::role('Faculty')->get()
            ->first(fn (User $u) => FacultyMaster::where('employee_master_pk', $u->user_id)->exists())
            ?? $this->markTestSkipped('No Faculty-role user linked to faculty_master.');

        $nonFaculty = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Faculty', 'Internal Faculty', 'Guest Faculty', 'CC', 'ACC', 'Super Admin']))
            ->where('user_category', '!=', 'F')
            ->limit(2)
            ->get();
        if ($nonFaculty->count() < 2) {
            $this->markTestSkipped('Need two non-faculty users.');
        }
        // Rajbhasha is whoever holds the permission; given directly here, rolled back with the test.
        [$this->rajbhasha, $this->outsider] = [$nonFaculty[0], $nonFaculty[1]];
        $this->rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);
        // The View Original Paper OTP goes to this number (rolled back with the test).
        DB::table('user_credentials')->where('pk', $this->rajbhasha->pk)->update(['mobile_no' => '9876501234']);
        $this->rajbhasha->refresh();
        if ($this->outsider->can(RajbhashaPaperService::PERMISSION)) {
            $this->markTestSkipped('The second non-faculty user already has the Rajbhasha permission.');
        }

        $typePk = ExaminationTypeMaster::value('pk');
        $termPk = TermMaster::value('pk');
        $coursePk = CourseMaster::value('pk');
        $subjectPk = SubjectMaster::where('active_inactive', 1)->value('pk');
        $componentPk = ComponentMaster::value('pk');
        if (! $typePk || ! $termPk || ! $coursePk || ! $subjectPk || ! $componentPk) {
            $this->markTestSkipped('Exam type / term / course / subject / component master rows are missing.');
        }

        $drive = ExaminationDrive::create([
            'drive_name' => 'Test Rajbhasha Drive',
            'examination_type_master_pk' => $typePk,
            'term_master_pk' => $termPk,
            'course_master_pk' => $coursePk,
            'phase' => '2026',
            'academic_session' => 2026,
            'status' => 1,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
            'cc_status' => ExaminationDrive::CC_APPROVED,   // papers are only uploaded on an approved drive
            'created_date' => now(),
        ]);

        $facultyPk = FacultyMaster::where('employee_master_pk', $this->faculty->user_id)->value('pk');
        FacultyMaster::where('pk', $facultyPk)->update(['mobile_no' => '9876543210']);

        $this->map = ExaminationDriveFacultyMap::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'faculty_master_pk' => $facultyPk,
            'created_date' => now(),
        ]);
        $this->paperId = (int) ExaminationDriveComponentMap::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'component_master_pk' => $componentPk,
            'max_marks' => 50,
            'passing_marks' => 25,
            'source' => 'Faculty',
            'weightage' => 100,
            'created_date' => now(),
        ])->id;

        // A paper the faculty has uploaded: it reaches Rajbhasha straight away.
        $code = sprintf('QP-%d-%03d-%02d', $drive->id, $subjectPk, $componentPk);
        Storage::disk(QuestionPaper::DISK)->put('coe/question-papers/'.$drive->id.'/orig.docx', 'original paper');
        $this->paper = QuestionPaper::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'examination_drive_component_map_id' => $this->paperId,
            'faculty_master_pk' => $facultyPk,
            'paper_code' => $code,
            'paper_name' => 'Test Subject',
            'deadline' => '2026-12-01',
            'original_file_path' => 'coe/question-papers/'.$drive->id.'/orig.docx',
            'original_file_name' => $code.'_v1.docx',
            'version' => 1,
            'status' => QuestionPaper::STATUS_PENDING_RAJBHASHA,
        ]);
    }

    public function test_only_rajbhasha_gets_in(): void
    {
        $this->actingAs($this->outsider)->get(route('admin.coe.my-question-paper.index'))->assertForbidden();
        $this->actingAs($this->faculty)->get(route('admin.coe.my-question-paper.index'))->assertForbidden();
        $this->actingAs($this->outsider)
            ->postJson(route('admin.coe.my-question-paper.translation.store', $this->paper->id), ['paper_html' => self::HINDI])
            ->assertForbidden();
        $this->actingAs($this->outsider)->getJson(route('admin.coe.my-question-paper.original', $this->paper->id))->assertForbidden();
        $this->actingAs($this->outsider)->get(route('admin.coe.my-question-paper.translate', $this->paper->id))->assertForbidden();

        $this->actingAs($this->rajbhasha)
            ->get(route('admin.coe.my-question-paper.index'))
            ->assertOk()
            ->assertSee($this->paper->paper_code)
            ->assertSee('data-coe-state="pending"', false)
            ->assertSee(route('admin.coe.my-question-paper.translate', $this->paper->id), false);
    }

    public function test_rajbhasha_views_the_original_but_never_downloads_it(): void
    {
        $url = route('admin.coe.my-question-paper.original', $this->paper->id);
        $this->verifyViewOtp($this->sendViewOtp())->assertOk();

        // Opening the address in the browser gets no file (and does not use up the OTP).
        $this->actingAs($this->rajbhasha)->get($url)->assertNotFound();

        // An older .docx upload: the browser lays it out from base64.
        $response = $this->actingAs($this->rajbhasha)->getJson($url)
            ->assertOk()
            ->assertJson(['format' => 'docx', 'content' => base64_encode('original paper')]);
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('ID '.$this->rajbhasha->getAuthIdentifier(), $response->json('watermark'));
    }

    public function test_the_original_needs_a_fresh_otp_for_every_view(): void
    {
        $url = route('admin.coe.my-question-paper.original', $this->paper->id);

        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.index'))
            ->assertOk()->assertSee('Verify OTP')->assertSee('+91 ******1234');

        // No OTP, no paper.
        $this->actingAs($this->rajbhasha)->getJson($url)->assertForbidden();

        // A wrong OTP opens nothing.
        $otp = $this->sendViewOtp();
        $this->verifyViewOtp($otp === '00000' ? '11111' : '00000')
            ->assertUnprocessable()->assertJsonPath('errors.otp.0', 'The OTP is incorrect.');
        $this->actingAs($this->rajbhasha)->getJson($url)->assertForbidden();

        // The right one opens it once; the code itself is used up too.
        $this->verifyViewOtp($otp)->assertOk();
        $this->actingAs($this->rajbhasha)->getJson($url)->assertOk();
        $this->actingAs($this->rajbhasha)->getJson($url)->assertForbidden();
        $this->verifyViewOtp($otp)->assertUnprocessable();

        // An OTP is for its own paper only.
        $other = $this->paper->replicate();
        $other->paper_code .= '-B';
        $other->examination_drive_component_map_id = null;   // one paper per component
        $other->save();
        $this->verifyViewOtp($this->sendViewOtp())->assertOk();
        $this->actingAs($this->rajbhasha)->getJson(route('admin.coe.my-question-paper.original', $other->id))->assertForbidden();

        // Only Rajbhasha can ask for one.
        $this->actingAs($this->outsider)->postJson(route('admin.coe.my-question-paper.original-otp', $this->paper->id))->assertForbidden();
    }

    public function test_a_new_login_needs_the_otp_again(): void
    {
        $url = route('admin.coe.my-question-paper.original', $this->paper->id);

        // Verified, then logged out before the viewer opened: the pass goes with the session.
        $this->verifyViewOtp($this->sendViewOtp())->assertOk();
        $this->actingAs($this->rajbhasha)->get(route('get.logout'))->assertRedirect('/');
        $this->actingAs($this->rajbhasha)->getJson($url)->assertForbidden();

        // Verified, then the session expired: logged in again, the OTP is asked for again.
        $this->verifyViewOtp($this->sendViewOtp())->assertOk();
        $this->app['session']->flush();
        $this->actingAs($this->rajbhasha)->getJson($url)->assertForbidden();

        // The same process as the first time: OTP, then the paper.
        $this->verifyViewOtp($this->sendViewOtp())->assertOk();
        $this->actingAs($this->rajbhasha)->getJson($url)->assertOk();
    }

    public function test_view_otp_needs_a_mobile_number(): void
    {
        DB::table('user_credentials')->where('pk', $this->rajbhasha->pk)->update(['mobile_no' => null]);
        if ($this->rajbhasha->user_id) {
            DB::table('employee_master')->where('pk', $this->rajbhasha->user_id)->update(['mobile' => null]);
        }

        $this->actingAs($this->rajbhasha->fresh())
            ->postJson(route('admin.coe.my-question-paper.original-otp', $this->paper->id))
            ->assertUnprocessable()
            ->assertJsonPath('errors.otp.0', 'There is no mobile number on your user record to send the OTP to. Contact the COE office.');
    }

    public function test_translate_page_starts_from_the_faculty_paper(): void
    {
        $url = route('admin.coe.my-question-paper.translate', $this->paper->id);

        // An older .docx original: nothing to start from, so the first template.
        $this->actingAs($this->rajbhasha)->get($url)
            ->assertOk()
            ->assertSee('Translate Question Paper')
            ->assertSee('Standard Question Paper')
            ->assertSee('var STARTS_FROM_COPY = false', false)
            ->assertSee('CoePaperGuard.guard(', false)
            ->assertSee('ID '.$this->rajbhasha->getAuthIdentifier());

        // A paper written in the editor: translated in place.
        $path = 'coe/question-papers/'.$this->paper->examination_drive_id.'/orig.html';
        Storage::disk(QuestionPaper::DISK)->put($path, '<!DOCTYPE html><html><body><p>Q1 Define governance.</p></body></html>');
        $this->paper->update(['original_file_path' => $path, 'original_file_name' => $this->paper->paper_code.'_v1.html']);

        $this->actingAs($this->rajbhasha)->get($url)
            ->assertOk()
            ->assertSee('<div id="qpaperEditor"><p>Q1 Define governance.</p></div>', false)
            ->assertSee('var STARTS_FROM_COPY = true', false);
    }

    public function test_covering_the_paper_on_the_translate_page_is_logged(): void
    {
        $url = route('admin.coe.my-question-paper.hidden', $this->paper->id);

        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper->id))
            ->assertOk()
            ->assertSee('var HIDDEN_URL = "'.str_replace('/', '\/', $url).'"', false);

        $this->actingAs($this->rajbhasha)->post($url, ['reason' => 'left'])->assertNoContent();
        $log = QuestionPaperLog::latest('id')->first();
        $this->assertSame([$this->paper->id, 'Rajbhasha', 'Translation', 'Paper Hidden', 'Window left'],
            [$log->question_paper_id, $log->role, $log->module, $log->action, $log->detail]);

        $this->actingAs($this->rajbhasha)->postJson($url, ['reason' => 'anything'])->assertUnprocessable();
        $this->actingAs($this->outsider)->post($url, ['reason' => 'left'])->assertForbidden();
    }

    public function test_translate_then_edit_then_delete_the_translation(): void
    {
        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI.'<script>alert(1)</script>'])
            ->assertOk()
            ->assertJson(['message' => 'Translated question paper uploaded.']);

        $paper = $this->paper->fresh();
        $this->assertSame(QuestionPaper::STATUS_TRANSLATED, $paper->status);
        $this->assertSame($paper->paper_code.'_hindi.html', $paper->translated_file_name);
        $this->assertSame((int) $this->rajbhasha->pk, (int) $paper->translated_by);
        $stored = Storage::disk(QuestionPaper::DISK)->get($paper->translated_file_path);
        $this->assertStringContainsString('लोक प्रशासन को परिभाषित कीजिए।', $stored);
        $this->assertStringNotContainsString('<script', $stored);

        // Not sent yet: the faculty still sees Pending at Rajbhasha, without the file.
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-state="pending-rajbhasha"', false);
        $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertNotFound();

        // Edit Translated Paper: the translation so far is in the editor; saving replaces the file.
        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper->id))
            ->assertOk()
            ->assertSee('लोक प्रशासन को परिभाषित कीजिए।')
            ->assertSee('var STARTS_FROM_COPY = false', false);
        $this->rajbhashaAction('translation.store', ['paper_html' => '<p>संशोधित अनुवाद</p>'])
            ->assertOk()
            ->assertJson(['message' => 'Translated question paper updated.']);
        Storage::disk(QuestionPaper::DISK)->assertMissing($paper->translated_file_path);
        $this->assertCount(2, Storage::disk(QuestionPaper::DISK)->allFiles());   // the original + the new translation

        $this->rajbhashaAction('translation.destroy')->assertOk();
        $paper = $this->paper->fresh();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertNull($paper->translated_file_path);
        $this->assertNull($paper->translated_by);
        $this->assertCount(1, Storage::disk(QuestionPaper::DISK)->allFiles());   // only the original is left
    }

    public function test_a_half_done_translation_is_saved_as_a_draft_set_by_set_until_it_is_uploaded(): void
    {
        // A paper with different questions in each set: translated set by set.
        $original = app(\App\Support\COE\PaperSets::class)->combine(['<p>Q1 Set A question.</p>', '<p>Q1 Set B question.</p>']);
        $path = 'coe/question-papers/'.$this->paper->examination_drive_id.'/orig.html';
        Storage::disk(QuestionPaper::DISK)->put($path, '<!DOCTYPE html><html><body>'.$original.'</body></html>');
        $this->paper->update(['original_file_path' => $path, 'original_file_name' => $this->paper->paper_code.'_v1.html',
            'paper_sets' => ['mode' => 'independent', 'count' => 2, 'shuffle' => true, 'keep_linked' => true, 'orders' => []]]);
        $file = 'coe/question-paper-drafts/rajbhasha-'.$this->rajbhasha->getAuthIdentifier().'/'.$this->paper->id.'-translate.json';
        $url = route('admin.coe.my-question-paper.translate', $this->paper->id);

        $this->actingAs($this->rajbhasha)->get($url)->assertOk()->assertSee('Save as Draft')->assertDontSee('Opened on your draft');

        // Set A translated, Set B still the faculty's copy: kept, nothing else changes.
        $this->rajbhashaAction('translation.draft', [
            'paper_html' => '<p>प्रश्न 1 सेट A<script>x</script></p>',
            'set_html' => ['<p>Q1 Set B question.</p>'],
            'pristine' => json_encode([null, 'copy']),
        ])->assertOk()->assertJsonStructure(['message', 'saved_at']);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper->fresh()->status);
        $this->assertNull($this->paper->fresh()->translated_file_path);
        Storage::disk(QuestionPaper::DISK)->assertExists($file);
        $log = QuestionPaperLog::latest('id')->first();
        $this->assertSame(['Rajbhasha', 'Translation', 'Draft Saved'], [$log->role, $log->module, $log->action]);

        // The page opens on it, set by set; Set B reopens as not translated yet.
        $this->actingAs($this->rajbhasha)->get($url)
            ->assertOk()
            ->assertSee('Opened on your draft saved on')
            ->assertSee('प्रश्न 1 सेट A')
            ->assertDontSee('<script>x', false)
            ->assertSee('"pristine":[null,"copy"]', false)
            ->assertSee('data-mode="independent"', false);
        // Nobody else's.
        $this->actingAs($this->outsider)
            ->postJson(route('admin.coe.my-question-paper.translation.draft', $this->paper->id), ['paper_html' => '<p>x</p>'])
            ->assertForbidden();

        // Upload Paper stores the translation and the draft is gone.
        $this->rajbhashaAction('translation.store', ['paper_html' => '<p>प्रश्न 1 सेट A</p>', 'set_html' => ['<p>प्रश्न 1 सेट B</p>']])->assertOk();
        Storage::disk(QuestionPaper::DISK)->assertMissing($file);

        // A draft on that translation, then the translation changes (another save): the draft is dropped.
        $this->rajbhashaAction('translation.draft', ['paper_html' => '<p>पुराना मसौदा</p>', 'set_html' => ['<p>ख</p>']])->assertOk();
        $this->paper->fresh()->update(['translated_file_path' => $this->paper->fresh()->translated_file_path.'.changed']);
        $this->actingAs($this->rajbhasha)->get($url)->assertOk()->assertDontSee('पुराना मसौदा');
        Storage::disk(QuestionPaper::DISK)->assertMissing($file);

        // Once sent, no draft.
        $this->paper->fresh()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);
        $this->rajbhashaAction('translation.draft', ['paper_html' => '<p>देर से</p>'])->assertStatus(422);
    }

    public function test_translation_must_have_text_and_a_file_is_not_accepted(): void
    {
        $this->rajbhashaAction('translation.store', ['paper_html' => '<p>&nbsp;</p>'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper_html');
        $this->rajbhashaAction('translation.store', ['translated_paper' => $this->docx()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper_html');

        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper->fresh()->status);
        $this->assertCount(1, Storage::disk(QuestionPaper::DISK)->allFiles());
    }

    public function test_send_needs_a_translation(): void
    {
        $this->rajbhashaAction('send-for-approval')->assertStatus(422);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper->fresh()->status);
    }

    public function test_sent_translation_is_verified_and_published_by_the_faculty(): void
    {
        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI])->assertOk();
        $this->rajbhashaAction('send-for-approval')
            ->assertOk()
            ->assertJson(['message' => 'Translated question paper sent for approval.']);

        $paper = $this->paper->fresh();
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertNotNull($paper->sent_for_approval_at);

        // Sent: Rajbhasha can no longer change it.
        $this->rajbhashaAction('translation.destroy')->assertStatus(422);
        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI])->assertStatus(422);
        $this->rajbhashaAction('send-for-approval')->assertStatus(422);
        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper->id))
            ->assertRedirect(route('admin.coe.my-question-paper.index'));
        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.index'))
            ->assertSee('data-coe-state="sent"', false);

        // The faculty sees it to verify, with the translation.
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-state="translated"', false)
            ->assertSee('Pending Verification');
        // Shown in the viewer, never as a download.
        $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertOk()
            ->assertJson(['format' => 'html']);

        $otp = $this->sendFacultyOtp();
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.freeze', $this->paperId), ['otp' => $otp])
            ->assertOk()
            ->assertJson(['message' => 'Question paper verified and published.']);

        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper->fresh()->status);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-state="published"', false);
        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.index'))
            ->assertSee('data-coe-state="published"', false);

        // Published is final.
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.freeze-otp', $this->paperId))
            ->assertStatus(422);
    }

    public function test_send_and_freeze_ring_the_next_ones_bell(): void
    {
        $coe = $this->outsider;
        $coe->assignRole(QuestionPaperNotifier::COE_ROLE);   // rolled back with the test

        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI])->assertOk();
        $this->rajbhashaAction('send-for-approval')->assertOk();
        $this->assertSame([[QuestionPaperNotifier::MODULE_FACULTY, 'Translation Paper Ready',
            'The translation for '.$this->paper->displayName().' ('.$this->paper->paper_code.') is ready. Please review it and freeze it when final.']],
            $this->bell($this->faculty));

        $otp = $this->sendFacultyOtp();
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.freeze', $this->paperId), ['otp' => $otp])
            ->assertOk();
        $this->assertContains([QuestionPaperNotifier::MODULE_COE, 'Question Paper Published',
            'The question paper for '.$this->paper->displayName().' ('.$this->paper->paper_code.') has been frozen and published by the faculty.'],
            $this->bell($coe));

        // No one is told of their own action; the faculty still has only the one.
        $this->assertSame([], $this->bell($this->rajbhasha));
        $this->assertCount(1, $this->bell($this->faculty));

        // The bell opens each one's own list.
        $service = app(\App\Services\NotificationService::class);
        $this->assertSame(route('admin.coe.faculty-question-paper.index'), $service->getRedirectUrl(
            Notification::where('receiver_user_id', $this->faculty->user_id)->where('type', QuestionPaperNotifier::TYPE)->value('pk')));
        $this->assertSame(route('admin.coe.question-paper.index'), $service->getRedirectUrl(
            Notification::where('receiver_user_id', $coe->user_id)->where('module_name', QuestionPaperNotifier::MODULE_COE)->value('pk')));
    }

    public function test_faculty_edit_before_freeze_goes_back_to_rajbhasha(): void
    {
        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI])->assertOk();
        $this->rajbhashaAction('send-for-approval')->assertOk();
        $translation = $this->paper->fresh()->translated_file_path;

        // Pending Verification: the faculty may still edit the original.
        $create = route('admin.coe.faculty-question-paper.create', $this->paperId);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-state="translated"', false)
            ->assertSee($create, false);
        $this->actingAs($this->faculty)->get($create)->assertOk();
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.upload', $this->paperId), ['paper_html' => '<p>Q1 Define governance (revised).</p>'])
            ->assertOk()
            ->assertJson(['message' => 'Question paper updated (V2) and sent to Rajbhasha for translation.']);

        // Back with Rajbhasha, the earlier translation kept to correct.
        $paper = $this->paper->fresh();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertSame(2, (int) $paper->version);
        $this->assertNull($paper->sent_for_approval_at);
        $this->assertSame($translation, $paper->translated_file_path);
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.freeze-otp', $this->paperId))->assertStatus(422);
        $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertNotFound();
        $this->actingAs($this->rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper->id))
            ->assertOk()
            ->assertSee('लोक प्रशासन को परिभाषित कीजिए।')
            ->assertSee('var STARTS_FROM_COPY = false', false);

        // Translated again and sent: the faculty can now freeze it.
        $this->rajbhashaAction('translation.store', ['paper_html' => self::HINDI.'<p>संशोधित</p>'])->assertOk();
        Storage::disk(QuestionPaper::DISK)->assertMissing($translation);
        $this->rajbhashaAction('send-for-approval')->assertOk();
        $otp = $this->sendFacultyOtp();
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.freeze', $this->paperId), ['otp' => $otp])
            ->assertOk();

        // Every step is in the log, by whom it was done; the refused ones are not.
        $this->assertSame([
            ['Rajbhasha', 'Translation', 'Created'],
            ['Rajbhasha', 'Translation', 'Sent for Approval'],
            ['Faculty', 'Exam Paper', 'Updated'],
            ['Rajbhasha', 'Translation', 'Opened in Editor'],
            ['Rajbhasha', 'Translation', 'Updated'],
            ['Rajbhasha', 'Translation', 'Sent for Approval'],
            ['Faculty', 'Exam Paper', 'Frozen'],
        ], \App\Models\QuestionPaperLog::where('question_paper_id', $this->paper->id)->orderBy('id')->get()
            ->map(fn ($l) => [$l->role, $l->module, $l->action])->all());

        // Published is final: no more edits.
        $this->actingAs($this->faculty)->get($create)
            ->assertRedirect(route('admin.coe.faculty-question-paper.index'))
            ->assertSessionHas('error', 'This question paper is published, so it can no longer be changed.');
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.upload', $this->paperId), ['paper_html' => '<p>Too late.</p>'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper');
    }

    /** [module, title, message] of the question paper bell notifications $user got for this paper. */
    private function bell(User $user): array
    {
        return Notification::where('receiver_user_id', $user->user_id)
            ->where('type', QuestionPaperNotifier::TYPE)->where('reference_pk', $this->paper->id)
            ->orderBy('pk')->get()->map(fn ($n) => [$n->module_name, $n->title, $n->message])->all();
    }

    private function rajbhashaAction(string $name, array $data = [])
    {
        $url = route('admin.coe.my-question-paper.'.$name, $this->paper->id);

        return $name === 'translation.destroy'
            ? $this->actingAs($this->rajbhasha)->deleteJson($url)
            : $this->actingAs($this->rajbhasha)->postJson($url, $data);
    }

    /** Sends Rajbhasha's View Original Paper OTP and reads it back from the log (no SMS template in testing). */
    private function sendViewOtp(): string
    {
        $otp = null;
        Log::listen(function (MessageLogged $e) use (&$otp) {
            if (str_starts_with($e->message, 'COE view OTP')) {
                $otp = $e->context['otp'];
            }
        });

        $this->actingAs($this->rajbhasha)
            ->postJson(route('admin.coe.my-question-paper.original-otp', $this->paper->id))
            ->assertOk();

        return (string) $otp;
    }

    private function verifyViewOtp(string $otp)
    {
        return $this->actingAs($this->rajbhasha)
            ->postJson(route('admin.coe.my-question-paper.original-otp.verify', $this->paper->id), ['otp' => $otp]);
    }

    /** Sends the faculty's freeze OTP and reads it back from the log (no SMS template in testing). */
    private function sendFacultyOtp(): string
    {
        $otp = null;
        Log::listen(function (MessageLogged $e) use (&$otp) {
            if (str_starts_with($e->message, 'COE freeze OTP')) {
                $otp = $e->context['otp'];
            }
        });

        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.freeze-otp', $this->paperId))
            ->assertOk();

        return (string) $otp;
    }

    private function docx(): UploadedFile
    {
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>',
        ];
        $local = '';
        $central = '';
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $header = pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0);
            $central .= "PK\x01\x02".pack('v', 20).$header.pack('vvvVV', 0, 0, 0, 0, strlen($local)).$name;
            $local .= "PK\x03\x04".$header.$name.$data;
        }

        return UploadedFile::fake()->createWithContent('Hindi Paper.docx',
            $local.$central."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($local), 0));
    }
}
