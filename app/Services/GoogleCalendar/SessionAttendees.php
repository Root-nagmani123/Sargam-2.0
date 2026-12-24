<?php

namespace App\Services\GoogleCalendar;

/**
 * The people of one session and the addresses its Google event goes to.
 */
final class SessionAttendees
{
    /**
     * @param  array<int, string>  $students  student_master pk → email as stored ('' when none)
     * @param  array<int, string>  $faculty  faculty_master pk → email as stored ('' when none)
     * @param  list<string>  $emails  final guest list: valid, lower-cased, de-duplicated
     */
    public function __construct(
        public readonly array $students,
        public readonly array $faculty,
        public readonly array $emails,
    ) {
    }

    /** People in the session that no invitation can reach. */
    public function unreachableCount(): int
    {
        $count = 0;
        foreach ([$this->students, $this->faculty] as $people) {
            foreach ($people as $email) {
                if (CalendarEventPayload::normaliseEmails([$email]) === []) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
