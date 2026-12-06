<?php

namespace Modules\ECM\Http\Controllers;

use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Modules\ECM\Http\Requests\EcmChoiceRequest;
use Modules\ECM\Repositories\EcmSelectionRepository;
use Modules\ECM\Services\EcmSelectionService;

/**
 * A student chooses their ECM.
 *
 * Entry link (public):  /ecm/choose-ecm/{slug}?user_name={user_credentials.user_name}
 *   - {slug} is configured in ecm_choice_links and maps to a group type.
 *   - user_name logs the student in, then we redirect to /ecm/choose-ecm/{slug}
 *     (no user_name in the URL), which works off the logged-in session.
 */
class EcmChoiceController extends Controller
{
    public function __construct(
        protected EcmSelectionService $service,
        protected EcmSelectionRepository $repository,
    ) {}

    public function index(Request $request, string $slug)
    {
        $groupType = $this->resolveGroupType($slug);

        // Entry link: log the student in, then drop user_name from the URL.
        if ($request->has('user_name')) {
            $this->loginStudent($request, trim((string) $request->input('user_name')));

            return redirect()->route('ecm.choice.index', ['slug' => $slug]);
        }

        return view('ecm::ecm-choice.index', [
            'slug' => $slug,
            'groupType' => $groupType,
            'courses' => $this->service->coursesFor($this->studentPk(), (int) $groupType->pk),
        ]);
    }

    public function store(EcmChoiceRequest $request, string $slug)
    {
        $groupType = $this->resolveGroupType($slug);
        $studentPk = $this->studentPk();

        try {
            $this->service->choose(
                $studentPk,
                (int) $groupType->pk,
                (int) $request->validated()['course_master_pk'],
                (int) $request->validated()['ecm_master_id'],
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ecm.choice.index', ['slug' => $slug])->with('success', 'Your ECM has been saved.');
    }

    /** The active group type this link slug points to, or 404. */
    private function resolveGroupType(string $slug): object
    {
        $groupType = $this->repository->groupTypeBySlug($slug);
        abort_if($groupType === null, 404, 'This ECM link is invalid or no longer active.');

        return $groupType;
    }

    /** Logs in the student login that owns this user_name. */
    private function loginStudent(Request $request, string $userName): void
    {
        abort_if($userName === '', 400, 'A user name is required.');

        $user = User::where('user_name', $userName)->where('user_category', 'S')->first();
        abort_if($user === null, 404, 'No student login was found for this user name.');
        abort_if((int) $user->user_id === 0, 403, 'This login is not linked to a student record.');

        // Rotate the session id before login to prevent session fixation (CWE-384).
        $request->session()->regenerate();
        Auth::login($user);
        Session::put('user_roles', ['Student-OT']);
        DB::table('user_credentials')->where('pk', $user->pk)->update(['last_login' => now()]);
    }

    /** The student_master.pk of the logged-in user. */
    private function studentPk(): int
    {
        abort_unless(Auth::check(), 403, 'Please open your personal ECM link to continue.');

        $studentPk = (int) Auth::user()->user_id;
        abort_if($studentPk === 0, 403, 'Your login is not linked to a student record.');

        return $studentPk;
    }
}
