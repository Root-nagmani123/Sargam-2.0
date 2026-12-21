<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Models\COE\AttendanceRecord;
use App\Services\COE\ExamAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * COE → Examination Management → Attendance Records (2026-12-18).
 *
 * COE marks each OT Present / Absent (with optional remarks) at every exam paper of an open drive,
 * from the exam's day on. Evaluation & Marks Entry reads it: Absent = AB, Present = the faculty
 * enters marks, not marked = the faculty's marks stay a draft. An OT whose marks the faculty has
 * approved is locked here. Rules in App\Services\COE\ExamAttendance.
 */
class AttendanceRecordController extends Controller
{
    public function __construct(private ExamAttendance $attendance) {}

    /** ?tab=active|archived&course=<pk>&drive=<drive id>&subject=<pk>&component=<column key> */
    public function index(Request $request)
    {
        $scope = $request->query('tab') === 'archived' ? 'archived' : 'active';
        $sheet = $this->sheet($request, $scope);
        $rows = $sheet['rows'];
        $data = $sheet + [
            'tab' => $scope,
            'remarksMax' => AttendanceRecord::REMARKS_MAX,
            'editable' => collect($rows)->contains('locked', false),
            'notMarked' => count(array_filter($rows, fn ($r) => $r['status'] === null && ! $r['locked'])),
            'printTitle' => 'Attendance Records'
                .($sheet['coursePk'] ? ' - '.$sheet['courses'][$sheet['coursePk']] : '')
                .($sheet['driveId'] ? ' - '.$sheet['drives'][$sheet['driveId']] : ''),
        ];

        // A filter change on the page (tester 2026-12-21: no page reload): the rows and the lists.
        // Options as [value, label] pairs: a JSON object with number keys loses its order in JS.
        if ($request->wantsJson()) {
            $pairs = fn (array $list) => array_map(fn ($v, $l) => [(string) $v, (string) $l], array_keys($list), $list);

            return response()->json([
                'html' => view('admin.coe.attendance_records._rows', $data)->render(),
                'options' => [
                    'course' => $pairs($sheet['courses']), 'drive' => $pairs($sheet['drives']),
                    'subject' => $pairs($sheet['subjects']), 'component' => $pairs($sheet['components']),
                ],
                'selected' => [
                    'course' => (string) ($sheet['coursePk'] ?? ''), 'drive' => (string) ($sheet['driveId'] ?? ''),
                    'subject' => (string) ($sheet['subjectPk'] ?? ''), 'component' => (string) ($sheet['componentKey'] ?? ''),
                ],
                'editable' => $data['editable'],
                'notMarked' => $data['notMarked'],
                'title' => $data['printTitle'],
            ]);
        }

        return view('admin.coe.attendance_records.index', $data);
    }

    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', 'in:active,archived'],
            'course' => ['nullable', 'integer'],
            'drive' => ['nullable', 'integer'],
            'subject' => ['nullable', 'integer'],
            'component' => ['nullable', 'string', 'max:64'],
            'status' => ['array'],
            'remarks' => ['array'],
        ]);

        $sheet = $this->sheet($request, ($data['tab'] ?? 'active') === 'archived' ? 'archived' : 'active');
        // The sheet falls back to every course / subject / component when the asked one is not
        // on it; a save must never land on papers other than those asked for.
        if ($sheet['coursePk'] !== (isset($data['course']) ? (int) $data['course'] : null)
            || (isset($data['drive']) && $sheet['driveId'] !== (int) $data['drive'])
            || (isset($data['subject']) && $sheet['subjectPk'] !== (int) $data['subject'])
            || (isset($data['component']) && $sheet['componentKey'] !== $data['component'])) {
            return response()->json(['message' => 'This course, drive, subject or component is not open for attendance. Reload the page.'], 422);
        }

        $result = $this->attendance->save($request->user(), $sheet['columns'], $data['status'] ?? [], $data['remarks'] ?? []);
        if ($result['errors']) {
            $errors = $result['errors'];

            return response()->json([
                'message' => $errors['_'] ?? 'Some rows are not valid. Fix the highlighted rows.',
                'errors' => array_diff_key($errors, ['_' => true]),
            ], 422);
        }

        if ($result['saved'] > 0) {
            Log::info('COE attendance records saved', [
                'user' => $request->user()?->user_id, 'rows' => $result['saved'],
                'course' => $sheet['coursePk'], 'drive' => $sheet['driveId'], 'subject' => $sheet['subjectPk'], 'component' => $sheet['componentKey'],
            ]);
        }

        return response()->json([
            'message' => $result['saved'] ? "Attendance saved ({$result['saved']})." : 'Nothing changed.',
            'saved' => $result['saved'],
        ]);
    }

    private function sheet(Request $request, string $scope): array
    {
        $course = $request->input('course');
        $subject = $request->input('subject');
        $component = $request->input('component');
        $drive = $request->input('drive');

        return $this->attendance->sheet(
            $scope,
            is_numeric($course) ? (int) $course : null,
            is_numeric($subject) ? (int) $subject : null,
            is_string($component) && $component !== '' ? $component : null,
            is_numeric($drive) ? (int) $drive : null,
        );
    }
}
