<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\ECM\DataTables\EcmMasterDataTable;
use Modules\ECM\Entities\EcmMaster;
use Modules\ECM\Http\Requests\EcmMasterRequest;
use Modules\ECM\Repositories\EcmMasterRepository;

class EcmMasterController extends Controller
{
    public function __construct(protected EcmMasterRepository $repository) {}

    public function index(EcmMasterDataTable $dataTable)
    {
        return $dataTable->render('ecm::ecm-master.index', [
            'statuses' => EcmMaster::STATUSES,
            'groupTypes' => $this->repository->groupTypeOptions(),
        ]);
    }

    public function store(EcmMasterRequest $request): JsonResponse
    {
        $this->repository->create($request->validated());

        return response()->json(['message' => 'Activity added successfully.']);
    }

    public function update(EcmMasterRequest $request, EcmMaster $ecmMaster): JsonResponse
    {
        $this->repository->update($ecmMaster, $request->validated());

        return response()->json(['message' => 'Activity updated successfully.']);
    }
}
