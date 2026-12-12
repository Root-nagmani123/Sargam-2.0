<?php

namespace Modules\Protocol\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Protocol\Entities\VehicleType;
use Yajra\DataTables\Facades\DataTables;

class VehicleTypesController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(VehicleType::query())
                ->editColumn('status', fn (VehicleType $type) => '<span class="badge ' . ($type->status ? 'bg-success' : 'bg-secondary') . '">' . ($type->status ? 'Active' : 'Inactive') . '</span>')
                ->addColumn('action', fn (VehicleType $type) => $this->actionButtons($type))
                ->rawColumns(['status', 'action'])
                ->addIndexColumn()
                ->make(true);
        }

        $pageData = [
            'columns' => [
                ['title' => 'Sr No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                ['title' => 'Type Name', 'data' => 'name'],
                ['title' => 'Status', 'data' => 'status', 'orderable' => false, 'searchable' => false],
                ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
            ],
        ];

        return view('protocol::admin.vehicles.types', compact('pageData'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('vehicle_types', 'name')],
            'status' => ['required', 'boolean'],
        ]);
        $validated['status'] = $request->boolean('status');

        VehicleType::create($validated);

        return redirect()->route('protocol.vehicle-types.index')->with('success', 'Vehicle type created successfully.');
    }

    public function update(Request $request, $id)
    {
        $type = VehicleType::findOrFail($id);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('vehicle_types', 'name')->ignore($type)],
            'status' => ['required', 'boolean'],
        ]);
        $validated['status'] = $request->boolean('status');

        $type->update($validated);

        return redirect()->route('protocol.vehicle-types.index')->with('success', 'Vehicle type updated successfully.');
    }

    private function actionButtons(VehicleType $type): string
    {
        $data = e(json_encode($type->only('id', 'name', 'status')));

        return '<div class="pr-act-group" role="group" aria-label="Row actions">'
            . '<button type="badge bg-secondary" class="pr-act pr-act--edit" data-vehicle-type="' . $data . '">'
            . '<span class="pr-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>'
            . '</button></div>';
    }
}
