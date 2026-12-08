<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\DrawService as Draw;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Communications -> Club/ Society -> Club and Society Result Drive, formerly Nomination Randomisation (Club/ Society Election,
 * Phase 2; Figma 02 and 05 to 09): the Drive Overview, Stage 1 per House, two-post
 * choices, open seats (decision D-1) and the Chief Steward draw.
 *
 * Holders of `nomination_randomisation` can view; every write is Super Admin only
 * (route middleware). The rules live in DrawService.
 */
class NominationDrawController extends Controller
{
    use AuditsClubSocietyActions;

    public function index(Request $request)
    {
        // Figma 01: without a course, the list of drives (one per course), with C-09 copied rows.
        if (! $request->filled('course')) {
            $status = $request->query('status') === 'archive' ? 'archive' : 'active';

            return view('admin.master.nomination_draw.drives', [
                'drives' => Draw::drives($status),
                'status' => $status,
            ]);
        }

        $courses  = $this->coursesWithRules();
        $coursePk = $this->pick($courses->pluck('pk'), $request->query('course'));
        $data     = ['courses' => $courses, 'coursePk' => $coursePk, 'overview' => null, 'board' => null, 'housePk' => null,
            'bodyBoard' => null, 'bodyPk' => null, 'societies' => collect(), 'order' => null];

        if ($coursePk) {
            $houses  = Setup::houseGroups($coursePk);
            $housePk = $this->pickOptional($houses->pluck('pk')->map(fn ($p) => (int) $p), $request->query('house'));
            $bodyPk  = $housePk ? null : $this->pickOptional(Draw::societies($coursePk)->pluck('pk')->map(fn ($p) => (int) $p), $request->query('body'));
            $rule    = Setup::rule($coursePk);

            $data = array_merge($data, [
                'rule'     => $rule,
                'houses'   => $houses,
                'housePk'  => $housePk,
                'overview' => Draw::overview($coursePk),
                'board'    => $housePk ? Draw::houseBoard($coursePk, $housePk) : null,
                'bodyPk'   => $bodyPk,
                'bodyBoard' => $bodyPk ? Draw::bodyBoard($coursePk, $bodyPk) : null,
                'societies' => Draw::stage2Overview($coursePk),
                'order'    => \App\Services\ClubSociety\AppointmentOrderService::original($coursePk),
                'members'  => $housePk ? Nominations::houseMembers($housePk)->map(fn ($s) => Nominations::person($s))->values() : collect(),
                'canEdit'  => (bool) isSidebarPrivilegedUser(),
                'runBy'    => $rule->draw_run_by_employee_pk
                    ? DB::table('employee_master')->where('pk', $rule->draw_run_by_employee_pk)->first(['pk', 'first_name', 'middle_name', 'last_name'])
                    : null,
            ]);
        }

        return view('admin.master.nomination_draw.index', $data);
    }

    /** Select2 source for "Run by": active employees. */
    public function employees(Request $request)
    {
        $term  = trim((string) $request->query('q', ''));
        $query = DB::table('employee_master')->where('status', 1)->orderBy('first_name')->limit(20);

        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $query->where(fn ($q) => $q->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('emp_id', 'like', $like));
        }

        return response()->json(['results' => $query->get(['pk', 'first_name', 'middle_name', 'last_name', 'emp_id'])
            ->map(fn ($e) => ['id' => (int) $e->pk, 'text' => Nominations::fullName($e) . ($e->emp_id ? " · {$e->emp_id}" : '')])]);
    }

    /** Figma 05: run and lock Stage 1. */
    public function runStage1(Request $request, $course, $house)
    {
        [$coursePk, $housePk] = $this->courseAndHouse($course, $house);

        $run = Draw::runStage1($coursePk, $housePk, $this->meta($request), Auth::id());

        $this->auditClubSociety('draw.stage1_run', [
            'run_pk' => (int) $run->pk, 'run_code' => $run->run_code,
            'course_master_pk' => $coursePk, 'house_group_pk' => $housePk,
        ]);

        return $this->back($coursePk, $housePk, "Stage 1 run and locked. Run ID {$run->run_code}.");
    }

    /** Figma 08 / E2: confirm which post an OT keeps. */
    public function confirmChoice(Request $request, $run)
    {
        $validated = $request->validate([
            'student'  => ['required', 'integer'],
            'keep'     => ['required', 'integer'],
            'employee' => ['required', 'integer'],
            'remarks'  => ['nullable', 'string', 'max:500'],
        ], [
            'keep.required'     => 'Choose the post the OT keeps.',
            'employee.required' => 'Choose who confirmed the choice.',
        ]);

        $runRow = $this->stage1Run($run);
        $choices = Draw::confirmChoice((int) $runRow->pk, (int) $validated['student'], (int) $validated['keep'],
            (int) $validated['employee'], $validated['remarks'] ?? null, Auth::id());

        $this->auditClubSociety('draw.two_post_confirmed', [
            'run_pk'      => (int) $runRow->pk,
            'student_pk'  => (int) $validated['student'],
            'kept_post_pk' => (int) $validated['keep'],
            'employee_pk' => (int) $validated['employee'],
            'choice_pks'  => $choices->pluck('pk')->map(fn ($p) => (int) $p)->all(),
            'replacements' => $choices->pluck('replacement_student_pk')->all(),
        ]);

        return $this->back((int) $runRow->course_master_pk, (int) $runRow->house_group_pk, 'Choice confirmed. It cannot be changed.');
    }

    /** Decision D-1: the DN/ADN nominates an OT for an open seat. */
    public function fillOpenSeat(Request $request, $choice)
    {
        $validated = $request->validate([
            'student'  => ['required', 'integer'],
            'employee' => ['required', 'integer'],
        ], [
            'student.required'  => 'Choose the OT.',
            'employee.required' => 'Choose the DN or ADN who nominates.',
        ]);

        if (! is_scalar($choice) || ! ctype_digit((string) $choice)) {
            throw ValidationException::withMessages(['choice' => 'Choose an open seat.']);
        }

        $row = Draw::fillOpenSeat((int) $choice, (int) $validated['student'], (int) $validated['employee'], Auth::id());
        $run = DB::table('election_draw_run')->where('pk', $row->election_draw_run_pk)->first();

        $this->auditClubSociety('draw.open_seat_filled', [
            'choice_pk'   => (int) $row->pk,
            'run_pk'      => (int) $run->pk,
            'student_pk'  => (int) $validated['student'],
            'employee_pk' => (int) $validated['employee'],
            'reason'      => $row->open_reason,
        ]);

        return $this->back((int) $run->course_master_pk, (int) $run->house_group_pk, 'Seat filled by DN/ADN nomination. The Run ID is unchanged.');
    }

    /** Figma 10: allocate a society's positions (Stage 2). */
    public function runStage2(Request $request, $course, $body)
    {
        if (! is_scalar($course) || ! ctype_digit((string) $course) || ! Setup::rule((int) $course)) {
            throw ValidationException::withMessages(['course' => 'Choose a course with Election Rules.']);
        }
        if (! is_scalar($body) || ! ctype_digit((string) $body)) {
            throw ValidationException::withMessages(['body' => 'Choose a society of this course.']);
        }
        $coursePk = (int) $course;

        $run = Draw::runStage2($coursePk, (int) $body, $this->meta($request), Auth::id());

        $this->auditClubSociety('draw.stage2_run', [
            'run_pk' => (int) $run->pk, 'run_code' => $run->run_code,
            'course_master_pk' => $coursePk, 'election_body_pk' => (int) $body,
        ]);

        return redirect()
            ->route('master.election.draw.index', ['course' => $coursePk, 'body' => (int) $body])
            ->with('success', "Positions allocated and locked. Run ID {$run->run_code}.");
    }

    /** Figma 09: draw the Chief Steward. */
    public function runChief(Request $request, $course, $house)
    {
        [$coursePk, $housePk] = $this->courseAndHouse($course, $house);

        $run = Draw::runChief($coursePk, $housePk, $this->meta($request), Auth::id());

        $this->auditClubSociety('draw.chief_run', [
            'run_pk' => (int) $run->pk, 'run_code' => $run->run_code,
            'course_master_pk' => $coursePk, 'house_group_pk' => $housePk,
        ]);

        return $this->back($coursePk, $housePk, "Chief Steward drawn. Run ID {$run->run_code}.");
    }

    // ---------------------------------------------------------------- helpers

    private function meta(Request $request): array
    {
        $request->validate([
            'venue'   => ['required', 'string', 'max:255'],
            'run_at'  => ['required', 'date'],
            'run_by'  => ['required', 'integer'],
            'witness' => ['nullable', 'integer'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ], [
            'venue.required'  => 'Enter the venue of the house meeting.',
            'run_at.required' => 'Enter the date and time of the draw.',
            'run_by.required' => 'Choose who runs the draw (IT Technical Assistant).',
        ]);

        return $request->only(['venue', 'run_at', 'run_by', 'witness', 'remarks']);
    }

    private function back(int $coursePk, int $housePk, string $message)
    {
        return redirect()
            ->route('master.election.draw.index', ['course' => $coursePk, 'house' => $housePk])
            ->with('success', $message);
    }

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
        return $this->pickOptional($allowed, $requested) ?? ($allowed->first() ? (int) $allowed->first() : null);
    }

    private function pickOptional($allowed, $requested): ?int
    {
        return is_scalar($requested) && ctype_digit((string) $requested) && $allowed->contains((int) $requested)
            ? (int) $requested
            : null;
    }

    /** @return array{0:int, 1:int} */
    private function courseAndHouse($course, $house): array
    {
        if (! is_scalar($course) || ! ctype_digit((string) $course) || ! Setup::rule((int) $course)) {
            throw ValidationException::withMessages(['course' => 'Choose a course with Election Rules.']);
        }
        if (! is_scalar($house) || ! ctype_digit((string) $house)
            || ! Setup::houseGroups((int) $course)->contains('pk', (int) $house)) {
            throw ValidationException::withMessages(['house' => 'Choose a House of this course.']);
        }

        return [(int) $course, (int) $house];
    }

    private function stage1Run($run): object
    {
        $row = is_scalar($run) && ctype_digit((string) $run)
            ? DB::table('election_draw_run')->where('pk', (int) $run)->where('stage', Draw::STAGE1)->first()
            : null;
        if (! $row) {
            throw ValidationException::withMessages(['run' => 'Choose a Stage 1 draw.']);
        }

        return $row;
    }
}
