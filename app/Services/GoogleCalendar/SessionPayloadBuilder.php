<?php

namespace App\Services\GoogleCalendar;

use App\Support\Timetable\SessionTiming;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Timetable rows → SessionPlan: what each session's Google event should be.
 *
 * Reads the database only; never calls Google. A batch of sessions costs a
 * fixed number of queries (rows, shift masters, faculty names, group names,
 * plus AttendeeResolver's).
 *
 * The event mirrors the My Timetable card: title = subject_topic, time as
 * SessionTiming resolves it, venue as location, and course, subject, faculty
 * and group in the description. A row's break_* fields are the calendar's
 * separate break tiles and are not sent.
 */
class SessionPayloadBuilder
{
    /**
     * @param  list<int>  $pilotCourseIds  empty: every course
     */
    public function __construct(
        private readonly AttendeeResolver $attendees,
        private readonly string $timezone,
        private readonly array $pilotCourseIds = [],
        private readonly bool $skipInactive = false,
    ) {
    }

    /**
     * @param  iterable<int>  $timetablePks
     * @param  bool  $withAttendees  false for the subscription feed, which needs no
     *                               guest list: skips the per-session people queries
     * @return array<int, SessionPlan>  keyed by timetable pk, one per pk asked for
     */
    public function plansFor(iterable $timetablePks, bool $withAttendees = true): array
    {
        $pks = [];
        foreach ($timetablePks as $pk) {
            if ((int) $pk > 0) {
                $pks[(int) $pk] = true;
            }
        }
        $pks = array_keys($pks);
        if (! $pks) {
            return [];
        }

        $rows = $this->rows($pks);
        $masters = SessionTiming::loadMasters();
        $attendees = $withAttendees
            ? $this->attendees->forSessions($rows->values())
            : array_fill_keys($rows->keys()->all(), new SessionAttendees([], [], []));
        $facultyNames = $this->facultyNames($rows);
        $groupNames = $this->groupNames($rows);

        $plans = [];
        foreach ($pks as $pk) {
            $row = $rows->get($pk);
            $plans[$pk] = $row
                ? $this->plan($row, $masters, $attendees[$pk], $facultyNames, $groupNames)
                : SessionPlan::cancel($pk, 'Session no longer in the timetable.');
        }

        return $plans;
    }

    /**
     * Sessions on the dates from..to (both included) that the sync covers.
     *
     * @return list<int>
     */
    public function timetablePksBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $query = DB::table('timetable')
            ->whereDate('START_DATE', '>=', $from->toDateString())
            ->whereDate('START_DATE', '<=', $to->toDateString())
            ->orderBy('START_DATE')
            ->orderBy('pk');

        if ($this->pilotCourseIds) {
            $query->whereIn('course_master_pk', $this->pilotCourseIds);
        }

        return $query->pluck('pk')->map(fn ($pk) => (int) $pk)->all();
    }

    /**
     * One Officer Trainee's sessions on the dates from..to: the sessions of the
     * groups they are an active member of (AttendeeResolver's rule).
     *
     * @return list<int>
     */
    public function timetablePksForStudent(int $studentPk, CarbonInterface $from, CarbonInterface $to): array
    {
        $query = DB::table('timetable as t')
            ->join('course_group_timetable_mapping as m', 'm.timetable_pk', '=', 't.pk')
            ->join('student_course_group_map as s', 's.group_type_master_course_master_map_pk', '=', 'm.group_pk')
            ->where('s.student_master_pk', $studentPk)
            ->where('s.active_inactive', 1)
            ->whereDate('t.START_DATE', '>=', $from->toDateString())
            ->whereDate('t.START_DATE', '<=', $to->toDateString())
            ->distinct()
            ->orderBy('t.pk');

        if ($this->pilotCourseIds) {
            $query->whereIn('t.course_master_pk', $this->pilotCourseIds);
        }

        return $query->pluck('t.pk')->map(fn ($pk) => (int) $pk)->all();
    }

    /**
     * One faculty member's sessions on the dates from..to: teaching or supporting,
     * in any of the shapes faculty_master / internal_faculty hold (the rule of
     * CalendarController::scopeTimetableForFaculty).
     *
     * @return list<int>
     */
    public function timetablePksForFaculty(int $facultyPk, CarbonInterface $from, CarbonInterface $to): array
    {
        $query = DB::table('timetable')
            ->whereDate('START_DATE', '>=', $from->toDateString())
            ->whereDate('START_DATE', '<=', $to->toDateString())
            ->where(function ($q) use ($facultyPk) {
                $q->where('faculty_master', (string) $facultyPk)
                    ->orWhereRaw('JSON_CONTAINS(COALESCE(NULLIF(faculty_master, ""), "[]"), ?)', ['"'.$facultyPk.'"'])
                    ->orWhereRaw('FIND_IN_SET(?, faculty_master)', [$facultyPk])
                    ->orWhereRaw('JSON_CONTAINS(COALESCE(NULLIF(internal_faculty, ""), "[]"), ?)', ['"'.$facultyPk.'"'])
                    ->orWhereRaw('FIND_IN_SET(?, internal_faculty)', [$facultyPk]);
            })
            ->orderBy('pk');

        if ($this->pilotCourseIds) {
            $query->whereIn('course_master_pk', $this->pilotCourseIds);
        }

        return $query->pluck('pk')->map(fn ($pk) => (int) $pk)->all();
    }

    private function plan(object $row, Collection $masters, SessionAttendees $attendees, array $facultyNames, array $groupNames): SessionPlan
    {
        $pk = (int) $row->pk;

        if ($this->pilotCourseIds && ! in_array((int) $row->course_master_pk, $this->pilotCourseIds, true)) {
            return SessionPlan::skip($pk, 'Course is not in the Google Calendar pilot.', quiet: true);
        }

        // The timetable form's "Send to Google Calendar" switch, off for this session.
        if ($row->send_to_google !== null && ! (bool) $row->send_to_google) {
            return SessionPlan::cancel($pk, 'Not sent to Google Calendar: switched off for this session on the timetable form.');
        }

        if ($this->skipInactive && (int) $row->active_inactive !== 1) {
            return SessionPlan::cancel($pk, 'Session is marked inactive.');
        }

        $timing = SessionTiming::resolve($row, $masters);
        if ($timing['source'] === SessionTiming::SOURCE_FALLBACK) {
            // The portal would show this as an all-day tile; inviting people to
            // an all-day event for what is really a timed class would mislead.
            return SessionPlan::skip($pk, 'Session time cannot be read: "'.mb_substr((string) $row->class_session, 0, 100).'".');
        }

        try {
            $payload = new CalendarEventPayload(
                timetablePk: $pk,
                summary: $this->summary($row),
                start: $timing['allDay']
                    ? CarbonImmutable::parse($timing['start'], $this->timezone)
                    : CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $timing['start'], $this->timezone),
                end: $timing['allDay']
                    // SessionTiming's all-day end is exclusive; the payload's is the last day.
                    ? CarbonImmutable::parse($timing['end'], $this->timezone)->subDay()
                    : CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', $timing['end'], $this->timezone),
                allDay: $timing['allDay'],
                location: $this->clean($row->venue_name ?? null),
                description: $this->description($row, $facultyNames, $groupNames),
                // Test mode (GCAL_ONLY_EMAILS) keeps only the listed addresses.
                attendees: RecipientAllowlist::filter($attendees->emails),
            );
        } catch (InvalidArgumentException $e) {
            return SessionPlan::skip($pk, $e->getMessage());
        }

        return SessionPlan::sync($payload, $attendees);
    }

    /** @return Collection<int, object> keyed by pk */
    private function rows(array $pks): Collection
    {
        return DB::table('timetable as t')
            ->leftJoin('venue_master as v', 'v.venue_id', '=', 't.venue_id')
            ->leftJoin('course_master as c', 'c.pk', '=', 't.course_master_pk')
            ->leftJoin('subject_master as s', 's.pk', '=', 't.subject_master_pk')
            ->leftJoin('gcal_event_links as gl', 'gl.timetable_pk', '=', 't.pk')
            ->whereIn('t.pk', $pks)
            ->select(
                't.pk',
                't.course_master_pk',
                't.subject_topic',
                't.group_name',
                't.faculty_master',
                't.internal_faculty',
                't.START_DATE',
                't.END_DATE',
                't.full_day',
                't.session_type',
                't.class_session',
                't.active_inactive',
                'v.venue_name',
                'c.course_name',
                's.subject_name',
                'gl.send_to_google'
            )
            ->get()
            ->keyBy(fn ($r) => (int) $r->pk);
    }

    /** @return array<int, string> faculty pk → full name */
    private function facultyNames(Collection $rows): array
    {
        $pks = $rows->flatMap(fn ($r) => AttendeeResolver::parseIdList($r->faculty_master))->unique()->values()->all();

        return $pks ? DB::table('faculty_master')->whereIn('pk', $pks)->pluck('full_name', 'pk')->all() : [];
    }

    /** @return array<int, string> group map pk → group name */
    private function groupNames(Collection $rows): array
    {
        $pks = $rows->flatMap(fn ($r) => AttendeeResolver::parseIdList($r->group_name))->unique()->values()->all();

        return $pks
            ? DB::table('group_type_master_course_master_map')->whereIn('pk', $pks)->pluck('group_name', 'pk')->all()
            : [];
    }

    private function summary(object $row): string
    {
        return mb_substr($this->clean($row->subject_topic) ?? $this->clean($row->subject_name) ?? 'Session', 0, 250);
    }

    private function description(object $row, array $facultyNames, array $groupNames): string
    {
        // Teaching faculty only, in the order the session lists them, as the
        // calendar card shows; supporting (internal) faculty are guests, not named.
        $faculty = collect(AttendeeResolver::parseIdList($row->faculty_master))
            ->map(fn ($pk) => $this->clean($facultyNames[$pk] ?? null))->filter()->implode(', ');
        $groups = collect(AttendeeResolver::parseIdList($row->group_name))
            ->map(fn ($pk) => $this->clean($groupNames[$pk] ?? null))->filter()->unique()->implode(', ');

        $lines = array_filter([
            'Course' => $this->clean($row->course_name ?? null),
            'Subject' => $this->clean($row->subject_name ?? null),
            'Faculty' => $faculty ?: null,
            'Group' => $groups ?: null,
            'Venue' => $this->clean($row->venue_name ?? null),
        ]);

        $text = '';
        foreach ($lines as $label => $value) {
            $text .= $label.': '.$value."\n";
        }

        return $text."\nFrom Sargam My Timetable. Changes made there are updated here automatically.";
    }

    private function clean(mixed $value): ?string
    {
        $value = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }
}
