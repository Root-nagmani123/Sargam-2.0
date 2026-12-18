<?php

namespace App\Http\Controllers\Admin\COE;

use App\Models\QuestionPaper;
use App\Services\COE\QuestionPaperStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
    protected function paperViewer(Request $request, ?string $path, string $name, ?array $sets = null, ?array $answerKey = null, ?QuestionPaper $paper = null): JsonResponse
    {
        abort_unless($request->expectsJson(), 404);

        // $sets: the paper's sets (QuestionPaper::sets()), shown one after another; $answerKey: an
        // objective paper's key (QuestionPaper::answerKey()), shown after them as a bubble sheet,
        // only when the viewer may see it (AnswerKeyAccess). $paper: View Question Paper's header.
        return response()->json(app(QuestionPaperStorage::class)->forViewer($path, $name, $sets, $answerKey) + [
            'watermark' => $this->paperStamp($request),
            'summary' => $paper ? $this->paperSummary($paper) : null,
        ])->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * View Question Paper's header (Figma, 2026-12-18), as on Add Question Paper: Course Name,
     * Examination Name (subject — component), Term Name, Total Marks (the component's max marks).
     *
     * @return array{course:string, examination:string, term:string, max_marks:string}
     */
    protected function paperSummary(QuestionPaper $paper): array
    {
        $paper->loadMissing(['drive.course:pk,course_name', 'drive.term:pk,term_name', 'component.component:pk,component_name']);
        $marks = $paper->component?->max_marks;

        return [
            'course' => (string) ($paper->drive?->course?->course_name ?? '-'),
            'examination' => $paper->displayName(),
            'term' => (string) ($paper->drive?->term?->term_name ?? '-'),
            'max_marks' => $marks !== null ? rtrim(rtrim(number_format((float) $marks, 2, '.', ''), '0'), '.') : '-',
        ];
    }

    /** "Name · ID 12 · 10.0.0.5 · 29-10-2026 10:15" — stamped over the viewer and the paper editor. */
    protected function paperStamp(Request $request): string
    {
        $user = $request->user();
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'User');

        return $name.' · ID '.$user->getAuthIdentifier().' · '.$request->ip().' · '.now()->format('d-m-Y H:i');
    }
}
