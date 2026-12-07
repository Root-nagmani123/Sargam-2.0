<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\ECM\Http\Requests\EcmLimitRequest;
use Modules\ECM\Repositories\EcmLimitRepository;

class EcmLimitController extends Controller
{
    public function __construct(protected EcmLimitRepository $repository) {}

    public function index()
    {
        return view('ecm::ecm-limit.index', [
            'courseOptions' => $this->repository->activeCourseOptions(),
        ]);
    }

    /** Active groups of one course, for the Group dropdown. */
    public function groups(int $course): JsonResponse
    {
        return response()->json(['groups' => $this->repository->activeGroupOptions($course)]);
    }

    /** Active ECMs with the limits already saved for this group, as the form's HTML. */
    public function ecms(int $group)
    {
        $group = $this->repository->findActiveGroup($group);

        return view('ecm::ecm-limit.partials.limits-form', [
            'group' => $group,
            'ecms' => $this->repository->activeEcms(),
            'limits' => $this->repository->limitsFor($group),
        ]);
    }

    public function update(EcmLimitRequest $request, int $group): JsonResponse
    {
        $group = $this->repository->findActiveGroup($group);
        $this->repository->saveLimits($group, $request->validated()['limits']);

        return response()->json(['message' => "Limits saved for {$group->group_name}."]);
    }
}
