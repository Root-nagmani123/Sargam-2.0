<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Modules\ECM\Http\Requests\EcmCourseRequest;
use Modules\ECM\Repositories\EcmCourseRepository;

/**
 * Admin: pick the courses the ECM module works with. Only those appear in the
 * module's course dropdowns (choice links, limits, selections).
 */
class EcmCourseController extends Controller
{
    public function __construct(protected EcmCourseRepository $repository) {}

    public function index()
    {
        return view('ecm::ecm-course.index', [
            'courses' => $this->repository->allActive(),
            'selected' => $this->repository->selectedIds(),
        ]);
    }

    public function update(EcmCourseRequest $request): RedirectResponse
    {
        $this->repository->save($request->validated()['courses'] ?? []);

        return redirect()->route('ecm.course.index')->with('success', 'Courses saved successfully.');
    }
}
