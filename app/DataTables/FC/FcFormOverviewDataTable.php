<?php

namespace App\DataTables\FC;

use App\Models\FC\FcForm;
use App\Services\FC\FcStepApplicabilityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class FcFormOverviewDataTable extends DataTable
{
    protected FcForm $form;
    public \Illuminate\Support\Collection $steps;
    protected string $trackerTable;
    protected string $userKey;
    public int $totalSteps;
    protected FcStepApplicabilityService $applicability;

    public function __construct(FcForm $form)
    {
        $this->form         = $form;
        $this->trackerTable = $form->trackerStorageTable();
        $this->userKey      = $form->user_identifier ?: 'user_id';
        $this->applicability = app(FcStepApplicabilityService::class);

        // Only steps with a whitelisted tracker_column are treated as progress columns.
        // Columns are listed explicitly (G1) — 'icon' on top of the shared set because the
        // summary cards in form-overview.blade render it.
        $this->steps = $form->activeSteps()
            ->whereNotNull('tracker_column')
            ->orderBy('step_number')
            ->get(FcStepApplicabilityService::stepColumns(['icon']))
            ->filter(fn ($s) => preg_match('/^[a-zA-Z0-9_]+$/', $s->tracker_column))
            ->values();

        $this->totalSteps = $this->steps->count();
    }

    // ── Base query ────────────────────────────────────────────────────
    public function query()
    {
        $t = $this->trackerTable;
        $u = $this->userKey;

        $stepsDoneExpr = $this->totalSteps > 0
            ? $this->steps
                ->map(fn ($s) => "CASE WHEN `{$t}`.`{$s->tracker_column}`=1 THEN 1 ELSE 0 END")
                ->implode(' + ')
            : '0';

        $query = DB::table($t);

        // Scope to this form only when the tracker table supports form_id
        if (Schema::hasColumn($t, 'form_id')) {
            $query->where("{$t}.form_id", $this->form->id);
        }

        fc_report_apply_tracker_user_resolution($query, $t, $t);
        fc_report_join_student_master_firsts($query, $t, $t);

        // No roster join is added here on purpose. A step that does not apply to a trainee
        // (e.g. Special Assistant without a ph_value) is detected with a correlated EXISTS
        // inside the expressions below, because fc_registration_master.user_id is not unique
        // and a LEFT JOIN on it could duplicate this row — see rosterHasPhValueSql().
        // `uc` and `frm`, which those expressions also name, are already joined above on a
        // primary key by fc_report_apply_tracker_user_resolution().

        // Denominator is per-row, not $totalSteps: a trainee the step does not apply to
        // could otherwise never reach "Complete", because nothing can set that column.
        $stepsApplicableExpr = $this->applicability
            ->applicableCountSql($this->steps, $this->trackerTable, $t);

        $query->leftJoin('service_master as svc', 's1.service_id', '=', 'svc.pk')
            ->leftJoin('state_masters as st', 's1.allotted_state_id', '=', 'st.id');

        // Secondary service/state lookups via fc_registration_master (frm) when available
        $hasFrm = Schema::hasTable('fc_registration_master');
        if ($hasFrm) {
            $query->leftJoin('service_master as svc_frm', DB::raw('CAST(frm.service_master_pk AS UNSIGNED)'), '=', 'svc_frm.pk')
                  ->leftJoin('state_masters as st_frm',   DB::raw('CAST(frm.state_master_pk   AS UNSIGNED)'), '=', 'st_frm.id');
        }

        $serviceExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(svc_frm.service_short_name),''), NULLIF(TRIM(svc_frm.service_name),''), NULLIF(TRIM(`{$t}`.service_code),''))"
            : "COALESCE(NULLIF(TRIM(svc.service_short_name),''), NULLIF(TRIM(svc.service_name),''), NULLIF(TRIM(`{$t}`.service_code),''))";

        $stateExpr = $hasFrm
            ? "COALESCE(NULLIF(TRIM(st.state_name),''), NULLIF(TRIM(st_frm.state_name),''))"
            : "NULLIF(TRIM(st.state_name),'')";

        $cadreExpr = "COALESCE(NULLIF(TRIM(s1.cadre),''), NULLIF(TRIM(`{$t}`.cadre),''))";

        $query->select([
                "{$t}.{$u}",
                "{$t}.status",
                DB::raw("NULLIF(TRIM(COALESCE(NULLIF(TRIM(s1.full_name),''), CONCAT(COALESCE(s1.first_name,''),' ',COALESCE(s1.last_name,'')))), '') as full_name"),
                's1.mobile_no',
                DB::raw("{$serviceExpr} as service_code"),
                DB::raw("{$cadreExpr} as cadre"),
                DB::raw("{$stateExpr} as allotted_state"),
                DB::raw("({$stepsDoneExpr}) as steps_done"),
                DB::raw("({$stepsApplicableExpr}) as steps_applicable"),
            ]);

        // route_user_id and login_username must be addSelect'd AFTER select() to avoid being replaced
        if ($u === 'user_id') {
            $query->addSelect([
                DB::raw(fc_report_route_user_id_sql($t, $t).' as route_user_id'),
                DB::raw(fc_report_login_username_sql($t, $t).' as login_username'),
            ]);
        } else {
            $query->addSelect([
                DB::raw('uc.pk as route_user_id'),
                DB::raw("`{$t}`.`{$u}` as login_username"),
            ]);
        }
        $query->addSelect(DB::raw(fc_report_ot_code_sql(fc_report_login_username_sql($t, $t)).' as ot_code'));

        // Add one boolean column per trackable step, plus a waived flag for the steps that
        // can be gated off, so the cell can render "—" instead of a misleading empty circle.
        foreach ($this->steps as $step) {
            $col = $step->tracker_column;
            $query->addSelect("{$t}.{$col}");

            $waivedSql = $this->applicability->stepWaivedSql($step, $this->steps, $this->trackerTable, $t);
            if ($waivedSql !== '0') {
                $query->addSelect(DB::raw("({$waivedSql}) as `waived_{$col}`"));
            }
        }

        return $query;
    }

    // ── DataTable transformation + raw HTML rendering ─────────────────
    public function dataTable($query)
    {
        $userKey    = $this->userKey;
        $totalSteps = $this->totalSteps;
        $t          = $this->trackerTable;

        $dt = datatables()
            ->query($query)
            ->addIndexColumn();

        // Login name (OT / user_name), not roster pk stored in user_id
        $dt->editColumn($userKey, fn ($row) =>
            '<code style="font-size:11px">' . e($row->login_username ?? '—') . '</code>'
        );

        // Full name fallback
        $dt->editColumn('full_name', fn ($row) =>
            e($row->full_name ?? '—')
        );

        // Service badge
        $dt->editColumn('service_code', fn ($row) =>
            $row->service_code
                ? '<span class="badge bg-primary-subtle text-primary" style="font-size:10px;">' . e($row->service_code) . '</span>'
                : '—'
        );

        // Tick / cross per step — a step that does not apply to the trainee shows "—",
        // not an empty circle, which read as "still pending".
        foreach ($this->steps as $step) {
            $col = $step->tracker_column;
            $dt->editColumn($col, function ($row) use ($col) {
                if ($row->{$col} ?? false) {
                    return '<i class="bi bi-check-circle-fill text-success" style="font-size:13px;"></i>';
                }
                if ((int) ($row->{'waived_'.$col} ?? 0) === 1) {
                    return '<span class="text-muted" style="font-size:13px;" title="Not applicable for this trainee">—</span>';
                }

                return '<i class="bi bi-circle text-secondary" style="font-size:13px;opacity:.4;"></i>';
            });
        }

        // Progress bar — denominator is the row's own applicable step count, so a trainee
        // a step does not apply to can actually reach 100%.
        $dt->addColumn('progress_bar', function ($row) use ($totalSteps) {
            if ($totalSteps < 1) {
                return '—';
            }
            $done      = (int) ($row->steps_done ?? 0);
            $applicable = max(0, (int) ($row->steps_applicable ?? $totalSteps));
            $pct       = $applicable > 0 ? round(($done / $applicable) * 100) : 0;

            return '<div class="progress mx-auto" style="height:6px;width:60px;">'
                . '<div class="progress-bar bg-success" style="width:' . $pct . '%"></div>'
                . '</div>'
                . '<span style="font-size:10px;color:#666;">' . $done . '/' . $applicable . '</span>';
        });

        // Status badge
        $dt->editColumn('status', function ($row) use ($totalSteps) {
            if ($row->status === 'SUBMITTED') {
                return '<span class="badge bg-success" style="font-size:10px;">Submitted</span>';
            }
            $applicable = max(0, (int) ($row->steps_applicable ?? $totalSteps));
            if ($totalSteps > 0 && $applicable > 0 && (int) ($row->steps_done ?? 0) >= $applicable) {
                return '<span class="badge bg-success" style="font-size:10px;">Complete</span>';
            }

            return '<span class="badge bg-warning text-dark" style="font-size:10px;">Incomplete</span>';
        });

        // Action button
        $dt->addColumn('action', function ($row) use ($userKey) {
            $routeId = $row->route_user_id ?? $row->{$userKey} ?? null;
            if (! $routeId) {
                return '—';
            }
            $url = route('admin.reports.student', $routeId);
            return '<a href="' . e($url) . '" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" title="View Profile">'
                . '<i class="bi bi-eye"></i></a>';
        });

        // Declare all HTML columns
        $rawCols = [$userKey, 'full_name', 'service_code', 'progress_bar', 'status', 'action'];
        foreach ($this->steps as $step) {
            $rawCols[] = $step->tracker_column;
        }
        $dt->rawColumns($rawCols);

        // Sortable order hints for joined columns
        $dt->orderColumn('full_name', 's1.full_name $1');
        $dt->orderColumn('service_code', 'svc.service_short_name $1');
        $dt->orderColumn('allotted_state', 'st.state_name $1');

        // Custom server-side filtering — mirrors the controller's fcApplyFormOverviewFilters
        // so COMPLETE / INCOMPLETE are derived from the step columns (not a raw status match).
        $steps = $this->steps;
        $applicability = $this->applicability;
        $trackerTable = $this->trackerTable;
        $dt->filter(function ($q) use ($t, $userKey, $steps, $applicability, $trackerTable) {
            $req    = request();
            $hasFrm = Schema::hasTable('fc_registration_master');

            if ($req->filled('f_status')) {
                // COMPLETE / INCOMPLETE ignore steps that do not apply to the row —
                // matching the badge, so the card counts and the filtered list agree.
                if ($req->f_status === 'COMPLETE') {
                    $applicability->whereComplete($q, $steps, $trackerTable, $t);
                } elseif ($req->f_status === 'INCOMPLETE') {
                    $applicability->whereIncomplete($q, $steps, $trackerTable, $t);
                } else {
                    $q->where("{$t}.status", $req->f_status);
                }
            }

            if ($req->filled('f_service_id')) {
                $sid = $req->f_service_id;
                $q->where(function ($sub) use ($sid, $hasFrm) {
                    $sub->where('s1.service_id', $sid);
                    if ($hasFrm) {
                        $sub->orWhere('frm.service_master_pk', $sid);
                    }
                });
            }

            // Accept the custom filter-row box (f_search) and the DataTables built-in
            // search box (search[value]).
            $search = trim((string) ($req->input('f_search') ?: $req->input('search.value') ?: ''));
            if ($search !== '') {
                $term = '%' . $search . '%';
                $q->where(function ($sub) use ($term, $t, $userKey, $hasFrm) {
                    $sub->where('s1.full_name', 'like', $term)
                        ->orWhere('s1.first_name', 'like', $term)
                        ->orWhere('s1.last_name', 'like', $term)
                        ->orWhere('s1.mobile_no', 'like', $term)
                        ->orWhere('uc.user_name', 'like', $term)
                        ->orWhere("{$t}.{$userKey}", 'like', $term)
                        ->orWhereRaw(fc_report_ot_code_sql(fc_report_login_username_sql($t, $t)).' LIKE ?', [$term]);
                    if ($hasFrm) {
                        $sub->orWhere('frm.user_id', 'like', $term)
                            ->orWhere('uc_frm.user_name', 'like', $term);
                    }
                });
            }
        }, false);

        return $dt;
    }

    // ── HTML builder (column definitions + AJAX config) ───────────────
    public function html(): HtmlBuilder
    {
        $ajaxData = "function(d) {
            d.f_status     = document.getElementById('f_status')?.value     || '';
            d.f_service_id = document.getElementById('f_service_id')?.value || '';
            d.f_search     = document.getElementById('f_search')?.value     || '';
        }";

        return $this->builder()
            ->setTableId('fcFormOverviewTable')
            ->addTableClass('table table-hover table-sm mb-0')
            ->columns($this->getColumns())
            ->ajax([
                'url'  => route('admin.reports.form', $this->form),
                'type' => 'GET',
                'data' => $ajaxData,
            ])
            ->parameters([
                'responsive'   => false,
                'autoWidth'    => false,
                'scrollX'      => true,
                'ordering'     => true,
                'searching'    => false,   // We use our own filter form
                'lengthChange' => true,
                'pageLength'   => 25,
                'order'        => [[3, 'asc']], // full_name default
                'lengthMenu'   => [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
                'processing'   => true,
                'serverSide'   => true,
                'dom'          => '<"row mb-2"<"col-sm-6"l><"col-sm-6 text-end"i>>rt<"row mt-2"<"col-sm-12"p>>',
            ]);
    }

    // ── Column definitions ────────────────────────────────────────────
    public function getColumns(): array
    {
        $cols = [
            Column::computed('DT_RowIndex')
                ->title('#')
                ->addClass('text-center')
                ->orderable(false)
                ->searchable(false)
                ->width('40px'),

            Column::make($this->userKey)
                ->title('Username'),

            Column::make('ot_code')
                ->title('OT Code')
                ->orderable(false),

            Column::make('full_name')
                ->title('Full Name'),

            Column::make('service_code')
                ->title('Service')
                ->searchable(false),

            Column::make('cadre')
                ->title('Cadre')
                ->searchable(false),

            Column::make('allotted_state')
                ->title('State')
                ->searchable(false),

            Column::make('mobile_no')
                ->title('Mobile'),
        ];

        // One column per trackable step
        foreach ($this->steps as $step) {
            $cols[] = Column::make($step->tracker_column)
                ->title(Str::limit($step->step_name, 12))
                ->addClass('text-center')
                ->searchable(false);
        }

        $cols[] = Column::computed('progress_bar')
            ->title('Progress')
            ->addClass('text-center')
            ->orderable(false)
            ->searchable(false)
            ->width('80px');

        $cols[] = Column::make('status')
            ->title('Status')
            ->addClass('text-center')
            ->searchable(false);

        $cols[] = Column::computed('action')
            ->title('')
            ->orderable(false)
            ->searchable(false)
            ->width('48px');

        return $cols;
    }
}
