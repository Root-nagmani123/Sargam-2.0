<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\HouseNominationExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\DrawService as Draw;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationBoard;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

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
                'stage1'   => $housePk ? Draw::run($coursePk, $housePk, Draw::STAGE1) : null,
            ]);
        }

        return view('admin.master.house_nominations.index', $data);
    }

    /**
     * Nominations as on screen, every post, for one House or (house=all) every House of
     * the course in one file: Excel, PDF (download) or print (the PDF inline). Decline
     * reasons are not exported.
     */
    public function export(Request $request, $course, string $format)
    {
        if (! in_array($format, ['pdf', 'print', 'xlsx'], true)) {
            abort(404);
        }
        $coursePk = $this->courseOrFail($course);
        $houses   = Setup::houseGroups($coursePk);
        $all      = $request->query('house') === 'all';
        if (! $all) {
            $housePk = $this->pick($houses->pluck('pk')->map(fn ($p) => (int) $p), $request->query('house'));
            $houses  = $houses->filter(fn ($h) => (int) $h->pk === $housePk);
        }
        if ($houses->isEmpty()) {
            abort(404);
        }

        $sections = $houses->map(fn ($h) => (object) [
            'house' => (string) $h->group_name,
            'posts' => NominationBoard::forHouse($coursePk, (int) $h->pk, false)->posts,
        ])->values();
        $info = (object) [
            'course' => NominationBoard::courseLabel($coursePk),
            'house'  => $all ? 'All Houses' : $sections->first()->house,
        ];
        $base = 'house-nominations-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', "{$info->course}-{$info->house}"), '-');

        $this->auditClubSociety('nomination.house_exported', [
            'course_master_pk' => $coursePk,
            'house_group_pk'   => $all ? 'all' : (int) $houses->first()->pk,
            'format'           => $format,
        ]);

        if ($format === 'xlsx') {
            return Excel::download(new HouseNominationExport($sections, $info), $base . '.xlsx');
        }

        $html = view('admin.master.house_nominations.pdf', [
            'info' => $info, 'sections' => $sections, 'exportDate' => now()->format('d/m/Y, h:i A'),
        ])->render();

        return response(Orders::renderPdf($html, "House Nominations – {$info->house}", false, 'L'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => ($format === 'print' ? 'inline' : 'attachment') . '; filename="' . $base . '.pdf"',
        ]);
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

    /** The House's DN and ADN from Election Rules, for the "nominated by" list. */
    private function houseStaff(int $coursePk, int $housePk)
    {
        return Draw::houseNominees($coursePk, $housePk);
    }
}
