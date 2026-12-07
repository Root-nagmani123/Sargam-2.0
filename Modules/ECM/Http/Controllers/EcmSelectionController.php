<?php

namespace Modules\ECM\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\ECM\DataTables\EcmSelectionDataTable;
use Modules\ECM\Entities\EcmStudentSelection;
use Modules\ECM\Http\Requests\EcmSelectionChangeRequest;
use Modules\ECM\Services\EcmSelectionService;

/** Admin list of students' ECM selections, with Change ECM. */
class EcmSelectionController extends Controller
{
    public function __construct(protected EcmSelectionService $service) {}

    public function index(EcmSelectionDataTable $dataTable)
    {
        return $dataTable->render('ecm::ecm-selection.index');
    }

    /** ECMs with seats left in this student's group; their current seat counts as free. */
    public function options(EcmStudentSelection $selection): JsonResponse
    {
        return response()->json([
            'current' => $selection->ecm_master_id,
            'options' => $this->service->options($selection->group_map_pk, $selection->getKey()),
        ]);
    }

    public function update(EcmSelectionChangeRequest $request, EcmStudentSelection $selection): JsonResponse
    {
        try {
            $this->service->change($selection, (int) $request->validated()['ecm_master_id'], Auth::id());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['ecm_master_id' => [$e->getMessage()]]], 422);
        }

        return response()->json(['message' => 'ECM changed successfully.']);
    }
}
