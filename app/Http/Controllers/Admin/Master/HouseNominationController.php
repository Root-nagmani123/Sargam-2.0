<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationBoard;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Communications -> Club/ Society -> House Nominations (Club/ Society Election, Phase 1).
 *
 * Submitted nominations per House and post with their source (BRD D-12, Q-1), the
 * peer requests of the House, and DN/ADN nominations on shortfall. Holders of
 * `house_nominations` can view; adding a DN/ADN nomination is Super Admin only
 * (route middleware). Decline reasons are shown to the Super Admin only (BR-D9).
 */
class HouseNominationController extends Controller
{
    use AuditsClubSocietyActions;

    public function index(Request $request)
    {
        $courses  = $this->coursesWithRules();
        $coursePk = $this->pick($courses->pluck('pk'), $request->query('course'));
        $data     = ['courses' => $courses, 'coursePk' => $coursePk, 'board' => null];

        if ($coursePk) {
            $houses  = Setup::houseGroups($coursePk);
            $housePk = $this->pick($houses->pluck('pk')->map(fn ($p) => (int) $p), $request->query('house'));
            $rule    = Setup::rule($coursePk);
            $isAdmin = (bool) isSidebarPrivilegedUser();

            $data = array_merge($data, [
                'houses'   => $houses,
                'housePk'  => $housePk,
                'rule'     => $rule,
                'state'    => Nominations::windowState($rule),
                'canEdit'  => $isAdmin,
                'board'    => $housePk ? NominationBoard::forHouse($coursePk, $housePk, $isAdmin) : null,
                'members'  => $housePk ? Nominations::houseMembers($housePk)->map(fn ($s) => Nominations::person($s))->values() : collect(),
                'staff'    => $housePk ? $this->houseStaff($coursePk, $housePk) : collect(),
            ]);
        }

        return view('admin.master.house_nominations.index', $data);
    }

    /** "Add DN/ADN Nomination" for a short post (Super Admin only, after the window closes). */
    public function storeStaffNomination(Request $request, $course)
    {
        $coursePk  = $this->courseOrFail($course);
        $validated = $request->validate([
            'house'    => ['required', 'integer'],
            'post'     => ['required', 'integer'],
            'student'  => ['required', 'integer'],
            'employee' => ['required', 'integer'],
        ], [
            'student.required'  => 'Choose the OT.',
            'employee.required' => 'Choose the DN or ADN who nominates.',
        ]);

        $pk = Nominations::addStaffNomination(
            $coursePk,
            (int) $validated['house'],
            (int) $validated['post'],
            (int) $validated['student'],
            (int) $validated['employee'],
            Auth::id()
        );

        $this->auditClubSociety('nomination.dn_adn_added', [
            'nomination_pk'    => $pk,
            'course_master_pk' => $coursePk,
            'house_group_pk'   => (int) $validated['house'],
            'post_pk'          => (int) $validated['post'],
            'student_pk'       => (int) $validated['student'],
            'employee_pk'      => (int) $validated['employee'],
        ]);

        return redirect()
            ->route('master.house.nominations.index', ['course' => $coursePk, 'house' => (int) $validated['house']])
            ->with('success', 'DN/ADN nomination added.');
    }

    // ---------------------------------------------------------------- helpers

    private function coursesWithRules()
    {
        return DB::table('election_rule as r')
            ->join('course_master as c', 'c.pk', '=', 'r.course_master_pk')
            ->orderByDesc('c.start_year')
            ->orderBy('c.course_name')
            ->get(['c.pk', 'c.course_name', 'c.couse_short_name'])
            ->map(fn ($c) => (object) ['pk' => (int) $c->pk, 'label' => $c->couse_short_name ?: $c->course_name]);
    }

    private function pick($allowed, $requested): ?int
    {
        if (is_scalar($requested) && ctype_digit((string) $requested) && $allowed->contains((int) $requested)) {
            return (int) $requested;
        }

        return $allowed->first() ? (int) $allowed->first() : null;
    }

    private function courseOrFail($course): int
    {
        if (! is_scalar($course) || ! ctype_digit((string) $course) || ! Setup::rule((int) $course)) {
            throw ValidationException::withMessages(['course' => 'Choose a course with Election Rules.']);
        }

        return (int) $course;
    }

    /** The House's staff from Election Rules (DN, ADN, clerk), for the "nominated by" list. */
    private function houseStaff(int $coursePk, int $housePk)
    {
        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->join('employee_master as e', 'e.pk', '=', 'a.employee_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('b.house_group_pk', $housePk)
            ->where('a.person_type', 'STAFF')
            ->where('r.title', 'like', '%Nominee%') // DN and ADN, not the clerk
            ->whereIn('a.status', ['DRAFT', 'ACTIVE'])
            ->orderBy('r.rank_order')
            ->get(['e.pk', 'e.first_name', 'e.middle_name', 'e.last_name', 'r.title'])
            ->map(fn ($e) => (object) ['pk' => (int) $e->pk, 'label' => Nominations::fullName($e) . " ({$e->title})"]);
    }
}
