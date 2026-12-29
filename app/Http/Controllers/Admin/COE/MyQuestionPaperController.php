<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\COE\FreezeQuestionPaperRequest;
use App\Http\Requests\Admin\COE\UploadTranslationRequest;
use App\Services\COE\QuestionPaperDrafts;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperNotifier;
use App\Services\COE\RajbhashaPaperService;
use App\Support\COE\AnswerKeyAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * COE → Question Paper Management → My Question Paper (Rajbhasha).
 *
 * The Rajbhasha translator's view: view the original, write the Hindi
 * translation in the editor (Translate Paper / Edit Translated Paper), then send
 * it to the faculty for approval. Rows come from RajbhashaPaperService::papers().
 * Every route is gated by menu.permission:coe_my_question_paper_rajbhasha
 * (routes/web.php).
 */
class MyQuestionPaperController extends Controller
{
    use CachesIndexPage;
    use ShowsPaperInViewer;

    /** Badge keys the view knows how to show and act on (also its CSS classes). */
    public const STATUS_PENDING = 'pending';       // waiting on the Rajbhasha translator

    public const STATUS_TRANSLATED = 'translated'; // translation written, not yet sent

    public const STATUS_SENT = 'sent';             // sent for approval; no further edits here

    public const STATUS_PUBLISHED = 'published';   // the faculty verified and published it

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Pending at Rajbhasha',
        self::STATUS_TRANSLATED => 'Translated',
        self::STATUS_SENT => 'Sent for Approval',
        self::STATUS_PUBLISHED => 'Published',
    ];

    public function __construct(
        private RajbhashaPaperService $papers,
        private QuestionPaperLogger $log,
        private QuestionPaperNotifier $notify,
        private QuestionPaperDrafts $drafts,
    ) {
        // Drafts, OTPs and the Paper Hidden beacon change no list.
        $this->bumpIndexCacheOnWrite(['question_paper'], ['saveDraft', 'hidden', 'originalOtp', 'verifyOriginalOtp']);
    }

    private const SENT_MESSAGE = 'This translation has already been sent for approval, so it can no longer be changed.';

    public function index()
    {
        // Cached in Redis (CachesIndexPage); the same rows for everyone who may open this page.
        $data = $this->cachedIndexData('question_paper', ['list' => 'rajbhasha'], QuestionPaperListController::INDEX_SOURCES,
            fn () => ['rows' => $this->papers->papers()
                ->map(fn (array $p) => ['deadline' => $p['deadline']->format('Y-m-d H:i:s')] + $p)->all()]);
        $papers = collect($data['rows'])->map(fn (array $p) => ['deadline' => Carbon::parse($p['deadline'])] + $p);

        return view('admin.coe.my_question_paper.index', [
            'papers' => $papers,
            'drives' => $papers->pluck('drive')->unique()->sort()->values(),
            'batches' => $papers->pluck('batch')->unique()->sort()->values(),
            'statusLabels' => self::STATUS_LABELS,
            'otpPhoneMasked' => $this->papers->viewOtpPhoneMasked(),
        ]);
    }

    /** View Original Paper, step 1 (modal opened / Resend OTP): sends the OTP. */
    public function originalOtp(int $paper): JsonResponse
    {
        $this->papers->sendViewOtp($paper);

        return response()->json(['message' => 'OTP sent.']);
    }

    /** View Original Paper, step 2: the right OTP lets the viewer open it once. */
    public function verifyOriginalOtp(FreezeQuestionPaperRequest $request, int $paper): JsonResponse
    {
        $this->papers->verifyViewOtp($paper, $request->input('otp'));

        return response()->json(['message' => 'OTP verified.']);
    }

    /**
     * View Original / Translated Paper (2026-12-21): the View Question Paper page. It holds no paper:
     * original() still needs the one-time pass of a verified OTP (used up by the page's request, so a
     * reload asks for a new OTP), and the answer key still shows only when the faculty ticked Rajbhasha.
     */
    public function view(int $paper, string $which)
    {
        $qp = $this->papers->find($paper);
        abort_unless($which === 'original' ? $qp->original_file_path : $qp->translated_file_path, 404);

        return $this->paperPage($qp, route('admin.coe.my-question-paper.'.$which, $paper),
            $which === 'original' ? 'Original Paper' : 'Translated Paper (Rajbhasha)',
            ['label' => 'Question Paper', 'url' => route('admin.coe.my-question-paper.index'), 'idle' => 'rajbhasha_question_paper']);
    }

    /**
     * View Original Paper / See Attachment (original) — read-only viewer, only
     * straight after the OTP is verified (verifyOriginalOtp()).
     */
    public function original(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->find($paper);
        abort_unless($request->expectsJson(), 404);
        abort_unless($this->papers->takeViewPass($qp->id), 403, 'Verify the OTP to view the original paper.');
        $response = $this->paperViewer($request, $qp->original_file_path, $qp->original_file_name, $qp->sets(), AnswerKeyAccess::forRajbhasha($qp) ? $qp->answerKey() : null);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::VIEWED, $qp, 'V'.$qp->version);

        return $response;
    }

    /** View Translated Paper / See Attachment (translated) — read-only viewer. */
    public function translated(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->find($paper);
        abort_unless($qp->translated_file_path, 404);
        $response = $this->paperViewer($request, $qp->translated_file_path, $qp->translated_file_name, $qp->sets(), AnswerKeyAccess::forRajbhasha($qp) ? $qp->answerKey() : null);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::VIEWED, $qp);

        return $response;
    }

    /**
     * Translate Question Paper — Translate Paper, or Edit Translated Paper until
     * it is sent. The same editor and templates as the faculty's Add Question Paper.
     */
    public function translate(Request $request, int $paper)
    {
        $qp = $this->papers->find($paper);

        if (! $this->papers->isTranslatable($qp)) {
            return redirect()->route('admin.coe.my-question-paper.index')
                ->with('error', self::SENT_MESSAGE);
        }

        // The page holds the paper (or the translation so far): logged like a view.
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::OPENED, $qp, 'V'.$qp->version);

        $editorHtml = $this->papers->editorHtmlFor($qp);
        $translationSets = app(\App\Services\COE\QuestionPaperService::class)->editorSetsFor($qp, $editorHtml);
        // Save as Draft (2026-12-17): the translator's draft, when they saved one on this paper as it is now.
        $draft = $this->drafts->find($this->draftOwner(), $qp->id, QuestionPaperDrafts::TRANSLATE, QuestionPaperDrafts::basis($qp, true));
        if ($draft !== null) {
            $editorHtml = $draft['html'][0];
            if ($translationSets !== null) {
                $translationSets['html'] = $translationSets['sets']['mode'] === \App\Support\COE\PaperSets::INDEPENDENT ? $draft['html'] : null;
            }
        }

        return view('admin.coe.question_paper_editor', [
            'pageTitle' => 'Translate Question Paper',
            'paper' => $this->papers->editorRow($qp),
            'editorHtml' => $editorHtml,
            // A first translation starts from the faculty's own paper: it must be changed before upload.
            'startsFromCopy' => $qp->translated_file_path === null,
            'templates' => self::templates(),
            'listUrl' => route('admin.coe.my-question-paper.index'),
            'saveUrl' => route('admin.coe.my-question-paper.translation.store', $paper),
            'hiddenUrl' => route('admin.coe.my-question-paper.hidden', $paper),
            'watermark' => $this->paperStamp($request),
            'setsNote' => \App\Support\COE\PaperSets::translationNote($qp->sets()),
            // The set cards as the faculty sees them, locked (2026-12-17): Set A to translate,
            // Sets B … previews (same questions), or each set in turn (different questions).
            'translationSets' => $translationSets,
            // The answer key, read-only, only when the faculty ticked Rajbhasha (AnswerKeyAccess);
            // it is not translated: the translation must keep every numbered question.
            'answerKey' => AnswerKeyAccess::forRajbhasha($qp) ? $qp->answerKey() : null,
            'keySets' => $qp->sets(),
            'draftUrl' => route('admin.coe.my-question-paper.translation.draft', $paper),
            'draft' => $draft === null ? null : [
                'saved_at' => $draft['saved_at']->format('d/m/Y h:i A'),
                'template' => $draft['template'],
                'pristine' => $draft['pristine'],
            ],
        ]);
    }

    /**
     * Save as Draft on Translate Question Paper (2026-12-17): the translation so far, set by set,
     * kept for this translator until Upload Paper (QuestionPaperDrafts). None of Upload Paper's
     * checks; the paper's status does not change and nobody is told.
     */
    public function saveDraft(Request $request, int $paper): JsonResponse
    {
        $data = $request->validate([
            'paper_html' => ['nullable', 'string', 'max:2000000'],
            'set_html' => ['nullable', 'array', 'max:'.(\App\Support\COE\PaperSets::MAX - 1)],
            'set_html.*' => ['nullable', 'string', 'max:2000000'],
            'template' => ['nullable', 'string', 'max:50'],
            'pristine' => ['nullable', 'string', 'max:200'],
        ]);
        $qp = $this->papers->find($paper);
        if (! $this->papers->isTranslatable($qp)) {
            throw ValidationException::withMessages(['paper' => self::SENT_MESSAGE]);
        }

        $template = $data['template'] ?? null;
        $savedAt = $this->drafts->save($this->draftOwner(), $qp->id, QuestionPaperDrafts::TRANSLATE, QuestionPaperDrafts::basis($qp, true), [
            'paper_html' => $data['paper_html'] ?? '',
            'set_html' => $data['set_html'] ?? [],
            // The sets are the faculty's: the draft follows the paper's.
            'sets' => $qp->sets(),
            'template' => is_string($template) && array_key_exists($template, self::templates()) ? $template : null,
            'pristine' => json_decode((string) ($data['pristine'] ?? ''), true),
        ]);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::DRAFT_SAVED, $qp, 'of V'.$qp->version);

        return response()->json([
            'message' => 'Draft saved. It opens here again until you upload the translation.',
            'saved_at' => $savedAt->format('d/m/Y h:i A'),
        ]);
    }

    /** The templates Translate offers: the faculty's, without the OMR Answer Sheet (tester, 2026-12-18). */
    private static function templates(): array
    {
        return array_diff_key(FacultyQuestionPaperController::TEMPLATES, ['omr' => true]);
    }

    /** Each Rajbhasha translator keeps their own drafts. */
    private function draftOwner(): string
    {
        return QuestionPaperDrafts::rajbhashaOwner((int) auth()->id());
    }

    /** The editor covered the paper (window left / PrintScreen) - logged, as on the faculty's editor. */
    public function hidden(Request $request, int $paper): Response
    {
        $reason = $request->validate(['reason' => 'required|in:'.implode(',', array_keys(QuestionPaperLogger::HIDDEN_REASONS))])['reason'];
        $qp = $this->papers->find($paper);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::HIDDEN,
            $qp, QuestionPaperLogger::HIDDEN_REASONS[$reason]);

        return response()->noContent();
    }

    /** Upload Paper on Translate Question Paper → Translated (not yet sent). */
    public function storeTranslation(UploadTranslationRequest $request, int $paper): JsonResponse
    {
        $wasTranslated = $this->papers->find($paper)->translated_file_path !== null;
        $qp = $this->papers->saveTranslation($paper, $request->input('paper_html'), $request->setHtml());
        // Uploaded: the draft has done its work.
        $this->drafts->forget($this->draftOwner(), $qp->id, QuestionPaperDrafts::TRANSLATE);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION,
            $wasTranslated ? QuestionPaperLogger::UPDATED : QuestionPaperLogger::CREATED, $qp, 'of V'.$qp->version);

        return response()->json(['message' => $wasTranslated
            ? 'Translated question paper updated.'
            : 'Translated question paper uploaded.']);
    }

    /** Delete Translated Paper → Pending at Rajbhasha again. */
    public function destroyTranslation(int $paper): JsonResponse
    {
        $this->papers->deleteTranslation($paper);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::DELETED, $paper);

        return response()->json(['message' => 'Translated question paper deleted.']);
    }

    /** Send for Approval → back to the faculty to verify. */
    public function sendForApproval(int $paper): JsonResponse
    {
        $qp = $this->papers->sendForApproval($paper);
        $this->log->record(QuestionPaperLogger::ROLE_RAJBHASHA, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::SENT, $qp, 'of V'.$qp->version);
        $this->notify->translationReady($qp);

        return response()->json(['message' => 'Translated question paper sent for approval.']);
    }
}
