<?php

namespace Modules\Protocol\Services;

use Illuminate\Http\Request;
use Modules\Protocol\Entities\ProtocolCaretakerMaster;
use Yajra\DataTables\Facades\DataTables;

class CaretakerMasterService
{
    public function pageData(): array
    {
        return [
            'columns' => [
                ['title' => 'Sr No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                ['title' => 'Name', 'data' => 'name'],
                ['title' => 'Mobile', 'data' => 'mobile'],
                ['title' => 'Guest House', 'data' => 'guest_house', 'orderable' => false, 'searchable' => false],
                ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
            ],
        ];
    }

    public function getDatatable(Request $request)
    {
        return DataTables::of(ProtocolCaretakerMaster::query()->with('guestHouse'))
            ->addColumn('guest_house', fn ($caretaker) => $caretaker->guestHouse?->building_name ?? '—')
            ->addColumn('action', fn ($caretaker) => $this->actionButtons($caretaker))
            ->rawColumns(['action'])
            ->addIndexColumn()
            ->make(true);
    }

    private function actionButtons(ProtocolCaretakerMaster $caretaker): string
    {
        $editUrl = route('protocol.caretaker-master.edit', $caretaker);
        $deleteUrl = route('protocol.caretaker-master.destroy', $caretaker);

        return '
            <div class="pr-act-group" role="group" aria-label="Row actions">
                <a href="'.$editUrl.'" class="pr-act pr-act--edit">
                    <span class="pr-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                    <span class="pr-act__label">Edit</span>
                </a>
                <form action="'.$deleteUrl.'" method="POST" class="pr-delete-form"
                    onsubmit="return confirm(\'Are you sure you want to delete this caretaker?\');">
                    '.csrf_field().'
                    '.method_field('DELETE').'
                    <button type="submit" class="pr-act pr-act--del">
                        <span class="pr-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                        <span class="pr-act__label">Delete</span>
                    </button>
                </form>
            </div>';
    }
}
