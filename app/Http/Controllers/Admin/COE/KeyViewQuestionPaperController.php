<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Services\COE\KeyViewPaperService;
use App\Services\COE\QuestionPaperLogger;
use App\Support\COE\AnswerKeyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Question Paper Management → Question Paper / Answer Key View (2026-12-22, tester).
 *
 * The person's own list of the papers a faculty ticked them for (KeyViewPaperService), each
 * opening straight on the View Question Paper page with its answer key. Opened by person, not role
 * (AnswerKeyAccess::opensKeyView(); the menu likewise, AnswerKeyAccess::menuPermissionsOf()).
 */
class KeyViewQuestionPaperController extends Controller
{
    use ShowsPaperInViewer;

    private const LIST_LABEL = 'Question Paper / Answer Key View';

    public function __construct(private KeyViewPaperService $papers, private QuestionPaperLogger $log)
    {
    }

    public function index(Request $request)
    {
        $this->allow($request);
        $rows = $this->papers->rows($request->user());

        return view('admin.coe.key_view_question_paper.index', [
            'papers' => $rows,
            'courses' => $rows->pluck('course')->unique()->sort()->values(),
            'drives' => $rows->pluck('drive')->unique()->sort()->values(),
        ]);
    }

    /** View Original / Translated Paper: the View Question Paper page, the key with it. */
    public function view(Request $request, int $paper, string $which)
    {
        $this->allow($request);
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($which === 'original' ? $qp->original_file_path : $qp->translated_file_path, 404);

        return $this->paperPage($qp, route('admin.coe.key-view-question-paper.'.$which, $paper),
            $which === 'original' ? 'Original Paper · V'.$qp->version : 'Translated Paper (Rajbhasha)',
            ['label' => self::LIST_LABEL, 'url' => route('admin.coe.key-view-question-paper.index')]);
    }

    /** The paper and its answer key (JSON for the page), never a download. */
    public function original(Request $request, int $paper): JsonResponse
    {
        $this->allow($request);
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($qp->original_file_path, 404);
        $response = $this->paperViewer($request, $qp->original_file_path, $qp->original_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record($this->role($request), QuestionPaperLogger::MODULE_PAPER, QuestionPaperLogger::VIEWED, $qp,
            'V'.$qp->version.' · Answer Key View');

        return $response;
    }

    public function translated(Request $request, int $paper): JsonResponse
    {
        $this->allow($request);
        $qp = $this->papers->find($request->user(), $paper);
        abort_unless($qp->translated_file_path, 404);
        $response = $this->paperViewer($request, $qp->translated_file_path, $qp->translated_file_name, $qp->sets(), $qp->answerKey());
        $this->log->record($this->role($request), QuestionPaperLogger::MODULE_TRANSLATION, QuestionPaperLogger::VIEWED, $qp, 'Answer Key View');

        return $response;
    }

    private function allow(Request $request): void
    {
        abort_unless(AnswerKeyAccess::opensKeyView($request->user()), 403,
            'Only the people the faculty can select (COE-Incharge, UDC, AAO in Signature Master, and Rajbhasha) can open this page.');
    }

    /** The log's role: COE Section person, else Rajbhasha. */
    private function role(Request $request): string
    {
        $ticks = AnswerKeyAccess::ticksOf($request->user());

        return array_diff($ticks, ['rajbhasha']) === [] && $ticks !== [] ? QuestionPaperLogger::ROLE_RAJBHASHA : QuestionPaperLogger::ROLE_COE;
    }
}
