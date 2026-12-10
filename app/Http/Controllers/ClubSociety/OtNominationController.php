<?php

namespace App\Http\Controllers\ClubSociety;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\NominationBoard;
use App\Services\ClubSociety\NominationNotifier;
use App\Services\ClubSociety\NominationService as Nominations;
use App\Services\ClubSociety\OtherNominations;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * OT panel -> Club/ Society -> Nominations (BRD Feature D, Figma "Election – OT
 * Nominations" R1–R7, N1–N3, V1–V3).
 *
 * The acting OT is always auth_student_master_pk(), never a value from the request
 * (BR-D3). Anyone else, Super Admin included, gets 403: this screen acts as an OT.
 * Every rule is in NominationService.
 */
class OtNominationController extends Controller
{
    use AuditsClubSocietyActions;

    public function index(Request $request)
    {
        $studentPk = $this->studentPk();
        $courses   = Nominations::coursesFor($studentPk);
        $membership = $this->membership($courses, $request->query('course'));

        if (! $membership) {
            return view('club_society.nominations.index', ['board' => null, 'courses' => $courses]);
        }

        $board = NominationBoard::forOt($studentPk, $membership);
        $tabs  = Nominations::peerNominationsOn() ? ['posts', 'mine', 'by-me', 'for-me'] : ['posts', 'mine', 'for-me'];
        $tab   = in_array($request->query('tab'), $tabs, true)
            ? $request->query('tab')
            : ($board->pendingForMe > 0 ? 'for-me' : 'posts');

        return view('club_society.nominations.index', [
            'board'   => $board,
            'courses' => $courses,
            'tab'     => $tab,
            'updates' => $this->unreadUpdates($studentPk),
            'reasons' => Nominations::DECLINE_REASONS,
        ]);
    }

    /** K-10 to K-14: the OT's own House's nominations, by post, read-only. */
    public function others(Request $request)
    {
        $studentPk  = $this->studentPk();
        $courses    = Nominations::coursesFor($studentPk);
        $membership = $this->membership($courses, $request->query('course'));
        if (! $membership) {
            return view('club_society.nominations.others', ['board' => null, 'courses' => $courses]);
        }

        $coursePk = (int) $membership->course_master_pk;
        $postPks  = DB::table('election_post')->where('course_master_pk', $coursePk)->pluck('pk')->map(fn ($p) => (int) $p);
        $post     = $request->query('post');
        $date     = function ($v) {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v, 'Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };
        $f = [
            'post'   => is_scalar($post) && ctype_digit((string) $post) && $postPks->contains((int) $post) ? (int) $post : null,
            'source' => array_key_exists((string) $request->query('source'), OtherNominations::SOURCES) ? (string) $request->query('source') : null,
            'from'   => $date($request->query('from')),
            'to'     => $date($request->query('to')),
            'q'      => mb_substr(trim((string) $request->query('q', '')), 0, 100),
        ];

        return view('club_society.nominations.others', [
            'board'    => OtherNominations::forHouse($coursePk, (int) $membership->house_group_pk, $f),
            'courses'  => $courses,
            'coursePk' => $coursePk,
            'house'    => $membership->house_name,
            'f'        => $f,
        ]);
    }

    /** JSON list for the "Nominate an OT" dialog: the House's OTs, ineligible ones with a reason. */
    public function candidates(Request $request)
    {
        abort_unless(Nominations::peerNominationsOn(), 404);

        $studentPk = $this->studentPk();
        $validated = $request->validate([
            'course' => ['required', 'integer'],
            'post'   => ['required', 'integer'],
        ]);

        $membership = Nominations::houseOf($studentPk, (int) $validated['course']);
        abort_unless($membership, 403, 'You are not a member of a House in this course.');

        $post = DB::table('election_post')
            ->where('pk', (int) $validated['post'])
            ->where('course_master_pk', $membership->course_master_pk)
            ->first();
        abort_unless($post, 404);

        $limit = (int) DB::table('election_rule')->where('course_master_pk', $membership->course_master_pk)->value('max_nominations_per_ot');

        return response()->json([
            'results' => NominationBoard::candidates($studentPk, $membership, (int) $post->pk, $limit),
        ]);
    }

    public function nominateSelf(Request $request)
    {
        $studentPk = $this->studentPk();
        $validated = $request->validate([
            'course'  => ['required', 'integer'],
            'post'    => ['required', 'integer'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Confirm that you are willing to serve if selected.']);

        $pk = Nominations::nominateSelf($studentPk, (int) $validated['course'], (int) $validated['post']);
        $this->audit('nomination.self', ['nomination_pk' => $pk, 'course_master_pk' => (int) $validated['course'], 'post_pk' => (int) $validated['post']]);

        return $this->back($validated['course'], 'mine', 'Your nomination is submitted.');
    }

    public function sendRequest(Request $request)
    {
        $studentPk = $this->studentPk();
        $validated = $request->validate([
            'course'  => ['required', 'integer'],
            'post'    => ['required', 'integer'],
            'nominee' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:' . Nominations::MAX_MESSAGE],
        ], ['nominee.required' => 'Choose an Officer Trainee.']);

        $pk = Nominations::sendRequest($studentPk, (int) $validated['course'], (int) $validated['post'], (int) $validated['nominee'], $validated['message'] ?? null);
        $this->audit('nomination.request_sent', ['request_pk' => $pk, 'nominee_student_pk' => (int) $validated['nominee']]);
        NominationNotifier::requestSent($pk);

        return $this->back($validated['course'], 'by-me', 'Request sent. The nomination is submitted only if they accept.');
    }

    public function accept(Request $request, $requestPk)
    {
        $studentPk = $this->studentPk();
        $request->validate(['consent' => ['accepted']], ['consent.accepted' => 'Confirm that you are willing to serve if selected.']);

        $coursePk = $this->requestCourse($requestPk);
        $nominationPk = Nominations::accept($studentPk, (int) $requestPk);
        $this->audit('nomination.request_accepted', ['request_pk' => (int) $requestPk, 'nomination_pk' => $nominationPk]);
        NominationNotifier::requestAccepted((int) $requestPk);

        return $this->back($coursePk, 'mine', 'You accepted. The nomination is submitted, and the OT who nominated you has been told.');
    }

    public function decline(Request $request, $requestPk)
    {
        $studentPk = $this->studentPk();
        $validated = $request->validate([
            'reason'  => ['nullable', Rule::in(array_keys(Nominations::DECLINE_REASONS))],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $coursePk = $this->requestCourse($requestPk);
        Nominations::decline($studentPk, (int) $requestPk, $validated['reason'] ?? null, $validated['comment'] ?? null);
        // The reason itself is private (BR-D9); the audit line records only that one was given.
        $this->audit('nomination.request_declined', ['request_pk' => (int) $requestPk, 'reason_given' => ! empty($validated['reason'])]);
        NominationNotifier::requestDeclined((int) $requestPk);

        return $this->back($coursePk, 'for-me', 'You declined the nomination.');
    }

    public function withdrawRequest(Request $request, $requestPk)
    {
        $studentPk = $this->studentPk();

        $coursePk = $this->requestCourse($requestPk);
        Nominations::withdrawRequest($studentPk, (int) $requestPk);
        $this->audit('nomination.request_withdrawn', ['request_pk' => (int) $requestPk]);
        NominationNotifier::requestWithdrawn((int) $requestPk);

        return $this->back($coursePk, 'by-me', 'Request withdrawn.');
    }

    public function withdrawNomination(Request $request, $nominationPk)
    {
        $studentPk = $this->studentPk();

        $nomination = Nominations::withdrawNomination($studentPk, (int) $nominationPk);
        $this->audit('nomination.withdrawn', ['nomination_pk' => (int) $nominationPk]);
        NominationNotifier::nominationWithdrawn($nomination);

        return $this->back($nomination->course_master_pk, 'mine', 'Nomination withdrawn.');
    }

    // ---------------------------------------------------------------- helpers

    private function studentPk(): int
    {
        $pk = auth_student_master_pk();
        abort_if($pk === null || ! ctype_digit((string) $pk), 403, 'Nominations are for Officer Trainees.');

        return (int) $pk;
    }

    private function membership($courses, $requested): ?object
    {
        if (is_scalar($requested) && ctype_digit((string) $requested)) {
            $chosen = $courses->firstWhere('course_master_pk', (int) $requested);
            if ($chosen) {
                return $chosen;
            }
        }

        // Prefer a course whose window is open now, then the newest.
        foreach ($courses as $course) {
            $rule = DB::table('election_rule')->where('course_master_pk', $course->course_master_pk)->first();
            if (Nominations::windowState($rule) === Nominations::STATE_OPEN) {
                return $course;
            }
        }

        return $courses->first();
    }

    /** The course of a request, for the redirect; ownership is checked by the service. */
    private function requestCourse($requestPk): int
    {
        abort_unless(ctype_digit((string) $requestPk), 404);

        return (int) DB::table('election_nomination_request')->where('pk', (int) $requestPk)->value('course_master_pk');
    }

    /** Unread nomination bells, shown as the in-app banner (D-11) and then marked read. */
    private function unreadUpdates(int $studentPk)
    {
        $query = DB::table('notifications')
            ->where('receiver_user_id', $studentPk)
            ->where('type', NominationNotifier::TYPE)
            ->where('module_name', NominationNotifier::MODULE)
            ->where('is_read', 0);

        $updates = (clone $query)->orderByDesc('created_at')->limit(5)->pluck('message');
        if ($updates->isNotEmpty()) {
            $query->update(['is_read' => 1]);
        }

        return $updates;
    }

    private function back($coursePk, string $tab, string $message)
    {
        return redirect()
            ->route('club.society.nominations.index', array_filter(['course' => (int) $coursePk ?: null, 'tab' => $tab]))
            ->with('success', $message);
    }

    private function audit(string $action, array $context): void
    {
        $this->auditClubSociety($action, $context + [
            'student_pk' => auth_student_master_pk(),
            'role'       => 'Student-OT',
        ]);
    }
}
