<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\COE\FreezeQuestionPaperRequest;
use App\Http\Requests\Admin\COE\UploadQuestionPaperRequest;
use App\Http\Requests\Admin\COE\UploadTranslationRequest;
use App\Models\QuestionPaper;
use App\Services\COE\QuestionPaperDrafts;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperNotifier;
use App\Services\COE\QuestionPaperService;
use App\Support\COE\AnswerKeyAccess;
use App\Support\COE\PaperSets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * COE → Question Paper Management → My Question Paper, as the FACULTY sees it
 * (the setter writes the original paper in the editor - from a template or from
 * scratch - which goes straight to Rajbhasha for translation - no freeze - and
 * can edit it while it waits there).
 *
 * Once Rajbhasha sends the translation back, the faculty verifies it and
 * freezes it with an OTP to publish - or edits the translation itself (it stays
 * with them, to freeze), or edits the original again, which sends it back to
 * Rajbhasha. The same holds once COE unfreezes a published paper. The rows and
 * their shape come from QuestionPaperService::papersForFaculty().
 */
class FacultyQuestionPaperController extends Controller
{
    use ExportsMasterGrid;
    use ShowsPaperInViewer;

    /**
     * Template cards on the paper editor (Add Question Paper, and Rajbhasha's
     * Translate Question Paper), in order. Each key has a starting document in
     * admin/coe/faculty_question_paper/templates/{key}.blade.php.
     */
    public const TEMPLATES = [
        'standard' => [
            'title' => 'Standard Question Paper',
            'description' => 'A clean, single-column layout for most exams.',
            'meta' => '1 column • 100 marks',
        ],
        'multi_section' => [
            'title' => 'Multi-Section Paper',
            'description' => 'Best for exams with multiple sections and time allocations.',
            'meta' => '3 sections • 150 marks',
        ],
        'case_study' => [
            'title' => 'Case Study Format',
            'description' => 'Ideal for long-form case studies and scenario-based questions.',
            'meta' => '2 pages • 200 marks',
        ],
        // ready: complete as filled from the paper, so it may be uploaded unedited.
        'omr' => [
            'title' => 'OMR Answer Sheet',
            'description' => 'A bubble answer sheet for objective exams, filled from this paper.',
            'meta' => '100 questions • 4 options',
            'ready' => true,
        ],
    ];

    /** Send to Rajbhasha: the most characters the faculty's remarks may have (the popup checks it too). */
    public const SEND_BACK_REMARKS_MAX = 100;

    public function __construct(
        private QuestionPaperService $papers,
        private QuestionPaperLogger $log,
        private QuestionPaperNotifier $notify,
        private QuestionPaperDrafts $drafts,
    ) {
    }

    public function index()
    {
        $facultyPk = $this->papers->currentFacultyPk();
        $papers = $facultyPk ? $this->papers->papersForFaculty($facultyPk) : collect();

        return view('admin.coe.faculty_question_paper.index', [
            'papers' => $papers,
            'drives' => $papers->pluck('drive')->unique()->sort()->values(),
            'batches' => $papers->pluck('batch')->unique()->sort()->values(),
            'statusLabels' => QuestionPaperService::FACULTY_STATUS_LABELS,
            'otpPhoneMasked' => $facultyPk ? $this->papers->otpPhoneMasked($facultyPk) : '',
            'remarksMax' => self::SEND_BACK_REMARKS_MAX,
        ]);
    }

    /**
     * CSV / Excel / PDF of My Question Paper in the Sargam master format (LBSNAA header,
     * filters, total, page numbers, audit log), as Marksheet Generation. POST `keys` = the
     * list ids of the rows the page shows, in its order (only the ticked ones when any are;
     * "-" = none); only the faculty's own papers can come out. `?cols=` = visible columns.
     */
    public function export(Request $request, string $format)
    {
        $facultyPk = $this->papers->currentFacultyPk();
        $papers = ($facultyPk ? $this->papers->papersForFaculty($facultyPk) : collect())
            ->keyBy(fn ($p) => (string) $p['id']);

        $request->validate(['keys' => ['nullable', 'string', 'max:100000'], 'filters' => ['nullable', 'string', 'max:1000']]);
        $wanted = array_values(array_filter(explode(',', (string) $request->input('keys', ''))));
        $rows = $wanted === []
            ? $papers->values()
            : collect($wanted)->unique()->map(fn ($k) => $papers->get($k))->filter()->values();
        $labels = QuestionPaperService::FACULTY_STATUS_LABELS;

        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '4%', 'align' => 'center', 'value' => fn ($p, int $i) => $i + 1],
            'code' => ['heading' => 'Question Paper Code', 'width' => '7%', 'value' => fn ($p) => $p['code']],
            'name' => ['heading' => 'Question Paper Name', 'width' => '8%', 'value' => fn ($p) => $p['name']],
            'component' => ['heading' => 'Component', 'width' => '7%', 'value' => fn ($p) => $p['component']],
            'topic' => ['heading' => 'Topic', 'width' => '8%', 'value' => fn ($p) => $p['topic'] !== '' ? $p['topic'] : '-'],
            'drive' => ['heading' => 'Drive', 'width' => '8%', 'value' => fn ($p) => $p['drive']],
            'batch' => ['heading' => 'Batch', 'width' => '5%', 'align' => 'center', 'value' => fn ($p) => $p['batch']],
            'max' => ['heading' => 'Max Marks', 'width' => '5%', 'align' => 'center', 'value' => fn ($p) => $p['max_marks']],
            'exam_date' => ['heading' => 'Exam Date', 'width' => '7%', 'align' => 'center', 'value' => fn ($p) => $p['exam_date']->format('d/m/Y')],
            'original' => ['heading' => 'Original Exam Paper', 'width' => '7%', 'align' => 'center', 'value' => fn ($p) => $p['original_file'] ? 'Available' : '-'],
            'translated' => ['heading' => 'Translated Exam Paper', 'width' => '7%', 'align' => 'center', 'value' => fn ($p) => $p['translated_file'] ? 'Available' : '-'],
            'translated_by' => ['heading' => 'Translated By (Rajbhasha)', 'width' => '7%', 'value' => fn ($p) => $p['translated_by'] ?: '-'],
            'comments' => ['heading' => 'Comments', 'width' => '7%', 'value' => fn ($p) => $p['comments'] ?: '-'],
            'version' => ['heading' => 'Version', 'width' => '5%', 'align' => 'center', 'value' => fn ($p) => 'V'.$p['version']],
            'status' => ['heading' => 'Status', 'width' => '8%', 'align' => 'center', 'value' => fn ($p) => $labels[$p['status']] ?? ucfirst($p['status'])],
        ];

        return $this->renderMasterExport(
            $format, $rows, $this->resolveExportColumns($request, $columns),
            'My Question Paper', 'MyQuestionPaper',
            trim(preg_replace('/\s+/', ' ', (string) $request->input('filters', ''))) ?: null,
            'No question papers to export', 'landscape'
        );
    }

    /**
     * Add Question Paper — pick a template or write the paper from scratch in the
     * editor. Also "Edit Original Paper" while it is Pending at Rajbhasha; once
     * Rajbhasha has translated it, it goes back to the list.
     */
    public function create(Request $request, int $paper)
    {
        return $this->addPage($request, $paper, false);
    }

    /**
     * Create & Self-Translate (2026-12-29) — Add Question Paper for a paper not added yet, which
     * the faculty also translates: Upload Paper goes on to its translation, not to Rajbhasha.
     */
    public function selfCreate(Request $request, int $paper)
    {
        return $this->addPage($request, $paper, true);
    }

    private function addPage(Request $request, int $paper, bool $selfTranslate)
    {
        $facultyPk = $this->facultyPk();
        // Looked up once and handed on, so the faculty's list is built once per request.
        $found = $this->papers->lookup($facultyPk, $paper);
        abort_if($found === null, 404);
        $row = $found['row'];

        if (! $row['editable']) {
            return redirect()->route('admin.coe.faculty-question-paper.index')
                ->with('error', $this->papers->lockedMessage($row));
        }
        if ($selfTranslate && ! $row['self_creatable']) {
            return redirect()->route('admin.coe.faculty-question-paper.index')
                ->with('error', QuestionPaperService::ALREADY_ADDED_MESSAGE);
        }

        $editorHtml = $this->papers->editorHtmlFor($facultyPk, $paper, $found);

        return view('admin.coe.question_paper_editor', $this->withDraft([
            'pageTitle' => $selfTranslate ? 'Create & Self-Translate' : 'Add Question Paper',
            'paper' => $row,
            'editorHtml' => $editorHtml,
            'templates' => self::TEMPLATES,
            'listUrl' => route('admin.coe.faculty-question-paper.index'),
            'saveUrl' => route('admin.coe.faculty-question-paper.'.($selfTranslate ? 'self.create.store' : 'upload'), $paper),
            'hiddenUrl' => route('admin.coe.faculty-question-paper.hidden', $paper),
            'watermark' => $this->paperStamp($request),
            // Sets A, B, C … are made here (Figma "Add Question Paper", 2026-12-16).
            'setsEditor' => true,
            'paperSets' => $this->papers->editorSetsFor($found['paper'], $editorHtml),
            // Online / Offline Objective: the answer key is given with the paper (AnswerKey).
            'keyEditor' => $row['objective'],
            'answerKey' => $found['paper']?->answerKey(),
            // Who can see your answer Key (Figma, 2026-12-17): the paper's ticks.
            'keyViewers' => AnswerKeyAccess::editorTicks($found['paper']),
            // Save as Draft (2026-12-17): kept until Upload Paper, opened again here.
            'draftUrl' => route('admin.coe.faculty-question-paper.draft', $paper),
        ], $facultyPk, $paper, QuestionPaperDrafts::ADD, $found['paper']));
    }

    /**
     * The old Create multiple paper sets page (design only, sample questions): the sets are
     * made on Add Question Paper since 2026-12-16, so its address opens that page.
     */
    public function sets(int $paper)
    {
        return redirect()->route('admin.coe.faculty-question-paper.create', $paper);
    }

    /**
     * The editor covered the paper (window left / PrintScreen) - logged, since a
     * capture tool outside the browser takes its shot just before. A new paper
     * has no row yet, so its code goes in the detail.
     */
    public function hidden(Request $request, int $paper): Response
    {
        $reason = $request->validate(['reason' => 'required|in:'.implode(',', array_keys(QuestionPaperLogger::HIDDEN_REASONS))])['reason'];
        // Fired on every blur / PrintScreen: one lookup gives the row and its paper.
        $found = $this->papers->lookup($this->facultyPk(), $paper);
        abort_if($found === null, 404);
        ['row' => $row, 'paper' => $qp] = $found;

        $detail = QuestionPaperLogger::HIDDEN_REASONS[$reason];
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::HIDDEN,
            $qp, $qp ? $detail : $row['code'].' · '.$detail);

        return response()->noContent();
    }

    /**
     * Add Question Paper (Upload Paper): the first paper is V1 and goes to
     * Rajbhasha; an edit before Rajbhasha translates it is the next version.
     */
    public function upload(UploadQuestionPaperRequest $request, int $paper): JsonResponse
    {
        $facultyPk = $this->facultyPk();
        $qp = $this->papers->saveOriginalPaper($facultyPk, $paper, $request->input('paper_html'),
            $request->setsInput(), $request->setHtml(), $request->answerKeyInput(), $request->input('key_viewers'));
        // Uploaded: the draft has done its work.
        $this->drafts->forget(QuestionPaperDrafts::facultyOwner($facultyPk), $paper, QuestionPaperDrafts::ADD);
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER,
            $qp->version > 1 ? QuestionPaperLogger::UPDATED : QuestionPaperLogger::CREATED, $qp, 'V'.$qp->version.$this->setsDetail($qp));
        $this->notify->sentForTranslation($qp);

        return response()->json(['message' => $qp->version > 1
            ? 'Question paper updated (V'.$qp->version.') and sent to Rajbhasha for translation.'
            : 'Question paper uploaded and sent for translation.']);
    }

    /**
     * Upload Paper on Create & Self-Translate: V1 stays with the faculty (Rajbhasha is not sent it
     * or told) and the page goes on to its translation, then Freeze.
     */
    public function storeSelfCreate(UploadQuestionPaperRequest $request, int $paper): JsonResponse
    {
        $facultyPk = $this->facultyPk();
        $qp = $this->papers->saveOriginalPaper($facultyPk, $paper, $request->input('paper_html'),
            $request->setsInput(), $request->setHtml(), $request->answerKeyInput(), $request->input('key_viewers'), true);
        // The page shares Add Question Paper's draft.
        $this->drafts->forget(QuestionPaperDrafts::facultyOwner($facultyPk), $paper, QuestionPaperDrafts::ADD);
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER,
            QuestionPaperLogger::CREATED, $qp, 'V'.$qp->version.$this->setsDetail($qp).' · self-translate');

        return response()->json([
            'message' => 'Question paper uploaded. It stays with you: translate it now, then freeze it.',
            'redirect' => route('admin.coe.faculty-question-paper.translation.edit', $paper),
        ]);
    }

    /**
     * Send to Rajbhasha — while it is Pending Verification (after Rajbhasha's translation, or a COE
     * reopen), the same version goes back to Rajbhasha to translate again, any number of times.
     * Optional remarks (what to correct) become the paper's comments and go in Rajbhasha's bell.
     */
    public function sendBack(Request $request, int $paper): JsonResponse
    {
        $data = $request->validate(
            ['remarks' => ['nullable', 'string', 'max:'.self::SEND_BACK_REMARKS_MAX]],
            ['remarks.max' => 'Remarks can be at most '.self::SEND_BACK_REMARKS_MAX.' characters.']
        );
        $qp = $this->papers->sendBackToRajbhasha($this->facultyPk(), $paper, $data['remarks'] ?? null);
        // The log's detail column holds 100 characters and "V1 · " comes first, so cut the whole text
        // (as unfreeze does), or a long remark makes the insert fail and the log row is lost.
        // The full remarks stay on the paper.
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::SENT_BACK, $qp,
            mb_strimwidth('V'.$qp->version.($qp->comments ? ' · '.$qp->comments : ''), 0, 100, '…'));
        $this->notify->sentBackForTranslation($qp, $qp->comments);

        return response()->json(['message' => 'Question paper sent to Rajbhasha for translation.']);
    }

    /**
     * Self-Translate — a paper Pending at Rajbhasha that Rajbhasha has not started on comes back to
     * the faculty, who goes on to Translate Question Paper (as after Create & Self-Translate).
     */
    public function selfTranslate(int $paper): JsonResponse
    {
        $qp = $this->papers->takeBackToTranslate($this->facultyPk(), $paper);
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER,
            QuestionPaperLogger::UPDATED, $qp, 'V'.$qp->version.' · taken back from Rajbhasha to self-translate');

        return response()->json([
            'message' => 'The paper is with you now: translate it, then freeze it.',
            'redirect' => route('admin.coe.faculty-question-paper.translation.edit', $paper),
        ]);
    }

    /**
     * Update Access (2026-12-21): a published paper's "Who can see your answer Key" changes and goes
     * to the Course Coordinator again; nobody ticked sees it until the CC approves.
     */
    public function updateAccess(Request $request, int $paper): JsonResponse
    {
        $request->validate(['key_viewers' => ['nullable', 'array'], 'key_viewers.*' => ['string']]);
        $qp = $this->papers->updateAccess($this->facultyPk(), $paper, $request->input('key_viewers', []));
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::ACCESS_UPDATED, $qp,
            mb_strimwidth(implode(', ', AnswerKeyAccess::labels($qp)), 0, 100, '…'));
        $this->notify->ccAccessUpdated($qp);

        return response()->json(['message' => 'Access updated and sent to the Course Coordinator for approval.']);
    }

    /**
     * Edit & Self-Translate — while it is Pending Verification (after Rajbhasha's translation, or
     * a COE unfreeze), the faculty edits the original themselves without sending it back to
     * Rajbhasha; Upload Paper then opens Edit Translated Paper to update the translation.
     */
    public function selfEdit(Request $request, int $paper)
    {
        $facultyPk = $this->facultyPk();
        $found = $this->papers->lookup($facultyPk, $paper);
        abort_if($found === null, 404);
        if (! $this->papers->selfEditable($facultyPk, $paper, $found)) {
            return redirect()->route('admin.coe.faculty-question-paper.index')
                ->with('error', QuestionPaperService::TRANSLATION_LOCKED_MESSAGE);
        }

        $editorHtml = $this->papers->editorHtmlFor($facultyPk, $paper, $found);

        return view('admin.coe.question_paper_editor', $this->withDraft([
            'pageTitle' => 'Edit & Self-Translate',
            'paper' => $found['row'],
            'editorHtml' => $editorHtml,
            'templates' => self::TEMPLATES,
            'listUrl' => route('admin.coe.faculty-question-paper.index'),
            'saveUrl' => route('admin.coe.faculty-question-paper.self.store', $paper),
            'hiddenUrl' => route('admin.coe.faculty-question-paper.hidden', $paper),
            'watermark' => $this->paperStamp($request),
            'setsEditor' => true,
            'paperSets' => $this->papers->editorSetsFor($found['paper'], $editorHtml),
            'keyEditor' => $found['row']['objective'],
            'answerKey' => $found['paper']?->answerKey(),
            'keyViewers' => AnswerKeyAccess::editorTicks($found['paper']),
            'draftUrl' => route('admin.coe.faculty-question-paper.self.draft', $paper),
        ], $facultyPk, $paper, QuestionPaperDrafts::SELF, $found['paper']));
    }

    /**
     * Upload Paper on Edit & Self-Translate: the next version, still Pending Verification with
     * the faculty; Rajbhasha is not notified. The page goes on to Edit Translated Paper.
     */
    public function storeSelfEdit(UploadQuestionPaperRequest $request, int $paper): JsonResponse
    {
        $facultyPk = $this->facultyPk();
        $qp = $this->papers->saveOriginalSelf($facultyPk, $paper, $request->input('paper_html'),
            $request->setsInput(), $request->setHtml(), $request->answerKeyInput(), $request->input('key_viewers'));
        $this->drafts->forget(QuestionPaperDrafts::facultyOwner($facultyPk), $paper, QuestionPaperDrafts::SELF);
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER,
            QuestionPaperLogger::UPDATED, $qp, 'V'.$qp->version.$this->setsDetail($qp).' · self-translate');

        return response()->json([
            'message' => 'Question paper updated (V'.$qp->version.'). It stays with you: update the translation now, then freeze it.',
            'redirect' => route('admin.coe.faculty-question-paper.translation.edit', $paper),
        ]);
    }

    /** Save as Draft on Add Question Paper / Edit Original Paper. */
    public function saveDraft(Request $request, int $paper): JsonResponse
    {
        return $this->storeDraft($request, $paper, QuestionPaperDrafts::ADD);
    }

    /** Save as Draft on Edit & Self-Translate. */
    public function saveSelfDraft(Request $request, int $paper): JsonResponse
    {
        return $this->storeDraft($request, $paper, QuestionPaperDrafts::SELF);
    }

    /**
     * Save as Draft (2026-12-17): the paper as it stands (every set, the sets' settings, the
     * answer key marked so far) is kept for the faculty, with none of Upload Paper's checks; no
     * version, no status change, no bell. Open only where the page itself is (the paper editable,
     * or Edit & Self-Translate open on it).
     */
    private function storeDraft(Request $request, int $paper, string $kind): JsonResponse
    {
        $data = $request->validate([
            'paper_html' => ['nullable', 'string', 'max:2000000'],
            'set_html' => ['nullable', 'array', 'max:'.(PaperSets::MAX - 1)],
            'set_html.*' => ['nullable', 'string', 'max:2000000'],
            'sets' => ['nullable', 'string', 'max:20000'],
            'answer_key' => ['nullable', 'string', 'max:20000'],
            'template' => ['nullable', 'string', 'max:50'],
            'pristine' => ['nullable', 'string', 'max:200'],
            'key_viewers' => ['nullable', 'string', 'max:500'],
        ]);

        $facultyPk = $this->facultyPk();
        $found = $this->papers->lookup($facultyPk, $paper);
        abort_if($found === null, 404);
        $open = $kind === QuestionPaperDrafts::ADD
            ? $found['row']['editable']
            : $this->papers->selfEditable($facultyPk, $paper, $found);
        if (! $open) {
            throw ValidationException::withMessages(['paper' => $kind === QuestionPaperDrafts::ADD
                ? $this->papers->lockedMessage($found['row'])
                : QuestionPaperService::TRANSLATION_LOCKED_MESSAGE]);
        }

        $template = $data['template'] ?? null;
        $savedAt = $this->drafts->save(QuestionPaperDrafts::facultyOwner($facultyPk), $paper, $kind, QuestionPaperDrafts::basis($found['paper']), [
            'paper_html' => $data['paper_html'] ?? '',
            'set_html' => $data['set_html'] ?? [],
            'sets' => json_decode((string) ($data['sets'] ?? ''), true),
            'answer_key' => json_decode((string) ($data['answer_key'] ?? ''), true),
            'template' => is_string($template) && array_key_exists($template, self::TEMPLATES) ? $template : null,
            'pristine' => json_decode((string) ($data['pristine'] ?? ''), true),
            'key_viewers' => AnswerKeyAccess::normalize($data['key_viewers'] ?? null),
        ]);

        $qp = $found['paper'];
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::DRAFT_SAVED,
            $qp, $qp ? 'of V'.$qp->version.($kind === QuestionPaperDrafts::SELF ? ' · self-translate' : '') : $found['row']['code']);

        return response()->json([
            'message' => 'Draft saved. It opens here again until you upload the paper.',
            'saved_at' => $savedAt->format('d/m/Y h:i A'),
        ]);
    }

    /**
     * The editor's view data, opened on the faculty's draft when they saved one for this page
     * (QuestionPaperDrafts): its sets, its answers so far, its ticked template.
     */
    private function withDraft(array $view, int $facultyPk, int $paper, string $kind, ?QuestionPaper $qp): array
    {
        $draft = $this->drafts->find(QuestionPaperDrafts::facultyOwner($facultyPk), $paper, $kind, QuestionPaperDrafts::basis($qp));
        if ($draft === null) {
            return $view;
        }

        $independent = $draft['sets']['mode'] === PaperSets::INDEPENDENT;

        return array_merge($view, [
            'editorHtml' => $draft['html'][0],
            'paperSets' => ['sets' => $draft['sets'], 'html' => $independent ? $draft['html'] : null],
            'answerKey' => $view['keyEditor'] ? $draft['answer_key'] : null,
            'keyViewers' => $draft['key_viewers'] ?? $view['keyViewers'],
            'draft' => [
                'saved_at' => $draft['saved_at']->format('d/m/Y h:i A'),
                'template' => $draft['template'],
                'pristine' => $draft['pristine'],
            ],
        ]);
    }

    /**
     * Edit Translated Paper — while it is Pending Verification (sent back by
     * Rajbhasha, or unfrozen by COE), the faculty corrects the translation in the
     * editor themselves; no need to send it back to Rajbhasha.
     */
    public function editTranslation(Request $request, int $paper)
    {
        $facultyPk = $this->facultyPk();
        $found = $this->papers->lookup($facultyPk, $paper);
        abort_if($found === null, 404);
        $row = $found['row'];

        try {
            $html = $this->papers->translationHtmlFor($facultyPk, $paper, $found);
        } catch (ValidationException $e) {
            return redirect()->route('admin.coe.faculty-question-paper.index')
                ->with('error', collect($e->errors())->flatten()->first());
        }

        // The page holds the translation: logged like a view.
        $qp = $found['paper'];
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::OPENED, $qp, 'of V'.$qp->version);

        return view('admin.coe.question_paper_editor', [
            'pageTitle' => $row['self_pending'] ? 'Translate Question Paper' : 'Edit Translated Paper',
            'paper' => $row,
            'editorHtml' => $html,
            // Self-translate: it opens on the original, which must be changed before upload.
            'startsFromCopy' => $row['self_pending'],
            'templates' => self::TEMPLATES,
            'listUrl' => route('admin.coe.faculty-question-paper.index'),
            'saveUrl' => route('admin.coe.faculty-question-paper.translation.store', $paper),
            'hiddenUrl' => route('admin.coe.faculty-question-paper.hidden', $paper),
            'watermark' => $this->paperStamp($request),
            'setsNote' => PaperSets::translationNote($qp->sets()),
            // The set cards, locked, as on Rajbhasha's Translate page (2026-12-17).
            'translationSets' => $this->papers->editorSetsFor($qp, $html),
            // An objective paper's key, shown read-only on the translation (AnswerKey).
            'answerKey' => $qp->answerKey(),
            'keySets' => $qp->sets(),
        ]);
    }

    /** Upload Paper on Edit Translated Paper: still Pending Verification, to freeze. */
    public function storeTranslation(UploadTranslationRequest $request, int $paper): JsonResponse
    {
        $facultyPk = $this->facultyPk();
        $first = (bool) $this->papers->paperFor($facultyPk, $paper)?->awaitsSelfTranslation();
        $qp = $this->papers->saveTranslatedPaper($facultyPk, $paper, $request->input('paper_html'), $request->setHtml());
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_TRANSLATION,
            $first ? QuestionPaperLogger::CREATED : QuestionPaperLogger::UPDATED, $qp, 'of V'.$qp->version);

        return response()->json(['message' => $first
            ? 'Translated question paper uploaded. Freeze it to publish.'
            : 'Translated question paper updated. Freeze it to publish.']);
    }

    /** Freeze, step 1 (modal opened / Resend OTP): sends the OTP. */
    public function freezeOtp(int $paper): JsonResponse
    {
        $this->papers->sendFreezeOtp($this->facultyPk(), $paper);

        return response()->json(['message' => 'OTP sent.']);
    }

    /** Freeze, step 2: the right OTP publishes a translation the faculty has verified. */
    public function freeze(FreezeQuestionPaperRequest $request, int $paper): JsonResponse
    {
        $qp = $this->papers->freeze($this->facultyPk(), $paper, $request->input('otp'));
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::FROZEN, $qp, 'V'.$qp->version);
        $this->notify->published($qp);
        // Question Paper Approval (CC): ticked viewers see it only once the Course Coordinator approves.
        if ($qp->needsCc()) {
            $this->notify->ccApprovalRequested($qp);
        }

        return response()->json(['message' => $qp->needsCc()
            ? 'Question paper verified and published. It has been sent to the Course Coordinator for approval.'
            : 'Question paper verified and published.']);
    }

    /**
     * View Original / Translated Paper (2026-12-21): the View Question Paper page; the paper itself
     * comes from original() / translated(), which check and log as before.
     */
    public function view(int $paper, string $which)
    {
        $qp = $which === 'original'
            ? $this->papers->originalPaperFor($this->facultyPk(), $paper)
            : $this->papers->translatedPaperFor($this->facultyPk(), $paper);

        return $this->paperPage($qp, route('admin.coe.faculty-question-paper.'.$which, $paper),
            $which === 'original' ? 'Original Paper · V'.$qp->version : ($qp->isSelfTranslated() ? 'Translated Paper' : 'Translated Paper (Rajbhasha)'),
            ['label' => 'Question Paper', 'url' => route('admin.coe.faculty-question-paper.index'), 'idle' => 'faculty_question_paper']);
    }

    /** See Attachment / View Original Paper — read-only viewer, never a download. */
    public function original(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->originalPaperFor($this->facultyPk(), $paper);
        $response = $this->paperViewer($request, $qp->original_file_path, $qp->original_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::VIEWED, $qp, 'V'.$qp->version);

        return $response;
    }

    /** See Attachment / View Translated Paper, once Rajbhasha has sent it. */
    public function translated(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->translatedPaperFor($this->facultyPk(), $paper);
        $response = $this->paperViewer($request, $qp->translated_file_path, $qp->translated_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::VIEWED, $qp);

        return $response;
    }

    /** " · 4 sets, same questions · with answer key" after the version in the logs; nothing for a single paper. */
    private function setsDetail(\App\Models\QuestionPaper $qp): string
    {
        $summary = PaperSets::summary($qp->sets());

        return ($summary === '' ? '' : ' · '.$summary).\App\Support\COE\AnswerKey::summary($qp->answerKey());
    }

    /** The logged-in faculty, or 404: no one else has papers here. */
    private function facultyPk(): int
    {
        $facultyPk = $this->papers->currentFacultyPk();
        abort_unless($facultyPk, 404);

        return $facultyPk;
    }
}