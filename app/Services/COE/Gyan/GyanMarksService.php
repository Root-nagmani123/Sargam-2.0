<?php

namespace App\Services\COE\Gyan;

use App\Jobs\COE\FetchGyanMarks;
use App\Models\COE\EvaluationMark;
use App\Models\COE\GyanActivityLink;
use App\Models\COE\GyanComponentLink;
use App\Models\COE\GyanFetchedMark;
use App\Models\COE\GyanSyncRun;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use App\Services\COE\ExamAttendance;
use App\Services\COE\ResultMarksService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gyan (Moodle) marks for COE drive components whose Evaluation Through is "Gyan":
 *
 *   1. configure  — faculty picks a Gyan course and its assignments / quizzes (saveConfig)
 *   2. fetch      — after the exam, marks of the drive's OTs are fetched into
 *                   coe_gyan_fetched_marks (startFetch -> FetchGyanMarks job -> runFetch)
 *   3. review     — fetched marks and the computed component mark (preview)
 *   4. apply      — complete component marks go to coe_evaluation_marks as DRAFT, through
 *                   ResultMarksService::entrySheet()/save() unchanged, so every existing
 *                   rule applies (exam over, CC approved, assigned OTs, approved marks locked)
 *
 * Every entry point goes through context(): the component must be a saved Gyan
 * component of a released drive, and the user must be its subject's mapped faculty
 * (or COE / Super Admin — ResultMarksService::seesAll). Course and activity ids
 * from the browser are re-checked against Gyan; Moodle user ids never come from
 * the browser — they are looked up by the OTs' Sargam usernames.
 */
class GyanMarksService
{
    public const SOURCE = 'Gyan';

    public function __construct(private ResultMarksService $results)
    {
    }

    public function client(): GyanClient
    {
        // fake = all dummy; moodle = real Gyan for what is live so far (MoodleGyanClient), dummy for the rest.
        return match (config('gyan.driver')) {
            'fake' => app(FakeGyanClient::class),
            'moodle' => app(MoodleGyanClient::class),
            default => throw new GyanException('Gyan integration is not configured.', 503),
        };
    }

    /* ───────────── Who may do what ───────────── */

    /**
     * The component and what the user may do with it.
     *
     * $requireGyan = false is for the Gyan Setup window, which opens the moment Gyan is
     * chosen in the setup table — before that row is saved. The component then only has
     * to exist and its subject be on the drive; fetching and using marks always require
     * the component saved with Evaluation Through = Gyan.
     *
     * @return array{drive: ExaminationDrive, map: ?ExaminationDriveComponentMap, subjectPk: int, componentPk: int, link: ?GyanComponentLink, canEdit: bool, teacher: string}
     */
    public function context(User $user, int $driveId, int $subjectPk, int $componentPk, bool $requireGyan = true): array
    {
        $drive = ExaminationDrive::with(['facultyMaps', 'componentMaps.component', 'componentMaps.subject'])->find($driveId);
        if (! $drive || $drive->status === ExaminationDrive::STATUS_DRAFT) {
            throw new GyanException('Examination drive not found.', 404);
        }

        $map = $drive->componentMaps->first(fn ($m) => (int) $m->subject_master_pk === $subjectPk
            && (int) $m->component_master_pk === $componentPk);
        if ($requireGyan && (! $map || $map->source !== self::SOURCE)) {
            throw new GyanException('This component is not evaluated through Gyan. Set Evaluation Through to Gyan and save the setup first.');
        }
        if (! $drive->facultyMaps->contains('subject_master_pk', $subjectPk)
            || ! DB::table('component_master')->where('pk', $componentPk)->exists()) {
            throw new GyanException('This subject or component is not on the drive.', 404);
        }

        $subjectFaculty = $drive->facultyMaps->where('subject_master_pk', $subjectPk)
            ->pluck('faculty_master_pk')->map(fn ($pk) => (int) $pk)->all();
        $mine = array_keys($this->results->facultyOf($user));
        $isSubjectFaculty = array_intersect($mine, $subjectFaculty) !== [];
        $isAdmin = $this->results->seesAll($user);
        if (! $isSubjectFaculty && ! $isAdmin) {
            throw new GyanException('You are not mapped to this subject on the drive.', 403);
        }

        // Same lock as the setup page: approved by the CC = view only for faculty; a closed drive for everyone.
        $canEdit = $drive->status !== ExaminationDrive::STATUS_CLOSED
            && ($isAdmin || $drive->cc_status !== ExaminationDrive::CC_APPROVED);

        // Gyan courses are those of the subject's faculty — the user, or (for COE / admin) the subject's faculty.
        $teacherPks = $isSubjectFaculty ? array_values(array_intersect($mine, $subjectFaculty)) : $subjectFaculty;
        $teacher = (string) DB::table('faculty_master as f')
            ->join('user_credentials as u', 'u.user_id', '=', 'f.employee_master_pk')
            ->whereIn('f.pk', $teacherPks ?: [0])
            ->orderBy('f.pk')
            ->value('u.user_name');

        $link = GyanComponentLink::with('activities')
            ->where('examination_drive_id', $drive->id)
            ->where('subject_master_pk', $subjectPk)
            ->where('component_master_pk', $componentPk)
            ->first();

        return ['drive' => $drive, 'map' => $map, 'subjectPk' => $subjectPk, 'componentPk' => $componentPk,
            'link' => $link, 'canEdit' => $canEdit, 'teacher' => trim($teacher)];
    }

    /**
     * Marks can be fetched / applied once marks entry is open: drive approved by the CC
     * and the component's exam over (same rule as ResultMarksService entry columns).
     */
    public function fetchBlockedReason(array $ctx): ?string
    {
        $drive = $ctx['drive'];
        if ($drive->status !== ExaminationDrive::STATUS_ACTIVE || $drive->cc_status !== ExaminationDrive::CC_APPROVED) {
            return 'Marks can be fetched once the drive is approved by the Course Coordinator.';
        }
        $map = $ctx['map'];
        $end = $map->slotEnd();
        $over = $end !== null
            ? $end->lte(now())
            : (($day = $map->exam_end_date ?? $map->exam_date ?? $drive->end_date) === null || $day->lte(today()));

        return $over ? null : 'Marks can be fetched after the exam of this component is over.';
    }

    /* ───────────── 1. Configure ───────────── */

    /** @return list<array{id:int, shortname:string, fullname:string}> */
    public function courses(array $ctx): array
    {
        if ($ctx['teacher'] === '') {
            throw new GyanException('No Sargam login is linked to the subject\'s faculty, so their Gyan courses cannot be found.');
        }

        return $this->client()->teacherCourses($ctx['teacher']);
    }

    /** Assignments and quizzes of a course the subject's faculty teaches. */
    public function activities(array $ctx, int $courseId): array
    {
        $this->assertTeaches($ctx, $courseId);

        return $this->client()->activities($courseId);
    }

    /**
     * Save the component's Gyan course and selected activities (replacing the previous
     * selection). An activity no longer selected loses its fetched marks; marks already
     * applied to coe_evaluation_marks are not touched.
     *
     * @param  int[]  $assignIds
     * @param  int[]  $quizIds
     */
    public function saveConfig(array $ctx, User $user, int $courseId, array $assignIds, array $quizIds): GyanComponentLink
    {
        if (! $ctx['canEdit']) {
            throw new GyanException('This drive has been approved by the Course Coordinator. The Gyan setup is view only.', 403);
        }
        $this->assertTeaches($ctx, $courseId);

        $course = collect($this->client()->teacherCourses($ctx['teacher']))->firstWhere('id', $courseId);
        $available = $this->client()->activities($courseId);
        $pick = function (string $type, array $ids) use ($available) {
            $byId = collect($available[$type] ?? [])->keyBy('id');
            $unknown = array_diff($ids, $byId->keys()->all());
            if ($unknown) {
                throw new GyanException('Some selected '.($type === 'assign' ? 'assignments' : 'quizzes').' are not in this Gyan course. Reload and select again.');
            }
            // A scale-graded (or ungraded) activity has no maximum marks, so it cannot be
            // turned into a component mark.
            $noPoints = array_filter($ids, fn ($id) => empty($byId[$id]['grade']));
            if ($noPoints) {
                throw new GyanException('"'.$byId[reset($noPoints)]['name'].'" is not graded in points in Gyan, so it cannot be used for marks.');
            }

            return array_map(fn ($id) => $byId[$id], $ids);
        };
        $assigns = $pick('assign', array_values(array_unique(array_map('intval', $assignIds))));
        $quizzes = $pick('quiz', array_values(array_unique(array_map('intval', $quizIds))));
        if ($assigns === [] && $quizzes === []) {
            throw new GyanException('Select at least one assignment or quiz.');
        }

        $facultyPk = array_key_first($this->results->facultyOf($user));

        return DB::transaction(function () use ($ctx, $user, $facultyPk, $course, $courseId, $assigns, $quizzes) {
            $link = GyanComponentLink::lockForUpdate()->firstOrNew([
                'examination_drive_id' => $ctx['drive']->id,
                'subject_master_pk' => $ctx['subjectPk'],
                'component_master_pk' => $ctx['componentPk'],
            ]);
            $changedCourse = $link->exists && (int) $link->moodle_course_id !== $courseId;
            $link->fill([
                'faculty_master_pk' => $facultyPk ?? $link->faculty_master_pk,
                'moodle_course_id' => $courseId,
                'moodle_course_name' => $course['fullname'] ?? null,
                'aggregation' => GyanComponentLink::AGGREGATION_SUM_SCALED,
                'updated_by' => $user->user_id,
            ]);
            if (! $link->exists) {
                $link->created_by = $user->user_id;
            }
            $link->save();

            // A different course: nothing selected before still applies.
            if ($changedCourse) {
                $link->activities()->delete();
            }

            $keep = [];
            foreach (['assign' => $assigns, 'quiz' => $quizzes] as $type => $list) {
                foreach ($list as $a) {
                    $activity = GyanActivityLink::updateOrCreate(
                        ['gyan_component_link_id' => $link->id, 'activity_type' => $type, 'moodle_instance_id' => (int) $a['id']],
                        ['moodle_cmid' => $a['cmid'] ?? null, 'name' => (string) $a['name'], 'grade_max' => $a['grade'] ?? null, 'missing_since' => null]
                    );
                    $keep[] = $activity->id;
                }
            }
            GyanActivityLink::where('gyan_component_link_id', $link->id)->whereNotIn('id', $keep)->delete();

            return $link->load('activities');
        });
    }

    private function assertTeaches(array $ctx, int $courseId): void
    {
        if ($ctx['teacher'] === '' || ! $this->client()->teaches($ctx['teacher'], $courseId)) {
            throw new GyanException('This Gyan course is not one of the subject faculty\'s courses.', 403);
        }
    }

    /* ───────────── 2. Fetch ───────────── */

    /** Start a fetch for the component; refuses while another one is running. */
    public function startFetch(array $ctx, User $user): GyanSyncRun
    {
        $link = $ctx['link'];
        if (! $link || $link->activities->isEmpty()) {
            throw new GyanException('Configure the Gyan course and activities for this component first.');
        }
        if ($reason = $this->fetchBlockedReason($ctx)) {
            throw new GyanException($reason);
        }

        $run = DB::transaction(function () use ($link, $user) {
            GyanComponentLink::whereKey($link->id)->lockForUpdate()->first();
            $running = GyanSyncRun::where('gyan_component_link_id', $link->id)->where('status', GyanSyncRun::RUNNING)->latest('id')->first();
            if ($running) {
                if ($running->started_at && $running->started_at->gt(now()->subMinutes((int) config('gyan.stale_run_minutes', 10)))) {
                    throw new GyanException('A fetch for this component is already running. Please wait for it to finish.', 409);
                }
                $running->update(['status' => GyanSyncRun::FAILED, 'error' => 'Did not finish (timed out).', 'finished_at' => now()]);
            }

            return GyanSyncRun::create([
                'gyan_component_link_id' => $link->id,
                'examination_drive_id' => $link->examination_drive_id,
                'trigger' => 'manual',
                'status' => GyanSyncRun::RUNNING,
                'triggered_by' => $user->user_id,
                'started_at' => now(),
            ]);
        });

        // With QUEUE_CONNECTION=sync this runs now, inside the request; with a queue worker, in the background.
        FetchGyanMarks::dispatch($run->id, $link->id);

        return $run->fresh();
    }

    /**
     * The fetch itself (from the job). Existing fetched marks are replaced only when the
     * whole fetch succeeds; a Gyan failure leaves them as they were.
     */
    public function runFetch(int $runId): void
    {
        $run = GyanSyncRun::find($runId);
        if (! $run || $run->status !== GyanSyncRun::RUNNING) {
            return;
        }

        try {
            $link = GyanComponentLink::with('activities')->findOrFail($run->gyan_component_link_id);
            $drive = ExaminationDrive::findOrFail($link->examination_drive_id);
            $stillGyan = ExaminationDriveComponentMap::where('examination_drive_id', $drive->id)
                ->where('subject_master_pk', $link->subject_master_pk)
                ->where('component_master_pk', $link->component_master_pk)
                ->where('source', self::SOURCE)->exists();
            if (! $stillGyan) {
                throw new GyanException('This component is no longer evaluated through Gyan.');
            }

            $client = $this->client();
            $participants = $this->results->participants($drive);

            // OT -> Sargam username -> Gyan user id (by username, never by id).
            $usernames = DB::table('user_credentials')->where('user_category', 'S')
                ->whereIn('user_id', array_keys($participants) ?: [0])
                ->groupBy('user_id')->select('user_id', DB::raw('min(user_name) as user_name'))
                ->pluck('user_name', 'user_id')->map(fn ($u) => trim((string) $u))->filter()->all();
            $moodleIds = $client->userIds(array_values($usernames));

            $available = $client->activities((int) $link->moodle_course_id);
            $gradebook = $client->gradebook((int) $link->moodle_course_id);

            // [module][instance][moodle user id] => grade item
            $grades = [];
            foreach ($gradebook['usergrades'] ?? [] as $ug) {
                foreach ($ug['gradeitems'] ?? [] as $gi) {
                    if (($gi['itemtype'] ?? null) !== 'mod' || ! in_array($gi['itemmodule'] ?? null, ['assign', 'quiz'], true)) {
                        continue; // course / category totals, other activity types
                    }
                    $grades[$gi['itemmodule']][(int) $gi['iteminstance']][(int) $ug['userid']] = $gi;
                }
            }

            $now = now();
            $counts = ['graded' => 0, 'not_graded' => 0, 'unmapped' => 0];
            $rows = [];
            $missing = [];
            foreach ($link->activities as $activity) {
                $exists = collect($available[$activity->activity_type] ?? [])->contains('id', $activity->moodle_instance_id);
                $missing[$activity->id] = ! $exists;
                foreach (array_keys($participants) as $studentPk) {
                    $username = $usernames[$studentPk] ?? null;
                    $moodleId = $username !== null ? ($moodleIds[$username] ?? null) : null;
                    $item = $moodleId ? ($grades[$activity->activity_type][$activity->moodle_instance_id][$moodleId] ?? null) : null;

                    $state = match (true) {
                        $moodleId === null => GyanFetchedMark::UNMAPPED,
                        $item === null => GyanFetchedMark::NOT_ENROLLED,
                        (bool) ($item['gradeneedsupdate'] ?? false) => GyanFetchedMark::NEEDS_UPDATE,
                        ($item['graderaw'] ?? null) === null => GyanFetchedMark::NOT_GRADED,
                        default => GyanFetchedMark::GRADED,
                    };
                    $counts[match ($state) {
                        GyanFetchedMark::GRADED => 'graded',
                        GyanFetchedMark::UNMAPPED => 'unmapped',
                        default => 'not_graded',
                    }]++;

                    $rows[] = [
                        'gyan_activity_link_id' => $activity->id,
                        'student_master_pk' => $studentPk,
                        'moodle_user_id' => $moodleId,
                        'grade_raw' => $state === GyanFetchedMark::GRADED ? round((float) $item['graderaw'], 2) : null,
                        'grade_max' => isset($item['grademax']) ? (float) $item['grademax'] : $activity->grade_max,
                        'state' => $state,
                        'is_hidden' => (bool) ($item['gradeishidden'] ?? false),
                        'is_overridden' => (bool) ($item['gradeisoverridden'] ?? false),
                        'graded_at' => ! empty($item['gradedategraded']) ? date('Y-m-d H:i:s', (int) $item['gradedategraded']) : null,
                        'sync_run_id' => $run->id,
                        'fetched_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::transaction(function () use ($link, $rows, $missing, $now, $run, $participants, $counts) {
                // Replace this component's fetched marks in one go: an OT no longer on the drive drops out.
                GyanFetchedMark::whereIn('gyan_activity_link_id', $link->activities->pluck('id'))->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    GyanFetchedMark::insert($chunk);
                }
                foreach ($missing as $activityId => $isMissing) {
                    GyanActivityLink::whereKey($activityId)->update(['missing_since' => $isMissing ? DB::raw('COALESCE(missing_since, NOW())') : null]);
                }
                $run->update($counts + [
                    'status' => GyanSyncRun::COMPLETED,
                    'students_total' => count($participants),
                    'finished_at' => $now,
                ]);
            });
        } catch (Throwable $e) {
            // Never log names, marks or credentials: ids and the exception type only.
            Log::warning('Gyan marks fetch failed', ['run' => $runId, 'error' => class_basename($e)]);
            $run->update([
                'status' => GyanSyncRun::FAILED,
                'error' => $e instanceof GyanException ? $e->getMessage() : 'Could not fetch marks from Gyan. Try again later.',
                'finished_at' => now(),
            ]);
        }
    }

    /* ───────────── 3. Review ───────────── */

    /**
     * Fetched marks of the component: one row per OT with each activity's grade, the
     * computed component mark, and the mark already in Sargam.
     */
    public function preview(array $ctx): array
    {
        $link = $ctx['link'];
        $map = $ctx['map'];
        $drive = $ctx['drive'];
        $participants = $this->results->participants($drive);
        $activities = $link ? $link->activities : collect();
        $fetched = $link
            ? GyanFetchedMark::whereIn('gyan_activity_link_id', $activities->pluck('id'))->get()
                ->groupBy('student_master_pk')->map(fn ($g) => $g->keyBy('gyan_activity_link_id'))
            : collect();
        $saved = EvaluationMark::where('examination_drive_id', $drive->id)
            ->where('subject_master_pk', $map->subject_master_pk)
            ->where('component_master_pk', $map->component_master_pk)
            ->get()->keyBy(fn ($m) => (int) $m->student_master_pk);

        $rows = [];
        $ready = 0;
        foreach ($participants as $pk => $p) {
            $cells = [];
            foreach ($activities as $a) {
                $f = $fetched[$pk][$a->id] ?? null;
                $cells[$a->id] = $f ? [
                    'state' => $f->state,
                    'label' => GyanFetchedMark::STATE_LABELS[$f->state] ?? $f->state,
                    'grade' => $f->grade_raw,
                    'max' => $f->grade_max,
                    'hidden' => $f->is_hidden,
                    'overridden' => $f->is_overridden,
                ] : null;
            }
            $mark = $this->componentMark($activities, $cells, (float) $map->max_marks);
            $existing = $saved[$pk] ?? null;
            if ($mark !== null && ! $existing?->isApproved()) {
                $ready++;
            }
            $rows[] = [
                'student' => $pk,
                'code' => $p['code'],
                'cells' => $cells,
                'mark' => $mark,
                'sargam' => $existing ? [
                    'value' => $existing->is_absent ? 'AB' : $existing->marks,
                    'approved' => $existing->isApproved(),
                ] : null,
            ];
        }

        $run = $link?->lastRun();

        return [
            'configured' => (bool) $link,
            'course' => $link ? ['id' => $link->moodle_course_id, 'name' => $link->moodle_course_name] : null,
            'activities' => $activities->map(fn ($a) => [
                'id' => $a->id, 'type' => $a->typeLabel(), 'name' => $a->name, 'moodle_id' => $a->moodle_instance_id,
                'max' => $a->grade_max, 'missing' => $a->missing_since !== null,
            ])->values()->all(),
            'componentMax' => (float) $map->max_marks,
            'rows' => $rows,
            'ready' => $ready,
            'run' => $run ? [
                'status' => $run->status, 'error' => $run->error,
                'at' => optional($run->finished_at ?? $run->started_at)->format('d-m-Y h:i A'),
                'students' => $run->students_total, 'graded' => $run->graded,
                'not_graded' => $run->not_graded, 'unmapped' => $run->unmapped,
            ] : null,
            'fetchBlocked' => $this->fetchBlockedReason($ctx),
        ];
    }

    /**
     * Component mark from the selected activities: total obtained / total maximum ×
     * component max marks (sum_scaled). Null until every activity has a grade —
     * an ungraded or missing activity never counts as zero.
     */
    public function componentMark($activities, array $cells, float $componentMax): ?float
    {
        $got = 0.0;
        $max = 0.0;
        foreach ($activities as $a) {
            if ($a->missing_since !== null) {
                continue; // deleted in Gyan: left out, and shown as such
            }
            $cell = $cells[$a->id] ?? null;
            if (! $cell || $cell['state'] !== GyanFetchedMark::GRADED || ! $cell['max']) {
                return null;
            }
            $got += (float) $cell['grade'];
            $max += (float) $cell['max'];
        }

        return $max > 0 ? round($got / $max * $componentMax, 2) : null;
    }

    /* ───────────── 4. Apply ───────────── */

    /**
     * Put the complete component marks into Sargam as DRAFT marks, through the normal
     * marks entry (ResultMarksService) — which enforces the exam / CC gate, the OTs the
     * user is assigned to, and never touches approved marks.
     *
     * @return array{saved:int, skipped:int}
     */
    public function apply(array $ctx, User $user): array
    {
        if ($reason = $this->fetchBlockedReason($ctx)) {
            throw new GyanException($reason);
        }
        $link = $ctx['link'] ?? throw new GyanException('Configure and fetch Gyan marks first.');
        $key = $link->columnKey();

        $sheet = $this->results->entrySheet($user, (int) $ctx['drive']->course_master_pk, (int) $link->subject_master_pk, $key);
        if ($sheet['componentKey'] !== $key || count($sheet['columns']) !== 1) {
            throw new GyanException('You are not assigned to marks entry on this component.', 403);
        }
        $allowed = array_flip($sheet['columns'][0]['students']);
        // Result Entry takes no mark for an OT whose attendance COE has not marked on Attendance
        // Records yet, and refuses the whole save over one such OT. Leave those OTs out here (as
        // approved marks are) and name them, so the others' marks are still used.
        $attendance = (new ExamAttendance($this->results))->forColumns($sheet['columns'])['status'][$key] ?? [];

        $preview = $this->preview($ctx);
        $input = [];
        $skipped = 0;
        $noAttendance = [];
        foreach ($preview['rows'] as $row) {
            if ($row['mark'] === null || ($row['sargam']['approved'] ?? false) || ! isset($allowed[$row['student']])) {
                $skipped++;

                continue;
            }
            if (! isset($attendance[(int) $row['student']])) {
                $noAttendance[] = (string) $row['code'];

                continue;
            }
            $input[$key][$row['student']] = rtrim(rtrim(number_format($row['mark'], 2, '.', ''), '0'), '.');
        }
        if ($input === []) {
            throw new GyanException($noAttendance !== []
                ? 'Attendance is not marked on Attendance Records yet for '.self::codeList($noAttendance).'. COE must mark it before their Gyan marks can be used.'
                : 'No complete Gyan marks to use yet. Fetch again once all activities are graded.');
        }

        $result = $this->results->save($user, $sheet['columns'], $input, false);
        if ($result['errors']) {
            throw new GyanException($result['errors']['_'] ?? 'Some Gyan marks could not be used: '.implode(' ', array_slice(array_values($result['errors']), 0, 3)));
        }

        return ['saved' => $result['saved'], 'skipped' => $skipped, 'no_attendance' => $noAttendance];
    }

    /** "UC-0001, UC-0002 … and 3 more" */
    private static function codeList(array $codes, int $show = 10): string
    {
        $more = count($codes) - $show;

        return implode(', ', array_slice($codes, 0, $show)).($more > 0 ? " and {$more} more" : '');
    }
}
