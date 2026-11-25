<?php

namespace App\Services\COE\Gyan;

use App\Services\MoodleService;
use RuntimeException;

/**
 * REAL Gyan (Moodle) client (config gyan.driver = moodle), built up one API at a time.
 * Every call goes through App\Services\MoodleService (allowlist, token server-side only).
 *
 * All live:
 *   - teacherCourses() / teaches(): active Gyan courses — core_course_get_courses.
 *   - activities(): assignments + quizzes of a course — mod_assign_get_assignments,
 *     mod_quiz_get_quizzes_by_courses.
 *   - userIds(): Gyan user ids by USERNAME — core_user_get_users_by_field (Sargam and
 *     Gyan user ids are different numbers; the username is the shared key).
 *   - gradebook(): the course gradebook, final marks for every enrolled user —
 *     gradereport_user_get_grade_items (userid 0). Needs moodle/grade:viewall and
 *     gradereport/user:view for the web service user in Gyan.
 *
 * Course list = every ACTIVE course (visible, not ended, not the site front page), not
 * yet only the faculty's own: that needs core_enrol_get_users_courses, which is not on
 * the Gyan web service yet.
 */
class MoodleGyanClient implements GyanClient
{
    /** Moodle's site course (front page) — never a teaching course. */
    private const SITE_COURSE_ID = 1;

    /** @var list<array{id:int, shortname:string, fullname:string}>|null  one Moodle call per request */
    private ?array $courses = null;

    /** @var array<int, array{assign: list<array>, quiz: list<array>}>  by course id, per request */
    private array $activities = [];

    /** Usernames per core_user_get_users_by_field call. */
    private const USER_CHUNK = 100;

    public function __construct(private MoodleService $moodle)
    {
    }

    public function teacherCourses(string $username): array
    {
        return $this->courses ??= $this->activeCourses();
    }

    public function teaches(string $username, int $courseId): bool
    {
        return in_array($courseId, array_column($this->teacherCourses($username), 'id'), true);
    }

    /**
     * Assignments and quizzes of the course, as {assign: [...], quiz: [...]} with
     * id (instance id = gradebook iteminstance), cmid, name and grade (max marks; null
     * for a scale or "no grade"). Sorted by name.
     */
    public function activities(int $courseId): array
    {
        return $this->activities[$courseId] ??= $this->loadActivities($courseId);
    }

    /**
     * Gyan user ids keyed by the Sargam username given. Moodle stores usernames in
     * lower case, so the match is case-insensitive; a username with no Gyan account
     * is simply absent.
     */
    public function userIds(array $usernames): array
    {
        $wanted = [];
        foreach ($usernames as $u) {
            $u = trim((string) $u);
            if ($u !== '') {
                $wanted[mb_strtolower($u)] = $u;
            }
        }

        $ids = [];
        $withoutUsername = 0;
        foreach (array_chunk(array_keys($wanted), self::USER_CHUNK) as $chunk) {
            try {
                $users = $this->moodle->getUsersByField('username', $chunk);
            } catch (RuntimeException $e) {
                throw new GyanException('Could not look up OTs in Gyan: '.$e->getMessage(), 502);
            }
            foreach ($users as $u) {
                if (! isset($u['username'])) {
                    $withoutUsername++; // Moodle hides it without moodle/user:viewalldetails

                    continue;
                }
                $key = mb_strtolower(trim((string) $u['username']));
                if (isset($wanted[$key]) && ! empty($u['id'])) {
                    $ids[$wanted[$key]] = (int) $u['id'];
                }
            }
        }

        if ($ids === [] && $withoutUsername > 0) {
            throw new GyanException('Gyan found the OTs but did not return their usernames, so they cannot be matched. '
                .'Give the Sargam web service user moodle/user:viewalldetails in its system role in Gyan.', 502);
        }

        // Moodle answers "no users" (not an error) when the web service user may not see
        // user details — every OT would then show as "No Gyan account". Say why instead.
        if ($wanted !== [] && $ids === []) {
            throw new GyanException('Gyan returned none of the '.count($wanted).' OTs. Either they have no Gyan account, or the '
                .'Sargam web service user in Gyan lacks moodle/user:viewdetails and moodle/user:viewalldetails (give them in its system role).', 502);
        }

        return $ids;
    }

    /** {usergrades: [{userid, gradeitems: [...]}], warnings: []} — as Moodle returns it. */
    public function gradebook(int $courseId): array
    {
        try {
            $result = $this->moodle->getGradeItems($courseId);
        } catch (RuntimeException $e) {
            throw new GyanException('Could not read marks from the Gyan gradebook: '.$e->getMessage(), 502);
        }

        return ['usergrades' => $result['usergrades'] ?? [], 'warnings' => $result['warnings'] ?? []];
    }

    private function loadActivities(int $courseId): array
    {
        try {
            $assigns = $this->moodle->getAssignments([$courseId]);
            $quizzes = $this->moodle->getQuizzes([$courseId]);
        } catch (RuntimeException $e) {
            throw new GyanException('Could not load assignments and quizzes from Gyan: '.$e->getMessage(), 502);
        }

        // A course the web service user cannot open comes back as a warning, not an error:
        // say so, or it would look like a course with no activities.
        foreach (array_merge($assigns['warnings'] ?? [], $quizzes['warnings'] ?? []) as $w) {
            if ((int) ($w['itemid'] ?? 0) === $courseId || ($w['item'] ?? '') === 'course') {
                throw new GyanException('Gyan did not allow reading this course: '.trim(strip_tags((string) ($w['message'] ?? 'no access'))), 502);
            }
        }
        // Assignments the web service user may not view come back as one warning each
        // (item "module") and are left out — an incomplete list must not pass for a full one.
        $hidden = count(array_filter($assigns['warnings'] ?? [], fn ($w) => ($w['item'] ?? '') === 'module'));
        if ($hidden > 0) {
            throw new GyanException("Gyan hid {$hidden} assignment(s) of this course from the Sargam web service user. "
                .'In Gyan, give that user mod/assign:view and mod/quiz:view (a system role), then try again.', 502);
        }

        $max = fn ($grade) => is_numeric($grade) && (float) $grade > 0 ? round((float) $grade, 2) : null;
        $sort = fn (array $list) => collect($list)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        $assign = collect($assigns['courses'] ?? [])
            ->filter(fn ($c) => (int) ($c['id'] ?? 0) === $courseId)
            ->flatMap(fn ($c) => $c['assignments'] ?? [])
            ->map(fn ($a) => [
                'id' => (int) $a['id'],
                'cmid' => (int) ($a['cmid'] ?? 0),
                'name' => trim(strip_tags((string) ($a['name'] ?? ''))),
                'grade' => $max($a['grade'] ?? null),
            ])->all();

        $quiz = collect($quizzes['quizzes'] ?? [])
            ->filter(fn ($q) => (int) ($q['course'] ?? 0) === $courseId)
            ->map(fn ($q) => [
                'id' => (int) $q['id'],
                'cmid' => (int) ($q['coursemodule'] ?? 0),
                'name' => trim(strip_tags((string) ($q['name'] ?? ''))),
                'grade' => $max($q['grade'] ?? null),
            ])->all();

        return ['assign' => $sort($assign), 'quiz' => $sort($quiz)];
    }

    /**
     * Active courses from core_course_get_courses: visible, started or not, and not
     * past their end date (enddate 0 = no end date). Sorted by full name.
     *
     * @return list<array{id:int, shortname:string, fullname:string}>
     */
    private function activeCourses(): array
    {
        try {
            $courses = $this->moodle->getCourses();
        } catch (RuntimeException $e) {
            // MoodleService messages never contain the token; it already logs the function name.
            throw new GyanException('Could not load courses from Gyan: '.$e->getMessage(), 502);
        }

        $now = time();

        return collect($courses)
            ->filter(fn ($c) => is_array($c)
                && (int) ($c['id'] ?? 0) !== self::SITE_COURSE_ID
                && (int) ($c['visible'] ?? 1) === 1
                && ((int) ($c['enddate'] ?? 0) === 0 || (int) $c['enddate'] >= $now))
            ->map(fn ($c) => [
                'id' => (int) $c['id'],
                'shortname' => trim(strip_tags((string) ($c['shortname'] ?? ''))),
                'fullname' => trim(strip_tags((string) ($c['displayname'] ?? $c['fullname'] ?? ''))),
            ])
            ->sortBy('fullname', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
