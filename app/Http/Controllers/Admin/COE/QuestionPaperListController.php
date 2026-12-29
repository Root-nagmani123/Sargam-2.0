<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Models\QuestionPaper;
use App\Services\COE\AdminPaperService;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperNotifier;
use App\Support\COE\AnswerKeyAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Question Paper Management → Question Paper (the administrator's list).
 *
 * Rows come from AdminPaperService::papers(): every subject mapped on a drive,
 * with its paper's progress and files. Papers are viewed (See Attachment) and
 * printed (Print … Paper) through the read-only viewer, never downloaded; a
 * published paper can be unfrozen.
 *
 * Two scopes, each its own URL (docs/new-design-index-page.md §1 "Scope tabs"):
 *   ?scope=all        every paper (default)
 *   ?scope=translated only papers with a Rajbhasha translation
 */
class QuestionPaperListController extends Controller
{
    use CachesIndexPage;
    use ShowsPaperInViewer;

    /** Badge keys the view shows (also its CSS classes). */
    public const STATUS_PENDING_FACULTY = 'pending-faculty';     // with the faculty: to write, or to verify

    public const STATUS_PENDING_RAJBHASHA = 'pending-rajbhasha'; // waiting on the translator

    public const STATUS_PUBLISHED = 'published';                 // translated and released

    public const STATUS_LABELS = [
        self::STATUS_PENDING_FACULTY => 'Pending at Faculty',
        self::STATUS_PENDING_RAJBHASHA => 'Pending at Rajbhasha',
        self::STATUS_PUBLISHED => 'Published',
    ];

    public const SCOPES = ['all', 'translated'];

    /**
     * Tables the cached lists read (this one and Rajbhasha's): table => modified column, or
     * [key column, modified column]. A renamed faculty / translator shows within the TTL.
     */
    public const INDEX_SOURCES = [
        'question_papers' => ['id', 'modified_date'],
        'examination_drives' => ['id', 'modified_date'],
        'examination_drive_faculty_maps' => ['id', 'modified_date'],
        'examination_drive_component_maps' => ['id', 'modified_date'],
        'component_master' => 'modified_date',
        'subject_master' => 'modified_date',
        'faculty_master' => null,
    ];

    /**
     * The list rows are cached in Redis (CachesIndexPage, page `question_paper`, shared with
     * Rajbhasha's list). Bumped by every write here, of the faculty's, Rajbhasha's and the CC's
     * screens, Examination Drive and Re-exam. Papers, answer keys and who may open them are never
     * cached: view() / original() / translated() check the database each time.
     */
    public function __construct(
        private AdminPaperService $papers,
        private QuestionPaperLogger $log,
        private QuestionPaperNotifier $notify,
    ) {
        $this->bumpIndexCacheOnWrite(['question_paper']);
    }

    public function index(Request $request)
    {
        $scope = in_array($request->query('scope'), self::SCOPES, true) ? $request->query('scope') : 'all';

        // Which files a row offers depends on the viewer, so their rights are part of the key.
        $user = $request->user();
        $data = $this->cachedIndexData('question_paper', ['list' => 'coe', 'rights' => AnswerKeyAccess::coeListRights($user)],
            self::INDEX_SOURCES, fn () => ['rows' => $this->papers->papers($user)
                ->map(fn (array $p) => ['deadline' => $p['deadline']->format('Y-m-d H:i:s')] + $p)->all()]);
        $papers = collect($data['rows'])->map(fn (array $p) => ['deadline' => Carbon::parse($p['deadline'])] + $p);
        if ($scope === 'translated') {
            $papers = $papers->filter(fn (array $p) => $p['has_translation'])->values();
        }

        return view('admin.coe.question_paper_list.index', [
            'scope' => $scope,
            'papers' => $papers,
            'drives' => $papers->pluck('drive')->unique()->sort()->values(),
            'batches' => $papers->pluck('batch')->unique()->sort()->values(),
            'faculties' => $papers->pluck('faculty')->unique()->sort()->values(),
            'statusLabels' => self::STATUS_LABELS,
        ]);
    }

    /**
     * View Original / Translated Paper (2026-12-21): the View Question Paper page; the paper and
     * (for whom the faculty ticked) its answer key come from original() / translated().
     */
    public function view(Request $request, int $paper, string $which)
    {
        $qp = $which === 'original' ? $this->papers->originalFor($paper) : $this->papers->translationFor($paper);
        $this->requirePaperAccess($qp, $request);

        return $this->paperPage($qp, route('admin.coe.question-paper.'.$which, $paper),
            $which === 'original' ? 'Original Paper · V'.$qp->version : 'Translated Paper (Rajbhasha)',
            ['label' => 'Question Paper', 'url' => route('admin.coe.question-paper.index'), 'idle' => 'coe_question_paper']);
    }

    /** See Attachment / Print Original Paper (?print=1) — never a download. */
    public function original(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->originalFor($paper);
        $this->requirePaperAccess($qp, $request);
        $response = $this->paperViewer($request, $qp->original_file_path, $qp->original_file_name, $qp->sets(), $this->keyFor($qp, $request));
        $this->log->record(QuestionPaperLogger::ROLE_COE, QuestionPaperLogger::MODULE_PAPER, $this->viewAction($request), $qp, 'V'.$qp->version);

        return $response;
    }

    /** See Attachment / Print Translated Paper (?print=1) — never a download. */
    public function translated(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->translationFor($paper);
        $this->requirePaperAccess($qp, $request);
        $response = $this->paperViewer($request, $qp->translated_file_path, $qp->translated_file_name, $qp->sets(), $this->keyFor($qp, $request));
        $this->log->record(QuestionPaperLogger::ROLE_COE, QuestionPaperLogger::MODULE_TRANSLATION, $this->viewAction($request), $qp);

        return $response;
    }

    /**
     * The answer key after the paper, only for whom the faculty ticked (COE-Incharge, UDC, AAO: the people in Signature Master;
     * Super Admin always; a paper saved before the choice: everyone here, as before).
     */
    /**
     * Question Paper Approval (CC), 2026-12-21: an objective paper with the faculty's choice of viewers
     * opens only for a ticked role, once frozen and approved by the Course Coordinator.
     */
    private function requirePaperAccess(QuestionPaper $qp, Request $request): void
    {
        abort_unless(AnswerKeyAccess::paperOnCoeList($qp, $request->user()), 403,
            $qp->ccState() === null || $qp->ccState() === QuestionPaper::CC_PENDING
                ? 'This question paper can be seen only after it is frozen and approved by the Course Coordinator.'
                : 'This question paper is not available to you.');
    }

    private function keyFor(QuestionPaper $qp, Request $request): ?array
    {
        return AnswerKeyAccess::onCoeList($qp, $request->user()) ? $qp->answerKey() : null;
    }

    /** Unfreeze (Published only, remarks required) → back to the faculty's Pending Verification. */
    public function unfreeze(Request $request, int $paper): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:500'],
        ], [
            'remarks.required' => 'Enter the reason for unfreezing.',
            'remarks.max' => 'The reason may not be longer than 500 characters.',
        ]);
        $remarks = trim($data['remarks']);

        $qp = $this->papers->unfreeze($paper, $remarks);
        // The log's detail column holds 100 characters; the full reason is on the paper.
        $this->log->record(QuestionPaperLogger::ROLE_COE, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::UNFROZEN, $qp,
            mb_strimwidth('V'.$qp->version.' · '.$remarks, 0, 100, '…'));
        $this->notify->reopened($qp, $remarks);

        return response()->json(['message' => 'Question paper unfrozen. It is back with the faculty for verification.']);
    }

    /** Delete: the paper and its files go; the subject is Pending at Faculty again. */
    public function destroy(int $paper): JsonResponse
    {
        $this->papers->delete($paper);
        $this->log->record(QuestionPaperLogger::ROLE_COE, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::DELETED, $paper);
        // Soft-deleted, so still there to tell the faculty and Rajbhasha which paper went.
        if ($deleted = QuestionPaper::withTrashed()->find($paper)) {
            $this->notify->deleted($deleted);
        }

        return response()->json(['message' => 'Question paper deleted.']);
    }

    /** The Print buttons ask with ?print=1; See Attachment does not. */
    private function viewAction(Request $request): string
    {
        return $request->boolean('print') ? QuestionPaperLogger::PRINTED : QuestionPaperLogger::VIEWED;
    }
}
