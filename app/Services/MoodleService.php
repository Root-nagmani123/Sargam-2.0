<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Every outbound call to the Moodle web service API goes through this class.
 *
 * Nothing else in the application should know the token exists. If you find
 * yourself reading config('moodle.token') anywhere else, that is the bug.
 */
class MoodleService
{
    /**
     * Functions this application is permitted to call.
     *
     * The browser must never be able to choose the wsfunction. If it could,
     * this proxy would become unrestricted access to every function the token
     * can reach - including write functions the page never intended to expose.
     */
    private const ALLOWED = [
        'core_webservice_get_site_info',
        'core_course_get_courses',
        'core_user_get_users_by_field',
        'core_enrol_get_enrolled_users',
        'gradereport_user_get_grade_items',
        'mod_assign_get_grades',
        'core_enrol_get_users_courses',
        // COE Gyan setup: the activities a faculty can pick for a component.
        'mod_assign_get_assignments',
        'mod_quiz_get_quizzes_by_courses',
    ];

    /**
     * Fields core_user_get_users_by_field accepts as a search key.
     *
     * Allowlisted here as well as in the controller: the field name is
     * caller-supplied, and this class is the last gate before it reaches
     * Moodle.
     */
    public const USER_FIELDS = ['id', 'idnumber', 'username', 'email'];

    /**
     * Low-level call. Returns the decoded body, or throws RuntimeException.
     *
     * @param  array<string, mixed>  $params
     * @return array<mixed>
     */
    public function call(string $function, array $params = []): array
    {
        if (! in_array($function, self::ALLOWED, true)) {
            throw new RuntimeException("Web service function not allowed: {$function}");
        }

        $base = config('moodle.url');

        // Blank, not null: `MOODLE_TOKEN=` in .env yields an empty string, so a
        // null check alone lets an unconfigured install make a pointless round
        // trip and come back with Moodle's "invalid token" instead.
        if (blank($base) || blank(config('moodle.token'))) {
            // Config cached before the keys existed is the usual cause, and it
            // otherwise surfaces as an unexplained invalidtoken from Moodle.
            throw new RuntimeException('Moodle integration is not configured.');
        }

        $endpoint = $base . '/webservice/rest/server.php';

        // array_merge, not the union operator: the credentials are appended
        // last so a caller-supplied key can never shadow wstoken or override
        // the allowlisted wsfunction.
        $payload = array_merge($params, [
            'wstoken' => config('moodle.token'),
            'wsfunction' => $function,
            'moodlewsrestformat' => 'json',
        ]);

        try {
            $response = Http::asForm()
                ->timeout(config('moodle.timeout'))
                ->connectTimeout(config('moodle.connect_timeout'))
                ->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            // Never log $params or $payload - the payload carries the token.
            Log::error('Moodle unreachable', ['function' => $function]);

            throw new RuntimeException('Could not reach the Moodle server.');
        }

        if ($response->failed()) {
            Log::error('Moodle HTTP error', [
                'function' => $function,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('Moodle returned HTTP ' . $response->status());
        }

        $data = $response->json();

        // Moodle answers 200 OK even when the call failed. The error is in the
        // body, not the status code. Without this check every error silently
        // becomes a valid-looking empty result.
        if (is_array($data) && isset($data['exception'])) {
            Log::warning('Moodle web service exception', [
                'function' => $function,
                'errorcode' => $data['errorcode'] ?? null,
            ]);

            throw new RuntimeException($data['message'] ?? 'Moodle web service error');
        }

        return is_array($data) ? $data : ['value' => $data];
    }

    /**
     * core_course_get_courses
     *
     * @param  int[]  $ids  Empty = all courses. That includes the site course
     *                      (id 1), which the caller is expected to filter out.
     * @return array<int, array<string, mixed>>
     */
    public function getCourses(array $ids = []): array
    {
        $options = [];

        if ($ids !== []) {
            // array_values() matters: Moodle rejects gapped or string keys,
            // it needs a sequential list.
            $options['ids'] = array_values(array_map('intval', $ids));
        }

        return $this->call('core_course_get_courses', ['options' => $options]);
    }

    /**
     * core_webservice_get_site_info - the cheapest call that proves the token,
     * the URL and the service wiring are all correct. Use it to diagnose.
     *
     * @return array<string, mixed>
     */
    public function getSiteInfo(): array
    {
        return $this->call('core_webservice_get_site_info');
    }

    /**
     * core_user_get_users_by_field - resolve Moodle users from a known key.
     * This is how a Sargam participant gets matched to a Moodle account.
     *
     * @param  string[]  $values
     * @return array<int, array<string, mixed>>
     */
    public function getUsersByField(string $field, array $values): array
    {
        if (! in_array($field, self::USER_FIELDS, true)) {
            throw new RuntimeException("Unsupported user lookup field: {$field}");
        }

        return $this->call('core_user_get_users_by_field', [
            'field' => $field,
            // Sequential keys required - Moodle rejects a gapped array.
            'values' => array_values($values),
        ]);
    }

    /**
     * core_enrol_get_enrolled_users - the participant list for one course.
     *
     * Returns full user records including email, phone and address. The
     * caller MUST field-filter before any of it reaches a browser.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEnrolledUsers(int $courseId): array
    {
        return $this->call('core_enrol_get_enrolled_users', [
            'courseid' => $courseId,
        ]);
    }

    /**
     * gradereport_user_get_grade_items - the marks themselves.
     *
     * This is the call Stage 11 (Evaluation & Marks Fetch) is built on.
     * Needs moodle/grade:viewall on the web service role, not just the
     * function added to the external service.
     *
     * @param  int|null  $userId  Null = every enrolled user.
     * @return array<string, mixed>
     */
    public function getGradeItems(int $courseId, ?int $userId = null): array
    {
        $params = ['courseid' => $courseId];

        // 0 is Moodle's "all users" sentinel, but sending it explicitly is
        // clearer than relying on the parameter being absent.
        $params['userid'] = $userId ?? 0;

        return $this->call('gradereport_user_get_grade_items', $params);
    }

    /**
     * mod_assign_get_grades - assignment grades straight from assign_grades.
     *
     * Takes assignment INSTANCE ids (assign.id), not course module ids. The
     * id= in mod/assign/view.php?id= is the cmid; passing it either returns
     * "No grades found" or, if it happens to equal another assignment's id,
     * that other assignment's grades.
     *
     * Needs mod/assign:viewgrades (or mod/assign:grade) in each assignment's
     * context. Without it Moodle does not throw - it drops the assignment and
     * adds a warning, so the caller must read 'warnings' as well as
     * 'assignments'.
     *
     * @param  int[]  $assignmentIds
     * @return array{assignments?: array<int, array<string, mixed>>, warnings?: array<int, array<string, mixed>>}
     */
    public function getAssignGrades(array $assignmentIds): array
    {
        return $this->call('mod_assign_get_grades', [
            // Sequential keys required - Moodle rejects a gapped array.
            'assignmentids' => array_values(array_unique(array_map('intval', $assignmentIds))),
        ]);
    }

    /**
     * mod_assign_get_assignments - the assignments of the given courses.
     *
     * Returns {courses: [{id, assignments: [{id, cmid, name, grade, ...}]}], warnings: []}.
     * A course the token's user cannot access comes back as a warning, not an error,
     * and assignments it cannot see are left out - read 'warnings' as well.
     * 'grade' > 0 is the maximum points; <= 0 means a scale (-scale id) or no grade.
     *
     * @param  int[]  $courseIds
     * @return array{courses?: array<int, array<string, mixed>>, warnings?: array<int, array<string, mixed>>}
     */
    public function getAssignments(array $courseIds): array
    {
        return $this->call('mod_assign_get_assignments', [
            // Sequential keys required - Moodle rejects a gapped array.
            'courseids' => array_values(array_unique(array_map('intval', $courseIds))),
            // Without this Moodle returns only courses the web service user is ENROLLED in
            // ("User is not enrolled or does not have requested capability"); with it, any
            // course the user can open (moodle/course:view) is read.
            'includenotenrolledcourses' => 1,
        ]);
    }

    /**
     * mod_quiz_get_quizzes_by_courses - the quizzes of the given courses.
     *
     * Returns {quizzes: [{id, course, coursemodule, name, grade, sumgrades, grademethod, ...}], warnings: []}.
     * Quizzes the token's user cannot view (mod/quiz:view) are left out silently.
     *
     * @param  int[]  $courseIds
     * @return array{quizzes?: array<int, array<string, mixed>>, warnings?: array<int, array<string, mixed>>}
     */
    public function getQuizzes(array $courseIds): array
    {
        return $this->call('mod_quiz_get_quizzes_by_courses', [
            'courseids' => array_values(array_unique(array_map('intval', $courseIds))),
        ]);
    }

    /**
     * core_enrol_get_users_courses - the courses one user is enrolled in.
     *
     * Moodle silently SKIPS any course the token's user cannot enter or see
     * participants in - no exception, no warning. A missing capability shows
     * up as a shorter list, not an error.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getUserCourses(int $userId): array
    {
        return $this->call('core_enrol_get_users_courses', [
            'userid' => $userId,
            // Skips a COUNT over every course's enrolments we never display.
            'returnusercount' => 0,
        ]);
    }
}
