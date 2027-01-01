<?php

namespace App\DataTables;

use App\Models\{StudentCourseGroupMap, GroupTypeMasterCourseMasterMap, MDOEscotDutyMap, CourseStudentAttendance, StudentMedicalExemption};
use App\Models\Timetable;
use App\Services\Attendance\OtExemptionResolver;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class StudentAttendanceListDataTable extends DataTable
{
    protected ?OtExemptionResolver $exemptions = null;

    public function __construct(
        protected int $group_pk,
        protected int $course_pk,
        protected int $timetable_pk
    ) {}

    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        $this->preloadGroup();

        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('student_code', fn($row) => e($row->studentsMaster->generated_OT_code ?? 'N/A'))
            ->addColumn('student_name', fn($row) => e($row->studentsMaster->display_name ?? 'N/A'))
            ->addColumn('attendance_status', fn($row) => $this->renderStatusBadge($row))
            ->addColumn('update_status', fn($row) => $this->renderRadioGroup($row, 'status', [1 => 'Present', 2 => 'Late', 3 => 'Absent']))
            ->addColumn('mdo_duty', fn($row) => $this->renderMdoCell($row))
            ->addColumn('escort_duty', fn($row) => $this->renderEscortCell($row))
            ->addColumn('leave', fn($row) => $this->renderLeaveCell($row))
            ->addColumn('other_exemption', fn($row) => $this->renderOtherExemptionCell($row))
            ->addColumn('action', fn($row) => $this->renderActionCell($row))
            ->filterColumn('student_name', fn($query, $keyword) => $query->whereHas('studentsMaster', fn($q) => $q->where('display_name', 'like', "%{$keyword}%")))
            ->filterColumn('student_code', fn($query, $keyword) => $query->whereHas('studentsMaster', fn($q) => $q->where('generated_OT_code', 'like', "%{$keyword}%")))
            ->filter(function ($query) {
                $searchValue = request()->input('search.value');

                if (!empty($searchValue)) {
                    $query->where(function ($subQuery) use ($searchValue) {
                        $subQuery->whereHas('studentsMaster', function ($studentQuery) use ($searchValue) {
                            $studentQuery->where('display_name', 'like', "%{$searchValue}%")
                                ->orWhere('generated_OT_code', 'like', "%{$searchValue}%")
                                ->orWhere('user_id', 'like', "%{$searchValue}%");
                        });
                    });
                }
            }, true)
            ->rawColumns(['attendance_status', 'update_status', 'mdo_duty', 'escort_duty', 'leave', 'other_exemption', 'action'])
            // Send only the rendered cells. Without this every row also carried the
            // raw model and its relations (~5 KB a row, 3 MB for a 641-OT group).
            ->only(['DT_RowIndex', 'student_code', 'student_name', 'attendance_status', 'update_status',
                'mdo_duty', 'escort_duty', 'leave', 'other_exemption', 'action']);
    }

    /** Saved attendance rows for this session, keyed by student; null until loaded. */
    protected ?array $savedRecords = null;

    /** Students with any MDO record on the session date (the "No" in the MDO column). */
    protected ?array $mdoOnDate = null;

    /**
     * Load, once, everything the per-row renderers ask about, for the whole group.
     *
     * Each row used to run its own queries — saved record, timetable, duty types,
     * an MDO lookup, and four exemption checks — ~10 queries per OT, 6,400 for a
     * 641-OT group, which took several seconds before the page could draw.
     */
    protected function preloadGroup(): void
    {
        if ($this->savedRecords !== null) {
            return;
        }

        $studentIds = StudentCourseGroupMap::where('group_type_master_course_master_map_pk', $this->group_pk)
            ->pluck('student_master_pk')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $this->exemptions()->preload($studentIds);

        // Lowest pk first, so a duplicate row resolves to the one ->first() returned.
        $this->savedRecords = [];
        CourseStudentAttendance::where([
            ['Course_master_pk', '=', $this->course_pk],
            ['group_type_master_course_master_map_pk', '=', $this->group_pk],
            ['timetable_pk', '=', $this->timetable_pk],
        ])->orderBy('pk')->get()->each(function ($rec) {
            $this->savedRecords[(int) $rec->Student_master_pk] ??= $rec;
        });

        $this->mdoOnDate = [];
        $timetable = Timetable::select('START_DATE')->where('pk', $this->timetable_pk)->first();
        $mdoTypes = MDOEscotDutyMap::getMdoDutyTypes();
        if ($timetable && !empty($mdoTypes['mdo'])) {
            MDOEscotDutyMap::where([
                ['course_master_pk', '=', $this->course_pk],
                ['mdo_duty_type_master_pk', '=', $mdoTypes['mdo']],
            ])->whereDate('mdo_date', '=', $timetable->START_DATE)
                ->pluck('selected_student_list')
                ->each(function ($id) {
                    $this->mdoOnDate[(int) $id] = true;
                });
        }
    }

    public function query(): QueryBuilder
    {
        $groupTypeMaster = GroupTypeMasterCourseMasterMap::where('pk', $this->group_pk)
            ->where('course_name', $this->course_pk)
            ->first();

        if (!$groupTypeMaster) {
            // Return an empty query to avoid throwing ModelNotFoundException
            return StudentCourseGroupMap::with([
                'studentsMaster:display_name,generated_OT_code,user_id,cadre_master_pk,pk',
                'studentsMaster.cadre:pk,cadre_name',
            ])->whereRaw('1=0');
        }

        return StudentCourseGroupMap::with([
                'studentsMaster:display_name,generated_OT_code,user_id,cadre_master_pk,pk',
                'studentsMaster.cadre:pk,cadre_name',
                // No 'attendance' eager load: nothing here reads it (saved rows come
                // from preloadGroup), and it pulled every session's rows per OT.
            ])
            ->where('group_type_master_course_master_map_pk', $groupTypeMaster->pk);
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('studentAttendanceTable')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->parameters([
                'paging' => false,
                'searching' => false,
                'info' => false,
                'ordering' => false,
                'responsive' => false,
                'scrollX' => false,
                'autoWidth' => false,
                'language' => [
                    'emptyTable' => 'No officer trainees found.',
                ],
            ]);
    }

    public function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->orderable(false)->searchable(false),
            Column::make('student_code')->title('OT Code')->orderable(false)->searchable(true),
            Column::make('student_name')->title('OT Name')->orderable(false)->searchable(true),
            Column::make('attendance_status')->title('Current Attendance Status')->orderable(false)->searchable(true),
            Column::make('update_status')->title('Update Attendance Status')->orderable(false)->searchable(true),
            Column::make('mdo_duty')->title('MDO Duty')->orderable(false)->searchable(true),
            Column::make('escort_duty')->title('Escort/ Modular Duty')->orderable(false)->searchable(true),
            Column::make('leave')->title('Leave')->orderable(false)->searchable(false),
            Column::make('other_exemption')->title('Other Exemption')->orderable(false)->searchable(false),
            Column::computed('action')->title('Action')->orderable(false)->searchable(true),
        ];
    }

    /** The saved attendance row for this OT/session, resolved once and cached. */
    protected function getSavedRecord(int $studentId): ?CourseStudentAttendance
    {
        $this->preloadGroup();
        return $this->savedRecords[$studentId] ?? null;
    }

    protected function getSavedStatus(int $studentId): int
    {
        $rec = $this->getSavedRecord($studentId);
        return $rec ? (int) $rec->status : 0;
    }

    /**
     * The status this OT actually counts as for this session.
     *
     * A duty or exemption overlapping the session outranks the saved row: the OT
     * is Present regardless of what is stored, because the duty can be assigned
     * after attendance was marked, leaving a stale Late/Absent on record.
     * AttendanceController::save writes Present for the same OTs, so this only
     * has work to do for rows saved before the duty existed.
     */
    protected function effectiveStatus(int $studentId): int
    {
        // Approved PT Exemption / General Leave on this session → Absent, even
        // before the sheet is saved and even with a duty / medical exemption on
        // the same session — leave wins (save() writes the same).
        if ($this->exemptions()->leaveLock($studentId) !== null) {
            return 3;
        }

        return $this->exemptions()->reasonFor($studentId) !== null
            ? 1 // Present
            : $this->getSavedStatus($studentId);
    }

    /**
     * What locks this OT's status: [value, reason] — Absent for approved leave
     * (checked first: leave wins), Present for a duty / medical exemption — or
     * null when the marker may choose.
     */
    protected function statusLock(int $studentId): ?array
    {
        if (($leave = $this->exemptions()->leaveLock($studentId)) !== null) {
            // The lock note names PT leave "Medical PT Exemption"; the Leave column
            // keeps "General Exemption from PT" (client's wording for each place).
            return [3, $leave['type'] === OtExemptionResolver::LEAVE_PT
                ? OtExemptionResolver::LEAVE_PT_LOCK
                : $leave['type']];
        }

        $reason = $this->exemptions()->reasonFor($studentId);

        return $reason !== null ? [1, $reason] : null;
    }

    /**
     * Which status radio (Present=1 / Late=2 / Absent=3) shows as selected for
     * this OT. Unlocked OTs with no record, or one saved as 0 (Not Marked), default
     * to Present. A 0 row used to show nothing checked, so saving the sheet posted
     * 0 again and the session could never become Marked.
     */
    protected function statusRadioSelected(int $studentId): int
    {
        // Locked by approved leave → always Absent (wins over a duty); by an
        // MDO / Escort / Medical exemption → always Present.
        if (($lock = $this->statusLock($studentId)) !== null) {
            return $lock[0];
        }

        $rec = $this->getSavedRecord($studentId);
        $status = $rec ? (int) $rec->status : 0;
        if ($status === 0) {
            return 1; // Not marked yet → default Present.
        }

        // Duty/exemption statuses (4=MDO, 5=Escort, 6=Medical, 7=Other) have no
        // radio of their own here, so show Present.
        if (in_array($status, [4, 5, 6, 7], true)) {
            return 1;
        }

        return $status; // 1/2/3
    }

    /**
     * True when this OT was saved as an Other Exemption: status Present (1) or
     * Absent (3), chosen in the save confirmation popup, with a reason on record.
     * The Other Exemption radio is its own control (not part of the status group),
     * so such a row shows BOTH the Present/Absent radio and the Other Exemption
     * radio checked, with the reason filled in.
     */
    protected function isOtherExemption(int $studentId): bool
    {
        if ($this->statusLock($studentId) !== null) {
            return false;
        }

        $rec = $this->getSavedRecord($studentId);

        return $rec
            && in_array((int) $rec->status, [1, 3], true)
            && trim((string) ($rec->other_exemption_comments ?? '')) !== '';
    }

    protected function statusLabelClass(int $status): array
    {
        return match ($status) {
            1 => ['Present', 'att-present'],
            2 => ['Late', 'att-late'],
            3 => ['Absent', 'att-absent'],
            4 => ['MDO', 'att-duty'],
            5 => ['Escort', 'att-duty'],
            6 => ['Medical', 'att-exempt'],
            7 => ['Other', 'att-exempt'],
            default => ['Not Marked', 'att-nm'],
        };
    }

    protected function renderStatusBadge($row): string
    {
        $pk = $row->studentsMaster->pk;
        $status = $this->effectiveStatus($pk);
        [$label, $cls] = $this->statusLabelClass($status);

        // Display-only pill of the EFFECTIVE status, so a duty-locked OT reads Present
        // here instead of the Late/Absent that may still be on the saved row. The
        // editable field (name="student[pk]") is owned by the inline "Update Attendance
        // Status" radios, so there is no duplicate form field.
        return '<span class="att-badge ' . $cls . '" data-ot="' . $pk . '">' . $label . '</span>';
    }

    protected function renderMdoCell($row): string
    {
        $pk = $row->studentsMaster->pk;
        if ($this->hasMdoDuty($pk)) {
            // Mirrors the escort column, which names the duty rather than saying "Yes".
            return '<span class="text-info fw-semibold">MDO Duty</span>';
        }

        // An MDO record exists for the session date but doesn't overlap its time → "No".
        $this->preloadGroup();
        if (isset($this->mdoOnDate[(int) $pk])) {
            return '<span class="text-muted">No</span>';
        }

        return '<span class="text-muted">NA</span>';
    }

    protected function renderEscortCell($row): string
    {
        $pk = $row->studentsMaster->pk;
        return $this->hasEscortDuty($pk)
            ? '<span class="text-info fw-semibold">Escort/Moderator</span>'
            : '<span class="text-muted">NA</span>';
    }

    /**
     * "Leave" column: the approved PT Exemption / General Leave covering this
     * session, with its period. The leave makes the OT Absent even when a duty
     * column on the same row also names a duty — the marker sees both.
     */
    protected function renderLeaveCell($row): string
    {
        $leave = $this->exemptions()->leaveFor((int) $row->studentsMaster->pk);
        if ($leave === null) {
            return '<span class="text-muted">NA</span>';
        }

        return '<span class="text-danger fw-semibold">' . e($leave['type']) . '</span>'
            . '<div class="small text-muted">' . e($leave['period']) . '</div>';
    }

    protected function renderActionCell($row): string
    {
        $pk = $row->studentsMaster->pk;
        $status = $this->effectiveStatus($pk);
        $name = e($row->studentsMaster->display_name ?? '');
        // Name + code are read by the Other Exemption Present/Absent confirmation popup.
        $code = e($row->studentsMaster->generated_OT_code ?? '');

        return '<button type="button" class="att-action-icon js-mark-ot" '
            . 'data-ot="' . $pk . '" data-status="' . $status . '" data-name="' . $name . '" data-code="' . $code . '" '
            . 'title="Update Attendance" aria-label="Update Attendance">'
            . '<i class="bi bi-clipboard-check"></i><span class="att-action-label">Update Attendance</span></button>';
    }

    protected function renderRadioGroup($row, string $field, array $options): string
    {
        $studentId = $row->studentsMaster->pk;

        // Any duty or exemption overlapping this session (MDO, Escort/Moderator,
        // Other, Medical) means the OT must never be marked absent: Present is
        // forced and the status is locked. Approved leave (PT Exemption / General
        // Leave) forces and locks Absent, and wins over a duty on the same session.
        // AttendanceController::save applies the
        // same rule — the lock here is the visible half of it, not the rule.
        [$lockValue, $lockReason] = $this->statusLock($studentId) ?? [null, null];

        // Which status radio is checked. Unlocked OTs with no record default to
        // Present (original, unchanged behaviour).
        $selected = $this->statusRadioSelected($studentId);

        // Fallback for a browser that submits no radio. The locked value when the
        // OT is locked, so a locked row can never post back "Not Marked".
        $fallback = $lockValue ?? 0;
        $html = "<input type='hidden' name='student[{$studentId}]' value='{$fallback}'>";

        foreach ($options as $value => $label) {
            $labelClass = match ($value) {
                1 => 'text-success',
                2 => 'text-warning',
                3 => 'text-danger',
                default => 'text-dark',
            };

            $checked = ($selected == $value) ? 'checked' : '';

            // Left enabled deliberately: a disabled radio fires no event, so the
            // marker would get no explanation for why the click did nothing. The
            // page reverts the choice and names the duty instead.
            $lockAttr = $lockReason !== null
                ? " data-att-lock=\"" . e($lockReason) . "\" data-att-lock-value=\"{$lockValue}\" data-att-ot=\"{$studentId}\""
                : '';

            // One line: on a 641-OT sheet the indentation became ~5,000 stray text nodes.
            $html .= "<div class='form-check form-check-inline'>"
                . "<input class='form-check-input js-att-status' type='radio' name='student[{$studentId}]' value='{$value}' {$checked} id='student[{$studentId}][{$value}]'{$lockAttr}>"
                . "<label class='form-check-label {$labelClass}' for='student[{$studentId}][{$value}]'>{$label}</label>"
                . "</div>";
        }

        if ($lockReason !== null) {
            $html .= "<div class='att-lock-note'><i class='bi bi-lock-fill' aria-hidden='true'></i> "
                . e($lockReason) . "</div>";
        }

        return $html;
    }

    /**
     * "Other Exemption" column: a radio in the SAME group as Present/Late/Absent
     * (so picking it deselects them) plus the free-text reason. On save a popup
     * asks Present or Absent; that status (1 or 3) is stored and the reason as
     * other_exemption_comments;
     * the text field is editable only while this radio is the chosen one.
     */
    protected function renderOtherExemptionCell($row): string
    {
        $studentId = $row->studentsMaster->pk;

        // Locked by a duty / medical exemption (Present) or approved leave (Absent).
        $lockReason = $this->statusLock($studentId)[1] ?? null;
        $isOther = $this->isOtherExemption($studentId);

        $rec = $this->getSavedRecord($studentId);
        $comment = $rec ? (string) ($rec->other_exemption_comments ?? '') : '';

        $checked = $isOther ? 'checked' : '';

        // A locked OT (MDO/Escort/Medical → Present, leave → Absent) can never be
        // an Other Exemption, so its control is disabled.
        $radioDisabled = $lockReason !== null ? 'disabled' : '';

        // Reason is editable only while Other Exemption is on for an unlocked OT.
        $textDisabled = ($isOther && $lockReason === null) ? '' : 'disabled';

        return "<div class='form-check mb-1'>"
                . "<input class='form-check-input js-att-other' type='radio' name='other_exemption[{$studentId}]' value='1' {$checked} {$radioDisabled} id='other_exemption[{$studentId}]'>"
                . "<label class='form-check-label text-secondary' for='other_exemption[{$studentId}]'>Other Exemption</label>"
                . "</div>"
                . "<input type='text' class='form-control form-control-sm att-other-reason' name='other_exemption_comments[{$studentId}]' data-att-ot='{$studentId}' value='" . e($comment) . "' placeholder='Enter exemption reason' {$textDisabled}>";
    }

    /** Shared with AttendanceController::save, so the lock and its enforcement agree. */
    protected function exemptions(): OtExemptionResolver
    {
        return $this->exemptions ??= new OtExemptionResolver($this->course_pk, $this->timetable_pk);
    }

    /**
     * MDO duty overlapping the current class session. An MDO-duty OT is on duty
     * but still counted as attending, so the Attendance column shows Present.
     */
    protected function hasMdoDuty(int $studentId): bool
    {
        return $this->exemptions()->hasMdo($studentId);
    }

    /** Escort/Moderator duty overlapping the current class session — also attending. */
    protected function hasEscortDuty(int $studentId): bool
    {
        return $this->exemptions()->hasEscort($studentId);
    }


    protected function filename(): string
    {
        return 'StudentAttendanceList_' . date('YmdHis');
    }
}
