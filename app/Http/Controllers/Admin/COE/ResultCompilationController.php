<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Services\COE\ResultMarksService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * COE → Result Management → Result Compilation.
 *
 * One row per course × subject over the course's examination drives: how many
 * participants have every component of the subject approved by faculty, how
 * many are pending, and the average score. Approved / Pending open the
 * participants list for that subject; without a subject it shows the whole
 * course, every subject's components. Marks come from Faculty Result Entry
 * (see ResultMarksService).
 */
class ResultCompilationController extends Controller
{
    public function __construct(private ResultMarksService $results)
    {
    }

    public function index(Request $request)
    {
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        $rows = $this->results->compilation($scope);

        return view('admin.coe.result_compilation.index', [
            'scope' => $scope,
            'rows' => $rows,
            'courses' => collect($rows)->pluck('course')->unique()->values()->all(),
            'preset' => $this->preset($request, $rows),
        ]);
    }

    /**
     * Filters to open with, from the COE bell (?course=&drive=&subject=&component=&faculty=,
     * NotificationService::getRedirectUrl()): the names the page's filters match on. A value
     * no row carries is left out, so the page never opens on an empty filter by mistake.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{course: ?string, drive: ?int, subject: ?string, component: ?string, faculty: ?string}
     */
    private function preset(Request $request, array $rows): array
    {
        $rows = collect($rows);
        $coursePk = (int) $request->query('course');
        $subjectPk = (int) $request->query('subject');
        $drive = (int) $request->query('drive');
        $course = $coursePk ? $rows->firstWhere('course_pk', $coursePk) : null;
        $subject = $subjectPk ? $rows->firstWhere('subject_pk', $subjectPk) : null;
        $component = null;
        if ($componentPk = (int) $request->query('component')) {
            $name = trim((string) DB::table('component_master')->where('pk', $componentPk)->value('component_name'));
            $component = $rows->contains(fn ($r) => in_array($name, $r['components'] ?? [], true)) ? $name : null;
        }
        $faculty = trim((string) $request->query('faculty'));
        $faculty = $faculty !== '' && $rows->contains(fn ($r) => in_array($faculty, $r['given_by'] ?? [], true)) ? $faculty : null;

        return [
            'course' => $course['course'] ?? null,
            'drive' => $drive && $rows->contains(fn ($r) => (int) (($r['drive_id'] ?? null) ?: $r['reexam']) === $drive) ? $drive : null,
            'subject' => $subject['subject'] ?? null,
            'component' => $component,
            'faculty' => $faculty,
        ];
    }

    /**
     * ?course=<pk>&subject=<pk>&status=evaluated|pending&scope=active|archived[&reexam=<drive id>]
     * With reexam (a "(Re-exam)" row): that re-exam's subjects and only its re-exam OTs, on
     * the re-exam marks (ResultMarksService::reexamCompilationSheet).
     */
    public function participants(Request $request)
    {
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        $status = $request->query('status') === 'pending' ? 'pending' : 'evaluated';

        $reexam = (int) $request->query('reexam') ?: null;
        $rxSheet = $reexam ? $this->results->reexamCompilationSheet($scope, $reexam) : null;
        if ($rxSheet) {
            $sheet = $rxSheet;
            $coursePk = $sheet['course_pk'];
            $courses = [$coursePk => $sheet['course']];
        } else {
            $reexam = null;
            $sheets = $this->results->courseSheets($scope);
            $coursePk = (int) $request->query('course');
            if (! isset($sheets[$coursePk])) {
                $coursePk = (int) array_key_first($sheets);
            }
            $sheet = $sheets[$coursePk] ?? ['course_pk' => 0, 'course' => '', 'subjects' => [], 'rows' => []];
            $courses = array_map(fn ($s) => $s['course'], $sheets);

            // A Result Compilation row is one examination drive: its components and OTs only.
            // Dropped when the course is changed to one the drive is not on.
            $drive = (int) $request->query('drive') ?: null;
            $driveSheet = $drive ? ($this->results->courseSheets($scope, $coursePk, $drive)[$coursePk] ?? null) : null;
            if ($driveSheet) {
                $sheet = $driveSheet;
                $driveName = collect(collect($sheet['subjects'])->first()['columns'] ?? [])->first()['drive'] ?? null;
            } else {
                $drive = null;
            }
        }

        $subjectPk = (int) $request->query('subject');
        $subjectPk = isset($sheet['subjects'][$subjectPk]) ? $subjectPk : null;

        $rows = array_values(array_filter($sheet['rows'], function ($r) use ($subjectPk, $status) {
            // An OT is listed only under the subjects they are assessed on (a re-exam OT: the
            // subjects they sit; a Director paper: mapped OTs only), and not at all without one.
            if ($subjectPk && isset($r['sits']) && ! in_array($subjectPk, $r['sits'], true)) {
                return false;
            }
            if (isset($r['sits']) && $r['sits'] === []) {
                return false;
            }
            $isPending = $subjectPk ? in_array($subjectPk, $r['pending'], true) : $r['pending'] !== [];

            return $status === 'pending' ? $isPending : ! $isPending;
        }));

        return view('admin.coe.result_compilation.participants', [
            'scope' => $scope,
            'courses' => $courses,
            'coursePk' => $coursePk,
            'reexam' => $reexam,
            'drive' => $drive ?? null,
            'driveName' => $driveName ?? null,
            'subjects' => $sheet['subjects'],
            'subjectPk' => $subjectPk,
            'status' => $status,
            // One subject: its components. Whole course: every subject, grouped.
            'columns' => $subjectPk ? [$subjectPk => $sheet['subjects'][$subjectPk]] : $sheet['subjects'],
            'rows' => $rows,
        ]);
    }

    /** Notify for Pending: the course (optionally one subject / one participant). */
    public function notify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'course' => ['required', 'integer'],
            'subject' => ['nullable', 'integer'],
            'student' => ['nullable', 'integer'],
            // A "(Re-exam)" row: that re-exam drive's OTs only.
            'reexam' => ['nullable', 'integer'],
            // A main row: that examination drive only.
            'drive' => ['nullable', 'integer'],
        ]);

        $result = $this->results->notifyPending(
            (int) $data['course'],
            isset($data['subject']) ? (int) $data['subject'] : null,
            isset($data['student']) ? (int) $data['student'] : null,
            isset($data['reexam']) ? (int) $data['reexam'] : null,
            isset($data['drive']) ? (int) $data['drive'] : null,
        );

        if ($result['pending'] === 0) {
            // Say why: the list counts every Active drive and every paper, but faculty can be
            // reminded only of papers already held on a CC-approved drive.
            $reasons = $result['reasons'] ?? [];

            return response()->json([
                'message' => $reasons
                    ? 'No faculty can be reminded yet. '.implode(' ', array_slice($reasons, 0, 5))
                        .(count($reasons) > 5 ? ' (and '.(count($reasons) - 5).' more)' : '')
                    : 'Nothing is pending: every mark here is approved.',
                'reasons' => $reasons,
            ], 422);
        }
        $ti = (int) ($result['ti_notified'] ?? 0);
        if ($result['notified'] === 0 && $ti === 0) {
            return response()->json(['message' => 'No faculty with a login is mapped to the pending marks, and no Training Section user holds Evaluation & Marks (coe_evaluation_marks), so nobody could be notified.'], 422);
        }

        // Faculty for their papers; the Training Section for the Director assessment.
        $message = implode(' ', array_filter([
            $result['notified'] ? ($result['notified'] === 1 ? '1 faculty notified.' : "{$result['notified']} faculty notified.") : null,
            $ti ? ($ti === 1 ? '1 Training Section user notified of the Director assessment.' : "{$ti} Training Section users notified of the Director assessment.") : null,
        ]));
        if ($result['unreachable'] > 0) {
            $message .= " {$result['unreachable']} could not be notified (no login linked).";
        }

        return response()->json(['message' => $message]);
    }
}
