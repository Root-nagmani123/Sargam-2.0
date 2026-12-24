<?php

namespace App\Services\GoogleCalendar;

use App\Models\GcalShareTarget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who gets a timetable session on their Google Calendar.
 *
 * Officer Trainees: the same route the OT calendar takes (CalendarController::
 * scopeTimetableToUser): course_group_timetable_mapping → student_course_group_map
 * → student_master.email. Unlike the calendar, only active memberships count:
 * a trainee moved out of a group must not keep getting that group's invitations.
 *
 * Faculty: timetable.faculty_master and timetable.internal_faculty, which hold
 * faculty_master pks as a JSON array (["84"]), a bare pk (84) or a comma list;
 * the same three shapes scopeTimetableForFaculty() matches. Address:
 * faculty_master.email_id, else alternate_email_id.
 *
 * Then gcal_share_targets: a manual address a person added is included with
 * their own; an auto address they switched off (source auto, inactive) is left out.
 *
 * Everything is fetched for a batch of sessions at once: a fixed number of
 * queries however many sessions and people there are.
 */
class AttendeeResolver
{
    /**
     * @param  bool  $inviteStudents  false (config gcal.invite_students): trainees are
     *                                still listed on SessionAttendees, but their
     *                                addresses, own or manual, are not guests: they
     *                                get the session through their subscription feed.
     */
    public function __construct(private readonly bool $inviteStudents = true)
    {
    }

    /**
     * @param  Collection<int, object>  $rows  timetable rows with pk, faculty_master, internal_faculty
     * @return array<int, SessionAttendees>  keyed by timetable pk
     */
    public function forSessions(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $pks = $rows->pluck('pk')->map(fn ($pk) => (int) $pk)->all();

        // [timetable pk => [student pk => email]]
        $studentsBySession = [];
        DB::table('course_group_timetable_mapping as m')
            ->join('student_course_group_map as s', 's.group_type_master_course_master_map_pk', '=', 'm.group_pk')
            ->join('student_master as sm', 'sm.pk', '=', 's.student_master_pk')
            ->whereIn('m.timetable_pk', $pks)
            ->where('s.active_inactive', 1)
            ->select('m.timetable_pk', 'sm.pk as student_pk', 'sm.email')
            ->distinct()
            ->orderBy('m.timetable_pk')
            ->get()
            ->each(function ($r) use (&$studentsBySession) {
                $studentsBySession[(int) $r->timetable_pk][(int) $r->student_pk] = (string) $r->email;
            });

        // [timetable pk => list of faculty pks]
        $facultyPksBySession = [];
        foreach ($rows as $row) {
            $facultyPksBySession[(int) $row->pk] = array_values(array_unique(array_merge(
                self::parseIdList($row->faculty_master ?? null),
                self::parseIdList($row->internal_faculty ?? null)
            )));
        }

        $allFacultyPks = array_values(array_unique(array_merge([], ...array_values($facultyPksBySession))));
        $facultyEmails = $allFacultyPks
            ? DB::table('faculty_master')
                ->whereIn('pk', $allFacultyPks)
                ->get(['pk', 'email_id', 'alternate_email_id'])
                ->mapWithKeys(fn ($f) => [(int) $f->pk => trim((string) $f->email_id) !== '' ? (string) $f->email_id : (string) $f->alternate_email_id])
                ->all()
            : [];

        $allStudentPks = $this->inviteStudents
            ? array_values(array_unique(array_merge([], ...array_map('array_keys', array_values($studentsBySession)))))
            : [];
        [$manual, $optedOut] = $this->shareTargets($allStudentPks, $allFacultyPks);

        $result = [];
        foreach ($pks as $pk) {
            $students = $studentsBySession[$pk] ?? [];
            $faculty = [];
            foreach ($facultyPksBySession[$pk] ?? [] as $facultyPk) {
                $faculty[$facultyPk] = $facultyEmails[$facultyPk] ?? '';
            }

            $emails = [];
            $guests = [GcalShareTarget::PERSON_FACULTY => $faculty];
            if ($this->inviteStudents) {
                $guests[GcalShareTarget::PERSON_STUDENT] = $students;
            }
            foreach ($guests as $type => $people) {
                foreach ($people as $personPk => $email) {
                    $key = $type.':'.$personPk;
                    $own = strtolower(trim($email));
                    if ($own !== '' && ! isset($optedOut[$key][$own])) {
                        $emails[] = $own;
                    }
                    foreach ($manual[$key] ?? [] as $extra) {
                        $emails[] = $extra;
                    }
                }
            }

            $result[$pk] = new SessionAttendees(
                $students,
                $faculty,
                CalendarEventPayload::normaliseEmails($emails)
            );
        }

        return $result;
    }

    /**
     * faculty_master / internal_faculty → faculty pks.
     *
     * @return list<int>
     */
    public static function parseIdList(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_int($value)) {
            return $value > 0 ? [$value] : [];
        }

        $value = trim((string) $value);
        if ($value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            $items = $decoded;
        } elseif (is_int($decoded) || (is_string($decoded) && $decoded !== $value)) {
            $items = [$decoded];
        } else {
            $items = explode(',', $value);
        }

        $ids = [];
        foreach ($items as $item) {
            if (is_scalar($item) && preg_match('/^\s*(\d+)\s*$/', (string) $item, $m) && (int) $m[1] > 0) {
                $ids[(int) $m[1]] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  list<int>  $studentPks
     * @param  list<int>  $facultyPks
     * @return array{0: array<string, list<string>>, 1: array<string, array<string, true>>}
     *               [manual addresses by "type:pk", switched-off auto addresses by "type:pk"]
     */
    private function shareTargets(array $studentPks, array $facultyPks): array
    {
        if (! $studentPks && ! $facultyPks) {
            return [[], []];
        }

        $targets = GcalShareTarget::query()
            ->where(function ($q) use ($studentPks, $facultyPks) {
                if ($studentPks) {
                    $q->orWhere(fn ($s) => $s->where('person_type', GcalShareTarget::PERSON_STUDENT)->whereIn('person_pk', $studentPks));
                }
                if ($facultyPks) {
                    $q->orWhere(fn ($f) => $f->where('person_type', GcalShareTarget::PERSON_FACULTY)->whereIn('person_pk', $facultyPks));
                }
            })
            ->get(['person_type', 'person_pk', 'email', 'source', 'active']);

        $manual = [];
        $optedOut = [];
        foreach ($targets as $t) {
            $key = $t->person_type.':'.$t->person_pk;
            $email = strtolower(trim((string) $t->email));
            if ($t->source === GcalShareTarget::SOURCE_MANUAL && $t->active) {
                $manual[$key][] = $email;
            } elseif ($t->source === GcalShareTarget::SOURCE_AUTO && ! $t->active) {
                $optedOut[$key][$email] = true;
            }
        }

        return [$manual, $optedOut];
    }
}
