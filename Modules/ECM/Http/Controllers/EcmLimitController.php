<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ECM\Http\Requests\EcmLimitRequest;
use Modules\ECM\Repositories\EcmLimitRepository;

/**
 * Manage ECM Limit: Course + Group Type -> one or more of the course's active groups
 * of that type, then one limit per
 * ECM of that type, saved to every selected group. Empty = unlimited.
 */
class EcmLimitController extends Controller
{
    public function __construct(protected EcmLimitRepository $repository) {}

    public function index()
    {
        return view('ecm::ecm-limit.index', [
            'courseOptions' => $this->repository->activeCourseOptions(),
            'groupTypeOptions' => $this->repository->groupTypeOptions(),
        ]);
    }

    /** Active groups of one course and group type, for the Group(s) picker. */
    public function groups(Request $request): JsonResponse
    {
        $coursePk = (int) $request->query('course');
        $groupTypePk = (int) $request->query('group_type');

        return response()->json([
            'groups' => $coursePk && $groupTypePk
                ? $this->repository->activeGroupOptions($coursePk, $groupTypePk)
                : [],
        ]);
    }

    /**
     * The limits form for the selected groups: ECMs of their group type, each with the
     * limit the groups share, or marked "mixed" when the groups' saved limits differ.
     */
    public function ecms(Request $request)
    {
        $groupPks = collect((array) $request->query('groups'))
            ->map(fn ($pk) => (int) $pk)->filter()->unique()->values()->all();

        $groups = $this->repository->findActiveGroups($groupPks);
        abort_if($groupPks === [] || $groups->count() !== count($groupPks), 404, 'One or more groups are no longer active.');

        $types = $groups->pluck('type_name')->map(fn ($t) => (int) $t)->unique();
        abort_if($types->count() !== 1, 422, 'All selected groups must be of the same group type.');

        $saved = $this->repository->limitsFor($groupPks);
        $ecms = $this->repository->activeEcms($types->first())->map(function ($ecm) use ($saved, $groupPks) {
            // One value per group; null = no limit row (unlimited)
            $values = collect($groupPks)->map(fn ($pk) => $saved[$ecm->id][$pk] ?? null)->unique();

            return (object) [
                'id' => $ecm->id,
                'ecm_name' => $ecm->ecm_name,
                'mixed' => $values->count() > 1,
                'value' => $values->count() === 1 ? $values->first() : null,
            ];
        });

        return view('ecm::ecm-limit.partials.limits-form', [
            'groups' => $groups,
            'ecms' => $ecms,
        ]);
    }

    public function update(EcmLimitRequest $request): JsonResponse
    {
        $groups = $request->groups();
        $this->repository->saveLimits(
            $groups,
            $request->validated()['limits'] ?? [],
            (int) $request->validated()['course_master_pk'],
        );

        $names = $groups->count() <= 3
            ? $groups->map(fn ($g) => $g->group_name . ($g->courseGroup ? " ({$g->courseGroup->course_name})" : ''))->implode(', ')
            : $groups->count() . ' groups';

        return response()->json(['message' => "Limits saved for {$names}."]);
    }
}
