<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Services\COE\DirectorAssessmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Examination Management → Evaluation & Marks (Training Section): the
 * Director Assessment. Table view to quick-enter the Director's marks, OT profile
 * to review one OT (faculty marks, notices & memos) and send it to COE.
 * Rules in DirectorAssessmentService.
 */
class DirectorAssessmentController extends Controller
{
    use CachesIndexPage;

    /**
     * Tables the cached sheet reads: table => modified column, or [key column, modified column].
     * Notices / memos show as counts only, so COUNT / MAX(pk) is enough for them.
     */
    private const INDEX_SOURCES = [
        'coe_evaluation_marks' => 'modified_date',
        'examination_drives' => ['id', 'modified_date'],
        'examination_drive_component_maps' => ['id', 'modified_date'],
        'examination_drive_faculty_maps' => ['id', null],
        'examination_type_master' => 'modified_date',
        'component_master' => 'modified_date',
        'subject_master' => 'modified_date',
        'faculty_master' => null,
        'course_master' => 'modified_date',
        'student_master' => null,
        'coe_roll_numbers' => 'modified_date',
        'coe_roll_number_allocations' => 'modified_date',
        'coe_participant_codes' => 'modified_date',
        'student_notice_status' => null,
        'student_memo_status' => null,
        'discipline_memo_status' => null,
        'discipline_master' => 'modified_date',
    ];

    /**
     * The sheet (index) is cached in Redis (CachesIndexPage, page `evaluation_marks`). Every
     * write here bumps it; Faculty Result Entry, Examination Drive, Re-exam, Roll Numbers and
     * Unique Participant Code bump it too. Review (the OT profile) and Save are never cached.
     */
    public function __construct(private DirectorAssessmentService $assessment)
    {
        $this->bumpIndexCacheOnWrite(['evaluation_marks', 'marksheet']);
    }

    /** ?course=<pk>&drive=<id>&subject=<pk>&tab=pending|completed (no course: every course) */
    public function index(Request $request)
    {
        $filters = [$request->integer('course') ?: null, $request->integer('drive') ?: null, $request->integer('subject') ?: null];
        $sources = self::INDEX_SOURCES;
        if (\App\Services\COE\ReexamService::enabled()) {
            $sources['coe_reexams'] = ['id', null];
            $sources['coe_reexam_candidates'] = ['id', null];
        }
        // An exam ending by date opens its column at midnight (today in the key); photo URLs carry the host.
        $keyParts = ['filters' => $filters, 'today' => now()->toDateString(), 'root' => url('/')];
        $build = function () use ($filters) {
            $sheet = $this->assessment->sheet(...$filters);
            // An exam ending at a time opens its column at that minute: the cache must not outlive it.
            $sheet['_opens_at'] = $this->assessment->nextOpening?->getTimestamp();

            return $sheet;
        };

        $sheet = $this->cachedIndexData('evaluation_marks', $keyParts, $sources, $build);
        if (($sheet['_opens_at'] ?? null) !== null && $sheet['_opens_at'] <= now()->getTimestamp()) {
            self::bumpIndexCache('evaluation_marks');
            $sheet = $this->cachedIndexData('evaluation_marks', $keyParts, $sources, $build);
        }
        unset($sheet['_opens_at']);

        return view('admin.coe.director_assessment.index', $sheet + [
            'tab' => $this->tab($request),
            'remarksMax' => DirectorAssessmentService::REMARKS_MAX,
            'canSave' => \App\Services\COE\ResultMarksService::remarksEnabled(),
        ]);
    }

    /** ?key=<column key>&student=<pk>&course=&drive=&subject=&tab= */
    public function review(Request $request)
    {
        $key = (string) $request->query('key', '');
        $review = preg_match('/^\d+:\d+:\d+$/', $key) && $request->integer('student')
            ? $this->assessment->review(
                $key,
                $request->integer('student'),
                $request->integer('course') ?: null,
                $request->integer('drive') ?: null,
                $this->tab($request) === 'completed',
                $request->integer('subject') ?: null,
            )
            : null;
        abort_if($review === null, 404);

        return view('admin.coe.director_assessment.review', $review + [
            'tab' => $this->tab($request),
            'filters' => array_filter([
                'course' => $request->integer('course') ?: null,
                'drive' => $request->integer('drive') ?: null,
                'subject' => $request->integer('subject') ?: null,
                'tab' => $this->tab($request) === 'completed' ? 'completed' : null,
            ]),
            'remarksMax' => DirectorAssessmentService::REMARKS_MAX,
            // Without the DBA's coe_evaluation_marks.remarks nothing can be saved here.
            'canSave' => \App\Services\COE\ResultMarksService::remarksEnabled(),
        ]);
    }

    /**
     * JSON {marks:{key:{student:value}}, remarks:{key:{student:text}}, send:["key|student"]}.
     * JSON, not form fields: a full table can pass PHP's max_input_vars.
     */
    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'marks' => ['array'],
            'remarks' => ['array'],
            'send' => ['array'],
            'send.*' => ['string', 'max:80'],
        ]);

        $result = $this->assessment->save($request->user(), $data['marks'] ?? [], $data['remarks'] ?? [], $data['send'] ?? []);
        if ($result['errors']) {
            return response()->json([
                'message' => $result['errors']['_'] ?? $result['message'] ?? 'Some entries are not valid. Fix the highlighted ones.',
                'errors' => array_diff_key($result['errors'], ['_' => true]),
            ], 422);
        }

        return response()->json([
            'message' => match (true) {
                $result['sent'] > 0 => $result['sent'] === 1 ? 'Director assessment sent to COE.' : "{$result['sent']} Director assessments sent to COE.",
                $result['saved'] > 0 => 'Saved as draft.',
                default => 'Nothing changed.',
            },
            'saved' => $result['saved'],
            'sent' => $result['sent'],
        ]);
    }

    private function tab(Request $request): string
    {
        return $request->query('tab') === 'completed' ? 'completed' : 'pending';
    }
}
