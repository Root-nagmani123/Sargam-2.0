<?php

namespace App\DataTables;

use App\Models\ExaminationDrive;
use App\Services\COE\ReexamService;
use Illuminate\Database\Eloquent\Builder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

/**
 * COE → Examination Management → Examination Drive Configuration (admin grid).
 *
 * Backed by `examination_drives` + its master relations/maps (see
 * App\Models\ExaminationDrive). Everything the grid needs per row — type,
 * term, course names, a representative faculty, sub-coordinate and component
 * counts — is eager-loaded once per page in query(), never per row.
 */
class ExaminationDriveDataTable extends DataTable
{
    /** Status filter values (?status_filter=) => label, matching ExaminationDrive::progress(). */
    public const STATUS_FILTERS = [
        'draft' => 'Draft',
        'faculty' => 'Pending at Faculty / Training Section',
        'cc' => 'Pending at CC',
        'approved' => 'Approved by CC',
        'rejected' => 'Rejected by CC',
    ];

    public function dataTable(Builder $query): EloquentDataTable
    {
        return $this->applySearch(new EloquentDataTable($query))
            ->addIndexColumn()
            ->editColumn('name', fn ($row) => e($this->driveName($row)) . $this->reexamTag($row))
            ->editColumn('exam_type', fn ($row) => $row->examinationType ? e($row->examinationType->exam_type_name) : '<span class="coe-muted">-</span>')
            ->editColumn('term', fn ($row) => e($row->term->term_name ?? '-'))
            ->editColumn('course', fn ($row) => e($row->course->course_name ?? '-'))
            // Short name in the cell (full names run long); full name on hover.
            ->addColumn('service', fn ($row) => $row->service
                ? '<span title="' . e($row->service->service_name) . '">' . e($row->service->service_short_name) . '</span>'
                : '<span class="coe-muted">-</span>')
            ->editColumn('academic_session', fn ($row) => e($row->academic_session))
            ->addColumn('faculty', fn ($row) => e(implode(', ', $row->driveFacultyNames()) ?: '-'))
            ->addColumn('sub_coords', fn ($row) => $this->countCell($this->subCoordCount($row), $row))
            ->addColumn('components', fn ($row) => $this->countCell($row->component_maps_count, $row, 'show'))
            ->editColumn('start_date', fn ($row) => optional($row->start_date)->format('d-m-Y'))
            ->editColumn('end_date', fn ($row) => optional($row->end_date)->format('d-m-Y'))
            ->addColumn('status', fn ($row) => $this->statusCell($row))
            ->addColumn('actions', fn ($row) => $this->actionsCell($row))
            ->setRowAttr([
                'data-coe-id' => fn ($row) => $row->id,
                'data-edc-name' => fn ($row) => $row->drive_name ?? '',
                'data-edc-status' => fn ($row) => $row->statusLabel(),
                'data-edc-course' => fn ($row) => $row->course->course_name ?? '',
                'data-edc-service' => fn ($row) => $row->service_master_pk ?? '',
                'data-edc-type' => fn ($row) => $row->examinationType->exam_type_name ?? '',
                'data-edc-term' => fn ($row) => $row->term->term_name ?? '',
                'data-edc-session' => fn ($row) => $row->academic_session,
                'data-edc-start' => fn ($row) => optional($row->start_date)->format('d-m-Y'),
                'data-edc-end' => fn ($row) => optional($row->end_date)->format('d-m-Y'),
            ])
            ->rawColumns(['name', 'exam_type', 'service', 'sub_coords', 'components', 'status', 'actions']);
    }

    /** "Re-exam 1" tag after the name of a re-exam drive (coe_reexams). */
    protected function reexamTag(ExaminationDrive $row): string
    {
        if (! ReexamService::enabled() || ! $row->relationLoaded('reexamLink') || ! $row->reexamLink) {
            return '';
        }

        return ' <span class="coe-state edc-status-pending edc-reexam-tag">Re-exam ' . (int) $row->reexamLink->reexam_no . '</span>';
    }

    /**
     * Whether the row may show the Re-exam button: a main drive whose exams are all over
     * after CC approval (ReexamService::refusal, no marks read). The button starts hidden;
     * the page asks reexam-ready once for the drawn rows and shows those whose results are
     * final with someone failed or absent.
     */
    protected function mayHaveReexam(ExaminationDrive $row): bool
    {
        if (! ReexamService::enabled() || ($row->relationLoaded('reexamLink') && $row->reexamLink)) {
            return false;
        }

        return app(ReexamService::class)->refusal($row, false) === null;
    }

    /**
     * Search box rules, shared by every drive list (admin, faculty, COE, CC).
     * Every grid column has one: computed columns (name, faculty, status ...)
     * are not table columns, so without a rule Yajra searched e.g.
     * examination_drives.name and the query failed. LIKE with escaped
     * wildcards: the old REGEXP failed on input like "(".
     */
    protected function applySearch(EloquentDataTable $table): EloquentDataTable
    {
        return $table
            ->filterColumn('name', fn ($q, $kw) => $q->where('drive_name', 'like', self::like($kw)))
            ->filterColumn('exam_type', fn ($q, $kw) => $q->whereHas('examinationType', fn ($qq) => $qq->where('exam_type_name', 'like', self::like($kw))))
            ->filterColumn('term', fn ($q, $kw) => $q->whereHas('term', fn ($qq) => $qq->where('term_name', 'like', self::like($kw))))
            ->filterColumn('course', fn ($q, $kw) => $q->whereHas('course', fn ($qq) => $qq->where('course_name', 'like', self::like($kw))))
            ->filterColumn('service', fn ($q, $kw) => $q->whereHas('service', fn ($qq) => $qq->where('service_name', 'like', self::like($kw))
                ->orWhere('service_short_name', 'like', self::like($kw))))
            ->filterColumn('academic_session', fn ($q, $kw) => $q->where('academic_session', 'like', self::like($kw)))
            ->filterColumn('faculty', fn ($q, $kw) => $q->whereHas('facultyMaps.faculty', fn ($qq) => $qq->where('full_name', 'like', self::like($kw))))
            // Dates as shown in the grid (dd-mm-yyyy).
            ->filterColumn('start_date', fn ($q, $kw) => $q->whereRaw("DATE_FORMAT(start_date, '%d-%m-%Y') like ?", [self::like($kw)]))
            ->filterColumn('end_date', fn ($q, $kw) => $q->whereRaw("DATE_FORMAT(end_date, '%d-%m-%Y') like ?", [self::like($kw)]))
            // Counts, status badge and buttons: never match (the search ORs every column; use the Status filter).
            ->filterColumn('DT_RowIndex', fn ($q) => $q->whereRaw('1 = 0'))
            ->filterColumn('sub_coords', fn ($q) => $q->whereRaw('1 = 0'))
            ->filterColumn('components', fn ($q) => $q->whereRaw('1 = 0'))
            ->filterColumn('status', fn ($q) => $q->whereRaw('1 = 0'))
            ->filterColumn('actions', fn ($q) => $q->whereRaw('1 = 0'));
    }

    /** Search term as a LIKE pattern, with the user's own % and _ taken literally. */
    protected static function like(string $keyword): string
    {
        return '%' . addcslashes(trim($keyword), '%_\\') . '%';
    }

    public function query(ExaminationDrive $model): Builder
    {
        $query = $model->newQuery()
            ->with(['examinationType', 'term', 'course', 'service'])
            ->withCount('componentMaps')
            // Drive faculty (creation mapping) and sub-coordinators (faculty setup),
            // loaded up front so the two columns do not query per row.
            ->with(['facultyMaps' => fn ($q) => $q->with('faculty')->orderBy('id')])
            ->with('componentMaps.faculty');
        if (ReexamService::enabled()) {
            // Re-exam tag, and no Edit / Re-exam button on a re-exam drive.
            $query->with('reexamLink');
        }

        $scope = request()->query('scope') === 'archived' ? 'archived' : 'active';
        if ($scope === 'archived') {
            $query->where('status', ExaminationDrive::STATUS_CLOSED);
        } else {
            $query->where('status', '!=', ExaminationDrive::STATUS_CLOSED);
        }

        if ($course = request()->query('course_filter')) {
            $query->whereHas('course', fn ($q) => $q->where('course_name', $course));
        }
        if ($term = request()->query('term_filter')) {
            $query->whereHas('term', fn ($q) => $q->where('term_name', $term));
        }
        if ($type = request()->query('type_filter')) {
            $query->whereHas('examinationType', fn ($q) => $q->where('exam_type_name', $type));
        }
        if ($phase = request()->query('phase_filter')) {
            $query->where('phase', $phase);
        }

        // Status filter (?status_filter=), matching ExaminationDrive::progress().
        match (request()->query('status_filter')) {
            'draft' => $query->where('status', ExaminationDrive::STATUS_DRAFT),
            'faculty' => $query->where('status', '!=', ExaminationDrive::STATUS_DRAFT)->whereNull('cc_status'),
            'cc' => $query->where('status', '!=', ExaminationDrive::STATUS_DRAFT)->where('cc_status', ExaminationDrive::CC_PENDING),
            'approved' => $query->where('status', '!=', ExaminationDrive::STATUS_DRAFT)->where('cc_status', ExaminationDrive::CC_APPROVED),
            'rejected' => $query->where('status', '!=', ExaminationDrive::STATUS_DRAFT)->where('cc_status', ExaminationDrive::CC_REJECTED),
            default => null,
        };

        return $query->orderByDesc('id');
    }

    public function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('coe-col-sno'),
            Column::make('name')->title('Drive Name'),
            Column::computed('exam_type')->title('Examination Type'),
            Column::computed('term')->title('Term'),
            Column::computed('course')->title('Course'),
            Column::computed('service')->title('Service'),
            Column::make('academic_session')->title('Academic Session'),
            Column::computed('faculty')->title('Faculty'),
            Column::computed('sub_coords')->title('Sub-Coordinates')->addClass('coe-col-center'),
            Column::computed('components')->title('Components')->addClass('coe-col-center'),
            Column::make('start_date')->title('Start Date'),
            Column::make('end_date')->title('End Date'),
            Column::computed('status')->title('Status')->addClass('coe-col-center'),
            Column::computed('actions')->title('Action')->addClass('edc-cell-actions'),
        ];
    }

    public function html()
    {
        return $this->builder()->setTableId('edcTable')->columns($this->getColumns());
    }

    protected function filename(): string
    {
        return 'ExaminationDrive_' . date('YmdHis');
    }

    /**
     * Older rows (seeded before `drive_name` existed) fall back to a derived
     * label so the grid isn't blank.
     */
    protected function driveName(ExaminationDrive $row): string
    {
        if (filled($row->drive_name)) {
            return $row->drive_name;
        }

        $type = $row->examinationType->exam_type_name ?? 'Examination';

        return $type . ' Drive — ' . $row->academic_session;
    }

    /** First-mapped faculty stands in for "Faculty" (coordinator); the rest count as sub-coordinates. */
    /** Distinct sub-coordinators assigned on faculty Complete Setup, across all components. */
    protected function subCoordCount(ExaminationDrive $row): int
    {
        return count($row->subCoordinatorNames());
    }

    protected function countCell(int $count, ExaminationDrive $row, ?string $linkRoute = null): string
    {
        if ($count <= 0) {
            return '<span class="coe-muted">-</span>';
        }

        if ($linkRoute === 'show') {
            return '<a href="' . route('admin.coe.examination-drive.show', $row->id) . '" class="text-primary fw-semibold">' . $count . '</a>';
        }

        return '<a href="' . route('admin.coe.examination-drive.coordinates', $row->id) . '" class="text-primary fw-semibold">' . $count . '</a>';
    }

    /** The drive's workflow status (ExaminationDrive::progress()), the same on every drive list. */
    protected function statusCell(ExaminationDrive $row): string
    {
        [$label, $class] = $row->progress();
        $title = $row->cc_status === ExaminationDrive::CC_REJECTED && filled($row->cc_remarks)
            ? ' title="' . e('Reason: ' . $row->cc_remarks) . '"' : '';

        return '<span class="coe-state ' . $class . '"' . $title . '>' . e($label) . '</span>';
    }

    protected function actionsCell(ExaminationDrive $row): string
    {
        $coordUrl = route('admin.coe.examination-drive.coordinates', $row->id);
        $canEdit = $row->status !== ExaminationDrive::STATUS_CLOSED;
        // Shown but disabled (update() / destroy() refuse them too):
        //   Pending at CC - no Edit, no Delete while the Coordinator reviews it;
        //   Approved by CC - no Edit, no Delete.
        $approved = $row->cc_status === ExaminationDrive::CC_APPROVED;
        $pending = $row->cc_status === ExaminationDrive::CC_PENDING;
        // A re-exam drive is a copy of its main drive: its Edit (coe-act--rxedit) opens Edit
        // Re-exam (name + dates only, ReexamController::update), not the drive form, which
        // would replace its faculty mapping. Same CC lock as a main drive.
        $isReexam = $row->relationLoaded('reexamLink') && $row->reexamLink;
        $editLock = $approved ? 'Approved by the Course Coordinator - cannot be edited'
            : ($pending ? 'Pending at the Course Coordinator - cannot be edited' : null);

        $html = '<div class="coe-act-group" role="group" aria-label="Row actions">';
        if ($this->mayHaveReexam($row)) {
            $html .= '<button type="button" class="coe-act coe-act--reexam d-none"><span class="coe-act__icon"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span><span class="coe-act__label">Re-exam</span></button>';
        }
        if ($isReexam && $approved) {
            // Re-exam Result (ReexamController::result): Pass / Fail on the re-exam's own marks.
            $html .= '<button type="button" class="coe-act coe-act--rxresult"><span class="coe-act__icon"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span><span class="coe-act__label">Result</span></button>';
        }
        $html .= '<a href="' . $coordUrl . '" class="coe-act"><span class="coe-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span><span class="coe-act__label">View</span></a>';

        if ($canEdit) {
            $html .= '<button type="button" class="coe-act coe-act--edit' . ($isReexam ? ' coe-act--rxedit' : '') . '"'
                . ($isReexam ? ' data-rx-name="' . e($this->driveName($row)) . '"'
                    . ' data-rx-start="' . e(optional($row->start_date)->format('Y-m-d')) . '"'
                    . ' data-rx-end="' . e(optional($row->end_date)->format('Y-m-d')) . '"' : '')
                . ($editLock ? ' disabled title="' . $editLock . '"' : '')
                . '><span class="coe-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span><span class="coe-act__label">Edit</span></button>';
        }

        $html .= '<button type="button" class="coe-act coe-act--del"'
            . ($pending ? ' disabled title="Pending at the Course Coordinator - cannot be deleted"'
                : ($approved ? ' disabled title="Approved by the Course Coordinator - cannot be deleted"' : ''))
            . '><span class="coe-act__icon"><i class="bi bi-trash3" aria-hidden="true"></i></span><span class="coe-act__label">Delete</span></button>'
            . '</div>';

        return $html;
    }
}
