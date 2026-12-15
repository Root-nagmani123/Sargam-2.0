<?php

namespace Modules\ECM\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsBrandedGrid;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\ECM\DataTables\EcmSelectionDataTable;
use Modules\ECM\Http\Requests\EcmSelectionAssignRequest;
use Modules\ECM\Http\Requests\EcmSelectionChangeRequest;
use Modules\ECM\Repositories\EcmSelectionRepository;
use Modules\ECM\Services\EcmSelectionService;

/**
 * Admin list of students' activity selections (one row per student + course),
 * filtered by group type, course and choice link, with counts per activity and
 * pending students, CSV / Excel / PDF / Print of the filtered list, and Change
 * Activities: one activity or several, as the student's choice link allows.
 */
class EcmSelectionController extends Controller
{
    use ExportsBrandedGrid;

    public function __construct(
        protected EcmSelectionService $service,
        protected EcmSelectionRepository $repository,
    ) {}

    public function index(EcmSelectionDataTable $dataTable)
    {
        return $dataTable->render('ecm::ecm-selection.index', [
            'groupTypes' => $this->repository->filterGroupTypes(),
            'courses' => $this->repository->filterCourses(),
            'choiceLinks' => $this->repository->filterChoiceLinks(),
        ]);
    }

    /** The cards above the list: students per activity, chosen and pending, under the filters. */
    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->repository->summary(EcmSelectionRepository::filtersFrom($request->query())));
    }

    /** The filtered (and searched) list as csv | excel | pdf | print. */
    public function export(Request $request, string $format)
    {
        $format = strtolower($format);
        abort_unless(in_array($format, ['csv', 'excel', 'pdf', 'print'], true), 404);

        $filters = EcmSelectionRepository::filtersFrom($request->query());
        $search = trim((string) $request->query('q', ''));

        return $this->brandedGridResponse(
            $format,
            'Activity Selections',
            'ActivitySelections',
            $this->repository->exportRows($filters, $search),
            $this->resolveExportColumns($this->exportColumnDefs(), $request),
            $this->filterLine($filters, $search),
            [
                'emptyText' => 'No activity selections to export',
                'centeredKeys' => ['sno'],
                'textKeys' => ['ot_code', 'contact_no'],
                // Names may be in Devanagari, which only mPDF shapes correctly.
                'pdfEngine' => 'mpdf',
                'columnStyles' => '
        .col-sno { width: 5%; text-align: center; }',
            ]
        );
    }

    /** ?link= the choice link of the row (absent / 0 = rows saved before links were recorded). */
    public function options(Request $request, int $student, int $course): JsonResponse
    {
        $state = $this->service->adminState($student, $course, $this->rowLink($request));
        abort_if($state === null, 404, 'This OT has no activity saved for this course.');

        return response()->json($state);
    }

    public function update(EcmSelectionChangeRequest $request, int $student, int $course): JsonResponse
    {
        try {
            $this->service->adminSet($student, $course, $this->rowLink($request), $request->validated()['ecm_master_ids'], Auth::id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['ecm_master_ids' => [$e->getMessage()]]], 422);
        }

        return response()->json(['message' => 'Activities updated successfully.']);
    }

    /** The change log of one list row (student + course + ?link=), newest first. */
    public function logs(Request $request, int $student, int $course): JsonResponse
    {
        return response()->json([
            'logs' => $this->repository->logsFor($student, $course, $this->rowLink($request))->map(fn ($log) => [
                'action' => EcmSelectionService::LOG_ACTIONS[$log->action] ?? ucfirst($log->action),
                'is_admin' => in_array($log->action, [EcmSelectionService::LOG_ASSIGNED, EcmSelectionService::LOG_CHANGED], true),
                'before' => $log->activities_before,
                'after' => $log->activities_after,
                'by' => $log->done_by_name ?: 'Unknown user',
                'at' => date('d-m-Y h:i A', strtotime($log->created_at)),
            ])->values(),
        ]);
    }

    /** Students who have not chosen any activity yet, under the page filters: csv | excel | pdf | print. */
    public function exportPending(Request $request, string $format)
    {
        $format = strtolower($format);
        abort_unless(in_array($format, ['csv', 'excel', 'pdf', 'print'], true), 404);

        $filters = EcmSelectionRepository::filtersFrom($request->query());
        $text = fn (string $field) => fn ($row) => (string) ($row->{$field} ?: '-');

        return $this->brandedGridResponse(
            $format,
            'OTs Pending Activity Selection',
            'ActivityPending',
            $this->repository->pendingRows($filters),
            [
                'sno' => ['heading' => 'S. No.', 'class' => 'col-sno', 'value' => fn ($row, int $index) => $index + 1],
                'student_name' => ['heading' => 'Name', 'class' => 'col-name', 'value' => $text('student_name')],
                'ot_code' => ['heading' => 'OT Code', 'class' => 'col-code', 'value' => $text('ot_code')],
                'email' => ['heading' => 'Email', 'class' => 'col-email', 'value' => $text('email')],
                'contact_no' => ['heading' => 'Contact No.', 'class' => 'col-contact', 'value' => $text('contact_no')],
                'course_name' => ['heading' => 'Course', 'class' => 'col-course', 'value' => $text('course_name')],
                'group_type_name' => ['heading' => 'Group Type', 'class' => 'col-type', 'value' => $text('group_type_name')],
                'group_name' => ['heading' => 'Group', 'class' => 'col-group', 'value' => $text('group_name')],
            ],
            $this->filterLine($filters, ''),
            [
                'emptyText' => 'Every OT has chosen an activity',
                'centeredKeys' => ['sno'],
                'textKeys' => ['ot_code', 'contact_no'],
                'pdfEngine' => 'mpdf',
                'columnStyles' => '
        .col-sno { width: 5%; text-align: center; }',
            ]
        );
    }

    /** Assign Activities, step 2: ?choice_link=&course= → students with nothing through that link yet. */
    public function assignStudents(Request $request): JsonResponse
    {
        [$link, $course] = $this->assignTarget($request);

        try {
            $students = $this->service->assignCandidates($link, $course);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'mode' => $link->selection_mode,
            'students' => $students->map(fn ($s) => [
                'id' => (int) $s->student_pk,
                'label' => trim(($s->student_name ?: 'OT #' . $s->student_pk) . ($s->ot_code ? " ({$s->ot_code})" : '') . ' · ' . $s->group_name),
            ])->values(),
        ]);
    }

    /** Assign Activities, step 3: ?choice_link=&course=&student= → mode and activities of the student's group. */
    public function assignOptions(Request $request): JsonResponse
    {
        [$link, $course] = $this->assignTarget($request);

        try {
            return response()->json($this->service->assignState($link, $course, (int) $request->query('student')));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function assign(EcmSelectionAssignRequest $request): JsonResponse
    {
        $data = $request->validated();
        $link = $this->repository->linkById((int) $data['choice_link']);
        abort_if($link === null, 404, 'This choice link no longer exists.');

        try {
            $this->service->adminAssign($link, (int) $data['course'], (int) $data['student'], $data['ecm_master_ids'], Auth::id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['ecm_master_ids' => [$e->getMessage()]]], 422);
        }

        return response()->json(['message' => 'Activities assigned successfully.']);
    }

    /** @return array{0: object, 1: int} the choice link and course of an assign request */
    private function assignTarget(Request $request): array
    {
        $link = $this->repository->linkById((int) $request->query('choice_link'));
        abort_if($link === null, 404, 'Please select a choice link.');

        // A link set to one course is for that course; otherwise the course comes with the request.
        $course = (int) ($link->course_pk ?: $request->query('course'));
        abort_if($course <= 0, 422, 'Please select a course.');

        return [$link, $course];
    }

    /** The choice link of a list row (?link=), null for rows saved before links were recorded. */
    private function rowLink(Request $request): ?int
    {
        $link = (int) $request->input('link', 0);

        return $link > 0 ? $link : null;
    }

    /** @return array<string, array{heading:string, class:string, value:callable}> */
    private function exportColumnDefs(): array
    {
        $text = fn (string $field) => fn ($row) => (string) ($row->{$field} ?: '-');

        return [
            'sno' => ['heading' => 'S. No.', 'class' => 'col-sno', 'value' => fn ($row, int $index) => $index + 1],
            'student_name' => ['heading' => 'Name', 'class' => 'col-name', 'value' => $text('student_name')],
            'ot_code' => ['heading' => 'OT Code', 'class' => 'col-code', 'value' => $text('ot_code')],
            'email' => ['heading' => 'Email', 'class' => 'col-email', 'value' => $text('email')],
            'contact_no' => ['heading' => 'Contact No.', 'class' => 'col-contact', 'value' => $text('contact_no')],
            'course_name' => ['heading' => 'Course', 'class' => 'col-course', 'value' => $text('course_name')],
            'group_type_name' => ['heading' => 'Group Type', 'class' => 'col-type', 'value' => $text('group_type_name')],
            'group_name' => ['heading' => 'Group', 'class' => 'col-group', 'value' => $text('group_name')],
            'ecm_names' => [
                'heading' => 'Activities',
                'class' => 'col-activities',
                'value' => fn ($row) => collect(explode('||', (string) $row->ecm_names))->filter()->implode(', ') ?: '-',
            ],
        ];
    }

    /** "Group Type: X | Course: Y | Choice Link: Z | Search: q" for the export header, or null. */
    private function filterLine(array $filters, string $search): ?string
    {
        $parts = array_filter([
            'Group Type' => $filters['group_type'] ? $this->repository->filterGroupTypes()->get($filters['group_type']) : null,
            'Course' => $filters['course'] ? $this->repository->filterCourses()->get($filters['course']) : null,
            'Choice Link' => $filters['choice_link'] ? $this->repository->filterChoiceLinks()->firstWhere('id', $filters['choice_link'])?->label : null,
            'Search' => $search !== '' ? $search : null,
        ]);

        return $parts ? collect($parts)->map(fn ($v, $k) => "{$k}: {$v}")->implode('  |  ') : null;
    }
}
