<?php

namespace Modules\ECM\DataTables;

use Illuminate\Database\Eloquent\Builder;
use Modules\ECM\Entities\EcmChoiceLink;
use Modules\ECM\Repositories\EcmChoiceLinkRepository;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class EcmChoiceLinkDataTable extends DataTable
{
    public function __construct(protected EcmChoiceLinkRepository $repository)
    {
        parent::__construct();
    }

    public function dataTable(Builder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('icon_preview', function (EcmChoiceLink $row) {
                $src = $row->iconUrl() ?? asset('images/dashboard/drive/ecm-trophy.svg');

                return '<span class="d-inline-flex align-items-center justify-content-center rounded-2" '
                    . 'style="width:40px;height:40px;background:#0f6b63;">'
                    . '<img src="' . e($src) . '" alt="" width="24" height="24" style="object-fit:contain;"></span>';
            })
            ->editColumn('name', fn (EcmChoiceLink $row) => $row->name
                ? '<span class="fw-semibold">' . e($row->name) . '</span>'
                : '<span class="text-muted fst-italic">Not named</span>')
            ->filterColumn('name', fn ($q, $kw) => $q->where('ecm_choice_links.name', 'like', "%{$kw}%"))
            ->orderColumn('name', 'ecm_choice_links.name $1')
            ->editColumn('slug', fn (EcmChoiceLink $row) => '<a href="' . e($row->choiceUrl()) . '" target="_blank" rel="noopener">'
                . e($row->slug) . ' <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i></a>')
            ->addColumn('banner', fn (EcmChoiceLink $row) => '<div class="small">'
                . '<span class="badge bg-success-subtle text-success-emphasis border mb-1">' . e($row->alert_title ?: EcmChoiceLink::DEFAULT_ALERT_TITLE) . '</span>'
                . '<div class="fw-semibold">' . e($row->title ?: EcmChoiceLink::DEFAULT_TITLE) . '</div>'
                . '<div class="text-muted">' . e($row->subtitle ?: EcmChoiceLink::DEFAULT_SUBTITLE) . '</div></div>')
            ->addColumn('rules', fn (EcmChoiceLink $row) => '<div class="d-flex flex-column gap-1 small text-nowrap">'
                . '<span>Can Update: <strong>' . e(EcmChoiceLink::CAN_UPDATE_OPTIONS[(int) $row->can_update]) . '</strong></span>'
                . '<span>Can Select: <strong>' . e(EcmChoiceLink::MODES[$row->selection_mode] ?? ucfirst((string) $row->selection_mode)) . '</strong></span>'
                . '<span>Previously Chosen: <strong>' . e(EcmChoiceLink::ALLOW_REPEAT_OPTIONS[(int) $row->allow_repeat] ?? 'Enable') . '</strong></span>'
                . '</div>')
            ->editColumn('course_name', fn (EcmChoiceLink $row) => e($row->course_name ?? 'All active courses'))
            ->editColumn('type_name', fn (EcmChoiceLink $row) => e($row->type_name ?? '—'))
            ->filterColumn('slug', fn ($q, $kw) => $q->where('ecm_choice_links.slug', 'like', "%{$kw}%"))
            ->filterColumn('banner', fn ($q, $kw) => $q->where(fn ($w) => $w
                ->where('ecm_choice_links.title', 'like', "%{$kw}%")
                ->orWhere('ecm_choice_links.subtitle', 'like', "%{$kw}%")
                ->orWhere('ecm_choice_links.alert_title', 'like', "%{$kw}%")))
            ->filterColumn('course_name', fn ($q, $kw) => $q->where('c.course_name', 'like', "%{$kw}%"))
            ->filterColumn('type_name', fn ($q, $kw) => $q->where('t.type_name', 'like', "%{$kw}%"))
            ->orderColumn('slug', 'ecm_choice_links.slug $1')
            ->orderColumn('course_name', 'c.course_name $1')
            ->orderColumn('type_name', 't.type_name $1')
            ->addColumn('status_badge', fn (EcmChoiceLink $row) => view('ecm::partials.status-badge', ['record' => $row])->render())
            ->orderColumn('status_badge', 'ecm_choice_links.status $1')
            ->addColumn('actions', fn (EcmChoiceLink $row) => view('ecm::ecm-choice-link.partials.edit-button', [
                'record' => $row,
                'url'    => route('ecm.choice-link.update', $row),
            ])->render())
            ->rawColumns(['icon_preview', 'name', 'slug', 'banner', 'rules', 'status_badge', 'actions']);
    }

    public function query(): Builder
    {
        return $this->repository->listQuery()
            ->when(empty(request('order')), fn (Builder $q) => $q->latest('ecm_choice_links.id'));
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('ecm-choice-link-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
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
            Column::computed('icon_preview')->title('Icon')->width('4rem'),
            Column::make('name')->title('Name'),
            Column::make('slug')->title('Slug (Link)'),
            Column::computed('banner')->title('Alert Title / Title / Subtitle')->searchable(true),
            Column::make('course_name')->title('Course'),
            Column::make('type_name')->title('Group Type'),
            Column::computed('rules')->title('Choice Rules')->searchable(false),
            Column::computed('status_badge')->title('Status')->orderable(true)->addClass('text-nowrap')->width('8rem'),
            Column::computed('actions')->title('Action')->addClass('text-nowrap')->width('8rem'),
        ];
    }
}
