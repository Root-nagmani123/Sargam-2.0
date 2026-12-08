<?php

namespace App\Http\Controllers\ClubSociety;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\NominationService as Nominations;
use App\Services\ClubSociety\SocietyActivityJoinService as Join;
use App\Services\ClubSociety\SocietyActivityService as Activities;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;

/**
 * OT panel -> Club/ Society -> Explore Activities and My Society Activities
 * (BRD Addendum v1.1 Feature E; Figma "Election – Society Activities" S1, S5, S2, S3, S4).
 *
 * The acting OT is always auth_student_master_pk(), never a value from the request.
 * Explore is for every OT of the course and shows public fields only (NF-10). My Society
 * Activities is for the OTs who are office bearers of the Mess or a Society now (BR-E0);
 * the menu permission follows the appointment, and every action checks it again here.
 */
class OtSocietyActivityController extends Controller
{
    use AuditsClubSocietyActions;

    // ------------------------------------------------------------------ Explore (every OT)

    public function explore(Request $request)
    {
        $studentPk = $this->studentPk();
        $courses   = Nominations::coursesFor($studentPk);
        $course    = $this->course($courses, $request->query('course'));

        if (! $course) {
            return view('club_society.activities.explore', ['course' => null, 'courses' => $courses]);
        }

        Join::expireDue();
        $all    = Join::decorate(Activities::explore($course->course_master_pk), $studentPk);
        $bodies = Activities::societies($course->course_master_pk)
            ->map(fn ($b) => (object) ['pk' => $b->pk, 'name' => $b->name, 'count' => $all->where('bodyPk', $b->pk)->count()]);
        $body   = $bodies->firstWhere('pk', (int) $request->query('body'));

        return view('club_society.activities.explore', [
            'course'     => $course,
            'courses'    => $courses,
            'courseName' => \App\Services\ClubSociety\AppointmentOrderService::course($course->course_master_pk)->short ?? '',
            'bodies'     => $bodies,
            'body'       => $body,
            'total'      => $all->count(),
            'activities' => $body ? $all->where('bodyPk', $body->pk)->values() : $all,
        ]);
    }

    /** E-04: an activity in Explore. Its creator and co-organisers also see the private sections. */
    public function show($activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->activityOrFail($activity);
        abort_unless($a->status === 'PUBLISHED' && ! $a->hidden_at, 404);
        abort_unless(Nominations::coursesFor($studentPk)->contains('course_master_pk', (int) $a->course_master_pk), 404);

        $full = $this->isOrganiser($a, $studentPk);
        Join::expireDue();

        return view('club_society.activities.show', [
            'activity' => Join::decorate(collect([Activities::detail((int) $a->pk, $full)]), $studentPk)->first(),
            'full'     => $full,
            'joinable' => true,
            'back'     => route('club.society.activities.index', ['course' => (int) $a->course_master_pk]),
            'crumb'    => 'Explore Activities',
        ]);
    }

    // ------------------------------------------------------------------ My Society Activities (office bearers)

    public function mine(Request $request)
    {
        $studentPk = $this->studentPk();
        $bearer    = $this->bearerships($studentPk);
        $mine      = $bearer->firstWhere('body', (int) $request->query('body')) ?? $bearer->first();

        Join::expireDue();
        $list      = Activities::forBody($mine->body);
        $pending   = Join::pendingCounts($list->where('creatorPk', $studentPk)->pluck('pk')->all());
        $joined    = Join::joinedCounts($list->pluck('pk')->all());
        $published = $list->where('status', 'PUBLISHED');
        $last      = $published->filter(fn ($a) => $a->state === Activities::STATE_COMPLETED)->sortByDesc(fn ($a) => $a->start?->timestamp ?? 0)->first();
        $since     = $published->sortBy(fn ($a) => $a->publishedAt?->timestamp ?? PHP_INT_MAX)->first();

        return view('club_society.activities.mine', [
            'bearer'     => $bearer,
            'mine'       => $mine,
            'courseName' => \App\Services\ClubSociety\AppointmentOrderService::course($mine->course)->short ?? '',
            'bearers'    => Activities::bodyOfficeBearers($mine->body),
            'activities' => $list,
            'studentPk'  => $studentPk,
            'pending'    => $pending,
            'joined'     => $joined,
            'stats'      => (object) [
                'published' => $published->count(),
                'since'     => $since?->publishedAt,
                'drafts'    => $list->where('status', 'DRAFT')->count(),
                'tookPart'  => $published->sum('tookPart'),
                'last'      => $last,
            ],
        ]);
    }

    /** An activity of the OT's body, drafts included; the private sections for its organisers. */
    public function view($activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->activityOrFail($activity);
        $this->bearerOf((int) $a->election_body_pk, $studentPk);

        $full = $this->isOrganiser($a, $studentPk);

        return view('club_society.activities.show', [
            'activity' => Activities::detail((int) $a->pk, $full),
            'full'     => $full,
            'back'     => route('club.society.my_activities.index', ['body' => (int) $a->election_body_pk]),
            'crumb'    => 'My Society Activities',
            'canEdit'  => Activities::creatorCanEdit($a, $studentPk),
        ]);
    }

    public function create(Request $request)
    {
        $studentPk = $this->studentPk();
        $mine = $this->bearerOf((int) $request->query('body'), $studentPk, true);

        return $this->form($mine, null, $studentPk);
    }

    public function store(Request $request)
    {
        $studentPk = $this->studentPk();
        $mine = $this->bearerOf((int) $request->input('body'), $studentPk, true);

        return $this->persist($request, $mine, null, $studentPk);
    }

    public function edit($activity)
    {
        $studentPk = $this->studentPk();
        $a    = $this->activityOrFail($activity);
        $mine = $this->bearerOf((int) $a->election_body_pk, $studentPk);
        $this->editableOrFail($a, $studentPk);

        return $this->form($mine, $a, $studentPk);
    }

    public function update(Request $request, $activity)
    {
        $studentPk = $this->studentPk();
        $a    = $this->activityOrFail($activity);
        $mine = $this->bearerOf((int) $a->election_body_pk, $studentPk);
        $this->editableOrFail($a, $studentPk);

        return $this->persist($request, $mine, $a, $studentPk);
    }

    /** JSON for the participant picker: OTs of the body's course by name or OT code. */
    public function students(Request $request)
    {
        $studentPk = $this->studentPk();
        $mine = $this->bearerOf((int) $request->query('body'), $studentPk);
        $term = mb_substr(trim((string) $request->query('q')), 0, 60);
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        return response()->json(['results' => Activities::courseStudents($mine->course, $term, 20)->values()]);
    }

    /** E-15: an Excel or CSV list of OT codes; returns the OTs of the course it names. */
    public function upload(Request $request)
    {
        $studentPk = $this->studentPk();
        $mine = $this->bearerOf((int) $request->input('body'), $studentPk);
        $request->validate(['list' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048']]);

        try {
            $sheets = Excel::toArray(new class implements ToArray { public function array(array $array): void {} }, $request->file('list'));
        } catch (\Throwable $e) {
            return response()->json(['message' => 'The file could not be read. Upload an Excel or CSV file with a column of OT codes.'], 422);
        }
        $cells = collect($sheets)->flatten()->take(5000)->all();
        $match = Activities::matchCodes($mine->course, $cells);

        return response()->json([
            'results' => $match->found,
            'message' => $match->found->isEmpty()
                ? 'No OT code of this course was found in the file.'
                : $match->found->count() . ' OTs found in the file.',
        ]);
    }

    // ------------------------------------------------------------------ Feature F: joining (every OT)

    /** F-02, F-03: Join or Request to Join, from Explore or the activity page. */
    public function join(Request $request, $activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->activityOrFail($activity);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:' . Join::MESSAGE_MAX]]);

        $result  = Join::ask((int) $a->pk, $studentPk, $data['message'] ?? null);
        $creator = Nominations::students([(int) $a->created_by_student_pk])->first()->name ?? 'the organiser';
        $this->auditClubSociety('society_activity.join_' . ($result->auto ? 'joined' : 'requested'), ['activity_pk' => (int) $a->pk, 'request_pk' => $result->pk]);

        return redirect()->to($this->backTo($request, $a))->with('success', $result->auto
            ? "You joined \"{$a->title}\"."
            : "Your request to join \"{$a->title}\" was sent to {$creator}. You'll be notified when it's approved.");
    }

    /** BR-F5 */
    public function cancelRequest(Request $request, $joinRequest)
    {
        $studentPk = $this->studentPk();
        abort_unless(is_scalar($joinRequest) && ctype_digit((string) $joinRequest), 404);
        $r = Join::cancel((int) $joinRequest, $studentPk);
        $a = Activities::find((int) $r->society_activity_pk);
        $this->auditClubSociety('society_activity.join_cancelled', ['activity_pk' => (int) $a->pk, 'request_pk' => (int) $r->pk]);

        return redirect()->to($this->backTo($request, $a))->with('success', "Your request to join \"{$a->title}\" is cancelled.");
    }

    /** BR-F5 */
    public function leave(Request $request, $activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->activityOrFail($activity);
        Join::leave((int) $a->pk, $studentPk);
        $this->auditClubSociety('society_activity.left', ['activity_pk' => (int) $a->pk]);

        return redirect()->to($this->backTo($request, $a))->with('success', "You left \"{$a->title}\".");
    }

    // ------------------------------------------------------------------ Feature F: the creator's Join Requests

    /** F-05 */
    public function requests(Request $request, $activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->creatorActivityOrFail($activity, $studentPk);
        Join::expireDue();
        $board = Join::board((int) $a->pk);
        $tab = in_array($request->query('tab'), ['pending', 'approved', 'declined'], true) ? $request->query('tab') : 'pending';

        return view('club_society.activities.requests', ['board' => $board, 'tab' => $tab]);
    }

    public function approve($activity, $joinRequest)
    {
        $studentPk = $this->studentPk();
        $a = $this->creatorActivityOrFail($activity, $studentPk);
        abort_unless(is_scalar($joinRequest) && ctype_digit((string) $joinRequest), 404);
        Join::approve((int) $a->pk, [(int) $joinRequest], $studentPk);
        $this->auditClubSociety('society_activity.join_approved', ['activity_pk' => (int) $a->pk, 'request_pk' => (int) $joinRequest]);

        return redirect()->route('club.society.my_activities.requests', $a->pk)->with('success', 'Approved. The OT is added to the participant list and notified.');
    }

    public function approveAll($activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->creatorActivityOrFail($activity, $studentPk);
        $n = Join::approve((int) $a->pk, null, $studentPk);
        $this->auditClubSociety('society_activity.join_approved_all', ['activity_pk' => (int) $a->pk, 'approved' => $n]);

        return redirect()->route('club.society.my_activities.requests', $a->pk)->with('success', "{$n} " . ($n === 1 ? 'request' : 'requests') . ' approved. The OTs are added to the participant list and notified.');
    }

    public function decline($activity, $joinRequest)
    {
        $studentPk = $this->studentPk();
        $a = $this->creatorActivityOrFail($activity, $studentPk);
        abort_unless(is_scalar($joinRequest) && ctype_digit((string) $joinRequest), 404);
        Join::decline((int) $a->pk, (int) $joinRequest, $studentPk);
        $this->auditClubSociety('society_activity.join_declined', ['activity_pk' => (int) $a->pk, 'request_pk' => (int) $joinRequest]);

        return redirect()->route('club.society.my_activities.requests', $a->pk)->with('success', 'Declined. The OT is notified without a reason.');
    }

    public function autoApprove(Request $request, $activity)
    {
        $studentPk = $this->studentPk();
        $a = $this->creatorActivityOrFail($activity, $studentPk);
        $on = $request->boolean('on');
        Join::setAutoApprove((int) $a->pk, $on, $studentPk, Auth::id());
        $this->auditClubSociety('society_activity.auto_approve_' . ($on ? 'on' : 'off'), ['activity_pk' => (int) $a->pk]);

        return redirect()->route('club.society.my_activities.requests', $a->pk)->with('success', $on
            ? 'Auto-approval is on: new requests join at once. Pending requests still need you.'
            : 'Auto-approval is off: you approve each new request.');
    }

    // ------------------------------------------------------------------ internals

    /** The page the action was taken on: the activity page, or Explore. */
    private function backTo(Request $request, object $a): string
    {
        return $request->input('from') === 'show'
            ? route('club.society.activities.show', $a->pk)
            : route('club.society.activities.index', ['course' => (int) $a->course_master_pk]);
    }

    /** E-11: the creator, still an office bearer of the body, of a published activity. */
    private function creatorActivityOrFail($activity, int $studentPk): object
    {
        $a = $this->activityOrFail($activity);
        $this->bearerOf((int) $a->election_body_pk, $studentPk);
        abort_unless((int) $a->created_by_student_pk === $studentPk, 403, 'Only the office bearer who posted this activity can decide on its requests.');
        abort_unless($a->status === 'PUBLISHED', 404);

        return $a;
    }

    private function form(object $mine, ?object $a, int $studentPk)
    {
        $full = $a ? Activities::detail((int) $a->pk, true) : null;

        return view('club_society.activities.form', [
            'mine'         => $mine,
            'activity'     => $a,
            'detail'       => $full,
            'courseName'   => \App\Services\ClubSociety\AppointmentOrderService::course($mine->course)->short ?? '',
            'categories'   => Activities::CATEGORIES,
            'whoCanJoin'   => Activities::WHO_CAN_JOIN,
            'coOrganisers' => Activities::bodyOfficeBearers($mine->body)->reject(fn ($p) => $p->pk === ($a ? (int) $a->created_by_student_pk : $studentPk))->values(),
            'chosenOrganisers' => $a ? \Illuminate\Support\Facades\DB::table('society_activity_organiser')->where('society_activity_pk', $a->pk)->pluck('student_pk')->map(fn ($p) => (int) $p)->all() : [],
            'participants' => $full ? $full->participants->where('source', 'ADDED_BY_CREATOR')->values() : collect(),
            'joined'       => $full ? $full->participants->whereNotIn('source', ['ADDED_BY_CREATOR', 'ORGANISER'])->values() : collect(),
            'maxPhotos'    => Activities::MAX_PHOTOS,
        ]);
    }

    private function persist(Request $request, object $mine, ?object $a, int $studentPk)
    {
        $publish = $request->input('action') === 'publish' || ($a && $a->status === 'PUBLISHED');
        $need = $publish ? 'required' : 'nullable';

        $data = $request->validate([
            'title'                 => ['required', 'string', 'max:150'],
            'category'              => [$need, Rule::in(array_keys(Activities::CATEGORIES))],
            'date'                  => [$need, 'date_format:Y-m-d'],
            'start_time'            => [$need, 'date_format:H:i'],
            'end_time'              => [$need, 'date_format:H:i'],
            'venue'                 => [$need, 'string', 'max:255'],
            'description'           => [$need, 'string', 'max:5000'],
            'main_goal'             => [$need, 'string', 'max:5000'],
            'arrangements'          => [$need, 'string', 'max:5000'],
            'outcome_note'          => ['nullable', 'string', 'max:500'],
            'expected_participants' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'staff_volunteers'      => ['nullable', 'integer', 'min:0', 'max:1000'],
            'allow_join'            => ['nullable', 'boolean'],
            'auto_approve'          => ['nullable', 'boolean'],
            'max_participants'      => ['nullable', 'integer', 'min:1', 'max:5000'],
            'join_close_at'         => ['nullable', 'date_format:Y-m-d\TH:i'],
            'who_can_join'          => ['nullable', Rule::in(array_keys(Activities::WHO_CAN_JOIN))],
            'participants'          => ['nullable', 'array', 'max:2000'],
            'participants.*'        => ['integer'],
            'co_organisers'         => ['nullable', 'array', 'max:50'],
            'co_organisers.*'       => ['integer'],
            'remove_photos'         => ['nullable', 'array'],
            'remove_photos.*'       => ['integer'],
            'photos'                => ['nullable', 'array', 'max:' . Activities::MAX_PHOTOS],
            'photos.*'              => ['file', 'image', 'mimes:jpg,jpeg,png', 'max:' . Activities::PHOTO_KB],
        ], [
            'photos.*.max'   => 'Each photo can be at most 5 MB.',
            'photos.*.mimes' => 'Photos must be JPG or PNG.',
            'photos.*.image' => 'Photos must be JPG or PNG.',
            'photos.max'     => 'An activity can have at most ' . Activities::MAX_PHOTOS . ' photos.',
        ]);

        $saved = Activities::save($a ? (int) $a->pk : null, $mine->body, $studentPk, $data, $request->file('photos', []), $publish, Auth::id());

        $this->auditClubSociety($a ? 'society_activity.updated' : 'society_activity.created', [
            'activity_pk' => (int) $saved->pk, 'election_body_pk' => $mine->body, 'status' => $saved->status,
        ]);

        $message = match (true) {
            $a && $a->status === 'PUBLISHED' => 'Changes saved.',
            $saved->status === 'PUBLISHED'   => 'Activity published. It is now in Explore Activities for every OT of the course.',
            default                          => 'Draft saved. Only the office bearers of ' . $mine->name . ' can see it.',
        };

        return redirect()->route('club.society.my_activities.index', ['body' => $mine->body])
            ->with('success', $message)
            ->with('sa_saved', (int) $saved->pk);
    }

    private function studentPk(): int
    {
        $pk = auth_student_master_pk();
        abort_if($pk === null || ! ctype_digit((string) $pk), 403, 'Society Activities are for Officer Trainees.');

        return (int) $pk;
    }

    private function course(Collection $courses, $requested): ?object
    {
        if (is_scalar($requested) && ctype_digit((string) $requested)) {
            $chosen = $courses->firstWhere('course_master_pk', (int) $requested);
            if ($chosen) {
                return $chosen;
            }
        }

        return $courses->first();
    }

    /** BR-E0: the OT's society posts now; anyone else is refused, and the menu is put right. */
    private function bearerships(int $studentPk): Collection
    {
        $bearer = Activities::officeBearerships($studentPk);
        if ($bearer->isEmpty()) {
            Activities::syncOfficeBearerAccess();
            abort(403, 'My Society Activities is for the elected office bearers of the Officers\' Mess and the Societies.');
        }

        return $bearer;
    }

    private function bearerOf(int $bodyPk, int $studentPk, bool $orFirst = false): object
    {
        $bearer = $this->bearerships($studentPk);
        $mine = $bearer->firstWhere('body', $bodyPk) ?? ($orFirst && $bodyPk === 0 ? $bearer->first() : null);
        abort_unless($mine, 403, 'You are not an office bearer of this body.');

        return $mine;
    }

    private function activityOrFail($activity): object
    {
        abort_unless(is_scalar($activity) && ctype_digit((string) $activity), 404);
        $a = Activities::find((int) $activity);
        abort_unless($a, 404);

        return $a;
    }

    private function editableOrFail(object $a, int $studentPk): void
    {
        if (Activities::creatorCanEdit($a, $studentPk)) {
            return;
        }
        abort(403, (int) $a->created_by_student_pk !== $studentPk
            ? 'Only the office bearer who posted this activity can edit it.'
            : 'The edit window closed ' . Activities::EDIT_HOURS . ' hours after the activity ended. Ask the Super Admin.');
    }

    private function isOrganiser(object $a, int $studentPk): bool
    {
        return (int) $a->created_by_student_pk === $studentPk
            || \Illuminate\Support\Facades\DB::table('society_activity_organiser')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->exists();
    }
}
