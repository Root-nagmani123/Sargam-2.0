<?php

namespace App\Services\COE\Gyan;

/**
 * What the Gyan (Moodle) marks flow needs from Moodle. Each method mirrors one
 * Moodle web service function and returns its response shape, so the dummy
 * client (FakeGyanClient) and the real one are interchangeable.
 *
 * Every user is identified by USERNAME on the Sargam side: Sargam user ids and
 * Moodle user ids are different numbers (verified 2026-11-20 — 0 of 162 COE
 * students share an id, 152 share a username), so a Moodle id is only ever
 * obtained from Moodle, never typed in or sent by the browser.
 */
interface GyanClient
{
    /**
     * Courses the teacher (by Moodle username) is enrolled in.
     * Moodle: core_user_get_users_by_field + core_enrol_get_users_courses.
     *
     * @return list<array{id:int, shortname:string, fullname:string}>
     */
    public function teacherCourses(string $username): array;

    /**
     * Whether that user has a teaching capability in the course (not just enrolled
     * as a student). Moodle: core_enrol_get_enrolled_users with withcapability.
     */
    public function teaches(string $username, int $courseId): bool;

    /**
     * Assignments and quizzes of a course.
     * Moodle: mod_assign_get_assignments / mod_quiz_get_quizzes_by_courses.
     *
     * @return array{assign: list<array{id:int, cmid:int, name:string, grade:float}>, quiz: list<array{id:int, cmid:int, name:string, grade:float}>}
     */
    public function activities(int $courseId): array;

    /**
     * Moodle user ids by username; usernames with no Moodle account are absent.
     * Moodle: core_user_get_users_by_field (field = username).
     *
     * @param  string[]  $usernames
     * @return array<string, int>
     */
    public function userIds(array $usernames): array;

    /**
     * The course gradebook for every enrolled user — the official (final) marks.
     * Moodle: gradereport_user_get_grade_items (courseid, userid = 0).
     *
     * @return array{usergrades: list<array{userid:int, userfullname:string, gradeitems: list<array<string, mixed>>}>, warnings: list<array>}
     */
    public function gradebook(int $courseId): array;
}
