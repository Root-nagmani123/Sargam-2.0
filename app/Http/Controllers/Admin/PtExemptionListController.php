<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LbsnaaTableExport;
use App\Http\Controllers\Controller;
use App\Models\CourseMaster;
use App\Models\LeaveApplication;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

/**
 * PT Exemption List — every officer trainee's PT exemption in one register.
 *
 * Read-only. It covers both the exemptions an officer trainee applied for
 * themselves (/leave/apply) and the ones the Training Section recorded on their
 * behalf; the "Applied By" column tells them apart. Drafts are left out: they
 * were never submitted, so they never exempted anyone from PT.
 *
 * Access: Super Admin. canUseStaffMenu() admits Super Admin always, and any
 * other non-trainee role only if it is later granted MENU_PERMISSION on the
 * roles screen — the migration that adds the menu grants it to no role.
 */
class PtExemptionListController extends Controller
{
    /** The permission of the "PT Exemption List" menu (migration 2026_12_10_000001). */
    public const MENU_PERMISSION = 'pt_exemption_list';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (! canUseStaffMenu(self::MENU_PERMISSION)) {
                abort(403, 'You are not authorized to view the PT Exemption List.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->listDatatable($request);
        }

        return view('admin.leave.pt_exemption_list.index', [
            'courses' => $this->filterCourses(),
        ]);
    }

    protected function baseListQuery(Request $request): Builder
    {
        $status = $request->input('status_filter');

        return LeaveApplication::query()
            ->with(['student', 'course', 'nature', 'appliedByUser'])
            ->where('leave_type', LeaveApplication::TYPE_PT_EXEMPTION)
            ->where('active_inactive', 1)
            ->where('status', '!=', LeaveApplication::STATUS_DRAFT)
            ->when($request->filled('course_filter'), fn ($q) => $q->where('course_master_pk', (int) $request->input('course_filter')))
            ->when(is_scalar($status) && in_array((int) $status, [
                LeaveApplication::STATUS_PENDING,
                LeaveApplication::STATUS_APPROVED,
                LeaveApplication::STATUS_REJECTED,
            ], true), fn ($q) => $q->where('status', (int) $status))
            ->when($this->dateInput($request, 'from_date'), fn ($q, $from) => $q->whereDate('from_date', '>=', $from))
            ->when($this->dateInput($request, 'to_date'), fn ($q, $to) => $q->whereDate('from_date', '<=', $to))
            ->orderByDesc('from_date')
            ->orderByDesc('pk');
    }

    protected function listDatatable(Request $request)
    {
        return DataTables::of($this->baseListQuery($request))
            ->addIndexColumn()
            ->filter(function ($query) use ($request) {
                $this->applyListSearch($query, $request);
            })
            ->addColumn('course_name', fn ($row) => (string) ($row->course->course_name ?? '-'))
            ->addColumn('ot_code', fn ($row) => (string) ($row->student->generated_OT_code ?? '-') ?: '-')
            ->addColumn('ot_name', fn ($row) => $this->studentName($row->student))
            ->addColumn('nature_name', fn ($row) => (string) ($row->nature->nature_name ?? '-'))
            ->addColumn('from_date_display', fn ($row) => $row->from_date?->format('d-m-Y') ?? '-')
            ->addColumn('to_date_display', fn ($row) => $row->to_date?->format('d-m-Y') ?? '-')
            ->addColumn('total_days_display', fn ($row) => number_format((float) $row->total_days, 0))
            ->addColumn('reason_text', fn ($row) => (string) \Illuminate\Support\Str::limit($row->reason ?? '-', 80))
            ->addColumn('applied_by', fn ($row) => $this->appliedByName($row))
            ->addColumn('applied_on', fn ($row) => $row->submitted_at?->format('d-m-Y h:i A') ?? '-')
            ->addColumn('status_badge', fn ($row) => '<span class="badge ' . e($row->status_badge_class) . '">'
                . e($row->status_label) . '</span>')
            ->rawColumns(['status_badge'])
            ->make(true);
    }

    /** Universal search over every text column the grid shows. */
    protected function applyListSearch(Builder $query, Request $request): void
    {
        $search = $request->input('search.value');
        if (! is_scalar($search) || (string) $search === '') {
            return;
        }
        $search = (string) $search;

        $query->where(function ($q) use ($search) {
            $q->whereHas('student', function ($qs) use ($search) {
                $qs->where('generated_OT_code', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            })
                ->orWhereHas('course', fn ($qc) => $qc->where('course_name', 'like', "%{$search}%"))
                ->orWhereHas('nature', fn ($qn) => $qn->where('nature_name', 'like', "%{$search}%"))
                ->orWhere('reason', 'like', "%{$search}%");
        });
    }

    /**
     * Excel (.xlsx) or PDF of the list, honouring the same filters and search as
     * the grid, so the download and the screen always agree.
     */
    public function export(Request $request)
    {
        $query = $this->baseListQuery($request);
        $this->applyListSearch($query, $request);
        $rows = $query->get();

        $headings = ['S. No.', 'Course Name', 'OT Code', 'OT Name', 'Nature of Exemption',
            'Date From', 'Date To', 'Total Days', 'Reason', 'Applied By', 'Applied On', 'Status'];

        $data = $rows->values()->map(fn ($row, $index) => [
            $index + 1,
            $row->course->course_name ?? '-',
            ($row->student->generated_OT_code ?? '') ?: '-',
            $this->studentName($row->student),
            $row->nature->nature_name ?? '-',
            $row->from_date?->format('d-m-Y') ?? '-',
            $row->to_date?->format('d-m-Y') ?? '-',
            number_format((float) $row->total_days, 0),
            $row->reason ?? '-',
            $this->appliedByName($row),
            $row->submitted_at?->format('d-m-Y h:i A') ?? '-',
            $row->status_label,
        ])->values();

        $baseName = 'PT_Exemption_List_' . now()->format('Ymd_His');
        // Serial, OT code, dates, day count, applied-on and status centred.
        $centreColumns = [0, 2, 5, 6, 7, 10, 11];
        $filterLine = $this->exportFilterLine($request);

        if (is_string($request->get('format')) && strtolower($request->get('format')) === 'pdf') {
            @ini_set('memory_limit', '256M');
            @set_time_limit(120);

            return Pdf::loadView('admin.exports.table_pdf', [
                'headings' => $headings,
                'rows' => $data,
                'reportTitle' => 'PT Exemption List',
                'filterLine' => $filterLine,
                'centreColumns' => $centreColumns,
            ])->setPaper('a4', 'landscape')->download($baseName . '.pdf');
        }

        return Excel::download(
            new LbsnaaTableExport($data, $headings, 'PT Exemption List', $filterLine, $centreColumns, 'PT Exemption List'),
            $baseName . '.xlsx'
        );
    }

    /** Filters in force, printed on the download so a shared copy says what it is. */
    protected function exportFilterLine(Request $request): string
    {
        $parts = [];

        if ($request->filled('course_filter')) {
            $courseName = CourseMaster::where('pk', (int) $request->input('course_filter'))->value('course_name');
            if ($courseName) {
                $parts[] = 'Course: ' . $courseName;
            }
        }

        $status = $request->input('status_filter');
        if (is_scalar($status) && (string) $status !== '') {
            $label = (new LeaveApplication(['status' => (int) $status]))->status_label;
            if ($label !== 'Unknown') {
                $parts[] = 'Status: ' . $label;
            }
        }

        $from = $this->dateInput($request, 'from_date') ?? '';
        $to = $this->dateInput($request, 'to_date') ?? '';
        if ($from !== '' || $to !== '') {
            $parts[] = 'Period: ' . ($from ?: '…') . ' to ' . ($to ?: '…');
        }

        return implode(' | ', $parts);
    }

    /**
     * Running courses (CourseMaster::activeRunning: active, end date not passed)
     * that have a PT exemption — the filter dropdown's options. The table itself
     * still lists every course's exemptions when no course is picked.
     */
    protected function filterCourses()
    {
        $ids = LeaveApplication::query()
            ->where('leave_type', LeaveApplication::TYPE_PT_EXEMPTION)
            ->where('active_inactive', 1)
            ->where('status', '!=', LeaveApplication::STATUS_DRAFT)
            ->distinct()
            ->pluck('course_master_pk')
            ->all();

        if ($ids === []) {
            return collect();
        }

        return CourseMaster::activeRunning()->whereIn('pk', $ids)->orderBy('course_name')->pluck('course_name', 'pk');
    }

    /** A Y-m-d date from the request, or null — anything else is ignored, not a 500. */
    protected function dateInput(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return $value;
    }

    /** "Self" when the officer trainee applied; otherwise the operator who recorded it. */
    protected function appliedByName(LeaveApplication $row): string
    {
        if (! $row->applied_by_user_pk) {
            return 'Self (OT)';
        }

        $actor = $row->appliedByUser;
        if (! $actor) {
            return 'Training Section';
        }

        $name = trim(implode(' ', array_filter([
            $actor->first_name ?? '',
            $actor->last_name ?? '',
        ]))) ?: ($actor->user_name ?? 'Training Section');

        return $name . ' (on behalf)';
    }

    protected function studentName($student): string
    {
        if (! $student) {
            return '-';
        }

        $display = trim((string) ($student->display_name ?? ''));
        if ($display !== '') {
            return $display;
        }

        return trim(implode(' ', array_filter([
            $student->first_name ?? '',
            $student->last_name ?? '',
        ]))) ?: 'Officer Trainee';
    }
}
