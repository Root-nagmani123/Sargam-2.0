<?php

namespace Modules\Protocol\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Protocol\Entities\ProtocolAcademyFareMaster;
use Yajra\DataTables\Facades\DataTables;

class AcademyFareMasterController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ProtocolAcademyFareMaster::query())
                ->addColumn('action', fn (ProtocolAcademyFareMaster $fare) => $this->actionButtons($fare))
                ->rawColumns(['action'])
                ->addIndexColumn()
                ->make(true);
        }

        $pageData = [
            'columns' => [
                ['title' => 'Sr No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                ['title' => 'Place', 'data' => 'place'],
                ['title' => 'Distance', 'data' => 'distance'],
                ['title' => 'Total Fare', 'data' => 'one_way_price'],
                ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
            ],
        ];

        return view('protocol::admin.academy-fare-master.index', compact('pageData'));
    }

    public function store(Request $request)
    {
        ProtocolAcademyFareMaster::create($this->validatedData($request));

        return redirect()->route('protocol.academy-fare-master.index')->with('success', 'Academy fare saved successfully.');
    }

    public function update(Request $request, ProtocolAcademyFareMaster $academy_fare_master)
    {
        $academy_fare_master->update($this->validatedData($request, $academy_fare_master));

        return redirect()->route('protocol.academy-fare-master.index')->with('success', 'Academy fare updated successfully.');
    }

    public function destroy(ProtocolAcademyFareMaster $academy_fare_master)
    {
        $academy_fare_master->delete();

        return redirect()->route('protocol.academy-fare-master.index')->with('success', 'Academy fare deleted successfully.');
    }

    private function validatedData(Request $request, ?ProtocolAcademyFareMaster $fare = null): array
    {
        return $request->validate([
            'place' => ['required', 'string', 'max:150', $fare
                ? Rule::unique('protocol_academy_fare_masters', 'place')->ignore($fare->id)
                : Rule::unique('protocol_academy_fare_masters', 'place')],
            'distance' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'one_way_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ]);
    }

    private function actionButtons(ProtocolAcademyFareMaster $fare): string
    {
        $data = e(json_encode($fare->only('id', 'place', 'distance', 'one_way_price')));

        return '<div class="pr-act-group" role="group" aria-label="Row actions">
            <button type="button" class="pr-act pr-act--edit" data-academy-fare="'.$data.'"><span class="pr-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span><span class="pr-act__label">Edit</span></button>
            <button type="button" class="pr-act pr-act--del" data-academy-fare-delete="'.e(route('protocol.academy-fare-master.destroy', $fare)).'" data-place="'.e($fare->place).'"><span class="pr-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span><span class="pr-act__label">Delete</span></button>
        </div>';
    }
}
