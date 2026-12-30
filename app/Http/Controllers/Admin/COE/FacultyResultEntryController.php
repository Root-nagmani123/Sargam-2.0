<?php

namespace App\Http\Controllers\Admin\COE;

use App\Exports\COE\EvaluationMarksTemplateExport;
use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Imports\COE\EvaluationMarksImport;
use App\Models\QuestionPaper;
use App\Services\COE\OmrMarks;
use App\Services\COE\QuestionPaperLogger;
use App\Services\COE\QuestionPaperService;
use App\Services\COE\QuestionPaperStorage;
use App\Services\COE\ResultMarksService;
use App\Support\COE\AnswerKey;
use App\Support\COE\AnswerKeyAccess;
use App\Support\COE\PaperHtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * COE → Examination Management → Evaluation & Marks Entry (faculty end).
 *
 * The faculty's marks sheet for one course: one row per participant × component
 * they evaluate on the course's drives (open once the Course Coordinator approves
 * the drive), split into Pending and Completed (approved). Save as Draft keeps
 * the marks editable; Approved locks them and counts them in Result Compilation.
 * Only the evaluating faculty approve. See ResultMarksService for who evaluates what.
 */
class FacultyResultEntryController extends Controller
{
    use CachesIndexPage;

    use ShowsPaperInViewer;

    public const IMPORT_MAX_MB = 5;

    public const IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    public function __construct(private ResultMarksService $results)
    {
        // Faculty marks show on Evaluation & Marks (Director Assessment): mark that cached sheet stale.
        $this->bumpIndexCacheOnWrite(['evaluation_marks']);
    }

    /** ?course=<pk>&drive=<drive id>&subject=<pk>&component=<column key>&tab=pending|completed */
    public function index(Request $request)
    {
        $sheet = $this->sheet($request);

        return view('admin.coe.faculty_result_entry.index', $sheet + [
            // Objective papers whose faculty let the evaluating faculty see the answer key (2026-12-17).
            'answerKeys' => $this->answerKeys($request, $sheet['columns']),
            'tab' => $request->query('tab') === 'completed' ? 'completed' : 'pending',
            'marksHead' => $this->marksHead($sheet['entries']),
            'withRemarks' => ResultMarksService::remarksEnabled(),
            // Fetch OMR Marks is offered only when a component on the sheet is evaluated through OMR.
            'hasOmr' => $this->omrKeys($sheet['columns']) !== [],
            'importExtensions' => self::IMPORT_EXTENSIONS,
            'importMaxMb' => self::IMPORT_MAX_MB,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            // No course: the All Courses sheet.
            'course' => ['nullable', 'integer'],
            'drive' => ['nullable', 'integer'],
            'subject' => ['nullable', 'integer'],
            'component' => ['nullable', 'string', 'max:64'],
            'marks' => ['array'],
            'remarks' => ['array'],
            'approve' => ['boolean'],
            // Sent by Fetch OMR Marks: marks equal to their OMR score are recorded as the sheet's.
            'omr' => ['boolean'],
        ]);

        $sheet = $this->results->entrySheet(
            $request->user(),
            isset($data['course']) ? (int) $data['course'] : null,
            isset($data['subject']) ? (int) $data['subject'] : null,
            $data['component'] ?? null,
            isset($data['drive']) ? (int) $data['drive'] : null,
        );
        // The sheet falls back to all courses, all subjects or all components when the
        // asked one is not the user's; saving must never land on columns other than those asked for.
        if ($sheet['coursePk'] !== (isset($data['course']) ? (int) $data['course'] : null)
            || (isset($data['drive']) && $sheet['driveId'] !== (int) $data['drive'])
            || (isset($data['subject']) && $sheet['subjectPk'] !== (int) $data['subject'])
            || (isset($data['component']) && $sheet['componentKey'] !== $data['component'])) {
            return response()->json(['message' => 'You are not assigned to marks entry on this course, drive, subject or component.'], 403);
        }

        $approve = (bool) ($data['approve'] ?? false);
        // The scores are read here again, never taken from the request.
        $omr = ($data['omr'] ?? false) ? (new OmrMarks)->scores($sheet['columns'], $sheet['rows']) : [];
        $result = $this->results->save($request->user(), $sheet['columns'], $data['marks'] ?? [], $approve, $data['remarks'] ?? [], $omr);

        if ($result['errors']) {
            $errors = $result['errors'];

            return response()->json([
                'message' => $errors['_'] ?? 'Some marks are not valid. Fix the highlighted cells.',
                'errors' => array_diff_key($errors, ['_' => true]),
            ], 422);
        }

        $held = (int) ($result['held'] ?? 0);
        // Attendance not marked on Attendance Records yet: those OTs are left out (no marks yet).
        $heldNote = $held === 0 ? '' : ($held === 1
            ? ' 1 OT whose attendance is not marked yet was left out; enter and approve its marks once COE marks the attendance.'
            : " {$held} OTs whose attendance is not marked yet were left out; enter and approve their marks once COE marks the attendance.");

        return response()->json([
            'message' => $approve
                ? "Marks approved ({$result['approved']}).".$heldNote
                : ($result['saved'] ? "Marks saved as draft ({$result['saved']})." : 'Nothing changed.'),
            'approved' => $result['approved'],
            'held' => $held,
        ]);
    }

    /**
     * Fetch OMR Marks (2026-12-30): the verified OMR scores of the sheet's OMR components, as they
     * are now. Read-only: the page fills the Marks boxes and saves them as a draft through save().
     * JSON {columns: OMR column keys, scores: {column key: {student pk: score}}}.
     */
    public function omrMarks(Request $request): JsonResponse
    {
        $sheet = $this->sheet($request);

        return response()->json([
            'columns' => $this->omrKeys($sheet['columns']),
            // Objects even when empty: the keys are column keys and student pks.
            'scores' => (object) array_map(fn ($s) => (object) $s, (new OmrMarks)->scores($sheet['columns'], $sheet['rows'])),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** @return list<string> keys of the columns whose Evaluation Through is OMR */
    private function omrKeys(array $columns): array
    {
        return array_values(array_column(array_filter($columns, fn ($c) => ($c['source'] ?? null) === OmrMarks::SOURCE), 'key'));
    }

    /** The whole pending table of the sheet on screen, pre-filled, as the import template. */
    public function template(Request $request)
    {
        $sheet = $this->sheet($request);
        $pending = array_values(array_filter($sheet['entries'], fn ($e) => ! $e['mark']?->isLocked()));

        return Excel::download(
            new EvaluationMarksTemplateExport($pending, $this->marksHead($sheet['entries'])),
            'Evaluation_Marks_Template_'.now()->format('YmdHis').'.xlsx'
        );
    }

    /** Fills marks of the sheet on screen from the template, as a draft. All or nothing, like Save as Draft. */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:'.(self::IMPORT_MAX_MB * 1024)],
            'course' => ['nullable', 'integer'],
            'drive' => ['nullable', 'integer'],
            'subject' => ['nullable', 'integer'],
            'component' => ['nullable', 'string', 'max:64'],
        ], [
            'file.required' => 'Choose an .xlsx, .xls or .csv file first.',
            'file.mimes' => 'The file must be .xlsx, .xls or .csv.',
            'file.max' => 'The file must be '.self::IMPORT_MAX_MB.' MB or smaller.',
        ]);

        $sheet = $this->sheet($request);
        $columns = $sheet['columns'];

        $import = new EvaluationMarksImport($sheet['entries']);
        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            Log::error('COE evaluation marks import failed', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'That file could not be read. Download the template and check the column headings.',
            ], 422);
        }

        if ($import->failures) {
            return response()->json(['message' => 'Nothing was imported. Fix these rows and import again.', 'failures' => $import->failures], 422);
        }
        if ($import->marks === []) {
            return response()->json(['message' => $import->locked
                ? 'Nothing to import: the marks in the file are already approved, or blank.'
                : 'Nothing to import: no row of the file has marks.'], 422);
        }

        $touched = array_values(array_filter($columns, fn ($c) => isset($import->marks[$c['key']])));
        $result = $this->results->save($request->user(), $touched, $import->marks, false, $import->remarks);

        if ($result['errors']) {
            $failures = [];
            foreach ($result['errors'] as $cell => $message) {
                $failures[] = isset($import->rowOf[$cell]) ? "Row {$import->rowOf[$cell]}: {$message}" : $message;
            }

            return response()->json(['message' => 'Nothing was imported. Fix these rows and import again.', 'failures' => $failures], 422);
        }

        return response()->json([
            'message' => ($result['saved'] ? "{$result['saved']} mark(s) saved as draft." : 'Nothing changed.')
                .($import->skipped ? " {$import->skipped} row(s) without marks skipped." : '')
                .($import->locked ? " {$import->locked} approved row(s) left unchanged." : '')
                .' Approve them once checked.',
            'saved' => $result['saved'],
        ]);
    }

    /**
     * Answer Key (2026-12-17, Figma "Who can see your answer Key" → Evaluating Faculty): the key of
     * one component's objective paper, read-only, for a faculty who evaluates that component (it is
     * on their sheet, so its exam is over) when its faculty ticked Evaluating Faculty (or it is their
     * own paper; a ticked evaluator only once the paper is frozen and approved by the Course Coordinator,
     * 2026-12-21). JSON {title, content, sets}: the paper and its key, set by set.
     */
    public function answerKey(Request $request, int $map): JsonResponse
    {
        [$column, $qp] = $this->keyPaper($request, $map);

        $document = app(QuestionPaperStorage::class)->contents($qp->original_file_path);
        abort_if($document === null || ! str_ends_with(strtolower((string) $qp->original_file_name), '.html'), 404);
        $html = app(PaperHtmlSanitizer::class)->fromDocument($document);

        app(QuestionPaperLogger::class)->record(QuestionPaperLogger::ROLE_FACULTY, QuestionPaperLogger::MODULE_PAPER,
            QuestionPaperLogger::VIEWED, $qp, 'Answer key · Result Entry');

        return response()->json([
            'title' => $column['subject'].' — '.$column['component'].' · '.$column['drive'],
            'format' => 'html',
            'content' => app(AnswerKey::class)->render($html, $qp->sets(), $qp->answerKey()),
            'watermark' => $this->paperStamp($request),
        // View Question Paper (2026-12-21): set by set, the paper and its key (since the CC approval, 2026-12-21, both).
        ] + app(QuestionPaperStorage::class)->viewSets($html, $qp->sets(), $qp->answerKey()))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Answer Key (2026-12-21): the View Question Paper page, opened in a new tab (the sheet's
     * unsaved marks stay): set cards, Question Paper | Answer Key (opening on the key); both come from answerKey().
     */
    public function answerKeyPage(Request $request, int $map)
    {
        [, $qp] = $this->keyPaper($request, $map);

        return $this->paperPage($qp, route('admin.coe.faculty-result-entry.answer-key', $map), 'Answer Key',
            ['label' => 'Evaluation & Marks Entry', 'url' => route('admin.coe.faculty-result-entry.index')], false, false, true);
    }

    /** The sheet's column and its paper, when this user may see its key; else 404. @return array{0: array, 1: QuestionPaper} */
    private function keyPaper(Request $request, int $map): array
    {
        $column = collect($this->results->entryColumns($request->user()))->firstWhere('map_id', $map);
        abort_if($column === null, 404);
        $qp = QuestionPaper::where('examination_drive_component_map_id', $map)->first();
        abort_unless($qp && $qp->answerKey() && AnswerKeyAccess::forEvaluator($qp, $request->user(), $this->facultyPk()), 404);

        return [$column, $qp];
    }

    /** The sheet's components with an answer key this user may open: list of {url, label}. */
    private function answerKeys(Request $request, array $columns): array
    {
        $byMap = collect($columns)->keyBy('map_id');
        if ($byMap->isEmpty()) {
            return [];
        }
        $facultyPk = $this->facultyPk();

        return QuestionPaper::whereIn('examination_drive_component_map_id', $byMap->keys()->all())
            ->whereNotNull('answer_key')
            ->get()
            ->filter(fn (QuestionPaper $qp) => $qp->answerKey() && AnswerKeyAccess::forEvaluator($qp, $request->user(), $facultyPk))
            ->map(function (QuestionPaper $qp) use ($byMap) {
                $col = $byMap[(int) $qp->examination_drive_component_map_id];

                return [
                    'url' => route('admin.coe.faculty-result-entry.answer-key.view', $col['map_id']),
                    'label' => $col['subject'].' — '.$col['component'].' · '.$col['drive'],
                ];
            })
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    private function facultyPk(): ?int
    {
        return app(QuestionPaperService::class)->currentFacultyPk();
    }

    /** "Marks / 50" when every row of the sheet shares one maximum, as on most sheets. */
    private function marksHead(array $entries): string
    {
        $maxes = array_unique(array_map(fn ($e) => $e['max'], $entries));

        return count($maxes) === 1 ? 'Marks / '.ResultMarksService::number(reset($maxes)) : 'Marks';
    }

    private function sheet(Request $request): array
    {
        return $this->results->entrySheet(
            $request->user(),
            $request->integer('course') ?: null,
            $request->integer('subject') ?: null,
            $request->string('component')->trim()->value() ?: null,
            $request->integer('drive') ?: null,
        );
    }
}
