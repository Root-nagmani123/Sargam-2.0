<?php

namespace App\Services\COE\Gyan;

/**
 * DUMMY Gyan client (config gyan.driver = fake) — for building and testing the
 * flow before the Moodle web service is ready. No network call is made.
 *
 * Responses have the same shape as the Moodle functions they stand in for, and
 * are deterministic (the same student always gets the same dummy marks), so
 * fetching again changes nothing. Built-in cases to test against:
 *   - about 1 username in 12 has no Gyan account          -> "Not in Gyan"
 *   - about 1 grade in 10 is not graded yet (graderaw null) -> "Not graded"
 *   - a few grades are hidden / overridden in the gradebook -> flagged
 *   - the gradebook also carries the course total item, which must be ignored
 *
 * Replace with the real client by switching GYAN_DRIVER once the Moodle side is set up.
 */
class FakeGyanClient implements GyanClient
{
    /** Courses every teacher "has" in the dummy Gyan. */
    private const COURSES = [
        ['id' => 9101, 'shortname' => 'GYAN-PP', 'fullname' => 'Gyan Demo — Public Policy & Governance'],
        ['id' => 9102, 'shortname' => 'GYAN-LAW', 'fullname' => 'Gyan Demo — Law & Administration'],
        ['id' => 9103, 'shortname' => 'GYAN-FIN', 'fullname' => 'Gyan Demo — Public Finance'],
    ];

    /** [name, max grade] — assignments and quizzes created in every dummy course. */
    private const ASSIGNMENTS = [['Assignment 1 — Case Study', 20], ['Assignment 2 — Policy Brief', 25], ['Assignment 3 — Field Report', 50]];

    private const QUIZZES = [['Quiz 1 — Constitution', 10], ['Quiz 2 — Administrative Law', 20], ['Quiz 3 — Ethics', 10]];

    /** Moodle ids handed out by userIds(): the dummy course "enrols" exactly these users. */
    private array $enrolled = [];

    public function teacherCourses(string $username): array
    {
        return self::COURSES;
    }

    public function teaches(string $username, int $courseId): bool
    {
        return in_array($courseId, array_column(self::COURSES, 'id'), true);
    }

    public function activities(int $courseId): array
    {
        if (! $this->teaches('', $courseId)) {
            return ['assign' => [], 'quiz' => []];
        }

        return $this->activitiesFor($courseId);
    }

    /**
     * The dummy assignments / quizzes for ANY course id — also used by MoodleGyanClient
     * while only its course list is live, so a real Gyan course still gets activities.
     */
    public function activitiesFor(int $courseId): array
    {
        $make = fn (array $list, int $base) => array_map(fn ($item, $i) => [
            'id' => $courseId * 10 + $base + $i,       // instance id (assign.id / quiz.id)
            'cmid' => $courseId * 100 + $base + $i,    // course module id (view.php?id=)
            'name' => $item[0],
            'grade' => (float) $item[1],
        ], $list, array_keys($list));

        return ['assign' => $make(self::ASSIGNMENTS, 1), 'quiz' => $make(self::QUIZZES, 5)];
    }

    public function userIds(array $usernames): array
    {
        $ids = [];
        foreach (array_unique($usernames) as $username) {
            $h = crc32(strtolower($username));
            if ($h % 12 === 0) {
                continue; // no Gyan account for this username
            }
            $ids[$username] = 20000 + $h % 9000;
        }
        $this->enrolled = array_values(array_unique(array_merge($this->enrolled, array_values($ids))));

        return $ids;
    }

    public function gradebook(int $courseId): array
    {
        return $this->gradebookFor($courseId, $this->activitiesFor($courseId));
    }

    /**
     * Dummy gradebook for the given activities — MoodleGyanClient passes the REAL Gyan
     * assignments / quizzes here while marks are still dummy, so their ids match.
     *
     * @param  array{assign: list<array>, quiz: list<array>}  $acts
     */
    public function gradebookFor(int $courseId, array $acts): array
    {
        $usergrades = [];
        foreach ($this->enrolled as $userId) {
            $items = [];
            foreach (['assign' => $acts['assign'], 'quiz' => $acts['quiz']] as $module => $list) {
                foreach ($list as $a) {
                    $h = crc32("{$userId}:{$module}:{$a['id']}");
                    $graded = $h % 10 !== 0;
                    $items[] = [
                        'id' => $a['cmid'] + 50000,
                        'itemname' => $a['name'],
                        'itemtype' => 'mod',
                        'itemmodule' => $module,
                        'iteminstance' => $a['id'],
                        'cmid' => $a['cmid'],
                        'graderaw' => $graded ? round($a['grade'] * (0.45 + ($h % 55) / 100), 2) : null,
                        'grademin' => 0.0,
                        'grademax' => $a['grade'],
                        'gradedategraded' => $graded ? 1763000000 + $h % 900000 : null,
                        'gradeishidden' => $graded && $h % 37 === 0,
                        'gradeisoverridden' => $graded && $h % 29 === 0,
                        'gradeneedsupdate' => false,
                        'status' => '',
                    ];
                }
            }
            // The course total — not an activity; the caller must skip it.
            $items[] = ['id' => 1, 'itemname' => null, 'itemtype' => 'course', 'itemmodule' => null, 'iteminstance' => $courseId,
                'cmid' => null, 'graderaw' => null, 'grademin' => 0.0, 'grademax' => 100.0, 'gradedategraded' => null,
                'gradeishidden' => false, 'gradeisoverridden' => false, 'gradeneedsupdate' => false, 'status' => ''];

            $usergrades[] = ['userid' => $userId, 'userfullname' => 'Gyan user '.$userId, 'gradeitems' => $items];
        }

        return ['usergrades' => $usergrades, 'warnings' => []];
    }
}
