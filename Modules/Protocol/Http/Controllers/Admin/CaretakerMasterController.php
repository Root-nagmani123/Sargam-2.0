<?php

namespace Modules\Protocol\Http\Controllers\Admin;

use App\Models\BuildingMaster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Protocol\Entities\ProtocolCaretakerMaster;
use Modules\Protocol\Services\CaretakerMasterService;

class CaretakerMasterController extends Controller
{
    public function __construct(private CaretakerMasterService $service) {}

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return $this->service->getDatatable($request);
        }

        $pageData = $this->service->pageData();

        return view('protocol::admin.caretakers-master.index', compact('pageData'));
    }

    public function create(): View
    {
        return view('protocol::admin.caretakers-master.create', [
            'caretaker' => new ProtocolCaretakerMaster,
            'guestHouses' => $this->guestHouses(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ProtocolCaretakerMaster::create($this->validatedData($request));

        return redirect()
            ->route('protocol.caretaker-master.index')
            ->with('success', 'Caretaker saved successfully.');
    }

    public function edit(ProtocolCaretakerMaster $caretaker_master): View
    {
        return view('protocol::admin.caretakers-master.edit', [
            'caretaker' => $caretaker_master,
            'guestHouses' => $this->guestHouses(),
        ]);
    }

    public function update(Request $request, ProtocolCaretakerMaster $caretaker_master): RedirectResponse
    {
        $caretaker_master->update($this->validatedData($request));

        return redirect()
            ->route('protocol.caretaker-master.index')
            ->with('success', 'Caretaker updated successfully.');
    }

    public function destroy(ProtocolCaretakerMaster $caretaker_master): RedirectResponse
    {
        $caretaker_master->delete();

        return redirect()
            ->route('protocol.caretaker-master.index')
            ->with('success', 'Caretaker deleted successfully.');
    }

    private function validatedData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'max:30'],
            'guest_house_id' => [
                'nullable',
                'integer',
                Rule::exists('building_master', 'pk')->where('active_inactive', 1),
            ],
        ]);
    }

    private function guestHouses()
    {
        return BuildingMaster::query()
            ->where('active_inactive', 1)
            ->orderBy('building_name')
            ->pluck('building_name', 'pk');
    }
}
