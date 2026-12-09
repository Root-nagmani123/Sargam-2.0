<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ECM\DataTables\EcmChoiceLinkDataTable;
use Modules\ECM\Entities\EcmChoiceLink;
use Modules\ECM\Http\Requests\EcmChoiceLinkRequest;
use Modules\ECM\Repositories\EcmChoiceLinkRepository;

/**
 * Admin: manage ecm_choice_links — the slug (the OT link), its group type and
 * course, and what the OT dashboard's ECM slide shows (alert title, title, subtitle, icon).
 *
 * A slug is unique (case ignored): EcmChoiceLinkRequest rejects a taken one, the
 * unique index catches two saves racing past that check, and slugCheck() lets the
 * form warn while the slug is typed.
 */
class EcmChoiceLinkController extends Controller
{
    public function __construct(protected EcmChoiceLinkRepository $repository) {}

    public function index(EcmChoiceLinkDataTable $dataTable)
    {
        return $dataTable->render('ecm::ecm-choice-link.index', [
            'statuses'   => EcmChoiceLink::STATUSES,
            'groupTypes' => $this->repository->groupTypeOptions(),
            'courses'    => $this->repository->courseOptions(),
        ]);
    }

    public function store(EcmChoiceLinkRequest $request): JsonResponse
    {
        try {
            $this->repository->create($request->linkData(), $request->file('icon'));
        } catch (QueryException $e) {
            return $this->duplicateSlugResponse($e);
        }

        return response()->json(['message' => 'Choice link added successfully.']);
    }

    public function update(EcmChoiceLinkRequest $request, EcmChoiceLink $choiceLink): JsonResponse
    {
        try {
            $this->repository->update(
                $choiceLink,
                $request->linkData(),
                $request->file('icon'),
                $request->boolean('remove_icon'),
            );
        } catch (QueryException $e) {
            return $this->duplicateSlugResponse($e);
        }

        return response()->json(['message' => 'Choice link updated successfully.']);
    }

    /** ?slug=&ignore= (the link being edited) → whether the slug is free. */
    public function slugCheck(Request $request): JsonResponse
    {
        $slug = trim((string) $request->query('slug', ''));

        return response()->json([
            'available' => $slug !== '' && ! $this->repository->slugTaken($slug, (int) $request->query('ignore', 0) ?: null),
        ]);
    }

    /** The unique slug index caught a save that raced past validation: answer as validation does. */
    private function duplicateSlugResponse(QueryException $e): JsonResponse
    {
        if (($e->errorInfo[1] ?? null) !== 1062) {
            throw $e;
        }

        return response()->json([
            'message' => 'This slug already exists.',
            'errors' => ['slug' => ['This slug already exists.']],
        ], 422);
    }
}
