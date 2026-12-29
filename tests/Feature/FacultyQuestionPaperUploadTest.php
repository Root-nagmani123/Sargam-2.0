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
use App\Services\COE\AdminPaperService;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperDrafts;
use App\Services\COE\QuestionPaperNotifier;
use App\Services\COE\RajbhashaPaperService;
use App\Services\NotificationService;
use App\Support\COE\AnswerKeyAccess;
use App\Support\COE\PaperHtmlSanitizer;
use App\Support\COE\PaperSets;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * COE → My Question Paper (faculty): the list, Add Question Paper (write it in
 * the editor, from a template or from scratch → V1, straight to Rajbhasha - no
 * freeze; no file upload), edit (next version) until Rajbhasha translates it, download, and
 * the OTP freeze that publishes a verified translation. Hits the
 * real routes; every rejection also checks that nothing reached the table or the disk.
 */
class FacultyQuestionPaperUploadTest extends TestCase
{
    use DatabaseTransactions;

    private User $faculty;

    private ExaminationDriveFacultyMap $map;

    /** The subject's component on the drive: one paper per component, its row id is the paper's list id. */
    private ExaminationDriveComponentMap $component;

    private int $paperId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(QuestionPaper::DISK);

        $this->faculty = User::role('Faculty')->get()
            ->first(fn (User $u) => FacultyMaster::where('employee_master_pk', $u->user_id)->exists())
            ?? $this->markTestSkipped('No Faculty-role user linked to faculty_master.');

        $typePk = ExaminationTypeMaster::value('pk');
        $termPk = TermMaster::value('pk');
        $coursePk = CourseMaster::value('pk');
        $subjectPk = SubjectMaster::where('active_inactive', 1)->value('pk');
        $componentPk = ComponentMaster::value('pk');
        if (! $typePk || ! $termPk || ! $coursePk || ! $subjectPk || ! $componentPk) {
            $this->markTestSkipped('Exam type / term / course / subject / component master rows are missing.');
        }

        $drive = ExaminationDrive::create([
            'drive_name' => 'Test Question Paper Drive',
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
        // The freeze OTP goes to this number (rolled back with the test).
        FacultyMaster::where('pk', $facultyPk)->update(['mobile_no' => '9876543210']);

        $this->map = ExaminationDriveFacultyMap::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'faculty_master_pk' => $facultyPk,
            'created_date' => now(),
        ]);

        $this->component = ExaminationDriveComponentMap::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $subjectPk,
            'component_master_pk' => $componentPk,
            'faculty_master_pk' => $facultyPk,
            'max_marks' => 50,
            'passing_marks' => 25,
            'source' => 'Faculty',
            'weightage' => 100,
            'exam_date' => '2026-12-02',
            'created_date' => now(),
        ]);
        $this->paperId = (int) $this->component->id;
    }

    public function test_each_component_of_a_subject_gets_its_own_paper(): void
    {
        $otherPk = ComponentMaster::where('pk', '<>', $this->component->component_master_pk)->value('pk')
            ?? $this->markTestSkipped('Needs two component master rows.');
        $second = ExaminationDriveComponentMap::create([
            'examination_drive_id' => $this->map->examination_drive_id,
            'subject_master_pk' => $this->map->subject_master_pk,
            'component_master_pk' => $otherPk,
            'max_marks' => 30,
            'passing_marks' => 15,
            'source' => 'Faculty',
            'weightage' => 0,
            'exam_date' => '2026-12-04',
            'created_date' => now(),
        ]);
        $secondCode = sprintf('QP-%d-%03d-%02d', $this->map->examination_drive_id, $this->map->subject_master_pk, $otherPk);

        // Two rows, one per component, each with its own code, max marks and exam date.
        $rows = app(\App\Services\COE\QuestionPaperService::class)
            ->papersForFaculty((int) $this->map->faculty_master_pk)
            ->where('drive', 'Test Question Paper Drive')->values();
        $this->assertSame([$this->paperId, (int) $second->id], $rows->pluck('id')->all());
        $this->assertSame([$this->code(), $secondCode], $rows->pluck('code')->all());
        $this->assertSame(['50', '30'], $rows->pluck('max_marks')->all());
        $this->assertSame(['02/12/2026', '04/12/2026'], $rows->map(fn ($r) => $r['exam_date']->format('d/m/Y'))->all());
        $this->assertSame(['pending-faculty', 'pending-faculty'], $rows->pluck('status')->all());

        // Writing the first component's paper leaves the second one owed.
        $this->write()->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertSame($this->code(), $this->paper()->paper_code);
        $this->assertNull(QuestionPaper::where('examination_drive_component_map_id', $second->id)->first());

        // The second component's paper is a paper of its own.
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.upload', $second->id), ['paper_html' => '<p>Q1 Office procedure.</p>'])
            ->assertOk();
        $other = QuestionPaper::where('examination_drive_component_map_id', $second->id)->firstOrFail();
        $this->assertSame($secondCode, $other->paper_code);
        $this->assertSame(1, (int) $other->version);
        $this->assertSame(1, (int) $this->paper()->version);   // the first paper is untouched
        $this->assertSame(2, QuestionPaper::where('examination_drive_id', $this->map->examination_drive_id)->count());

        // The list shows both, with the component named.
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertSee($this->code())
            ->assertSee($secondCode)
            ->assertSee(ComponentMaster::where('pk', $otherPk)->value('component_name'));
    }

    public function test_a_subject_without_a_component_shows_one_row_with_no_actions(): void
    {
        $this->component->delete();
        $subjectCode = sprintf('QP-%d-%03d', $this->map->examination_drive_id, $this->map->subject_master_pk);

        $row = app(\App\Services\COE\QuestionPaperService::class)
            ->papersForFaculty((int) $this->map->faculty_master_pk)
            ->firstWhere('code', $subjectCode);
        $this->assertNotNull($row);
        $this->assertSame('s'.$this->map->id, $row['id']);
        $this->assertFalse($row['editable']);
        $this->assertSame('No component set up yet', $row['comments']);

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertSee($subjectCode)
            ->assertSee('data-coe-create-url=""', false);
    }

    public function test_faculty_sees_their_mapped_paper_as_pending(): void
    {
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertSee($this->code())
            ->assertSee('Test Question Paper Drive')
            ->assertSee('coe-state--pending-faculty">Pending at Faculty', false);
    }

    /**
     * Optimization report #7: the drive, its course and term and the subject load with only
     * the columns a row reads; the row still names them all (a missing key would load null).
     */
    public function test_a_row_names_its_drive_course_term_batch_and_subject(): void
    {
        $drive = ExaminationDrive::findOrFail($this->map->examination_drive_id);
        $course = CourseMaster::findOrFail($drive->course_master_pk);

        $row = app(\App\Services\COE\QuestionPaperService::class)
            ->papersForFaculty((int) $this->map->faculty_master_pk)
            ->firstWhere('id', $this->paperId);

        $this->assertSame('Test Question Paper Drive', $row['drive']);
        $this->assertSame('Test Question Paper Examination', $row['examination']);
        $this->assertSame($course->course_name ?? '-', $row['course']);
        $this->assertSame(trim((string) $course->couse_short_name), $row['course_short']);
        $this->assertSame(TermMaster::findOrFail($drive->term_master_pk)->term_name ?? '-', $row['term']);
        $this->assertNotSame('-', $row['course']);
        $this->assertNotSame('-', $row['term']);
        $this->assertSame('2026', $row['batch']);
        $this->assertSame(trim(SubjectMaster::findOrFail($this->map->subject_master_pk)->subject_name), $row['name']);
        $this->assertTrue($row['drive_approved']);   // cc_status is read
        $this->assertSame('02/12/2026', $row['exam_date']->format('d/m/Y'));
    }

    public function test_nothing_is_uploaded_until_the_course_coordinator_approves_the_drive(): void
    {
        foreach ([null, ExaminationDrive::CC_PENDING, ExaminationDrive::CC_REJECTED] as $ccStatus) {
            $this->map->drive->update(['cc_status' => $ccStatus]);

            $this->actingAs($this->faculty)
                ->get(route('admin.coe.faculty-question-paper.index'))
                ->assertOk()
                ->assertSee('data-coe-drive-approved="0"', false)
                ->assertSee('coe-state--pending-cc">Pending CC Approval', false)
                ->assertDontSee(route('admin.coe.faculty-question-paper.create', $this->paperId), false);

            $this->actingAs($this->faculty)
                ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
                ->assertRedirect(route('admin.coe.faculty-question-paper.index'))
                ->assertSessionHas('error', fn ($m) => str_contains($m, 'Course Coordinator has not approved'));

            $this->write()
                ->assertStatus(422)
                ->assertJsonValidationErrors('paper');
            $this->assertNull($this->paper());
        }
        $this->assertSame([], Storage::disk(QuestionPaper::DISK)->allFiles());
    }

    public function test_add_page_offers_the_three_templates(): void
    {
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()
            ->assertSee('Standard Question Paper')
            ->assertSee('Multi-Section Paper')
            ->assertSee('Case Study Format')
            ->assertSee('id="qpaperTplHtml_case_study"', false)
            ->assertSee($this->code())
            ->assertDontSee('name="question_paper"', false);
    }

    public function test_sets_are_made_on_add_question_paper_and_the_old_sets_page_opens_it(): void
    {
        $create = route('admin.coe.faculty-question-paper.create', $this->paperId);

        // Template beside "1. Configure your sets"; always sets (no single-paper switch, as in Figma), same questions to start with.
        $this->actingAs($this->faculty)->get($create)
            ->assertOk()
            ->assertSee('1. Configure your sets')
            ->assertDontSee('id="setsOn"', false)
            ->assertSee('data-mode="shuffled"', false)
            ->assertSee('Same questions, different order')
            ->assertSee('Different questions in each set')
            ->assertDontSee('Create multiple sets');

        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.sets', $this->paperId))
            ->assertRedirect($create);

        // Rajbhasha's Translate Question Paper has no sets of its own.
        $this->write()->assertOk();
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper()->id))
            ->assertOk()
            ->assertDontSee('1. Configure your sets');
    }

    public function test_same_question_sets_store_the_master_and_every_view_shows_each_set_in_its_order(): void
    {
        $sets = ['mode' => 'shuffled', 'count' => 3, 'shuffle' => true, 'keep_linked' => true,
            'orders' => ['B' => [[2, 0, 1]], 'C' => [[1, 2, 0]]]];
        $this->upload(['paper_html' => $this->questions(['Alpha', 'Beta', 'Gamma']), 'sets' => json_encode($sets)])
            ->assertOk();

        $paper = $this->paper();
        $this->assertSame('shuffled', $paper->sets()['mode']);
        $this->assertSame(3, $paper->sets()['count']);
        $this->assertSame([[2, 0, 1]], $paper->sets()['orders']['B']);
        // Only the master is stored: Sets B and C are built when the paper is shown.
        $stored = Storage::disk(QuestionPaper::DISK)->get($paper->original_file_path);
        $this->assertSame(1, substr_count($stored, 'Alpha'));
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('detail', 'like', 'V1 · 3 sets, same questions%')->exists());

        $content = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertOk()->json('content');
        $this->assertSame(['A' => ['Alpha', 'Beta', 'Gamma'], 'B' => ['Gamma', 'Alpha', 'Beta'], 'C' => ['Beta', 'Gamma', 'Alpha']],
            $this->setsIn($content));
        // Numbered again from the top in every set.
        $this->assertStringContainsString('<strong>1.</strong></td><td>Gamma', $this->setsIn($content, true)['B']);

        // Rajbhasha translates the master only: the translation goes into every set.
        $path = 'coe/question-papers/'.$this->map->examination_drive_id.'/'.$this->code().'_hindi_sets.html';
        Storage::disk(QuestionPaper::DISK)->put($path, app(PaperHtmlSanitizer::class)->toDocument('Hindi', $this->questions(['अल्फा', 'बीटा', 'गामा'])));
        $paper->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL, 'translated_file_path' => $path,
            'translated_file_name' => $this->code().'_hindi.html', 'translated_at' => now(), 'sent_for_approval_at' => now()]);
        $translated = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertOk()->json('content');
        $this->assertSame(['अल्फा', 'बीटा', 'गामा'], $this->setsIn($translated)['A']);
        $this->assertSame(['गामा', 'अल्फा', 'बीटा'], $this->setsIn($translated)['B']);

        // Edit Translated Paper holds Set A, says so, and shows the faculty's set cards, locked.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.translation.edit', $this->paperId))
            ->assertOk()
            ->assertSee('Translate Set A, the master paper: Sets B–C are made from it')
            ->assertSee('data-mode="shuffled"', false)
            ->assertSee('var SETS_LOCKED = true', false)
            ->assertSee('Set by the faculty: the sets cannot be changed here.');
    }

    public function test_a_translation_of_different_question_sets_is_saved_set_by_set(): void
    {
        $sets = PaperSets::class;
        $this->upload(['paper_html' => '<p>Set A questions</p>', 'sets' => json_encode(['mode' => 'independent', 'count' => 3]),
            'set_html' => ['<p>Set B questions</p>', '<p>Set C questions</p>']])->assertOk();
        $path = $this->sentBackTranslated();
        Storage::disk(QuestionPaper::DISK)->put($path, app(PaperHtmlSanitizer::class)->toDocument('Hindi',
            app($sets)->combine(['<p>सेट क</p>', '<p>सेट ख</p>', '<p>सेट ग</p>'])));

        // Rajbhasha's page and the faculty's both open on Set A with every set handed to the page, locked.
        $raj = $this->nonFaculty();
        $raj->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $this->paper()->update(['status' => QuestionPaper::STATUS_PENDING_RAJBHASHA]);
        $this->actingAs($raj)->get(route('admin.coe.my-question-paper.translate', $this->paper()->id))
            ->assertOk()
            ->assertSee('data-mode="independent"', false)
            ->assertSee('var SETS_LOCKED = true', false)
            ->assertSee('Click each set to translate it.')
            ->assertSee(trim(json_encode('सेट ग'), '"'), false);   // Set C, handed to the page's script
        $this->paper()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);

        // Saved set by set: a set left blank is refused; the sets are stored together again.
        $save = route('admin.coe.faculty-question-paper.translation.store', $this->paperId);
        $this->actingAs($this->faculty)->postJson($save, ['paper_html' => '<p>सेट क नया</p>', 'set_html' => ['<p>सेट ख</p>', '<p> </p>']])
            ->assertStatus(422)->assertJsonPath('errors.set_html.0', 'Translate Set C before uploading the paper.');
        $this->actingAs($this->faculty)->postJson($save, ['paper_html' => '<p>सेट क नया</p>', 'set_html' => ['<p>सेट ख</p>', '<p>सेट ग नया</p>']])
            ->assertOk();
        $translated = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertOk()->json('content');
        $bands = $this->setsIn($translated, true);
        $this->assertSame(['A', 'B', 'C'], array_keys($bands));
        $this->assertStringContainsString('सेट क नया', $bands['A']);
        $this->assertStringContainsString('सेट ग नया', $bands['C']);
    }

    public function test_an_order_that_does_not_fit_the_master_is_refused(): void
    {
        $html = $this->questions(['Alpha', 'Beta', 'Gamma']);
        foreach ([
            ['mode' => 'shuffled', 'count' => 2, 'orders' => ['B' => [[0, 0, 1]]]],      // not a permutation
            ['mode' => 'shuffled', 'count' => 3, 'orders' => ['B' => [[1, 0, 2]]]],      // no order for Set C
            ['mode' => 'shuffled', 'count' => 9, 'orders' => []],                         // more than 8 sets
            ['mode' => 'other', 'count' => 2],
        ] as $sets) {
            $this->upload(['paper_html' => $html, 'sets' => json_encode($sets)])
                ->assertStatus(422)->assertJsonValidationErrors('sets');
        }
        $this->assertNull($this->paper());
        $this->assertSame([], Storage::disk(QuestionPaper::DISK)->allFiles());

        // Shuffle off: every set keeps the master order, no orders needed.
        $this->upload(['paper_html' => $html, 'sets' => json_encode(['mode' => 'shuffled', 'count' => 2, 'shuffle' => false])])
            ->assertOk();
        $this->assertSame([], $this->paper()->sets()['orders']);
    }

    public function test_different_question_sets_are_stored_together_and_open_set_by_set(): void
    {
        $sets = json_encode(['mode' => 'independent', 'count' => 3]);

        // Every set must be written.
        $this->upload(['paper_html' => '<p>Set A questions</p>', 'sets' => $sets, 'set_html' => ['<p>Set B questions</p>', '<p> </p>']])
            ->assertStatus(422)->assertJsonValidationErrors('set_html');
        $this->assertNull($this->paper());

        $this->upload(['paper_html' => '<p>Set A questions</p>', 'sets' => $sets,
            'set_html' => ['<p>Set B questions</p>', '<p>Set C questions<script>x</script></p>']])->assertOk();
        $paper = $this->paper();
        $this->assertSame('independent', $paper->sets()['mode']);

        // One paper holding the three sets, each under its band: Rajbhasha translates it as it is.
        $content = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertOk()->json('content');
        $this->assertStringContainsString('Set C / सेट C', $content);
        $this->assertStringNotContainsString('<script', $content);
        $bands = $this->setsIn($content, true);
        $this->assertSame(['A', 'B', 'C'], array_keys($bands));
        $this->assertStringContainsString('Set B questions', $bands['B']);

        // Edit Original Paper opens on Set A, with every set handed to the page.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()
            ->assertSee('data-mode="independent"', false)
            ->assertSee('Set C questions');

        // Back to a single paper: the sets are gone.
        $this->upload(['paper_html' => '<p>One paper</p>'])->assertOk();
        $this->assertNull($this->paper()->sets());
        $this->assertSame(2, (int) $this->paper()->version);
    }

    public function test_an_objective_paper_is_uploaded_with_its_answer_key_and_every_view_but_rajbhashas_shows_it(): void
    {
        $this->component->update(['exam_mode' => 'Offline', 'exam_type' => 'MCQs']);
        $create = route('admin.coe.faculty-question-paper.create', $this->paperId);

        // The list names it, and Add Question Paper has the Answer Key tab.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()->assertSee('data-coe-objective="1"', false);
        $this->actingAs($this->faculty)->get($create)->assertOk()->assertSee('data-qp-tab="key"', false);

        $html = $this->questions(['Alpha', 'Beta', 'Gamma']);
        $sets = json_encode(['mode' => 'shuffled', 'count' => 3, 'shuffle' => true, 'keep_linked' => true,
            'orders' => ['B' => [[2, 0, 1]], 'C' => [[1, 2, 0]]]]);

        // No key, or a question left without its answer: refused, nothing stored.
        $this->upload(['paper_html' => $html, 'sets' => $sets])
            ->assertStatus(422)->assertJsonValidationErrors('answer_key');
        $this->upload(['paper_html' => $html, 'sets' => $sets, 'answer_key' => json_encode(['A' => ['B', 'C']])])
            ->assertStatus(422)
            ->assertJsonPath('errors.answer_key.0', 'Mark the answer of Question 3 in Set A in the answer key.');
        $this->upload(['paper_html' => $html, 'sets' => $sets, 'answer_key' => json_encode(['A' => ['B', 'C', 'E']])])
            ->assertStatus(422)->assertJsonValidationErrors('answer_key');
        $this->assertNull($this->paper());

        // Same questions: Set A's answers are stored; every set follows them in its own order.
        $this->upload(['paper_html' => $html, 'sets' => $sets, 'answer_key' => json_encode(['A' => ['b', 'C', 'D']])])->assertOk();
        $paper = $this->paper();
        $this->assertSame(['A' => ['B', 'C', 'D']], $paper->answerKey());
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)
            ->where('detail', 'V1 · 3 sets, same questions · with answer key')->exists());

        $content = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertOk()->json('content');
        $this->assertSame([
            'A' => ['Alpha' => 'B', 'Beta' => 'C', 'Gamma' => 'D'],
            'B' => ['Gamma' => 'D', 'Alpha' => 'B', 'Beta' => 'C'],
            'C' => ['Beta' => 'C', 'Gamma' => 'D', 'Alpha' => 'B'],
        ], $this->keyIn($content));
        // The paper's own sets are unchanged by the key after them.
        $this->assertSame(['Gamma', 'Alpha', 'Beta'], $this->setsIn(explode('coe-paper-key', $content)[0])['B']);

        // The editor reopens with the saved key.
        $this->actingAs($this->faculty)->get($create)->assertOk()->assertSee('var SAVED_KEY = {"A":["B","C","D"]}', false);

        // The translation must keep every numbered question; the key shows with it.
        $this->sentBackTranslated();
        $saveTranslation = route('admin.coe.faculty-question-paper.translation.store', $this->paperId);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.translation.edit', $this->paperId))
            ->assertOk()->assertSee('data-qp-tab="key"', false);
        $this->actingAs($this->faculty)->postJson($saveTranslation, ['paper_html' => $this->questions(['अल्फा', 'बीटा'])])
            ->assertStatus(422)->assertJsonValidationErrors('paper_html');
        $this->actingAs($this->faculty)->postJson($saveTranslation, ['paper_html' => $this->questions(['अल्फा', 'बीटा', 'गामा'])])
            ->assertOk();
        $translated = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.translated', $this->paperId))
            ->assertOk()->json('content');
        $this->assertSame(['गामा' => 'D', 'अल्फा' => 'B', 'बीटा' => 'C'], $this->keyIn($translated)['B']);

        // Rajbhasha never sees the key (2026-12-17): not on Translate, not after the translated paper,
        // and the check on the questions does not name it.
        $raj = $this->nonFaculty();
        $raj->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $this->paper()->update(['status' => QuestionPaper::STATUS_PENDING_RAJBHASHA]);
        $this->actingAs($raj)->get(route('admin.coe.my-question-paper.translate', $this->paper()->id))
            ->assertOk()->assertDontSee('data-qp-tab="key"', false)->assertDontSee('var SAVED_KEY = {', false);
        $this->actingAs($raj)->postJson(route('admin.coe.my-question-paper.translation.store', $this->paper()->id),
            ['paper_html' => $this->questions(['अल्फा', 'बीटा'])])
            ->assertStatus(422)
            ->assertJsonPath('errors.paper_html.0', 'The translation must keep every numbered question of the paper (Set A has 3, the translation 2).');
        $this->assertStringNotContainsString('coe-paper-key', $this->actingAs($raj)
            ->getJson(route('admin.coe.my-question-paper.translated', $this->paper()->id))->assertOk()->json('content'));
        $this->paper()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);

        // A translation that no longer fits the key (e.g. after Edit & Self-Translate) cannot be frozen.
        Storage::disk(QuestionPaper::DISK)->put($this->paper()->translated_file_path,
            app(PaperHtmlSanitizer::class)->toDocument('Hindi', $this->questions(['अल्फा'])));
        $this->action('freeze-otp')->assertStatus(422)->assertJsonValidationErrors('paper');
    }

    public function test_different_question_sets_each_have_their_own_answer_key(): void
    {
        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        $data = ['paper_html' => $this->questions(['Alpha', 'Beta']), 'sets' => json_encode(['mode' => 'independent', 'count' => 2]),
            'set_html' => [$this->questions(['One', 'Two', 'Three'])]];

        $this->upload($data + ['answer_key' => json_encode(['A' => ['A', 'B'], 'B' => ['C', 'D']])])
            ->assertStatus(422)
            ->assertJsonPath('errors.answer_key.0', 'Mark the answer of Question 3 in Set B in the answer key.');
        $this->upload(['set_html' => ['<p>No question table</p>']] + $data + ['answer_key' => json_encode(['A' => ['A', 'B'], 'B' => []])])
            ->assertStatus(422)->assertJsonValidationErrors('answer_key');

        $this->upload($data + ['answer_key' => json_encode(['A' => ['A', 'B'], 'B' => ['C', 'D', 'A']])])->assertOk();
        $this->assertSame(['A' => ['A', 'B'], 'B' => ['C', 'D', 'A']], $this->paper()->answerKey());
        $content = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertOk()->json('content');
        $this->assertSame(['A' => ['Alpha' => 'A', 'Beta' => 'B'], 'B' => ['One' => 'C', 'Two' => 'D', 'Three' => 'A']], $this->keyIn($content));
    }

    public function test_the_answer_key_is_seen_only_by_whom_the_faculty_ticks(): void
    {
        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        $create = route('admin.coe.faculty-question-paper.create', $this->paperId);

        // COE Section ticks are the people in Signature Master (2026-12-21), not roles. Two staff users,
        // and nobody else Active in Signature Master (rolled back with the test).
        $staff = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Faculty', 'Internal Faculty', 'Guest Faculty', 'CC', 'ACC', 'Super Admin', 'COE', 'UDC', 'AAO']))
            ->whereNotIn('user_category', ['F', 'S'])->whereNotNull('user_id')->take(2)->get();
        if ($staff->count() < 2) {
            $this->markTestSkipped('Two non-faculty staff users without a COE Section role are needed.');
        }
        [$udc, $aao] = [$staff[0], $staff[1]];
        \App\Models\COE\SignatureMaster::query()->update(['active_inactive' => 0]);
        AnswerKeyAccess::forget();

        // Who can see your answer Key: on an objective paper, nobody ticked to start with; a tick
        // nobody holds in Signature Master says so.
        $this->actingAs($this->faculty)->get($create)->assertOk()
            ->assertSee('Who can see your answer Key')
            ->assertSee('COE-Incharge — Not assigned in Signature Master')
            ->assertSee('UDC (COE Section) — Not assigned in Signature Master')
            ->assertDontSee('id="keyViewer_udc" checked', false);
        foreach (['UPPER DIVISION CLERK' => $udc, 'ASSISTANT ADMINISTRATIVE OFFICER' => $aao] as $designation => $person) {
            \App\Models\COE\SignatureMaster::create(['designation_name' => $designation, 'person_name' => 'QP Test '.$person->user_name,
                'employee_master_pk' => $person->user_id, 'signature_path' => 'coe/signatures/none.png', 'active_inactive' => 1]);
        }
        AnswerKeyAccess::forget();
        $this->actingAs($this->faculty)->get($create)->assertOk()
            ->assertSee('UDC (COE Section) — QP Test '.$udc->user_name)
            ->assertSee('AAO (COE Section) — QP Test '.$aao->user_name);

        $this->upload(['paper_html' => $this->questions(['Alpha', 'Beta']), 'answer_key' => json_encode(['A' => ['A', 'B']]),
            'key_viewers' => json_encode(['udc', 'rajbhasha', 'bogus'])])->assertOk();
        $paper = $this->paper();
        $this->assertSame(['udc', 'rajbhasha'], $paper->keyViewers());
        $this->actingAs($this->faculty)->get($create)->assertOk()
            ->assertSee('id="keyViewer_udc" checked', false)
            ->assertDontSee('id="keyViewer_aao" checked', false);

        // COE's Question Paper list: the UDC of Signature Master sees the key after the paper, the AAO
        // does not, even holding the role UDC (the role no longer counts).
        $aao->assignRole('UDC');
        // Through a role: on the dev DB a permission can be held directly by one user only.
        $lister = \Spatie\Permission\Models\Role::create(['name' => 'QP key test '.uniqid(), 'guard_name' => 'web']);
        $lister->givePermissionTo('coe_question_paper');
        $udc->assignRole($lister);
        $aao->assignRole($lister);
        $coeView = route('admin.coe.question-paper.original', $paper->id);

        // Question Paper Approval (CC), 2026-12-21: before Freeze + CC approval nobody ticked opens
        // the paper or its key; Rajbhasha still translates it, without the key.
        $this->actingAs($udc->fresh())->getJson($coeView)->assertForbidden()
            ->assertJsonPath('message', 'This question paper can be seen only after it is frozen and approved by the Course Coordinator.');
        $lister->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $this->actingAs($aao->fresh())->get(route('admin.coe.my-question-paper.translate', $paper->id))
            ->assertOk()->assertDontSee('data-qp-tab="key"', false)->assertDontSee('var SAVED_KEY = {', false);
        $paper->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'cc_status' => QuestionPaper::CC_PENDING]);
        $this->actingAs($udc->fresh())->getJson($coeView)->assertForbidden();
        $this->assertFalse(AnswerKeyAccess::forRajbhasha($paper->fresh()));

        // Approved by the CC: a UDC (ticked) sees the paper and the key, an AAO (not ticked) neither.
        $paper->update(['cc_status' => QuestionPaper::CC_APPROVED]);
        $this->assertStringContainsString('coe-paper-key', $this->actingAs($udc->fresh())->getJson($coeView)->assertOk()->json('content'));
        $this->actingAs($aao->fresh())->getJson($coeView)->assertForbidden()
            ->assertJsonPath('message', 'This question paper is not available to you.');
        $this->assertTrue(AnswerKeyAccess::forRajbhasha($paper->fresh()));
        $rows = app(AdminPaperService::class)->papers($aao->fresh())->where('paper_id', $paper->id)->values();
        $this->assertNull($rows[0]['original_file']);
        $this->assertSame('Not selected by the faculty for you', $rows[0]['locked']);
        // Signature Master's UDC changes: the new person sees it, the one before no longer.
        \App\Models\COE\SignatureMaster::where('designation_name', 'UPPER DIVISION CLERK')->update(['employee_master_pk' => $aao->user_id]);
        AnswerKeyAccess::forget();
        $this->actingAs($aao->fresh())->getJson($coeView)->assertOk();
        $this->actingAs($udc->fresh())->getJson($coeView)->assertForbidden();
        \App\Models\COE\SignatureMaster::where('designation_name', 'UPPER DIVISION CLERK')->update(['employee_master_pk' => $udc->user_id]);
        AnswerKeyAccess::forget();

        // Rejected by the CC: the ticked users do not see it either.
        $paper->update(['cc_status' => QuestionPaper::CC_REJECTED]);
        $this->actingAs($udc->fresh())->getJson($coeView)->assertForbidden();
        $this->assertFalse(AnswerKeyAccess::forRajbhasha($paper->fresh()));

        // Evaluating Faculty not ticked: the paper's own faculty still has it on Result Entry.
        $paper->update(['cc_status' => QuestionPaper::CC_APPROVED]);
        $this->assertFalse(AnswerKeyAccess::forEvaluator($paper->fresh(), $udc, -1));
        $this->assertTrue(AnswerKeyAccess::forEvaluator($paper->fresh(), $udc, (int) $this->map->faculty_master_pk));
        $paper->update(['answer_key_viewers' => ['evaluator']]);
        $this->assertTrue(AnswerKeyAccess::forEvaluator($paper->fresh(), $udc, -1));
        $this->assertFalse(AnswerKeyAccess::forRajbhasha($paper->fresh()));
        $paper->update(['cc_status' => QuestionPaper::CC_PENDING]);
        $this->assertFalse(AnswerKeyAccess::forEvaluator($paper->fresh(), $udc, -1));

        // A paper saved before the choice keeps its rule: everyone on COE's list, not Rajbhasha.
        $paper->update(['answer_key_viewers' => null]);
        $this->assertTrue(AnswerKeyAccess::onCoeList($paper->fresh(), $aao->fresh()));
        $this->assertFalse(AnswerKeyAccess::forRajbhasha($paper->fresh()));
        $this->assertSame(['coe', 'udc', 'aao'], AnswerKeyAccess::editorTicks($paper->fresh()));
    }

    public function test_question_paper_answer_key_view_lists_a_persons_ticked_papers_not_by_role(): void
    {
        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        // Three staff users: the UDC of Signature Master, the AAO, and one holding only the role UDC.
        $staff = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Faculty', 'Internal Faculty', 'Guest Faculty', 'CC', 'ACC', 'Super Admin', 'COE', 'UDC', 'AAO', 'Rajbhasha']))
            ->whereNotIn('user_category', ['F', 'S'])->whereNotNull('user_id')->take(3)->get()
            ->reject(fn (User $u) => $u->getAllPermissions()->pluck('name')->contains(AnswerKeyAccess::RAJBHASHA_PERMISSION))->values();
        if ($staff->count() < 3) {
            $this->markTestSkipped('Three non-faculty staff users without a COE Section or Rajbhasha role are needed.');
        }
        [$udc, $aao, $roleOnly] = [$staff[0], $staff[1], $staff[2]];
        \App\Models\COE\SignatureMaster::query()->update(['active_inactive' => 0]);
        foreach (['UPPER DIVISION CLERK' => $udc, 'ASSISTANT ADMINISTRATIVE OFFICER' => $aao] as $designation => $person) {
            \App\Models\COE\SignatureMaster::create(['designation_name' => $designation, 'person_name' => 'QP Test '.$person->user_name,
                'employee_master_pk' => $person->user_id, 'signature_path' => 'coe/signatures/none.png', 'active_inactive' => 1]);
        }
        $roleOnly->assignRole('UDC');
        AnswerKeyAccess::forget();

        $this->upload(['paper_html' => $this->questions(['Alpha', 'Beta']), 'answer_key' => json_encode(['A' => ['A', 'B']]),
            'key_viewers' => json_encode(['udc'])])->assertOk();
        $paper = $this->paper();
        $list = route('admin.coe.key-view-question-paper.index');
        $view = route('admin.coe.key-view-question-paper.view', [$paper->id, 'original']);
        $json = route('admin.coe.key-view-question-paper.original', $paper->id);

        // The menu and the page go by person: Signature Master's UDC / AAO yes, the role alone no.
        $this->assertSame([AnswerKeyAccess::VIEW_MENU_PERMISSION], AnswerKeyAccess::menuPermissionsOf($udc));
        $this->assertSame([AnswerKeyAccess::VIEW_MENU_PERMISSION], AnswerKeyAccess::menuPermissionsOf($aao));
        $this->assertSame([], AnswerKeyAccess::menuPermissionsOf($roleOnly->fresh()));
        $this->actingAs($roleOnly->fresh())->get($list)->assertForbidden();
        $this->actingAs($roleOnly->fresh())->getJson($json)->assertForbidden();

        // Before Freeze + CC approval: not listed, not opened.
        $this->actingAs($udc)->get($list)->assertOk()->assertDontSee($paper->paper_code);
        $this->actingAs($udc)->get($view)->assertNotFound();
        $paper->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'cc_status' => QuestionPaper::CC_PENDING]);
        $this->actingAs($udc)->get($list)->assertOk()->assertDontSee($paper->paper_code);

        // Approved: the ticked UDC sees it and opens the View Question Paper page with the key; the
        // AAO (not ticked) neither lists nor opens it.
        $paper->update(['cc_status' => QuestionPaper::CC_APPROVED]);
        $this->actingAs($udc)->get($list)->assertOk()->assertSee($paper->paper_code)->assertSee('View Original Paper');
        $this->actingAs($udc)->get($view)->assertOk()->assertSee('View Question Paper')
            ->assertSee(str_replace('/', '\/', $json), false)->assertDontSee('Alpha');
        $this->assertStringContainsString('coe-paper-key', $this->actingAs($udc)->getJson($json)->assertOk()->json('content'));
        $this->actingAs($aao)->get($list)->assertOk()->assertDontSee($paper->paper_code);
        $this->actingAs($aao)->getJson($json)->assertNotFound();

        // Rajbhasha ticked: whoever holds Rajbhasha's page sees it there too.
        $paper->update(['answer_key_viewers' => ['rajbhasha']]);
        $rajbhasha = \Spatie\Permission\Models\Role::create(['name' => 'QP key view test '.uniqid(), 'guard_name' => 'web']);
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $roleOnly->assignRole($rajbhasha);
        $this->actingAs($roleOnly->fresh())->get($list)->assertOk()->assertSee($paper->paper_code);
        $this->actingAs($udc)->get($list)->assertOk()->assertDontSee($paper->paper_code);
    }

    public function test_view_question_paper_is_a_page_showing_the_paper_and_its_key_set_by_set(): void
    {
        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        $this->upload([
            'paper_html' => $this->questions(['Alpha', 'Beta', 'Gamma']),
            'sets' => json_encode(['mode' => 'shuffled', 'count' => 3, 'shuffle' => true, 'keep_linked' => true,
                'orders' => ['B' => [[2, 0, 1]], 'C' => [[1, 2, 0]]]]),
            'answer_key' => json_encode(['A' => ['B', 'C', 'D']]),
            'key_viewers' => json_encode(['rajbhasha']),
        ])->assertOk();
        $paper = $this->paper();

        // The list's View opens the page; the page holds the facts, never the paper.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee(str_replace('/', '\/', route('admin.coe.faculty-question-paper.view', ['paper' => '__PAPER__', 'which' => '__WHICH__'])), false);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.view', [$this->paperId, 'original']))
            ->assertOk()
            ->assertSee('View Question Paper')
            ->assertSee('Total Marks')
            ->assertSee(str_replace('/', '\/', route('admin.coe.faculty-question-paper.original', $this->paperId)), false)
            ->assertDontSee('Alpha');
        // No translation yet: no page for it.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.view', [$this->paperId, 'translated']))->assertNotFound();

        // Its JSON gives each set on its own: the card's line, the set's paper and its key.
        $json = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))->assertOk()->json();
        $this->assertSame('shuffled', $json['sets_mode']);
        $this->assertSame(['A', 'B', 'C'], array_column($json['sets'], 'letter'));
        $this->assertSame([3, 3, 3], array_column($json['sets'], 'questions'));
        $this->assertEquals([6, 6, 6], array_column($json['sets'], 'marks'));
        $this->assertLessThan(strpos($json['sets'][1]['html'], 'Alpha'), strpos($json['sets'][1]['html'], 'Gamma'));
        $this->assertStringNotContainsString('coe-paper-set__label', $json['sets'][1]['html']);
        $this->assertSame(['B' => ['Gamma' => 'D', 'Alpha' => 'B', 'Beta' => 'C']], $this->keyIn($json['sets'][1]['key']));
        // Print still gets every set and the key in one (content), as before.
        $this->assertCount(3, $this->setsIn($json['content']));

        // COE's list: whom the faculty did not tick never opens it (Question Paper Approval (CC), 2026-12-21).
        $coe = $this->nonFaculty();
        $lister = \Spatie\Permission\Models\Role::create(['name' => 'QP view test '.uniqid(), 'guard_name' => 'web']);
        $lister->givePermissionTo('coe_question_paper');
        $coe->assignRole($lister);
        $this->actingAs($coe->fresh())->get(route('admin.coe.question-paper.view', [$paper->id, 'original']))->assertForbidden();
        $this->actingAs($coe->fresh())->getJson(route('admin.coe.question-paper.original', $paper->id))->assertForbidden();

        // Rajbhasha: the page opens, but the paper still needs the OTP's one-time pass.
        $lister->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $this->actingAs($coe->fresh())->get(route('admin.coe.my-question-paper.view', [$paper->id, 'original']))->assertOk();
        $this->actingAs($coe->fresh())->getJson(route('admin.coe.my-question-paper.original', $paper->id))
            ->assertForbidden()->assertJsonPath('message', 'Verify the OTP to view the original paper.');

        // The evaluator's Answer Key: every set's key, no paper.
        $keyOnly = app(\App\Services\COE\QuestionPaperStorage::class)->viewSets(
            app(PaperHtmlSanitizer::class)->fromDocument(Storage::disk(QuestionPaper::DISK)->get($paper->original_file_path)),
            $paper->sets(), $paper->answerKey(), false);
        $this->assertSame([null, null, null], array_column($keyOnly['sets'], 'html'));
        $this->assertSame(['C' => ['Beta' => 'C', 'Gamma' => 'D', 'Alpha' => 'B']], $this->keyIn($keyOnly['sets'][2]['key']));
    }

    public function test_a_frozen_paper_goes_to_the_cc_and_the_ticked_users_see_it_only_once_approved(): void
    {
        // The course's Course Coordinator: another faculty with a login (rolled back with the test).
        $cc = User::role('Faculty')->where('pk', '!=', $this->faculty->pk)->get()
            ->first(fn (User $u) => FacultyMaster::where('employee_master_pk', $u->user_id)->exists())
            ?? $this->markTestSkipped('A second Faculty-role user linked to faculty_master is needed.');
        $coursePk = (int) ExaminationDrive::whereKey($this->map->examination_drive_id)->value('course_master_pk');
        \Illuminate\Support\Facades\DB::table('course_coordinator_master')->where('courses_master_pk', $coursePk)->delete();
        \Illuminate\Support\Facades\DB::table('course_coordinator_master')->insert([
            'courses_master_pk' => $coursePk,
            'Coordinator_name' => (string) FacultyMaster::where('employee_master_pk', $cc->user_id)->value('pk'),
            'created_date' => now(),
        ]);
        $cc->givePermissionTo('coe_cc_question_paper');   // the migration gives it to the Faculty role; made sure here

        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        $this->upload(['paper_html' => $this->questions(['Alpha', 'Beta']), 'answer_key' => json_encode(['A' => ['A', 'B']]),
            'key_viewers' => json_encode(['udc', 'evaluator'])])->assertOk();
        $this->sentBackTranslated();
        Storage::disk(QuestionPaper::DISK)->put($this->paper()->translated_file_path,
            app(PaperHtmlSanitizer::class)->toDocument('Hindi', $this->questions(['अल्फा', 'बीटा'])));
        $paper = $this->paper();

        // Not frozen yet: not on the CC's list.
        $list = route('admin.coe.cc-question-paper.index');
        $this->actingAs($cc)->get($list)->assertOk()->assertDontSee($paper->paper_code);

        // Freeze → waits on the CC, who gets a bell.
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk()
            ->assertJson(['message' => 'Question paper verified and published. It has been sent to the Course Coordinator for approval.']);
        $paper = $this->paper();
        $this->assertSame(QuestionPaper::CC_PENDING, $paper->cc_status);
        $this->assertSame('CC approval pending', $paper->ccNote());
        $this->assertTrue(Notification::where('receiver_user_id', $cc->user_id)->where('module_name', QuestionPaperNotifier::MODULE_CC)
            ->where('reference_pk', $paper->id)->exists());
        $this->assertFalse(AnswerKeyAccess::forEvaluator($paper, $cc, -1));

        // The CC's list: the paper, who will see it, Approve / Reject; the paper and its key on the page.
        $this->actingAs($cc)->get($list)->assertOk()
            ->assertSee($paper->paper_code)->assertSee(e(AnswerKeyAccess::labelOf('udc').', Evaluating Faculty'))->assertSee('data-ccq-approve', false);
        $this->actingAs($cc)->get(route('admin.coe.cc-question-paper.view', [$paper->id, 'original']))->assertOk()->assertSee('View Question Paper');
        $this->assertStringContainsString('coe-paper-key', $this->actingAs($cc)
            ->getJson(route('admin.coe.cc-question-paper.original', $paper->id))->assertOk()->json('content'));

        // Someone else (not this course's CC) neither sees nor decides it.
        $other = $this->nonFaculty();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'QP cc test '.uniqid(), 'guard_name' => 'web']);
        $role->givePermissionTo('coe_cc_question_paper');
        $other->assignRole($role);
        $this->actingAs($other->fresh())->get($list)->assertOk()->assertDontSee($paper->paper_code);
        $this->actingAs($other->fresh())->postJson(route('admin.coe.cc-question-paper.approve', $paper->id))->assertNotFound();

        // Reject needs remarks; rejected: nobody ticked sees it, the faculty is told.
        $reject = route('admin.coe.cc-question-paper.reject', $paper->id);
        $this->actingAs($cc)->postJson($reject, ['remarks' => ' '])->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->actingAs($cc)->postJson($reject, ['remarks' => 'Answer of Q2 is wrong.'])->assertOk();
        $paper = $this->paper();
        $this->assertSame(QuestionPaper::CC_REJECTED, $paper->cc_status);
        $this->assertSame('Rejected by CC: Answer of Q2 is wrong.', $paper->ccNote());
        $this->assertFalse(AnswerKeyAccess::forEvaluator($paper, $cc, -1));
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('action', QuestionPaperLogger::CC_REJECTED)->exists());
        // Decided: no second decision.
        $this->actingAs($cc)->postJson(route('admin.coe.cc-question-paper.approve', $paper->id))->assertStatus(422);

        // COE unfreezes, the faculty freezes again: a new request, then approved.
        app(AdminPaperService::class)->unfreeze($paper->id, 'Fix the key.');
        $this->assertNull($this->paper()->cc_status);
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertSame(QuestionPaper::CC_PENDING, $this->paper()->cc_status);
        $this->actingAs($cc)->postJson(route('admin.coe.cc-question-paper.approve', $paper->id))->assertOk();
        $paper = $this->paper();
        $this->assertTrue($paper->ccApproved());
        $this->assertSame((int) $cc->pk, (int) $paper->cc_decided_by);
        $this->assertTrue(AnswerKeyAccess::forEvaluator($paper, $cc, -1));
        $this->assertTrue(Notification::where('receiver_user_id', $this->faculty->user_id)->where('title', 'Question Paper Approved by CC')
            ->where('reference_pk', $paper->id)->exists());
        // The faculty's list says where it stands.
        $row = app(\App\Services\COE\QuestionPaperService::class)->papersForFaculty((int) $this->map->faculty_master_pk)
            ->firstWhere('id', $this->paperId);
        $this->assertSame('Approved by CC', $row['comments']);
        $this->assertTrue($row['access_editable']);

        // Update Access (2026-12-21): the faculty changes who can see it; it goes to the CC again and
        // nobody ticked sees it until then. At least one tick.
        $access = route('admin.coe.faculty-question-paper.access', $this->paperId);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee('data-coe-access="1"', false);
        $this->actingAs($this->faculty)->postJson($access, ['key_viewers' => []])
            ->assertStatus(422)->assertJsonValidationErrors('key_viewers');
        $this->actingAs($this->faculty)->postJson($access, ['key_viewers' => ['aao', 'rajbhasha', 'bogus']])->assertOk()
            ->assertJson(['message' => 'Access updated and sent to the Course Coordinator for approval.']);
        $paper = $this->paper();
        $this->assertSame(['aao', 'rajbhasha'], $paper->keyViewers());
        $this->assertSame(QuestionPaper::CC_PENDING, $paper->cc_status);
        $this->assertFalse(AnswerKeyAccess::forRajbhasha($paper));
        $this->assertTrue(Notification::where('receiver_user_id', $cc->user_id)->where('title', 'Question Paper Access Updated')
            ->where('reference_pk', $paper->id)->exists());
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('action', QuestionPaperLogger::ACCESS_UPDATED)
            ->where('detail', mb_strimwidth(AnswerKeyAccess::labelOf('aao').', Rajbhasha', 0, 100, '…'))->exists());
        $this->actingAs($cc)->get($list)->assertOk()->assertSee(e(AnswerKeyAccess::labelOf('aao').', Rajbhasha'))->assertSee('data-ccq-approve', false);
        $this->actingAs($cc)->postJson(route('admin.coe.cc-question-paper.approve', $paper->id))->assertOk();
        $this->assertTrue(AnswerKeyAccess::forRajbhasha($this->paper()));

        // Not published (COE reopened it): no Update Access.
        app(AdminPaperService::class)->unfreeze($paper->id, 'Again.');
        $this->actingAs($this->faculty)->postJson($access, ['key_viewers' => ['udc']])
            ->assertStatus(422)->assertJsonValidationErrors('paper');
    }

    public function test_a_descriptive_paper_takes_no_answer_key(): void
    {
        $this->component->update(['exam_type' => 'Descriptive']);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()->assertDontSee('data-qp-tab="key"', false);

        $this->upload(['paper_html' => $this->questions(['Alpha']), 'answer_key' => json_encode(['A' => ['B']])])->assertOk();
        $this->assertNull($this->paper()->answerKey());
        $content = $this->actingAs($this->faculty)
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertOk()->json('content');
        $this->assertStringNotContainsString('coe-paper-key', $content);
    }

    public function test_a_half_done_paper_is_saved_as_a_draft_and_opens_again_until_it_is_uploaded(): void
    {
        $this->component->update(['exam_mode' => 'Online', 'exam_type' => 'MCQs']);
        $draft = fn (array $data) => $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.draft', $this->paperId), $data);
        $file = 'coe/question-paper-drafts/'.$this->map->faculty_master_pk.'/'.$this->paperId.'-add.json';

        // Nothing written: nothing to keep.
        $draft(['paper_html' => '<p> </p>'])->assertStatus(422)->assertJsonValidationErrors('paper_html');

        // Half done: Set C still the template, Set B's key not marked. No checks, no paper, no bell.
        $draft([
            'paper_html' => $this->questions(['Alpha', 'Beta']),
            'set_html' => [$this->questions(['Draft B one<script>x</script>']), '<p>Template C</p>'],
            'sets' => json_encode(['mode' => 'independent', 'count' => 3]),
            'answer_key' => json_encode(['A' => ['C', null], 'B' => [null], 'C' => []]),
            'template' => 'standard',
            'pristine' => json_encode([null, null, 'template']),
        ])->assertOk()->assertJsonStructure(['message', 'saved_at']);
        $this->assertNull($this->paper());
        Storage::disk(QuestionPaper::DISK)->assertExists($file);
        $this->assertDatabaseHas('question_paper_logs', ['action' => QuestionPaperLogger::DRAFT_SAVED, 'detail' => $this->code()]);

        // Add Question Paper opens on the draft: its sets, its answers so far, its template, cleaned.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()
            ->assertSee('Opened on your draft saved on')
            ->assertSee('data-mode="independent"', false)
            ->assertSee('Draft B one')
            ->assertDontSee('<script>x', false)
            ->assertSee('"A":["C",null]', false)
            ->assertSee('"pristine":[null,null,"template"]', false)
            ->assertSee('Save as Draft');

        // Upload Paper sends it, and the draft is gone.
        $this->upload([
            'paper_html' => $this->questions(['Alpha', 'Beta']),
            'answer_key' => json_encode(['A' => ['C', 'D']]),
        ])->assertOk();
        Storage::disk(QuestionPaper::DISK)->assertMissing($file);
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()->assertDontSee('Opened on your draft');

        // A draft is the faculty's own: nobody else can save one.
        $this->actingAs($this->nonFaculty())
            ->postJson(route('admin.coe.faculty-question-paper.draft', $this->paperId), ['paper_html' => '<p>Q1</p>'])
            ->assertForbidden();
    }

    public function test_a_draft_made_on_an_older_version_of_the_paper_is_dropped(): void
    {
        $this->write()->assertOk();   // V1
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.draft', $this->paperId), ['paper_html' => '<p>Draft on V1</p>'])
            ->assertOk();
        // V2 is uploaded without it (another tab): the draft no longer fits the paper.
        QuestionPaper::where('id', $this->paper()->id)->update(['version' => 2]);

        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()->assertDontSee('Opened on your draft')->assertDontSee('Draft on V1');
        Storage::disk(QuestionPaper::DISK)->assertMissing('coe/question-paper-drafts/'.$this->map->faculty_master_pk.'/'.$this->paperId.'-add.json');
    }

    /** The answer key after a paper as the viewer gets it: set letter => [question text => filled option]. */
    private function keyIn(string $content): array
    {
        $this->assertStringContainsString('Answer Key / उत्तर कुंजी', $content);
        $out = [];
        $key = substr($content, strpos($content, '<div class="coe-paper-key">'));
        foreach (preg_split('#<div class="coe-paper-key__set">#', $key, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $letter = preg_match('#Set ([A-H]) / #u', $part, $m) ? $m[1] : 'A';
            if (! str_contains($part, 'coe-paper-key__q')) {
                continue;
            }
            preg_match_all('#<td class="coe-paper-key__q">([^<]*)</td><td class="coe-paper-key__opts">(.*?)</td>#u', $part, $rows, PREG_SET_ORDER);
            foreach ($rows as $row) {
                $out[$letter][$row[1]] = preg_match('#is-on">([A-D])#', $row[2], $o) ? $o[1] : null;
            }
        }

        return $out;
    }

    /** A template section (table.coe-paper-questions): one numbered question per text. */
    private function questions(array $texts): string
    {
        $rows = '';
        foreach ($texts as $i => $text) {
            $rows .= '<tr><td class="coe-paper-questions__no"><strong>'.($i + 1).'.</strong></td><td>'.$text.'</td><td class="coe-paper-marks">(2)</td></tr>';
        }

        return '<h2>Mid Term Examination</h2><table class="coe-paper-questions"><tbody>'.$rows.'</tbody></table>';
    }

    /**
     * The sets in a paper as the viewer gets it: letter => the question texts in order
     * (or, with $html, letter => the set's HTML).
     */
    private function setsIn(string $content, bool $html = false): array
    {
        $out = [];
        foreach (preg_split('#<div class="coe-paper-set">#', $content, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (! preg_match('#Set ([A-H]) / #u', $part, $m)) {
                continue;
            }
            preg_match_all('#</strong></td><td>([^<]+)</td>#u', $part, $q);
            $out[$m[1]] = $html ? $part : $q[1];
        }

        return $out;
    }

    public function test_editor_page_is_guarded_and_stamped_with_the_writer(): void
    {
        $html = $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()
            ->assertSee('js/coe-paper-viewer.js', false)
            ->assertSee('CoePaperGuard.guard(', false)
            ->assertSee('class="coe-qp-shield"', false)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/var WATERMARK = ".*? \\\\u00b7 ID '.$this->faculty->getAuthIdentifier().' \\\\u00b7 /u',
            $html
        );
        $this->assertStringContainsString('var HIDDEN_URL = "'.str_replace('/', '\/', route('admin.coe.faculty-question-paper.hidden', $this->paperId)).'"', $html);
    }

    public function test_covering_the_paper_is_logged_for_a_new_and_an_added_paper(): void
    {
        $url = route('admin.coe.faculty-question-paper.hidden', $this->paperId);

        // A new paper has no row yet: its code goes in the detail.
        $this->actingAs($this->faculty)->post($url, ['reason' => 'left'])->assertNoContent();
        $log = QuestionPaperLog::latest('id')->first();
        $this->assertSame([null, 'Paper Hidden', 'Faculty'], [$log->question_paper_id, $log->action, $log->role]);
        $this->assertStringEndsWith(' · Window left', $log->detail);

        $this->write()->assertOk();
        $this->actingAs($this->faculty)->post($url, ['reason' => 'printscreen'])->assertNoContent();
        $log = QuestionPaperLog::latest('id')->first();
        $this->assertSame([$this->paper()->id, 'PrintScreen key'], [$log->question_paper_id, $log->detail]);

        $this->actingAs($this->faculty)->postJson($url, ['reason' => 'anything'])->assertUnprocessable();
        $this->actingAs($this->nonFaculty())->post($url, ['reason' => 'left'])->assertForbidden();
    }

    public function test_upload_rings_rajbhashas_bell_new_then_updated(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test

        $this->write()->assertOk();
        $this->upload(['paper_html' => '<p>Q1 Explain the Constitution (revised).</p>'])->assertOk();

        $this->assertSame([
            ['RajbhashaQuestionPaper', 'Question Paper for Translation', 'A question paper for '.$this->paper()->displayName().' ('.$this->code().') has been submitted for translation.'],
            ['RajbhashaQuestionPaper', 'Question Paper Updated', 'The question paper for '.$this->paper()->displayName().' ('.$this->code().') has been updated (V2) and is ready for translation.'],
        ], Notification::where('receiver_user_id', $rajbhasha->user_id)
            ->where('type', QuestionPaperNotifier::TYPE)->where('reference_pk', $this->paper()->id)
            ->orderBy('pk')->get()->map(fn ($n) => [$n->module_name, $n->title, $n->message])->all());

        // The faculty is not told of their own upload.
        $this->assertFalse(Notification::where('receiver_user_id', $this->faculty->user_id)
            ->where('type', QuestionPaperNotifier::TYPE)->exists());
    }

    public function test_a_failed_notification_never_blocks_the_upload(): void
    {
        $this->nonFaculty()->givePermissionTo(RajbhashaPaperService::PERMISSION);   // someone to notify
        $this->mock(NotificationService::class)
            ->shouldReceive('createMultiple')->once()->andThrow(new \RuntimeException('bell down'));

        $this->write()->assertOk()->assertJson(['message' => 'Question paper uploaded and sent for translation.']);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
    }

    public function test_editor_paper_is_stored_as_v1_and_goes_straight_to_rajbhasha(): void
    {
        $this->write()
            ->assertOk()
            ->assertJson(['message' => 'Question paper uploaded and sent for translation.']);

        $paper = $this->paper();
        $this->assertNotNull($paper);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertNull($paper->frozen_at);
        $this->assertSame(1, (int) $paper->version);
        $this->assertSame($this->code().'_v1.html', $paper->original_file_name);
        Storage::disk(QuestionPaper::DISK)->assertExists($paper->original_file_path);

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-state="pending-rajbhasha"', false)
            ->assertSee('Pending at Rajbhasha');
    }

    public function test_edit_while_pending_at_rajbhasha_makes_the_next_version(): void
    {
        $this->write()->assertOk();
        $oldPath = $this->paper()->original_file_path;

        // "Edit Original Paper" opens the same page.
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk();

        $this->upload(['paper_html' => '<p>Q1 Revised.</p>'])
            ->assertOk()
            ->assertJson(['message' => 'Question paper updated (V2) and sent to Rajbhasha for translation.']);

        $paper = $this->paper();
        $this->assertSame(2, (int) $paper->version);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertSame($this->code().'_v2.html', $paper->original_file_name);
        Storage::disk(QuestionPaper::DISK)->assertExists($paper->original_file_path);
        Storage::disk(QuestionPaper::DISK)->assertMissing($oldPath);
        $this->assertCount(1, Storage::disk(QuestionPaper::DISK)->allFiles());

        $this->upload(['question_paper' => UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n")])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper_html');
        $this->assertSame(2, (int) $this->paper()->version);
    }

    public function test_edit_starts_from_the_paper_written_in_the_editor(): void
    {
        $this->upload(['paper_html' => '<p>Q1 Explain the Constitution.</p>'])->assertOk();

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertOk()
            ->assertSee('<p>Q1 Explain the Constitution.</p>', false);
    }

    public function test_paper_is_locked_while_rajbhasha_translates_it(): void
    {
        $this->write()->assertOk();
        $this->paper()->update(['status' => QuestionPaper::STATUS_TRANSLATED]);

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertRedirect(route('admin.coe.faculty-question-paper.index'));
        $this->write()
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper');
        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertDontSee(route('admin.coe.faculty-question-paper.create', $this->paperId));

        $this->assertSame(1, (int) $this->paper()->version);
        $this->assertCount(1, Storage::disk(QuestionPaper::DISK)->allFiles());
    }

    public function test_faculty_views_their_original_paper_but_never_downloads_it(): void
    {
        $url = route('admin.coe.faculty-question-paper.original', $this->paperId);

        // Nothing added yet.
        $this->actingAs($this->faculty)->getJson($url)->assertNotFound();

        $this->upload(['paper_html' => '<p>Q1 Explain.</p><script>alert(1)</script>'])->assertOk();

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('data-coe-view="original"', false)
            ->assertDontSee('href="'.$url.'"', false);

        $response = $this->actingAs($this->faculty)->getJson($url)
            ->assertOk()
            ->assertJson(['format' => 'html']);
        $this->assertStringContainsString('Q1 Explain.', $response->json('content'));
        $this->assertStringNotContainsString('<script', $response->json('content'));
        $this->assertStringContainsString('ID '.$this->faculty->getAuthIdentifier(), $response->json('watermark'));
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Opening the address in the browser gets no file.
        $this->actingAs($this->faculty)->get($url)->assertNotFound();
    }

    public function test_non_faculty_cannot_view_the_paper(): void
    {
        $this->upload(['paper_html' => '<p>Q1 Explain.</p>'])->assertOk();

        $this->actingAs($this->nonFaculty())
            ->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))
            ->assertForbidden();
    }

    public function test_an_added_paper_cannot_be_frozen(): void
    {
        $this->write()->assertOk();

        // No freeze on adding: it is already with Rajbhasha.
        $this->action('freeze-otp')->assertStatus(422);
        $this->action('freeze', ['otp' => '12345'])->assertStatus(422);
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertNull($this->paper()->frozen_at);
    }

    public function test_freeze_with_the_right_otp_publishes_the_verified_translation(): void
    {
        $this->write()->assertOk();
        $this->paper()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);   // Rajbhasha sent it back

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertSee('+91 ******3210');

        $otp = $this->sendOtp();
        $wrong = str_pad((string) (((int) $otp + 1) % 100000), 5, '0', STR_PAD_LEFT);

        $this->action('freeze', ['otp' => $wrong])->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $this->paper()->status);

        $this->action('freeze', ['otp' => $otp])
            ->assertOk()
            ->assertJson(['message' => 'Question paper verified and published.']);

        $paper = $this->paper();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $paper->status);
        $this->assertNotNull($paper->frozen_at);
        $this->assertSame((int) $this->faculty->pk, (int) $paper->frozen_by);

        // Published is final: the OTP is spent and no new one is sent.
        $this->action('freeze', ['otp' => $otp])->assertStatus(422);
        $this->action('freeze-otp')->assertStatus(422);
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper()->status);
    }

    public function test_faculty_edits_the_sent_back_translation_then_freezes_it(): void
    {
        $this->write()->assertOk();
        $editUrl = route('admin.coe.faculty-question-paper.translation.edit', $this->paperId);
        $saveUrl = route('admin.coe.faculty-question-paper.translation.store', $this->paperId);

        // Still with Rajbhasha: no Edit Translated Paper.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()->assertDontSee($editUrl, false);
        $this->actingAs($this->faculty)->get($editUrl)
            ->assertRedirect(route('admin.coe.faculty-question-paper.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'only while it is Pending Verification'));
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>बदला</p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');

        // Rajbhasha sent it back (no COE unfreeze): the faculty edits it, it stays with them, and they freeze it.
        $oldPath = $this->sentBackTranslated();
        $translator = $this->paper()->translated_by;
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()->assertSee($editUrl, false);
        $this->actingAs($this->faculty)->get($editUrl)
            ->assertOk()
            ->assertSee('Edit Translated Paper')
            ->assertSee('प्रश्न 1');
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>प्रश्न 1 बदला</p>'])
            ->assertOk()
            ->assertJson(['message' => 'Translated question paper updated. Freeze it to publish.']);

        $paper = $this->paper();
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertSame($translator, $paper->translated_by);
        $this->assertNotNull($paper->sent_for_approval_at);
        $this->assertStringContainsString('प्रश्न 1 बदला', Storage::disk(QuestionPaper::DISK)->get($paper->translated_file_path));
        Storage::disk(QuestionPaper::DISK)->assertMissing($oldPath);

        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper()->status);

        // Published: the translation is final again.
        $this->actingAs($this->faculty)->get($editUrl)->assertRedirect(route('admin.coe.faculty-question-paper.index'));
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>फिर बदला</p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');
    }

    public function test_faculty_self_edits_and_self_translates_without_rajbhasha_then_freezes(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $selfUrl = route('admin.coe.faculty-question-paper.self.edit', $this->paperId);
        $saveUrl = route('admin.coe.faculty-question-paper.self.store', $this->paperId);
        $rajbhashaBells = fn () => Notification::where('receiver_user_id', $rajbhasha->user_id)
            ->where('type', QuestionPaperNotifier::TYPE)->where('reference_pk', $this->paper()->id)->count();

        // Before Rajbhasha's translation is back: no Edit & Self-Translate.
        $this->write()->assertOk();
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()->assertDontSee($selfUrl, false);
        $this->actingAs($this->faculty)->get($selfUrl)->assertRedirect(route('admin.coe.faculty-question-paper.index'));
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>Q1 changed</p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');

        // Rajbhasha sent it back: the faculty edits the original themselves.
        $this->sentBackTranslated();
        $before = $rajbhashaBells();
        $translator = $this->paper()->translated_by;
        $translation = $this->paper()->translated_file_path;
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()->assertSee($selfUrl, false);
        $this->actingAs($this->faculty)->get($selfUrl)->assertOk()->assertSee('Edit &amp; Self-Translate', false)
            ->assertSee('Explain the Constitution');
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>Q1 Explain the Constitution (self-revised).</p>'])
            ->assertOk()
            ->assertJsonPath('redirect', route('admin.coe.faculty-question-paper.translation.edit', $this->paperId))
            ->assertJson(['message' => 'Question paper updated (V2). It stays with you: update the translation now, then freeze it.']);

        // Next version, still with the faculty (Pending Verification), translation kept, Rajbhasha not told.
        $paper = $this->paper();
        $this->assertSame(2, (int) $paper->version);
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertSame($translator, $paper->translated_by);
        $this->assertSame($translation, $paper->translated_file_path);
        $this->assertStringContainsString('self-revised', Storage::disk(QuestionPaper::DISK)->get($paper->original_file_path));
        $this->assertSame($before, $rajbhashaBells());
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('detail', 'like', '%self-translate%')->exists());

        // Then the translation, and freeze.
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.translation.store', $this->paperId),
            ['paper_html' => '<p>प्रश्न 1 (स्वयं संशोधित)</p>'])->assertOk();
        $this->assertSame($before, $rajbhashaBells());
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper()->status);
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>again</p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');
    }

    public function test_faculty_creates_and_translates_a_new_paper_themselves_without_rajbhasha(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $list = route('admin.coe.faculty-question-paper.index');
        $createUrl = route('admin.coe.faculty-question-paper.self.create', $this->paperId);
        $storeUrl = route('admin.coe.faculty-question-paper.self.create.store', $this->paperId);
        $translateUrl = route('admin.coe.faculty-question-paper.translation.edit', $this->paperId);
        $bells = fn () => Notification::where('receiver_user_id', $rajbhasha->user_id)
            ->where('type', QuestionPaperNotifier::TYPE)->where('reference_pk', $this->paper()->id)->count();
        $rajbhashaHas = fn () => app(RajbhashaPaperService::class)->papers()->contains('id', $this->paper()->id);

        // A new paper offers both: the usual Create Original Paper, and this one.
        $this->actingAs($this->faculty)->get($list)->assertOk()->assertSee($createUrl, false)
            ->assertSee(route('admin.coe.faculty-question-paper.create', $this->paperId), false);
        $this->actingAs($this->faculty)->get($createUrl)->assertOk()->assertSee('Create &amp; Self-Translate', false);

        $this->actingAs($this->faculty)->postJson($storeUrl, ['paper_html' => '<p>Q1 Explain the Constitution.</p>'])
            ->assertOk()->assertJsonPath('redirect', $translateUrl);
        $paper = $this->paper();
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertTrue($paper->awaitsSelfTranslation());
        $this->assertSame(0, $bells());
        $this->assertFalse($rajbhashaHas());
        $this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.translate', $paper->id))->assertNotFound();

        // Not added twice, and not frozen before it is translated.
        $this->actingAs($this->faculty)->get($createUrl)->assertRedirect($list);
        $this->actingAs($this->faculty)->postJson($storeUrl, ['paper_html' => '<p>again</p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper');
        $this->action('freeze-otp')->assertStatus(422)->assertJsonValidationErrors('paper');

        // The translation opens on the original; the original may still be edited.
        $this->actingAs($this->faculty)->get($list)->assertOk()->assertSee('data-coe-self-pending="1"', false)
            ->assertSee('Translation pending with you');
        $this->actingAs($this->faculty)->get($translateUrl)->assertOk()
            ->assertSee('Translate Question Paper')->assertSee('Explain the Constitution');
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.self.store', $this->paperId),
            ['paper_html' => '<p>Q1 Explain the Constitution (revised).</p>'])->assertOk();
        $this->assertTrue($this->paper()->awaitsSelfTranslation());

        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.translation.store', $this->paperId),
            ['paper_html' => '<p>प्रश्न 1</p>'])->assertOk()
            ->assertJson(['message' => 'Translated question paper uploaded. Freeze it to publish.']);
        $this->assertSame((int) $this->faculty->pk, (int) $this->paper()->translated_by);

        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper()->status);
        $this->assertFalse($rajbhashaHas());

        // COE reopens it: the faculty's again, Rajbhasha not told.
        $reopened = app(\App\Services\COE\AdminPaperService::class)->unfreeze($this->paper()->id, 'Fix Q1');
        app(QuestionPaperNotifier::class)->reopened($reopened, 'Fix Q1');
        $this->assertSame(0, $bells());
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
    }

    public function test_a_self_translate_paper_can_still_be_given_to_rajbhasha(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.self.create.store', $this->paperId),
            ['paper_html' => '<p>Q1 Explain the Constitution.</p>'])->assertOk();
        $this->action('send-back')->assertOk();

        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertTrue(app(RajbhashaPaperService::class)->papers()->contains('id', $this->paper()->id));
        $this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper()->id))
            ->assertOk()->assertSee('Explain the Constitution');
    }

    public function test_faculty_takes_a_paper_pending_at_rajbhasha_back_to_translate_it_until_rajbhasha_starts(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $list = route('admin.coe.faculty-question-paper.index');
        $takeUrl = route('admin.coe.faculty-question-paper.self.translate', $this->paperId);
        $translateUrl = route('admin.coe.faculty-question-paper.translation.edit', $this->paperId);
        $offered = fn () => str_contains($this->actingAs($this->faculty)->get($list)->assertOk()->getContent(), 'data-coe-takeable="1"');
        $refused = fn () => $this->actingAs($this->faculty)->postJson($takeUrl)->assertStatus(422)->assertJsonValidationErrors('paper');

        $this->write()->assertOk();
        $paper = $this->paper();
        $this->assertTrue($offered());

        // Rajbhasha has a draft of the translation: not offered, refused.
        $this->actingAs($rajbhasha)->postJson(route('admin.coe.my-question-paper.translation.draft', $paper->id),
            ['paper_html' => '<p>प्रश्न 1</p>'])->assertOk();
        $this->assertFalse($offered());
        $refused();
        app(QuestionPaperDrafts::class)->forget(QuestionPaperDrafts::rajbhashaOwner((int) $rajbhasha->getKey()), $paper->id, QuestionPaperDrafts::TRANSLATE);

        // Rajbhasha has a translation, not sent yet: the same.
        $this->actingAs($rajbhasha)->postJson(route('admin.coe.my-question-paper.translation.store', $paper->id),
            ['paper_html' => '<p>प्रश्न 1</p>'])->assertOk();
        $this->assertFalse($offered());
        $refused();
        app(RajbhashaPaperService::class)->deleteTranslation($paper->id);

        // Not started: the faculty takes it, same version; Rajbhasha no longer has it.
        $this->actingAs($this->faculty)->postJson($takeUrl)->assertOk()->assertJsonPath('redirect', $translateUrl);
        $this->assertTrue($this->paper()->awaitsSelfTranslation());
        $this->assertSame((int) $paper->version, (int) $this->paper()->version);
        $this->assertFalse(app(RajbhashaPaperService::class)->papers()->contains('id', $paper->id));
        $this->actingAs($rajbhasha)->postJson(route('admin.coe.my-question-paper.translation.store', $paper->id),
            ['paper_html' => '<p>late</p>'])->assertNotFound();
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('detail', 'like', '%taken back from Rajbhasha%')->exists());
        $refused();   // already with the faculty

        $this->action('freeze-otp')->assertStatus(422);
        $this->actingAs($this->faculty)->get($translateUrl)->assertOk()->assertSee('Translate Question Paper');
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.translation.store', $this->paperId),
            ['paper_html' => '<p>प्रश्न 1</p>'])->assertOk();
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PUBLISHED, $this->paper()->status);
        $refused();
    }

    public function test_edit_original_after_the_translation_still_goes_back_to_rajbhasha_with_a_bell(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);

        $this->write()->assertOk();
        $this->sentBackTranslated();
        $this->upload(['paper_html' => '<p>Q1 Explain the Constitution (for Rajbhasha).</p>'])->assertOk();

        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertTrue(Notification::where('receiver_user_id', $rajbhasha->user_id)->where('type', QuestionPaperNotifier::TYPE)
            ->where('reference_pk', $this->paper()->id)->where('title', 'Question Paper Updated')->exists());
    }

    public function test_faculty_sends_the_paper_to_rajbhasha_again_any_number_of_times_with_a_bell(): void
    {
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $sendUrl = route('admin.coe.faculty-question-paper.send-back', $this->paperId);
        $bells = fn () => Notification::where('receiver_user_id', $rajbhasha->user_id)->where('type', QuestionPaperNotifier::TYPE)
            ->where('reference_pk', $this->paper()->id)->where('title', 'Question Paper Sent for Re-translation');

        // With Rajbhasha already: nothing to send.
        $this->write()->assertOk();
        $this->actingAs($this->faculty)->postJson($sendUrl)->assertStatus(422)->assertJsonValidationErrors('paper');

        // Round 1: Rajbhasha's translation is back; the faculty sends the same version back, with remarks.
        $translation = $this->sentBackTranslated();
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee('data-coe-resendable="1"', false);
        $this->actingAs($this->faculty)->postJson($sendUrl, ['remarks' => 'Fix the Hindi of question 2.'])
            ->assertOk()->assertJson(['message' => 'Question paper sent to Rajbhasha for translation.']);
        $paper = $this->paper();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $paper->status);
        $this->assertSame(1, (int) $paper->version);
        $this->assertSame($translation, $paper->translated_file_path);   // Rajbhasha corrects it, not from scratch
        $this->assertNull($paper->sent_for_approval_at);
        $this->assertSame('Fix the Hindi of question 2.', $paper->comments);
        $this->assertSame(1, $bells()->count());
        $this->assertStringContainsString('Remarks: Fix the Hindi of question 2.', $bells()->value('message'));
        $this->assertTrue(QuestionPaperLog::where('question_paper_id', $paper->id)->where('action', 'Sent back to Rajbhasha')->exists());

        // Rajbhasha sees it Pending, with the remarks, and can translate it.
        $this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.index'))->assertOk()
            ->assertSee('Faculty remarks: Fix the Hindi of question 2.')
            ->assertSee(route('admin.coe.my-question-paper.translate', $paper->id), false);

        // Round 2 (after a COE reopen): sent again, no remarks; another bell.
        $this->sentBackTranslated();
        $this->paper()->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'frozen_at' => now()]);
        app(AdminPaperService::class)->unfreeze($this->paper()->id, 'Reopened for a check.');
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $this->paper()->status);
        $this->actingAs($this->faculty)->postJson($sendUrl)->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertNull($this->paper()->unfrozen_at);
        $this->assertNull($this->paper()->comments);
        $this->assertSame(2, $bells()->count());
    }

    /** Send to Rajbhasha remarks: at most 100 characters (more is refused with an error); a full 100 is still logged. */
    public function test_send_to_rajbhasha_remarks_are_at_most_100_characters_and_always_logged(): void
    {
        $sendUrl = route('admin.coe.faculty-question-paper.send-back', $this->paperId);
        $this->write()->assertOk();
        $this->sentBackTranslated();
        $logs = fn () => QuestionPaperLog::where('question_paper_id', $this->paper()->id)->where('action', 'Sent back to Rajbhasha');

        // The popup says the limit and checks it before sending.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee('Remarks for Rajbhasha (optional, max 100 characters)', false)
            ->assertSee('if (n > 100)', false);

        // 101 characters: refused with the error, nothing sent or logged.
        $this->actingAs($this->faculty)->postJson($sendUrl, ['remarks' => str_repeat('a', 101)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['remarks' => 'Remarks can be at most 100 characters.']);
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $this->paper()->status);
        $this->assertSame(0, $logs()->count());

        // Exactly 100 (in Hindi): sent, kept whole on the paper, and its log row written within the log's 100 characters.
        $remarks = mb_substr(str_repeat('प्रश्न २ की हिंदी ठीक करें। ', 10), 0, 100);
        $this->assertSame(100, mb_strlen($remarks));
        $this->actingAs($this->faculty)->postJson($sendUrl, ['remarks' => $remarks])->assertOk();
        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertSame($remarks, $this->paper()->comments);
        $this->assertSame(1, $logs()->count());
        $detail = (string) $logs()->value('detail');
        $this->assertStringStartsWith('V1 · प्रश्न २', $detail);
        $this->assertLessThanOrEqual(100, mb_strlen($detail));
    }

    /**
     * Inactivity screen-out on every question paper screen of every role (config/coe.php):
     * each page starts CoeIdleTimeout with its own key and minutes. Every key gets a different
     * time here, so a page showing another screen's key or time fails.
     */
    public function test_every_question_paper_screen_signs_out_when_idle_on_its_own_time(): void
    {
        $admin = User::role('Super Admin')->first() ?? $this->markTestSkipped('Needs a Super Admin.');
        $keys = [
            'faculty_question_paper', 'faculty_add_question_paper', 'faculty_paper_sets', 'faculty_self_translate',
            'faculty_edit_translation', 'rajbhasha_question_paper', 'rajbhasha_translate', 'coe_question_paper',
        ];
        foreach ($keys as $i => $key) {
            config(['coe.idle_timeout.screens.'.$key => $i + 1]);
        }
        $timedOut = function ($response, string $key) use ($keys) {
            $minutes = array_search($key, $keys, true) + 1;
            $response->assertOk()
                ->assertSee('CoeIdleTimeout.start(', false)
                ->assertSee('"screen":"'.$key.'"', false)
                ->assertSee('"label":"'.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').'"', false);
        };

        // Faculty: list, Add Question Paper, Paper Sets.
        $timedOut($this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index')), 'faculty_question_paper');
        $timedOut($this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId)), 'faculty_add_question_paper');
        $timedOut($this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.sets', $this->paperId)), 'faculty_paper_sets');

        // Rajbhasha: list and Translate, once the paper is with them.
        $this->write()->assertOk();
        $rajbhasha = $this->nonFaculty();
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);   // rolled back with the test
        $timedOut($this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.index')), 'rajbhasha_question_paper');
        $timedOut($this->actingAs($rajbhasha)->get(route('admin.coe.my-question-paper.translate', $this->paper()->id)), 'rajbhasha_translate');

        // Faculty: Edit & Self-Translate and Edit Translated Paper, once the translation is back.
        $this->sentBackTranslated();
        $timedOut($this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.self.edit', $this->paperId)), 'faculty_self_translate');
        $timedOut($this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.translation.edit', $this->paperId)), 'faculty_edit_translation');

        // COE: Question Paper list.
        $timedOut($this->actingAs($admin)->get(route('admin.coe.question-paper.index')), 'coe_question_paper');

        // The editor drops its "leave page?" prompt once signed out for inactivity.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertSee("addEventListener('coe-idle:signed-out'", false);
    }

    public function test_the_unfreeze_remarks_show_on_both_lists_until_the_faculty_acts(): void
    {
        $admin = User::role('Super Admin')->first() ?? $this->markTestSkipped('Needs a Super Admin.');
        $this->write()->assertOk();
        $this->sentBackTranslated();
        $this->paper()->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'frozen_at' => now()]);

        // COE reopens it: the reason shows on the faculty's Comments and on COE's list.
        app(AdminPaperService::class)->unfreeze($this->paper()->id, 'Correct the marks of question 2.');
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee('Reopened by COE: Correct the marks of question 2.');
        $this->actingAs($admin)->get(route('admin.coe.question-paper.index'))->assertOk()
            ->assertSee('Reopen remarks: Correct the marks of question 2.');

        // Editing the translation keeps it reopened, so the reason stays.
        $this->actingAs($this->faculty)->postJson(route('admin.coe.faculty-question-paper.translation.store', $this->paperId),
            ['paper_html' => '<p>प्रश्न 2 सुधारा</p>'])->assertOk();
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertSee('Reopened by COE: Correct the marks of question 2.');

        // Frozen again: the reason is gone from both lists.
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))->assertOk()
            ->assertDontSee('Reopened by COE');
        $this->actingAs($admin)->get(route('admin.coe.question-paper.index'))->assertOk()
            ->assertDontSee('Reopen remarks: Correct the marks of question 2.');
    }

    public function test_after_coe_unfreezes_it_the_faculty_edits_the_translation(): void
    {
        $this->write()->assertOk();
        $oldPath = $this->sentBackTranslated();
        $translator = $this->paper()->translated_by;
        $editUrl = route('admin.coe.faculty-question-paper.translation.edit', $this->paperId);
        $saveUrl = route('admin.coe.faculty-question-paper.translation.store', $this->paperId);

        $this->paper()->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'frozen_at' => now()]);
        app(AdminPaperService::class)->unfreeze($this->paper()->id, 'Correct question 2.');
        $this->assertNotNull($this->paper()->unfrozen_at);

        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()->assertSee($editUrl, false);
        $this->actingAs($this->faculty)->get($editUrl)
            ->assertOk()
            ->assertSee('Edit Translated Paper')
            ->assertSee('प्रश्न 1');

        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>  </p>'])
            ->assertStatus(422)->assertJsonValidationErrors('paper_html');
        $this->actingAs($this->faculty)->postJson($saveUrl, ['paper_html' => '<p>प्रश्न 1 सुधारा गया</p>'])
            ->assertOk()
            ->assertJson(['message' => 'Translated question paper updated. Freeze it to publish.']);

        // Still the faculty's to freeze; Rajbhasha stays the translator; the old file is gone.
        $paper = $this->paper();
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $paper->status);
        $this->assertSame($this->code().'_hindi.html', $paper->translated_file_name);
        $this->assertSame($translator, $paper->translated_by);
        $this->assertStringContainsString('सुधारा गया', Storage::disk(QuestionPaper::DISK)->get($paper->translated_file_path));
        Storage::disk(QuestionPaper::DISK)->assertMissing($oldPath);

        $logs = QuestionPaperLog::where('question_paper_id', $paper->id)->where('module', 'Translation')
            ->orderBy('id')->get(['role', 'action'])->map(fn ($l) => [$l->role, $l->action])->all();
        $this->assertSame([['Faculty', 'Opened in Editor'], ['Faculty', 'Updated']], $logs);

        // Freezing it again ends the edit.
        $this->action('freeze', ['otp' => $this->sendOtp()])->assertOk();
        $this->assertNull($this->paper()->unfrozen_at);
        $this->actingAs($this->faculty)->get($editUrl)->assertRedirect(route('admin.coe.faculty-question-paper.index'));
    }

    public function test_editing_the_original_after_unfreeze_ends_the_translation_edit(): void
    {
        $this->write()->assertOk();
        $this->sentBackTranslated();
        $this->paper()->update(['status' => QuestionPaper::STATUS_PUBLISHED, 'frozen_at' => now()]);
        app(AdminPaperService::class)->unfreeze($this->paper()->id, 'Correct question 2.');

        $this->upload(['paper_html' => '<p>Q1 Explain the Constitution again.</p>'])->assertOk();

        $this->assertSame(QuestionPaper::STATUS_PENDING_RAJBHASHA, $this->paper()->status);
        $this->assertNull($this->paper()->unfrozen_at);
        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.translation.store', $this->paperId), ['paper_html' => '<p>बदला</p>'])
            ->assertStatus(422);
    }

    public function test_freeze_without_an_otp_sent_is_refused(): void
    {
        $this->write()->assertOk();
        $this->paper()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);

        $this->action('freeze', ['otp' => '12345'])->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->action('freeze', ['otp' => '12'])->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $this->paper()->status);
    }

    public function test_non_faculty_cannot_freeze(): void
    {
        $this->write()->assertOk();
        $this->paper()->update(['status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL]);
        $other = $this->nonFaculty();

        $this->actingAs($other)->postJson(route('admin.coe.faculty-question-paper.freeze-otp', $this->paperId))->assertForbidden();
        $this->actingAs($other)->postJson(route('admin.coe.faculty-question-paper.freeze', $this->paperId), ['otp' => '12345'])->assertForbidden();

        $this->assertSame(QuestionPaper::STATUS_SENT_FOR_APPROVAL, $this->paper()->status);
    }

    public function test_a_file_upload_is_no_longer_accepted(): void
    {
        // Faculty write the paper in the editor; even a valid .docx is not stored.
        $this->upload(['question_paper' => $this->docx()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper_html');
        $this->upload([])->assertStatus(422)->assertJsonValidationErrors('paper_html');

        $this->assertNull($this->paper());
        $this->assertSame([], Storage::disk(QuestionPaper::DISK)->allFiles());
    }

    public function test_editor_paper_is_cleaned_and_stored_as_html(): void
    {
        $html = '<h2 style="text-align: center;" onclick="alert(1)">प्रश्न पत्र</h2>'
            .'<p>Q1 <strong>Explain</strong>.<script>alert(1)</script></p>'
            .'<a href="javascript:evil()">bad</a><iframe src="x"></iframe><img src="x" onerror="alert(1)">';

        $this->upload(['paper_html' => $html])->assertOk();

        $paper = $this->paper();
        $this->assertSame($this->code().'_v1.html', $paper->original_file_name);
        $stored = Storage::disk(QuestionPaper::DISK)->get($paper->original_file_path);

        $this->assertStringContainsString('प्रश्न पत्र', $stored);
        $this->assertStringContainsString('<h2 style="text-align: center;">', $stored);
        $this->assertStringContainsString('<strong>Explain</strong>', $stored);
        foreach (['<script', 'onclick', 'onerror', 'javascript:', '<iframe'] as $bad) {
            $this->assertStringNotContainsString($bad, $stored);
        }
    }

    public function test_blank_editor_paper_is_rejected(): void
    {
        $this->upload(['paper_html' => '<p>&nbsp;</p><script>x</script>'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('paper_html');

        $this->assertNull($this->paper());
    }

    public function test_non_faculty_cannot_open_or_upload_the_paper(): void
    {
        $other = $this->nonFaculty();

        $this->actingAs($other)
            ->get(route('admin.coe.faculty-question-paper.create', $this->paperId))
            ->assertForbidden();
        $this->actingAs($other)
            ->postJson(route('admin.coe.faculty-question-paper.upload', $this->paperId),
                ['paper_html' => '<p>Q1 Explain.</p>'])
            ->assertForbidden();

        $this->assertNull($this->paper());
    }

    public function test_super_admin_passes_the_menu_gate_but_owns_no_papers(): void
    {
        $this->write()->assertOk();
        $admin = User::role('Super Admin')->get()->first(fn (User $u) => ! $u->hasRole('Faculty'))
            ?? $this->markTestSkipped('No Super Admin who is not also Faculty.');

        $this->actingAs($admin)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertDontSee($this->code());
        $this->actingAs($admin)->getJson(route('admin.coe.faculty-question-paper.original', $this->paperId))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.coe.faculty-question-paper.freeze-otp', $this->paperId))->assertNotFound();
        $this->assertNotNull($this->paper());
    }

    /** No faculty role and not Super Admin: the menu permission gate turns them away. */
    private function nonFaculty(): User
    {
        return User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Faculty', 'Internal Faculty', 'Guest Faculty', 'CC', 'ACC', 'Super Admin']))
            ->where('user_category', '!=', 'F')
            ->first() ?? $this->markTestSkipped('No non-faculty user.');
    }

    /** freeze-otp | freeze, as the faculty. */
    private function action(string $name, array $data = [])
    {
        return $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.'.$name, $this->paperId), $data);
    }

    /** Sends the freeze OTP and reads it back from the log (no SMS template in testing). */
    private function sendOtp(): string
    {
        $otp = null;
        Log::listen(function (MessageLogged $e) use (&$otp) {
            if (str_starts_with($e->message, 'COE freeze OTP')) {
                $otp = $e->context['otp'];
            }
        });

        $this->action('freeze-otp')->assertOk()->assertJson(['message' => 'OTP sent.']);
        $this->assertMatchesRegularExpression('/^\d{5}$/', (string) $otp);

        return $otp;
    }

    /** Add Question Paper → Upload Paper, with a paper written in the editor. */
    private function write()
    {
        return $this->upload(['paper_html' => '<h2>Mid Term Examination</h2><p>Q1 Explain the Constitution.</p>']);
    }

    private function upload(array $data)
    {
        return $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.faculty-question-paper.upload', $this->paperId), $data);
    }

    private function paper(): ?QuestionPaper
    {
        return QuestionPaper::where('examination_drive_component_map_id', $this->paperId)->first();
    }

    /** Rajbhasha translated it in the editor and sent it back for verification; returns the translation's path. */
    private function sentBackTranslated(): string
    {
        $path = 'coe/question-papers/'.$this->map->examination_drive_id.'/'.$this->code().'_hindi_test.html';
        Storage::disk(QuestionPaper::DISK)->put($path, app(PaperHtmlSanitizer::class)->toDocument('Hindi', '<p>प्रश्न 1</p>'));
        $this->paper()->update([
            'status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL,
            'translated_file_path' => $path,
            'translated_file_name' => $this->code().'_hindi.html',
            'translated_by' => User::where('pk', '!=', $this->faculty->pk)->value('pk'),
            'translated_at' => now(),
            'sent_for_approval_at' => now(),
        ]);

        return $path;
    }

    private function code(): string
    {
        return sprintf('QP-%d-%03d-%02d', $this->map->examination_drive_id, $this->map->subject_master_pk, $this->component->component_master_pk);
    }

    private function docx(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('Question Paper.docx', $this->zipBytes([
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>',
        ]));
    }

    /**
     * A real (stored, uncompressed) ZIP built by hand: the PHP CLI here has no
     * ZipArchive, and SafeUploadedDocument reads the actual bytes.
     *
     * @param  array<string, string>  $files
     */
    private function zipBytes(array $files = ['a.txt' => 'hello']): string
    {
        $local = '';
        $central = '';
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $header = pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0);
            $central .= "PK\x01\x02".pack('v', 20).$header.pack('vvvVV', 0, 0, 0, 0, strlen($local)).$name;
            $local .= "PK\x03\x04".$header.$name.$data;
        }

        return $local.$central."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($local), 0);
    }
}
