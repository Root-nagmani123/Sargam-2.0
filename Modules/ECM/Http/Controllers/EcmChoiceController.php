<?php

namespace Modules\ECM\Http\Controllers;

use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Modules\ECM\Entities\EcmChoiceLink;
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
        $link = $this->resolveLink($slug);

        // Entry link: log the student in, then drop user_name from the URL.
        if ($request->has('user_name')) {
            $this->loginStudent($request, trim((string) $request->input('user_name')));

            return redirect()->route('ecm.choice.index', ['slug' => $slug]);
        }

        return view('ecm::ecm-choice.index', [
            'slug' => $slug,
            'groupType' => $link,
            // An inactive link (or group type) closes the drive: choices are shown read-only.
            'isOpen' => $link->is_open,
            'canUpdate' => $link->is_open && (bool) $link->can_update,
            'multiple' => $link->selection_mode === EcmChoiceLink::MODE_MULTIPLE,
            'title' => $link->title ?: EcmChoiceLink::DEFAULT_TITLE,
            'subtitle' => $link->subtitle,
            'iconUrl' => EcmChoiceLink::iconUrlFor($link->icon),
            'courses' => $this->coursesForLink($link),
        ]);
    }

    public function store(EcmChoiceRequest $request, string $slug)
    {
        $groupType = $this->resolveLink($slug);
        $studentPk = $this->studentPk();

        if (! $groupType->is_open) {
            return redirect()->route('ecm.choice.index', ['slug' => $slug])
                ->with('error', 'This activity drive is closed. Your choice was not saved.');
        }

        // A link set to one course accepts choices for that course only.
        if ($groupType->course_pk && (int) $groupType->course_pk !== (int) $request->validated()['course_master_pk']) {
            return back()->with('error', 'This activity link is not open for that course.');
        }

        try {
            $this->service->save(
                $studentPk,
                $groupType,
                (int) $request->validated()['course_master_pk'],
                $request->validated()['ecm_master_ids'],
                Auth::id(),
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ecm.choice.index', ['slug' => $slug])->with('success', 'Your activity choice has been saved.');
    }

    /**
     * The student's courses for this link's group type, narrowed to the link's course if it has one.
     * When the drive is closed, no options are worked out (nothing can be chosen).
     */
    private function coursesForLink(object $link)
    {
        $courses = $this->service->coursesFor(
            $this->studentPk(),
            (int) $link->pk,
            (int) $link->id,
            $link->is_open && (bool) $link->can_update,
            (bool) $link->allow_repeat,
        );

        if (! $link->is_open) {
            $courses = $courses->map(fn (array $c) => ['options' => []] + $c);
        }

        return $link->course_pk
            ? $courses->where('course_pk', (int) $link->course_pk)->values()
            : $courses;
    }

    /** The choice link for this slug, open or closed; 404 when the slug is unknown. */
    private function resolveLink(string $slug): object
    {
        $link = $this->repository->linkBySlug($slug);
        abort_if($link === null, 404, 'This activity link is invalid.');

        return $link;
    }

    /** Logs in the student login that owns this user_name. */
    private function loginStudent(Request $request, string $userName): void
    {
        abort_if($userName === '', 400, 'A user name is required.');

        $user = User::where('user_name', $userName)->where('user_category', 'S')->first();
        abort_if($user === null, 404, 'No OT login was found for this user name.');
        abort_if((int) $user->user_id === 0, 403, 'This login is not linked to an OT record.');

        // Rotate the session id before login to prevent session fixation (CWE-384).
        $request->session()->regenerate();
        Auth::login($user);
        Session::put('user_roles', ['Student-OT']);
        DB::table('user_credentials')->where('pk', $user->pk)->update(['last_login' => now()]);
    }

    /** The student_master.pk of the logged-in user. */
    private function studentPk(): int
    {
        abort_unless(Auth::check(), 403, 'Please open your personal activity link to continue.');

        $studentPk = (int) Auth::user()->user_id;
        abort_if($studentPk === 0, 403, 'Your login is not linked to an OT record.');

        return $studentPk;
    }
}
