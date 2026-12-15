<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LbsnaaTableExport;
use App\Http\Controllers\Controller;
use App\Models\CourseMaster;
use App\Models\LeaveApplication;
use App\Services\FacultyLeaveApprovalService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use App\Traits\StampsPdfPageNumbers;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class FacultyLeaveApprovalController extends Controller
{
    use StampsPdfPageNumbers;

    /** Leave Type filter: value sent by the page => label shown. */
    public const LEAVE_TYPE_OPTIONS = [
        LeaveApplication::TYPE_STATIONED_LEAVE => 'Stationed Leave',
        LeaveApplication::TYPE_PT_EXEMPTION => 'PT Exemption',
    ];

    public function __construct(protected FacultyLeaveApprovalService $approvalService)
    {
        $this->middleware(function ($request, $next) {
            if (! $this->approvalService->canUserAccessLeaveApprovals()) {
                abort(403, 'You are not authorized to access leave approvals.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->datatable($request);
        }

        return view('admin.leave.faculty_approval.index', [
            'courses' => $this->getFilterCourses('active'),
            'archivedCourses' => $this->getFilterCourses('archive'),
            'leaveTypes' => self::LEAVE_TYPE_OPTIONS,
        ]);
    }

    public function show($id)
    {
        $application = $this->findAccessibleLeave((int) $id);

        return view('admin.leave.faculty_approval.show', compact('application'));
    }

    public function approve(Request $request, $id)
    {
        $application = $this->findAccessibleLeave((int) $id);

        if (! $this->approvalService->canUserActOnLeave($application)) {
            return response()->json([
                'success' => false,
                'message' => 'This leave application cannot be approved.',
            ], 422);
        }

        $application->update([
            'status' => LeaveApplication::STATUS_APPROVED,
            'approved_by_faculty_pk' => $this->approvalService->resolveFacultyPk(),
            'approved_at' => now(),
            'rejection_remarks' => null,
            'modified_date' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Leave application approved successfully.',
        ]);
    }

    public function reject(Request $request, $id)
    {
        $validated = $request->validate([
            'rejection_remarks' => 'nullable|string|max:1000',
        ]);

        $application = $this->findAccessibleLeave((int) $id);

        if (! $this->approvalService->canUserActOnLeave($application)) {
            return response()->json([
                'success' => false,
                'message' => 'This leave application cannot be rejected.',
            ], 422);
        }

        $application->update([
            'status' => LeaveApplication::STATUS_REJECTED,
            'approved_by_faculty_pk' => $this->approvalService->resolveFacultyPk(),
            'approved_at' => now(),
            'rejection_remarks' => $validated['rejection_remarks'] ?? null,
            'modified_date' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Leave application rejected.',
        ]);
    }

    /**
     * "Pending Leave Approvals" dashboard card: the rows this page's Pending tab (its
     * landing view) lists for the signed-in approver, on the page's own query.
     */
    public function dashboardPendingCount(): int
    {
        if (! $this->approvalService->canUserAccessLeaveApprovals()) {
            return 0;
        }

        return $this->baseQuery(Request::create('/', 'GET', ['status' => LeaveApplication::STATUS_PENDING]))->count();
    }

    protected function baseQuery(Request $request)
    {
        $coursePks = $this->approvalService->getAccessibleCourseIds();

        $query = LeaveApplication::with(['student', 'nature', 'course'])
            ->where(fn ($q) => $this->applyListedLeaves($q))
            ->orderByDesc('pk');

        if ($coursePks !== null) {
            $query->whereIn('course_master_pk', $coursePks ?: [-1]);
        }

        $leaveTypeFilter = $this->leaveTypeFilter($request);
        if ($leaveTypeFilter !== '') {
            $query->where('leave_type', $leaveTypeFilter);
        }

        if (! $request->has('status')) {
            // Default landing (no status param sent at all) shows pending only.
            $query->where('status', LeaveApplication::STATUS_PENDING);
        } elseif ($request->filled('status')) {
            // A specific status tab was chosen.
            $query->where('status', (int) $request->status);
        }

        // Active / Archived course tabs. Only applied when the page sends it, so the
        // "Pending Leave Approvals" dashboard card (dashboardPendingCount) is unchanged.
        $courseStatus = $this->courseStatusFilter($request);
        if ($courseStatus === 'active') {
            $query->whereHas('course', fn ($q) => $q->activeRunning());
        } elseif ($courseStatus === 'archive') {
            $query->whereHas('course', fn ($q) => $q->archived());
        }

        if ($request->filled('course_filter')) {
            $query->where('course_master_pk', (int) $request->input('course_filter'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('from_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('from_date', '<=', $request->input('to_date'));
        }

        return $query;
    }

    protected function datatable(Request $request)
    {
        return DataTables::of($this->baseQuery($request))
            ->addIndexColumn()
            ->filter(function ($query) use ($request) {
                // is_scalar: ?search[value][]= reached the string interpolation below (PR #334 F-072).
                $search = is_scalar($value = $request->input('search.value')) ? (string) $value : '';
                if (! empty($search)) {
                    $query->where(function ($q) use ($search) {
                        $q->whereHas('student', function ($qs) use ($search) {
                            $qs->where('generated_OT_code', 'like', "%{$search}%")
                                ->orWhere('display_name', 'like', "%{$search}%")
                                ->orWhere('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");
                        })->orWhereHas('course', function ($qc) use ($search) {
                            $qc->where('course_name', 'like', "%{$search}%");
                        })->orWhere('reason', 'like', "%{$search}%");
                    });
                }
            })
            ->addColumn('ot_code', fn ($row) => (string) ($row->student->generated_OT_code ?? '-'))
            ->addColumn('ot_name', fn ($row) => (string) ($this->approvalService->studentDisplayName($row->student)))
            ->addColumn('course_name', fn ($row) => (string) ($row->course->course_name ?? '-'))
            ->addColumn('leave_type_label', fn ($row) => (string) ($row->leave_type_label))
            ->addColumn('from_date_display', fn ($row) => $row->from_date?->format('d-m-Y') ?? '-')
            ->addColumn('to_date_display', fn ($row) => $row->to_date?->format('d-m-Y') ?? '-')
            ->addColumn('time_from_display', fn ($row) => (string) ($row->time_from_display))
            ->addColumn('time_to_display', fn ($row) => (string) ($row->time_to_display))
            ->addColumn('total_days_display', fn ($row) => number_format((float) $row->total_days, 0))
            ->addColumn('reason_text', fn ($row) => (string) (\Illuminate\Support\Str::limit($row->reason ?? '-', 80)))
            ->addColumn('status_label', function ($row) {
                $map = [
                    LeaveApplication::STATUS_PENDING => ['Pending', 'warning'],
                    LeaveApplication::STATUS_APPROVED => ['Approved', 'success'],
                    LeaveApplication::STATUS_REJECTED => ['Rejected', 'danger'],
                ];
                [$label, $variant] = $map[(int) $row->status] ?? ['-', 'neutral'];

                return '<span class="ds-status ds-status--' . $variant . '">' . $label . '</span>';
            })
            ->addColumn('approver_name', fn ($row) => (string) ($row->action_by_faculty_name))
            ->addColumn('action', function ($row) {
                $viewUrl = route('faculty.leave-approval.show', $row->pk);
                $html = '<div class="ds-act-group" role="group" aria-label="Row actions">';

                // A PT exemption opens only for a faculty member who may view that OT
                // (canUserAccessLeave); a stationed leave listed here always opens.
                $canView = $row->leave_type !== LeaveApplication::TYPE_PT_EXEMPTION
                    || $this->approvalService->canUserAccessLeave($row);
                if ($canView) {
                    $html .= '<a href="' . $viewUrl . '" class="ds-act ds-act--view"><span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span><span class="ds-act__label">View</span></a>';
                }

                if ($this->approvalService->canUserActOnLeave($row)) {
                    $html .= '<button type="button" class="ds-act ds-act--approve faculty-leave-approve" data-id="' . $row->pk . '"><span class="ds-act__icon"><i class="bi bi-check-circle" aria-hidden="true"></i></span><span class="ds-act__label">Approve</span></button>';
                    $html .= '<button type="button" class="ds-act ds-act--del faculty-leave-reject" data-id="' . $row->pk . '"><span class="ds-act__icon"><i class="bi bi-x-circle" aria-hidden="true"></i></span><span class="ds-act__label">Reject</span></button>';
                }

                $html .= '</div>';

                return $html;
            })
            ->rawColumns(['status_label', 'action'])
            ->make(true);
    }

    /**
     * Excel (.xlsx) or PDF of the current listing, honouring the same filters
     * (baseQuery). The PDF renders its own view (export_pdf); the Excel sheet
     * is built from the heading/row arrays below.
     */
    public function export(Request $request)
    {
        $format = is_string($request->get('format')) ? strtolower($request->get('format')) : 'excel';
        $filename = 'Leave_Approval_' . now()->format('Ymd_His');

        if ($format === 'pdf') {
            @ini_set('memory_limit', '256M');
            @set_time_limit(120);

            // action_by_faculty_name reads both relations per row.
            $rows = $this->baseQuery($request)->with(['approvedByFaculty', 'appliedByUser'])->get();

            $logoPath = public_path('images/lbsnaa_logo.jpg');
            $logo = (is_file($logoPath) && is_readable($logoPath))
                ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoPath))
                : null;

            $pdf = Pdf::loadView('admin.leave.faculty_approval.export_pdf', [
                'rows' => $rows,
                'approvalService' => $this->approvalService,
                'filterLine' => $this->buildExportFilterLine($request),
                'approverLine' => $this->buildApproverHeaderLine($rows),
                'printedOn' => now()->format('d-m-Y H:i'),
                'reportTitle' => 'Leave Approval Report',
                'logo' => $logo,
            ])
                ->setPaper('a4', 'landscape')
                ->setOptions([
                    'defaultFont' => 'DejaVu Sans',
                    'isHtml5ParserEnabled' => true,
                    // Both off deliberately. A report has no reason to execute PHP, and
                    // isPhpEnabled turns any raw block that later appears in the view into
                    // server-side code execution on stored data. The only image is $logo,
                    // a base64 data URI or null, so nothing needs fetching over the network.
                    'isRemoteEnabled' => false,
                    'isPhpEnabled' => false,
                    'dpi' => 96,
                ]);

            $this->stampPageNumbers($pdf);

            return $pdf->download($filename . '.pdf');
        }

        $rows = $this->baseQuery($request)->with(['approvedByFaculty', 'appliedByUser'])->get();

        // "Approved/Rejected By" is the audit column the pre-PR LeaveApprovalExport
        // ended with and the PDF still prints — the Excel must carry it too (PR #334 F-042).
        $headings = ['S. No.', 'OT Code', 'OT Name', 'Course Name', 'Leave Type', 'Date From', 'Date To', 'Time From', 'Time To', 'Total Days', 'Reason', 'Status', 'Approved/Rejected By'];

        $data = $rows->values()->map(fn ($row, $index) => [
            $index + 1,
            $row->student->generated_OT_code ?? '-',
            $this->approvalService->studentDisplayName($row->student),
            $row->course->course_name ?? '-',
            $row->leave_type_label,
            $row->from_date?->format('d-m-Y') ?? '-',
            $row->to_date?->format('d-m-Y') ?? '-',
            $row->time_from_display,
            $row->time_to_display,
            number_format((float) $row->total_days, 0),
            $row->reason ?? '-',
            $row->status_label,
            // Same value the PDF prints: the faculty approver, the Training Section
            // operator for an on-behalf leave, or "-".
            $row->action_by_faculty_name,
        ])->values();

        $baseName = 'Leave_Approval_' . now()->format('Ymd_His');
        // Serial, dates, times, day count and status read better centred; the
        // names, course and reason stay left-aligned.
        $centreColumns = [0, 5, 6, 7, 8, 9, 11];
        $filterLine = $this->exportFilterLine($request);

        return Excel::download(
            new LbsnaaTableExport($data, $headings, 'Leave Approval', $filterLine, $centreColumns),
            $baseName . '.xlsx'
        );
    }

    /**
     * Human-readable summary of the filters in force, printed on the PDF so a
     * shared copy says what it is a report of.
     */
    protected function exportFilterLine(Request $request): string
    {
        $parts = [];

        $statusLabels = [
            LeaveApplication::STATUS_PENDING => 'Pending',
            LeaveApplication::STATUS_APPROVED => 'Approved',
            LeaveApplication::STATUS_REJECTED => 'Rejected',
        ];
        $status = $request->filled('status') ? (int) $request->input('status') : LeaveApplication::STATUS_PENDING;
        $parts[] = 'Status: ' . ($statusLabels[$status] ?? 'All');

        if ($this->courseStatusFilter($request) !== '') {
            $parts[] = 'Course Status: ' . ($this->courseStatusFilter($request) === 'archive' ? 'Archived' : 'Active');
        }

        if ($request->filled('course_filter')) {
            $courseName = CourseMaster::where('pk', (int) $request->input('course_filter'))->value('course_name');
            if ($courseName) {
                $parts[] = 'Course: ' . $courseName;
            }
        }

        if ($this->leaveTypeFilter($request) !== '') {
            $parts[] = 'Leave Type: ' . self::LEAVE_TYPE_OPTIONS[$this->leaveTypeFilter($request)];
        }

        $from = is_scalar($request->input('from_date')) ? (string) $request->input('from_date') : '';
        $to = is_scalar($request->input('to_date')) ? (string) $request->input('to_date') : '';
        if ($from !== '' || $to !== '') {
            $parts[] = 'Period: ' . ($from ?: '…') . ' to ' . ($to ?: '…');
        }

        return implode(' | ', $parts);
    }

    private function buildExportFilterLine(Request $request): string
    {
        $parts = [];

        $statusMap = [
            (string) LeaveApplication::STATUS_PENDING => 'Pending',
            (string) LeaveApplication::STATUS_APPROVED => 'Approved',
            (string) LeaveApplication::STATUS_REJECTED => 'Rejected',
        ];
        // Every value below is concatenated, so read each as a scalar: an
        // array-valued parameter (?from_date[]=) reads as unset rather than
        // raising "Array to string conversion" (PR #334 F-041).
        $in = fn (string $key) => is_scalar($request->input($key)) ? (string) $request->input($key) : '';

        if (isset($statusMap[$in('status')])) {
            $parts[] = 'Status: ' . $statusMap[$in('status')];
        }

        if ($this->courseStatusFilter($request) !== '') {
            $parts[] = 'Course Status: ' . ($this->courseStatusFilter($request) === 'archive' ? 'Archived' : 'Active');
        }

        if ($in('course_filter') !== '') {
            $course = CourseMaster::find((int) $in('course_filter'));
            $parts[] = 'Course: ' . ($course->course_name ?? $in('course_filter'));
        }

        if ($this->leaveTypeFilter($request) !== '') {
            $parts[] = 'Leave Type: ' . self::LEAVE_TYPE_OPTIONS[$this->leaveTypeFilter($request)];
        }

        if ($in('from_date') !== '' || $in('to_date') !== '') {
            $parts[] = 'Period: ' . ($in('from_date') ?: '…') . ' to ' . ($in('to_date') ?: '…');
        }

        return implode('  |  ', $parts);
    }

    /**
     * Name one action source only when every actioned row shares it.
     * Faculty and on-behalf operator IDs belong to separate identity namespaces.
     */
    private function buildApproverHeaderLine($rows): string
    {
        $actionedRows = $rows->filter(fn ($row) => (int) $row->status !== LeaveApplication::STATUS_PENDING);

        if ($actionedRows->isEmpty()) {
            return '';
        }

        $actors = $actionedRows->map(function (LeaveApplication $row): string {
            if ($row->approvedByFaculty !== null) {
                return 'faculty:' . $row->approved_by_faculty_pk;
            }

            if ($row->applied_on_behalf) {
                return 'operator:' . $row->applied_by_user_pk;
            }

            return 'unknown';
        })->unique();

        if ($actors->count() > 1) {
            return 'Approved/Rejected By: Multiple Approvers';
        }

        $name = $actionedRows->first()->action_by_faculty_name;

        return $name && $name !== '-' ? 'Approved/Rejected By: ' . $name : '';
    }

    /**
     * The leaves this page lists:
     *  - stationed leave: pending, approved or rejected (the ones approvers act on);
     *  - PT exemption: approved or rejected, active only, as on the PT Exemption List.
     *    A PT exemption is approved on submit, so it never waits in the Pending tab
     *    nor counts on the "Pending Leave Approvals" dashboard card.
     */
    protected function applyListedLeaves($query)
    {
        return $query
            ->where(function ($q) {
                $q->where('leave_type', LeaveApplication::TYPE_STATIONED_LEAVE)
                    ->whereIn('status', [
                        LeaveApplication::STATUS_PENDING,
                        LeaveApplication::STATUS_APPROVED,
                        LeaveApplication::STATUS_REJECTED,
                    ]);
            })
            ->orWhere(function ($q) {
                $q->where('leave_type', LeaveApplication::TYPE_PT_EXEMPTION)
                    ->where('active_inactive', 1)
                    ->whereIn('status', [
                        LeaveApplication::STATUS_APPROVED,
                        LeaveApplication::STATUS_REJECTED,
                    ]);
            });
    }

    /**
     * The Leave Type filter value: a key of LEAVE_TYPE_OPTIONS, or '' when not
     * sent, not a scalar (?leave_type_filter[]=) or not one of the options.
     */
    protected function leaveTypeFilter(Request $request): string
    {
        $value = $request->input('leave_type_filter');
        $value = is_scalar($value) ? (string) $value : '';

        return array_key_exists($value, self::LEAVE_TYPE_OPTIONS) ? $value : '';
    }

    /**
     * The Active / Archived course tab: 'active', 'archive', or '' when not sent
     * or not one of the two.
     */
    protected function courseStatusFilter(Request $request): string
    {
        $value = $request->input('course_status');
        $value = is_scalar($value) ? strtolower((string) $value) : '';

        return in_array($value, ['active', 'archive'], true) ? $value : '';
    }

    /**
     * Courses the user can access that have at least one listed leave, for the
     * Course Name dropdown: running ones (CourseMaster::activeRunning) for the
     * Active tab, the rest (CourseMaster::archived) for the Archived tab.
     */
    protected function getFilterCourses(string $status = 'active')
    {
        $coursePks = $this->approvalService->getAccessibleCourseIds();

        $ids = LeaveApplication::query()
            ->where(fn ($q) => $this->applyListedLeaves($q))
            ->when($coursePks !== null, fn ($q) => $q->whereIn('course_master_pk', $coursePks ?: [-1]))
            ->distinct()
            ->pluck('course_master_pk')
            ->all();

        if (empty($ids)) {
            return collect();
        }

        $courses = $status === 'archive' ? CourseMaster::archived() : CourseMaster::activeRunning();

        return $courses
            ->whereIn('pk', $ids)
            ->orderBy('course_name')
            ->pluck('course_name', 'pk');
    }

    protected function findAccessibleLeave(int $id): LeaveApplication
    {
        $application = LeaveApplication::with(['student', 'nature', 'attachments', 'course'])->findOrFail($id);

        if (! $this->approvalService->canUserAccessLeave($application)) {
            abort(403, 'You are not authorized to view this leave application.');
        }

        return $application;
    }
}
