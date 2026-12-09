<?php

namespace Modules\ECM\DataTables;

use Illuminate\Database\Query\Builder;
use Modules\ECM\Entities\EcmChoiceLink;
use Modules\ECM\Repositories\EcmSelectionRepository;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\QueryDataTable;
use Yajra\DataTables\Services\DataTable;

/**
 * Students' activity selections, one row per student + course (a multiple-choice
 * link gives several activities per course). The query groups rows, so sorting
 * uses the aggregated expressions and searching runs on the joined columns.
 */
class EcmSelectionDataTable extends DataTable
{
    private const NAME_SQL = EcmSelectionRepository::STUDENT_NAME_SQL;

    public function __construct(protected EcmSelectionRepository $repository)
    {
        parent::__construct();
    }

    public function dataTable(Builder $query): QueryDataTable
    {
        return (new QueryDataTable($query))
            ->addIndexColumn()
            ->filterColumn('student_name', fn ($q, $kw) => $q->whereRaw(self::NAME_SQL . ' LIKE ?', ["%{$kw}%"]))
            ->filterColumn('ot_code', fn ($q, $kw) => $q->where('st.generated_OT_code', 'like', "%{$kw}%"))
            ->filterColumn('email', fn ($q, $kw) => $q->where('st.email', 'like', "%{$kw}%"))
            ->filterColumn('contact_no', fn ($q, $kw) => $q->where('st.contact_no', 'like', "%{$kw}%"))
            ->filterColumn('course_name', fn ($q, $kw) => $q->where('c.course_name', 'like', "%{$kw}%"))
            ->filterColumn('group_name', fn ($q, $kw) => $q->where('g.group_name', 'like', "%{$kw}%"))
            // A student + course matches when any of its activities does.
            ->filterColumn('ecm_names', fn ($q, $kw) => $q->whereExists(fn ($x) => $x->selectRaw('1')
                ->from('ecm_student_selections as s2')
                ->join('ecm_masters as e2', 'e2.id', '=', 's2.ecm_master_id')
                ->whereColumn('s2.student_master_pk', 'sel.student_master_pk')
                ->whereColumn('s2.course_master_pk', 'sel.course_master_pk')
                ->whereRaw('s2.choice_link_id <=> sel.choice_link_id')
                ->where('e2.ecm_name', 'like', "%{$kw}%")))
            ->orderColumn('student_name', 'MAX(' . self::NAME_SQL . ') $1')
            ->orderColumn('ot_code', 'MAX(st.generated_OT_code) $1')
            ->orderColumn('link_name', 'MAX(' . EcmSelectionRepository::LINK_NAME_SQL . ') $1')
            ->orderColumn('email', 'MAX(st.email) $1')
            ->orderColumn('contact_no', 'MAX(st.contact_no) $1')
            ->orderColumn('course_name', 'MAX(c.course_name) $1')
            ->orderColumn('group_name', 'MAX(g.group_name) $1')
            ->orderColumn('ecm_names', 'GROUP_CONCAT(e.ecm_name ORDER BY e.ecm_name) $1')
            ->orderColumn('updated_at', 'MAX(sel.updated_at) $1')
            ->editColumn('student_name', fn ($row) => e($row->student_name ?: '—'))
            ->editColumn('ot_code', fn ($row) => e($row->ot_code ?: '—'))
            ->editColumn('link_name', fn ($row) => e($row->link_name ?: '—'))
            ->editColumn('email', fn ($row) => e($row->email ?: '—'))
            ->editColumn('contact_no', fn ($row) => e($row->contact_no ?: '—'))
            ->editColumn('group_name', fn ($row) => e($row->group_name ?: '—'))
            ->editColumn('ecm_names', function ($row) {
                $chips = collect(explode('||', (string) $row->ecm_names))->filter()
                    ->map(fn ($name) => '<span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle fw-medium">' . e($name) . '</span>')
                    ->implode(' ');

                return '<div class="d-flex flex-wrap gap-1">' . $chips . '</div>';
            })
            ->addColumn('mode', function ($row) {
                $mode = $row->selection_mode ?: ((int) $row->ecm_count > 1 ? EcmChoiceLink::MODE_MULTIPLE : EcmChoiceLink::MODE_SINGLE);

                return '<span class="badge bg-light text-dark border">' . e(EcmChoiceLink::MODES[$mode] ?? ucfirst($mode)) . '</span>';
            })
            ->editColumn('updated_at', fn ($row) => $row->updated_at ? date('d-m-Y h:i A', strtotime($row->updated_at)) : '—')
            ->addColumn('actions', fn ($row) => view('ecm::ecm-selection.partials.change-button', ['row' => $row])->render())
            ->rawColumns(['ecm_names', 'mode', 'actions']);
    }

    public function query(): Builder
    {
        return $this->repository->listQuery(EcmSelectionRepository::filtersFrom(request()->all()))
            ->when(empty(request('order')), fn (Builder $q) => $q->orderByRaw('MAX(sel.updated_at) DESC'));
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('ecm-selection-table')
            ->columns($this->getColumns())
            // The filter dropdowns above the grid travel with every request.
            ->minifiedAjax('', 'data.group_type = $("#ecmFilterGroupType").val();'
                . ' data.course = $("#ecmFilterCourse").val();'
                . ' data.choice_link = $("#ecmFilterLink").val();')
            ->pageLength(10)
            ->parameters([
                'sargamServerOrder' => true,
                'order' => [],
            ]);
    }

    protected function getColumns(): array
    {
        return [
            Column::computed('DT_RowIndex')->title('S. No.')->addClass('text-nowrap')->width('5.5rem'),
            Column::make('student_name')->title('Name'),
            Column::make('ot_code')->title('OT Code'),
            Column::make('email')->title('Email'),
            Column::make('contact_no')->title('Contact No.'),
            Column::make('course_name')->title('Course'),
            Column::make('group_name')->title('Group'),
            Column::make('ecm_names')->title('Activities'),
            Column::make('link_name')->title('Choice Link')->searchable(false),
            Column::computed('mode')->title('Can Select')->addClass('text-nowrap'),
            Column::make('updated_at')->title('Last Updated')->searchable(false)->addClass('text-nowrap'),
            Column::computed('actions')->title('Action')->addClass('text-nowrap'),
        ];
    }
}
