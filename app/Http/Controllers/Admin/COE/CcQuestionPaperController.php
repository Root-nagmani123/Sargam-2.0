<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Services\COE\CcPaperService;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Question Paper Management → Question Paper Approval (CC), 2026-12-21.
 *
 * The Course Coordinator's list of frozen objective papers whose faculty ticked who may see the
 * answer key (CcPaperService). The CC views the paper and its key (the View Question Paper page)
 * and approves them for the ticked users, or rejects them with remarks.
 */
class CcQuestionPaperController extends Controller
{
    use CachesIndexPage;
    use ShowsPaperInViewer;

    public function __construct(
        private CcPaperService $papers,
        private QuestionPaperLogger $log,
        private QuestionPaperNotifier $notify,
    ) {
        $this->bumpIndexCacheOnWrite(['question_paper']);   // approve / reject change COE's list
    }

    public function index(Request $request)
    {
        $rows = $this->papers->rows($request->user());

        return view('admin.coe.cc_question_paper.index', [
            'papers' => $rows,
            'courses' => $rows->pluck('course')->unique()->sort()->values(),
            'drives' => $rows->pluck('drive')->unique()->sort()->values(),
            'stateLabels' => CcPaperService::STATE_LABELS,
        ]);
    }

    /** View Original / Translated Paper: the View Question Paper page, the key with it. */
    public function view(Request $request, int $paper, string $which)
    {
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($which === 'original' ? $qp->original_file_path : $qp->translated_file_path, 404);

        return $this->paperPage($qp, route('admin.coe.cc-question-paper.'.$which, $paper),
            $which === 'original' ? 'Original Paper · V'.$qp->version : 'Translated Paper (Rajbhasha)',
            ['label' => 'Question Paper Approval (CC)', 'url' => route('admin.coe.cc-question-paper.index')]);
    }

    /** The paper and its answer key (JSON for the page) — never a download. */
    public function original(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($qp->original_file_path, 404);
        $response = $this->paperViewer($request, $qp->original_file_path, $qp->original_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record(QuestionPaperLogger::ROLE_CC, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::VIEWED, $qp, 'V'.$qp->version.' · with answer key');

        return $response;
    }

    public function translated(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($qp->translated_file_path, 404);
        $response = $this->paperViewer($request, $qp->translated_file_path, $qp->translated_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record(QuestionPaperLogger::ROLE_CC, QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::VIEWED, $qp, 'with answer key');

        return $response;
    }

    /** Approve: the ticked users may now see the paper and its answer key. */
    public function approve(Request $request, int $paper): JsonResponse
    {
        $qp = $this->papers->approve($request->user(), $paper);
        $this->log->record(QuestionPaperLogger::ROLE_CC, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::CC_APPROVED, $qp, 'V'.$qp->version);
        $this->notify->ccApproved($qp);

        return response()->json(['message' => 'Question paper approved.']);
    }

    /** Reject (remarks required): the ticked users do not see it. */
    public function reject(Request $request, int $paper): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'max:500'],
        ], [
            'remarks.required' => 'Enter the reason for rejecting.',
            'remarks.max' => 'The reason may not be longer than 500 characters.',
        ]);
        $remarks = trim($data['remarks']);

        $qp = $this->papers->reject($request->user(), $paper, $remarks);
        $this->log->record(QuestionPaperLogger::ROLE_CC, QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::CC_REJECTED, $qp,
            mb_strimwidth('V'.$qp->version.' · '.$remarks, 0, 100, '…'));
        $this->notify->ccRejected($qp, $remarks);

        return response()->json(['message' => 'Rejected. The selected users will not see the question paper and its answer key.']);
    }
}
