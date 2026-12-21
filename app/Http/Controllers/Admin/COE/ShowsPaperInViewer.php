<?php

namespace App\Http\Controllers\Admin\COE;

use App\Models\QuestionPaper;
use App\Services\COE\QuestionPaperStorage;
use App\Services\COE\RajbhashaPaperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * See Attachment / View … Paper on the COE question paper screens: the paper
 * goes to the read-only viewer (public/js/coe-paper-viewer.js), never as a file.
 * The paper editor pages stamp the same watermark (paperStamp()).
 */
trait ShowsPaperInViewer
{
    /**
     * The paper plus who is looking at it - the viewer stamps that across the
     * page, so a screenshot or a phone photo still shows whose copy it was.
     * Only the viewer's script may ask (a browser opening the address gets a
     * 404), and it is kept out of every cache: the paper is confidential.
     */
    protected function paperViewer(Request $request, ?string $path, string $name, ?array $sets = null, ?array $answerKey = null): JsonResponse
    {
        abort_unless($request->expectsJson(), 404);

        // $sets: the paper's sets (QuestionPaper::sets()), shown one after another; $answerKey: an
        // objective paper's key (QuestionPaper::answerKey()), shown after them as a bubble sheet.
        return response()->json(app(QuestionPaperStorage::class)->forViewer($path, $name, $sets, $answerKey) + [
            'watermark' => $this->paperStamp($request),
        ])->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * View Question Paper (2026-12-21, design "View Question Paper"): a page of its own with the
     * paper's facts, its set cards and Question Paper | Answer Key. The page holds no paper: its
     * script asks $dataUrl (the same JSON paperViewer() gives, with its checks and its log), so who
     * may see what is decided there, as before. The caller has already checked the paper is theirs.
     *
     * @param  array{label:string, url:string}  $list  the list the View button was on (breadcrumb)
     */
    protected function paperPage(QuestionPaper $qp, string $dataUrl, string $subtitle, array $list, bool $keyOnly = false, bool $showBack = true, bool $startOnKey = false): Response
    {
        return response()->view('admin.coe.paper_view.show', [
            'paper' => app(RajbhashaPaperService::class)->editorRow($qp),
            'dataUrl' => $dataUrl,
            'subtitle' => $subtitle,
            'list' => $list,
            'keyOnly' => $keyOnly,
            'showBack' => $showBack,
            // Opens on the Answer Key (the evaluator's Answer Key button).
            'startOnKey' => $startOnKey,
        ])->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /** "Name · ID 12 · 10.0.0.5 · 29-10-2026 10:15" — stamped over the viewer and the paper editor. */
    protected function paperStamp(Request $request): string
    {
        $user = $request->user();
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'User');

        return $name.' · ID '.$user->getAuthIdentifier().' · '.$request->ip().' · '.now()->format('d-m-Y H:i');
    }
}
