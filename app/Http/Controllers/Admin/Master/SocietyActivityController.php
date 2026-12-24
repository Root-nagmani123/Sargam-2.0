<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\SocietyActivityListExport;
use App\Exports\SocietyActivityParticipantsExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\SocietyActivityService as Activities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Communications -> Club/ Society -> Society Activities (BRD Addendum v1.1 E-20 to E-22,
 * Figma S6 and S7). Super Admin only (route middleware): every published activity of a
 * course with its main goal, set-up and full participant list, and Hide from Explore.
 */
class SocietyActivityController extends Controller
{
    use AuditsClubSocietyActions;
    use \App\Http\Controllers\Concerns\SocietyActivityForm;

    public function index(Request $request)
    {
        $courses  = Activities::courses();
        $coursePk = $this->pick($courses, $request->query('course'));
        $tab      = $request->query('tab') === 'summary' ? 'summary' : 'activities';

        if (! $coursePk) {
            return view('admin.master.society_activities.index', ['courses' => $courses, 'coursePk' => null, 'tab' => $tab]);
        }

        $all    = Activities::adminList($coursePk);
        $bodies = Activities::societies($coursePk)
            ->map(fn ($b) => (object) ['pk' => $b->pk, 'name' => $b->name, 'count' => $all->where('bodyPk', $b->pk)->count()]);
        $body   = $bodies->firstWhere('pk', (int) $request->query('body'));

        return view('admin.master.society_activities.index', [
            'courses'    => $courses,
            'coursePk'   => $coursePk,
            'tab'        => $tab,
            'bodies'     => $bodies,
            'body'       => $body,
            'total'      => $all->count(),
            'activities' => $body ? $all->where('bodyPk', $body->pk)->values() : $all,
            'summary'    => $tab === 'summary' ? Activities::summaryByBody($coursePk) : null,
        ]);
    }

    /** E-20 Download: the list as shown (course and body filter). */
    public function export(Request $request)
    {
        $coursePk = $this->pick(Activities::courses(), $request->query('course'));
        abort_unless($coursePk, 404);
        $list = Activities::adminList($coursePk);
        if ($request->filled('body')) {
            $list = $list->where('bodyPk', (int) $request->query('body'))->values();
        }

        $this->auditClubSociety('society_activity.list_exported', ['course_master_pk' => $coursePk, 'rows' => $list->count()]);

        return Excel::download(new SocietyActivityListExport($list), 'Society_Activities_' . now()->format('Ymd_His') . '.xlsx');
    }

    /** E-21 */
    public function show($activity)
    {
        $a = $this->activityOrFail($activity);

        return view('club_society.activities.show', [
            'activity' => Activities::detail((int) $a->pk, true),
            'full'     => true,
            'admin'    => true,
            'back'     => route('master.society.activities.index', ['course' => (int) $a->course_master_pk]),
            'crumb'    => 'Society Activities',
        ]);
    }

    /** E-21 Download list */
    public function participants($activity)
    {
        $a = $this->activityOrFail($activity);
        $detail = Activities::detail((int) $a->pk, true);

        $this->auditClubSociety('society_activity.participants_exported', ['activity_pk' => (int) $a->pk, 'rows' => $detail->participants->count()]);

        return Excel::download(new SocietyActivityParticipantsExport($detail),
            'Participants_' . Str::limit(preg_replace('/[^A-Za-z0-9]+/', '_', $detail->title), 60, '') . '.xlsx');
    }

    /** E-22: hide from Explore with a reason, or show again. Logged in the change log and the audit log. */
    public function visibility(Request $request, $activity)
    {
        $a = $this->activityOrFail($activity);
        $data = $request->validate([
            'hide'   => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:hide,1'],
        ], ['reason.required_if' => 'Give the reason for hiding this activity.']);

        $hide = (bool) $data['hide'];
        Activities::setHidden((int) $a->pk, $hide, $data['reason'] ?? null, Auth::id());

        $this->auditClubSociety($hide ? 'society_activity.hidden' : 'society_activity.shown', ['activity_pk' => (int) $a->pk]);

        return redirect()->route('master.society.activities.show', ['activity' => (int) $a->pk])
            ->with('success', $hide ? 'The activity is hidden from Explore Activities.' : 'The activity is shown in Explore Activities again.');
    }

    /** I-02: once the activity has ended, edits are the Super Admin's (and before, if needed). */
    public function edit($activity)
    {
        $a = $this->activityOrFail($activity);

        return $this->activityForm($this->bodyOf($a), $a, (int) $a->created_by_student_pk, $this->formRoutes($a), true);
    }

    public function update(Request $request, $activity)
    {
        $a = $this->activityOrFail($activity);
        $data = $this->activityInput($request, true);
        $saved = Activities::save((int) $a->pk, (int) $a->election_body_pk, null, $data, $request->file('photos', []), true, Auth::id(), true);

        $this->auditClubSociety('society_activity.updated_by_admin', ['activity_pk' => (int) $a->pk, 'on_the_spot' => $saved->spotAdded ?: null]);

        if ($spot = $this->spotFlash($saved)) {
            return redirect()->route('master.society.activities.edit', $a->pk)->with('sa_spot', $spot);
        }

        return redirect()->route('master.society.activities.show', $a->pk)->with('success', 'Changes saved. They are in the change log below.');
    }

    /** JSON for the form's OT search: OTs of the activity's course. */
    public function students(Request $request, $activity)
    {
        $a = $this->activityOrFail($activity);
        $term = mb_substr(trim((string) $request->query('q')), 0, 60);

        $house = $request->boolean('house') ? Activities::creatorHouse((int) $a->created_by_student_pk, (int) $a->course_master_pk) : null;

        return response()->json(['results' => mb_strlen($term) < 2 ? [] : Activities::courseStudents((int) $a->course_master_pk, $term, 20, [], $house->pk ?? null)->values()]);
    }

    /** E-15: an Excel or CSV list of OT codes. */
    public function upload(Request $request, $activity)
    {
        $a = $this->activityOrFail($activity);
        $request->validate(['list' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048']]);
        try {
            $sheets = Excel::toArray(new class implements \Maatwebsite\Excel\Concerns\ToArray { public function array(array $array): void {} }, $request->file('list'));
        } catch (\Throwable $e) {
            return response()->json(['message' => 'The file could not be read. Upload an Excel or CSV file with a column of OT codes.'], 422);
        }
        $house = $request->boolean('house') ? Activities::creatorHouse((int) $a->created_by_student_pk, (int) $a->course_master_pk) : null;
        $match = Activities::matchCodes((int) $a->course_master_pk, collect($sheets)->flatten()->take(5000)->all(), $house->pk ?? null);

        return response()->json([
            'results' => $match->found,
            'message' => $match->found->isEmpty() ? 'No OT code of ' . ($house ? $house->name : 'this course') . ' was found in the file.' : $match->found->count() . ' OTs found in the file.',
        ]);
    }

    private function bodyOf(object $a): object
    {
        $b = \Illuminate\Support\Facades\DB::table('election_body')->where('pk', $a->election_body_pk)->first(['pk', 'name', 'course_master_pk']);

        return (object) ['body' => (int) $b->pk, 'name' => (string) $b->name, 'course' => (int) $b->course_master_pk, 'position' => ''];
    }

    private function formRoutes(object $a): array
    {
        return [
            'action'   => route('master.society.activities.update', $a->pk),
            'back'     => route('master.society.activities.show', $a->pk),
            'students' => route('master.society.activities.students', $a->pk),
            'upload'   => route('master.society.activities.upload', $a->pk),
            'format'   => route('master.society.activities.upload_format'),
        ];
    }

    private function activityOrFail($activity): object
    {
        abort_unless(is_scalar($activity) && ctype_digit((string) $activity), 404);
        $a = Activities::find((int) $activity);
        // Drafts belong to the body until published (E-16).
        abort_unless($a && $a->status === 'PUBLISHED', 404);

        return $a;
    }

    private function pick($courses, $requested): ?int
    {
        $pks = $courses->pluck('pk');
        if (is_scalar($requested) && ctype_digit((string) $requested) && $pks->contains((int) $requested)) {
            return (int) $requested;
        }

        return $pks->first();
    }
}
