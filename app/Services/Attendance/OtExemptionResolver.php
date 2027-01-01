<?php

namespace App\Services\Attendance;

use App\Models\ClassSessionMaster;
use App\Models\LeaveApplication;
use App\Models\LeaveNatureMaster;
use App\Models\MDOEscotDutyMap;
use App\Models\StudentMedicalExemption;
use App\Models\Timetable;
use Illuminate\Support\Facades\DB;

/**
 * Resolves whether an Officer Trainee is on duty or exempt for one timetabled
 * session, and which duty/exemption it is.
 *
 * An OT carrying any of the four is never marked absent — unless an approved
 * leave covers the same session, which wins (leaveLock()): the mark-attendance
 * screen defaults them to Present and locks the status, and
 * AttendanceController::save enforces the same rule server-side. The page's JS
 * only mirrors that — it is not what makes the rule hold.
 *
 * One instance per (course, timetable). The timetable row, the duty-type PKs
 * and every per-student verdict are resolved once and cached: the callers run
 * these checks per student per rendered row, and getMdoDutyTypes() alone costs
 * three queries each time it is asked.
 */
class OtExemptionResolver
{
    public const MDO = 'MDO Duty';
    public const ESCORT = 'Escort/Moderator Duty';
    public const MEDICAL = 'Medical Exemption';
    public const OTHER = 'Other Duty';

    /** Approved leave_application types that make an OT Absent for a session. */
    public const LEAVE_PT = 'General Exemption from PT';
    /** The same PT leave as named in the mark sheet's status lock note (under the radios). */
    public const LEAVE_PT_LOCK = 'Medical PT Exemption';
    public const LEAVE_GENERAL = 'General Leave';

    private const LEAVE_LABELS = [
        LeaveApplication::TYPE_PT_EXEMPTION => self::LEAVE_PT,
        LeaveApplication::TYPE_STATIONED_LEAVE => self::LEAVE_GENERAL,
    ];

    /** Course PT window ['start' => 'H:i:s', 'end' => 'H:i:s'], or null when the course has none. */
    private bool $ptTimesLoaded = false;
    private ?array $ptTimes = null;

    /** Checked in this order, so reasonFor() names the most specific duty first. */
    private const DUTY_LABELS = [
        'mdo' => self::MDO,
        'escort' => self::ESCORT,
        'other' => self::OTHER,
    ];

    private bool $timetableLoaded = false;
    private ?Timetable $timetable = null;
    private ?array $dutyTypes = null;

    /** [studentId][cacheKey] => bool|string|null */
    private array $cache = [];

    public function __construct(
        private int $coursePk,
        private int $timetablePk
    ) {}

    /** MDO duty overlapping this session. The OT is on duty but still attending. */
    public function hasMdo(int $studentId): bool
    {
        return $this->hasDuty($studentId, 'mdo');
    }

    /** Escort/Moderator duty overlapping this session — also counted as attending. */
    public function hasEscort(int $studentId): bool
    {
        return $this->hasDuty($studentId, 'escort');
    }

    public function hasOther(int $studentId): bool
    {
        return $this->hasDuty($studentId, 'other');
    }

    public function hasMedical(int $studentId): bool
    {
        return $this->remember($studentId, 'medical', fn () => $this->resolveMedical($studentId));
    }

    /**
     * The duty/exemption that locks this OT's status, or null if there is none.
     * Used both for the lock itself and for the message shown to the marker.
     */
    public function reasonFor(int $studentId): ?string
    {
        return $this->remember($studentId, 'reason', function () use ($studentId) {
            foreach (array_keys(self::DUTY_LABELS) as $key) {
                if ($this->hasDuty($studentId, $key)) {
                    return self::DUTY_LABELS[$key];
                }
            }

            return $this->hasMedical($studentId) ? self::MEDICAL : null;
        });
    }

    public function isExempt(int $studentId): bool
    {
        return $this->reasonFor($studentId) !== null;
    }

    /**
     * The approved PT Exemption / General Leave (leave_application) covering this
     * session, or null: ['type' => 'General Exemption from PT'|'General Leave', 'period' => text].
     * Shown in the mark sheet's Leave column whether or not it decides the status.
     */
    public function leaveFor(int $studentId): ?array
    {
        if (!isset($this->cache[$studentId]) || !array_key_exists('leave', $this->cache[$studentId])) {
            $this->loadLeaves([$studentId]);
        }

        return $this->cache[$studentId]['leave'] ?? null;
    }

    /**
     * The leave that locks this OT to Absent, or null.
     *
     * Leave wins: with an MDO / Escort / Other duty or a medical exemption on the
     * same session the OT is still on leave, so Absent (client's rule). save(),
     * the mark sheet and the exports all decide through this method; callers
     * check it BEFORE isExempt().
     */
    public function leaveLock(int $studentId): ?array
    {
        return $this->leaveFor($studentId);
    }

    /**
     * Load the leave verdict for many OTs of this session in one query, without
     * the duty / medical lookups preload() also runs (the absent-notice list
     * needs only the leave).
     *
     * @param  iterable<int>  $studentIds
     */
    public function preloadLeaves(iterable $studentIds): void
    {
        $this->loadLeaves(is_array($studentIds) ? $studentIds : iterator_to_array($studentIds, false));
    }

    /**
     * Resolve the duty and medical verdicts for many OTs of this session at once.
     *
     * Without this, every OT costs four queries (three duty types + medical) the
     * first time it is asked about, so a 641-OT mark sheet ran ~2,600 queries.
     * This runs the same filters with whereIn — two queries in total — and fills
     * the same cache the per-student methods read, so their answers are unchanged.
     * OTs not in $studentIds still resolve one by one as before.
     *
     * @param  iterable<int>  $studentIds
     */
    public function preload(iterable $studentIds): void
    {
        $studentIds = is_array($studentIds) ? $studentIds : iterator_to_array($studentIds, false);
        $this->loadLeaves($studentIds);

        $ids = [];
        foreach ($studentIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset($this->cache[$id]['reason'])) {
                $ids[$id] = $id;
            }
        }
        if (empty($ids)) {
            return;
        }
        $ids = array_values($ids);

        $timetable = $this->timetable();
        if (!$timetable) {
            // Same verdict hasDuty()/resolveMedical() give when the session is missing.
            foreach ($ids as $id) {
                foreach (array_keys(self::DUTY_LABELS) as $key) {
                    $this->cache[$id]['duty:' . $key] = false;
                }
                $this->cache[$id]['medical'] = false;
            }
            return;
        }

        $typePks = array_filter($this->dutyTypes());
        $duties = collect();
        if (!empty($typePks)) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $duties = $duties->concat(
                    MDOEscotDutyMap::where('course_master_pk', $this->coursePk)
                        ->whereIn('mdo_duty_type_master_pk', array_values($typePks))
                        ->whereIn('selected_student_list', $chunk)
                        ->whereDate('mdo_date', '=', $timetable->START_DATE)
                        ->get()
                );
            }
        }
        $dutiesBy = $duties->groupBy(fn ($d) => (int) $d->selected_student_list . '|' . (int) $d->mdo_duty_type_master_pk);

        $date = $timetable->START_DATE;
        $medicals = collect();
        foreach (array_chunk($ids, 1000) as $chunk) {
            $medicals = $medicals->concat(
                StudentMedicalExemption::where('course_master_pk', $this->coursePk)
                    ->whereIn('student_master_pk', $chunk)
                    ->where('active_inactive', 1)
                    ->whereDate('from_date', '<=', $date)
                    ->where(function ($q) use ($date) {
                        $q->whereNull('to_date')->orWhereDate('to_date', '>=', $date);
                    })
                    ->get()
            );
        }
        $medicalsBy = $medicals->groupBy(fn ($m) => (int) $m->student_master_pk);

        foreach ($ids as $id) {
            foreach (array_keys(self::DUTY_LABELS) as $key) {
                $typePk = $this->dutyTypes()[$key] ?? null;
                $this->cache[$id]['duty:' . $key] = !empty($typePk)
                    && $dutiesBy->get($id . '|' . (int) $typePk, collect())
                        ->contains(fn ($duty) => self::overlapsSession($timetable->class_session, $duty->Time_from, $duty->Time_to));
            }
            $this->cache[$id]['medical'] = self::coveringMedicalExemption(
                $medicalsBy->get($id, collect()),
                $date,
                $timetable->class_session
            ) !== null;
        }
    }

    /** The key {@see coveredSessions()} answers under. */
    public static function sessionKey(int $studentId, int $coursePk, int $timetablePk): string
    {
        return $studentId . '|' . $coursePk . '|' . $timetablePk;
    }

    /**
     * Batch counterpart to {@see isExempt()}: which of the given saved sessions the
     * OT named on each is on duty or exempt for.
     *
     * One instance answers one session for ~5 queries. The callers here re-check
     * whole result sets — every saved row an OT has (the profile summary), every
     * OT on a session (the defaulter list), every counselee's absences — where
     * that per-row cost is not affordable. This answers the whole set with a fixed
     * number of queries and the same rules.
     *
     * Leave wins, as in AttendanceController::save(): a session under an approved
     * PT Exemption / General Leave ({@see coveringLeave()}) is never covered, even
     * with a duty or medical exemption on it, so it stays Absent here too.
     *
     * @param  array<int, array{student: int, course: int, timetable: int}> $sessions
     * @return array<string, true> {@see sessionKey()} keys, covered sessions only
     */
    public static function coveredSessions(array $sessions): array
    {
        if (empty($sessions)) {
            return [];
        }

        $studentPks = array_values(array_unique(array_column($sessions, 'student')));
        $timetablePks = array_values(array_unique(array_column($sessions, 'timetable')));
        $coursePks = array_values(array_unique(array_column($sessions, 'course')));

        $timetables = Timetable::select('pk', 'START_DATE', 'class_session')
            ->whereIn('pk', $timetablePks)
            ->get()
            ->keyBy('pk');

        $dates = $timetables->pluck('START_DATE')->filter()
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->unique()->values()->all();

        if (empty($dates)) {
            return [];
        }

        $dutyTypes = array_filter(MDOEscotDutyMap::getMdoDutyTypes());

        // Grouped by student|type|course|date so the lookup below is a hash hit.
        $duties = empty($dutyTypes) ? collect() : MDOEscotDutyMap::whereIn('selected_student_list', $studentPks)
            ->whereIn('course_master_pk', $coursePks)
            ->whereIn('mdo_duty_type_master_pk', array_values($dutyTypes))
            ->where(function ($q) use ($dates) {
                // Full-day ranges, so the index on mdo_date is not defeated by a cast.
                foreach ($dates as $d) {
                    $q->orWhereBetween('mdo_date', [$d . ' 00:00:00', $d . ' 23:59:59']);
                }
            })
            ->get()
            ->groupBy(fn ($r) => $r->selected_student_list . '|' . $r->mdo_duty_type_master_pk . '|'
                . $r->course_master_pk . '|' . substr((string) $r->mdo_date, 0, 10));

        $medicals = StudentMedicalExemption::whereIn('student_master_pk', $studentPks)
            ->whereIn('course_master_pk', $coursePks)
            ->where('active_inactive', 1)
            ->get()
            ->groupBy(fn ($e) => $e->student_master_pk . '|' . $e->course_master_pk);

        // Approved leaves touching any of the dates, for the leave-wins check below.
        sort($dates);
        $leaves = collect();
        foreach (array_chunk($studentPks, 1000) as $chunk) {
            $leaves = $leaves->concat(self::approvedLeaveQuery($chunk, $coursePks, $dates[0], $dates[count($dates) - 1]));
        }
        $leaves = $leaves->groupBy(fn ($r) => (int) $r->student_master_pk . '|' . (int) $r->course_master_pk);
        $ptTimes = $leaves->isEmpty() ? [] : self::coursePtTimes($coursePks);

        $covered = [];

        foreach ($sessions as $session) {
            $key = self::sessionKey((int) $session['student'], (int) $session['course'], (int) $session['timetable']);
            if (isset($covered[$key])) {
                continue;
            }

            $timetable = $timetables->get($session['timetable']);
            if (!$timetable || empty($timetable->START_DATE)) {
                continue;
            }

            $date = substr((string) $timetable->START_DATE, 0, 10);

            // Leave wins: an OT on approved leave for this session stays Absent.
            if (self::coveringLeave(
                $leaves->get((int) $session['student'] . '|' . (int) $session['course'], collect()),
                $timetable->START_DATE,
                $timetable->class_session,
                $ptTimes[(int) $session['course']] ?? null
            ) !== null) {
                continue;
            }

            foreach ($dutyTypes as $typePk) {
                $group = $duties->get($session['student'] . '|' . $typePk . '|' . $session['course'] . '|' . $date, collect());

                // Every duty of the day, not the first: a morning and an afternoon
                // duty of one type both exist (PR #334 F-061).
                if ($group->contains(fn ($duty) => self::overlapsSession($timetable->class_session, $duty->Time_from, $duty->Time_to))) {
                    $covered[$key] = true;
                    continue 2;
                }
            }

            if (self::coveringMedicalExemption(
                $medicals->get($session['student'] . '|' . $session['course'], collect()),
                $timetable->START_DATE,
                $timetable->class_session
            )) {
                $covered[$key] = true;
            }
        }

        return $covered;
    }

    private function hasDuty(int $studentId, string $key): bool
    {
        return $this->remember($studentId, 'duty:' . $key, function () use ($studentId, $key) {
            $timetable = $this->timetable();
            $typePk = $this->dutyTypes()[$key] ?? null;

            if (!$timetable || empty($typePk)) {
                return false;
            }

            return MDOEscotDutyMap::where([
                ['course_master_pk', '=', $this->coursePk],
                ['mdo_duty_type_master_pk', '=', $typePk],
                ['selected_student_list', '=', $studentId],
            ])->whereDate('mdo_date', '=', $timetable->START_DATE)->get()
                ->contains(fn ($duty) => self::overlapsSession($timetable->class_session, $duty->Time_from, $duty->Time_to));
        });
    }

    private function resolveMedical(int $studentId): bool
    {
        $timetable = $this->timetable();
        if (!$timetable) {
            return false;
        }

        $date = $timetable->START_DATE;

        // Every exemption spanning the date, not ->first(): with a timed one that
        // misses this session and a whole-day one that covers it, first() could
        // pick the miss, and save() / the admin grid would then disagree with
        // coveredSessions() (the defaulter list), which checks them all.
        $candidates = StudentMedicalExemption::where([
            ['course_master_pk', '=', $this->coursePk],
            ['student_master_pk', '=', $studentId],
            ['active_inactive', '=', 1],
        ])
            ->whereDate('from_date', '<=', $date)
            ->where(function ($q) use ($date) {
                // An open-ended exemption (no to_date) has not expired.
                $q->whereNull('to_date')->orWhereDate('to_date', '>=', $date);
            })
            ->get();

        return self::coveringMedicalExemption($candidates, $date, $timetable->class_session) !== null;
    }

    /**
     * The first of $exemptions that covers one session, or null.
     *
     * THE medical-exemption rule, public so every screen asks the same question:
     * isExempt() (save() and the admin grid), coveredSessions() (the defaulter
     * list), the OT's own attendance view and its export, and the attendance
     * Excel all decide through here (PR #334 F-004). The date span is compared on
     * dates — from_date / to_date are datetimes, so comparing them raw against a
     * midnight session date dropped an exemption starting later that day and kept
     * one ending earlier — and the time-of-day question is medicalCovers().
     *
     * @param  iterable<object>  $exemptions  active rows for the session's student and course
     */
    public static function coveringMedicalExemption(iterable $exemptions, $startDate, ?string $classSession): ?object
    {
        if (empty($startDate)) {
            return null;
        }

        $date = substr((string) $startDate, 0, 10);
        $window = self::windowFor((string) $startDate, $classSession);

        foreach ($exemptions as $exemption) {
            $inRange = substr((string) $exemption->from_date, 0, 10) <= $date
                && (empty($exemption->to_date) || substr((string) $exemption->to_date, 0, 10) >= $date);

            if ($inRange && self::medicalCovers($exemption, $window)) {
                return $exemption;
            }
        }

        return null;
    }

    /**
     * Whether a medical exemption already known to span this session's DATE also
     * covers the session itself. Shared with {@see coveredSessions()} so the
     * batch path and the per-session path cannot drift.
     *
     * @param array{start: int, end: int}|null $session
     */
    private static function medicalCovers(object $exemption, ?array $session): bool
    {
        // No end date → still running, and the caller's date filter already put this
        // session inside it.
        if (empty($exemption->to_date)) {
            return true;
        }

        $from = strtotime((string) $exemption->from_date);
        $to = strtotime((string) $exemption->to_date);

        if ($from === false || $to === false) {
            return true;
        }

        /* from_date/to_date are datetimes, but the form behind them collects two
           different things: a precise window ("09 Dec 11:45" → "24 Dec 15:50"), or
           plain dates, which store midnight ("15 Dec 00:00" → "16 Dec 00:00").

           Both endpoints at midnight means dates were entered, so the exemption
           covers those days whole — and the caller's date filter has already
           established this session falls inside them. Reading 00:00→00:00 as a pair
           of clock times instead (as this did before) makes a zero-length window
           that overlaps no session, so half of the exemptions on record — every
           date-only one — silently failed to register. */
        if (date('H:i:s', $from) === '00:00:00' && date('H:i:s', $to) === '00:00:00') {
            return true;
        }

        // A timed exemption only covers the sessions it actually overlaps. Compared
        // as absolute datetimes so a multi-day window still spans the days between.
        return $session === null
            ? true // Session times unreadable — honour the exemption rather than drop it.
            : $session['start'] <= $to && $session['end'] >= $from;
    }

    /**
     * A session as absolute timestamps on its own date, built from the two raw
     * columns so the batch path can make one without a resolver instance.
     *
     * @return array{start: int, end: int}|null
     */
    private static function windowFor(?string $startDate, ?string $classSession): ?array
    {
        $parsed = self::parseClassSession($classSession);
        if (!$parsed || empty($startDate)) {
            return null;
        }

        $day = date('Y-m-d', strtotime((string) $startDate));
        $start = strtotime($day . ' ' . $parsed['start']);
        $end = strtotime($day . ' ' . $parsed['end']);

        return ($start !== false && $end !== false) ? ['start' => $start, 'end' => $end] : null;
    }

    /**
     * Fill the 'leave' cache for the given OTs: one query for all of them (plus one
     * for the course's PT time), so a 641-OT sheet does not query per row.
     *
     * @param  iterable<int>  $studentIds
     */
    private function loadLeaves(iterable $studentIds): void
    {
        $ids = [];
        foreach ($studentIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !(isset($this->cache[$id]) && array_key_exists('leave', $this->cache[$id]))) {
                $ids[$id] = $id;
            }
        }
        if (empty($ids)) {
            return;
        }

        $timetable = $this->timetable();
        $rows = collect();
        if ($timetable && !empty($timetable->START_DATE)) {
            foreach (array_chunk(array_values($ids), 1000) as $chunk) {
                $rows = $rows->concat(
                    self::approvedLeaveQuery($chunk, [$this->coursePk], (string) $timetable->START_DATE)
                );
            }
        }
        $byStudent = $rows->groupBy(fn ($r) => (int) $r->student_master_pk);

        foreach ($ids as $id) {
            $this->cache[$id]['leave'] = $timetable
                ? self::coveringLeave($byStudent->get($id, collect()), $timetable->START_DATE, $timetable->class_session, $this->ptTimes())
                : null;
        }
    }

    private function ptTimes(): ?array
    {
        if (!$this->ptTimesLoaded) {
            $this->ptTimes = self::coursePtTimes([$this->coursePk])[$this->coursePk] ?? null;
            $this->ptTimesLoaded = true;
        }

        return $this->ptTimes;
    }

    /**
     * Approved, active PT Exemption / General Leave rows of these OTs on these
     * courses, optionally only those spanning one date.
     *
     * General Leave and the OT's own Stationed Leave are both stored as
     * STATIONED_LEAVE; only the nature tells them apart. "Apply Leave on Behalf of
     * OT" accepts only a nature from the LEAVE bucket (Casual / Earned / Medical
     * Leave…), the OT's own form only one from the STATIONED_LEAVE bucket. Stationed
     * Leave does not affect attendance (client's rule), so a STATIONED_LEAVE row
     * counts only when its nature is in the LEAVE bucket.
     *
     * @param  array<int>  $studentPks
     * @param  array<int>  $coursePks
     * @param  string|null  $onDate  only leaves touching this date (or, with $untilDate, this range)
     */
    private static function approvedLeaveQuery(array $studentPks, array $coursePks, ?string $onDate = null, ?string $untilDate = null): \Illuminate\Support\Collection
    {
        $date = $onDate !== null ? substr($onDate, 0, 10) : null;
        $until = $untilDate !== null ? substr($untilDate, 0, 10) : $date;

        return DB::table('leave_application')
            ->whereIn('student_master_pk', $studentPks)
            ->whereIn('course_master_pk', $coursePks)
            ->where(fn ($q) => $q
                ->where('leave_type', LeaveApplication::TYPE_PT_EXEMPTION)
                ->orWhere(fn ($general) => $general
                    ->where('leave_type', LeaveApplication::TYPE_STATIONED_LEAVE)
                    ->whereExists(fn ($nature) => $nature
                        ->from('leave_nature_master')
                        ->whereColumn('leave_nature_master.pk', 'leave_application.leave_nature_master_pk')
                        ->where('leave_nature_master.leave_type', LeaveNatureMaster::TYPE_LEAVE))))
            ->where('status', LeaveApplication::STATUS_APPROVED)
            ->where('active_inactive', 1)
            // Full-day bounds, so the datetime columns are compared without a cast.
            ->when($date !== null, fn ($q) => $q
                ->where('from_date', '<=', $until . ' 23:59:59')
                ->where('to_date', '>=', $date . ' 00:00:00'))
            ->orderBy('pk')
            ->get(['pk', 'student_master_pk', 'course_master_pk', 'leave_type', 'from_date', 'to_date', 'time_from', 'time_to'])
            ->toBase();
    }

    /**
     * PT time of each course (course_master.pt_start_time / pt_end_time).
     *
     * @param  array<int>  $coursePks
     * @return array<int, array{start: string, end: string}>  courses with both times only
     */
    private static function coursePtTimes(array $coursePks): array
    {
        $out = [];
        foreach (DB::table('course_master')->whereIn('pk', $coursePks)->get(['pk', 'pt_start_time', 'pt_end_time']) as $c) {
            if (!empty($c->pt_start_time) && !empty($c->pt_end_time)) {
                $out[(int) $c->pk] = ['start' => (string) $c->pt_start_time, 'end' => (string) $c->pt_end_time];
            }
        }

        return $out;
    }

    /**
     * Leave lookup for one OT across many sessions (the OT's own attendance page and
     * its export): two queries, then fn(?date, coursePk, ?classSession): ?array.
     *
     * @param  array<int>  $coursePks
     */
    public static function leaveLookup(int $studentPk, array $coursePks): \Closure
    {
        $coursePks = array_values(array_unique(array_map('intval', array_filter($coursePks))));
        $leaves = empty($coursePks) ? collect() : self::approvedLeaveQuery([$studentPk], $coursePks)
            ->groupBy(fn ($r) => (int) $r->course_master_pk);
        $ptTimes = empty($coursePks) ? [] : self::coursePtTimes($coursePks);

        return function (?string $date, $coursePk, ?string $classSession = null) use ($leaves, $ptTimes): ?array {
            if (empty($date)) {
                return null;
            }

            return self::coveringLeave($leaves->get((int) $coursePk, collect()), $date, $classSession, $ptTimes[(int) $coursePk] ?? null);
        };
    }

    /**
     * THE leave rule: the first approved leave of $leaves covering one session.
     *
     *  - PT Exemption is for PT only: it covers a session on its dates only when the
     *    session overlaps the course's PT time. A course with no PT time set, or a
     *    session whose time can't be read, gets nothing (never a whole day Absent).
     *  - General Leave (what "Apply Leave on Behalf of OT" saves: STATIONED_LEAVE with
     *    a LEAVE-bucket nature; the OT's own Stationed Leave never reaches here, see
     *    approvedLeaveQuery()) runs from from_date + time_from to to_date + time_to; a
     *    missing time means the whole day. A session touching only its edge (ends
     *    as the leave starts) is not covered.
     *
     * @param  iterable<object>  $leaves  approved rows of one OT on the session's course
     * @param  array{start: string, end: string}|null  $ptTimes
     * @return array{type: string, period: string}|null
     */
    public static function coveringLeave(iterable $leaves, $startDate, ?string $classSession, ?array $ptTimes): ?array
    {
        if (empty($startDate)) {
            return null;
        }

        $day = substr((string) $startDate, 0, 10);
        $session = self::windowFor((string) $startDate, $classSession);

        foreach ($leaves as $leave) {
            $from = substr((string) $leave->from_date, 0, 10);
            $to = !empty($leave->to_date) ? substr((string) $leave->to_date, 0, 10) : $from;
            if ($from > $day || $to < $day) {
                continue;
            }

            if ($leave->leave_type === LeaveApplication::TYPE_PT_EXEMPTION) {
                if ($session === null || $ptTimes === null) {
                    continue;
                }
                $ptStart = strtotime($day . ' ' . $ptTimes['start']);
                $ptEnd = strtotime($day . ' ' . $ptTimes['end']);
                if ($ptStart === false || $ptEnd === false || !($session['start'] < $ptEnd && $session['end'] > $ptStart)) {
                    continue;
                }

                return [
                    'type' => self::LEAVE_PT,
                    'period' => date('d-m-Y', strtotime($day)) . ' (PT ' . date('h:i A', $ptStart) . ' – ' . date('h:i A', $ptEnd) . ')',
                ];
            }

            $leaveStart = strtotime($from . ' ' . (!empty($leave->time_from) ? $leave->time_from : '00:00:00'));
            $leaveEnd = strtotime($to . ' ' . (!empty($leave->time_to) ? $leave->time_to : '23:59:59'));
            if ($leaveStart === false || $leaveEnd === false) {
                continue;
            }
            // Session times unreadable: honour the leave rather than drop it (as medical does).
            if ($session !== null && !($session['start'] < $leaveEnd && $session['end'] > $leaveStart)) {
                continue;
            }

            $edge = fn (string $d, $time) => date('d-m-Y', strtotime($d))
                . (!empty($time) ? ' ' . date('h:i A', strtotime($d . ' ' . $time)) : '');

            return [
                'type' => self::LEAVE_LABELS[$leave->leave_type] ?? self::LEAVE_GENERAL,
                'period' => $edge($from, $leave->time_from) . ' to ' . $edge($to, $leave->time_to),
            ];
        }

        return null;
    }

    private function remember(int $studentId, string $key, callable $resolve)
    {
        if (!isset($this->cache[$studentId]) || !array_key_exists($key, $this->cache[$studentId])) {
            $this->cache[$studentId][$key] = $resolve();
        }

        return $this->cache[$studentId][$key];
    }

    private function timetable(): ?Timetable
    {
        if (!$this->timetableLoaded) {
            $this->timetable = Timetable::select('START_DATE', 'class_session')
                ->where('pk', $this->timetablePk)
                ->first();
            $this->timetableLoaded = true;
        }

        return $this->timetable;
    }

    private function dutyTypes(): array
    {
        if ($this->dutyTypes === null) {
            $this->dutyTypes = MDOEscotDutyMap::getMdoDutyTypes();
        }

        return $this->dutyTypes;
    }

    /**
     * True when the session's time range overlaps the duty's. A session at
     * 10:35–11:30 does not overlap a duty at 14:05–15:07, so that duty must not
     * lock it; a session at 14:10–14:50 does.
     */
    private static function overlapsSession(?string $classSession, ?string $dutyFrom, ?string $dutyTo): bool
    {
        if (empty($classSession) || empty($dutyFrom) || empty($dutyTo)) {
            return false;
        }

        $session = self::parseClassSession($classSession);
        if (!$session) {
            return false;
        }

        $sessionStart = self::toSeconds($session['start']);
        $sessionEnd = self::toSeconds($session['end']);
        $dutyStart = self::toSeconds($dutyFrom);
        $dutyEnd = self::toSeconds($dutyTo);

        if ($sessionStart === false || $sessionEnd === false || $dutyStart === false || $dutyEnd === false) {
            return false;
        }

        return $sessionStart <= $dutyEnd && $sessionEnd >= $dutyStart;
    }

    /**
     * class_session is either a ClassSessionMaster PK or free text the Add Event
     * form wrote — "10:35 AM - 11:30 AM", "10:35 to 11:30", "06:00 to 07:00".
     *
     * @return array{start: string, end: string}|null
     */
    private static function parseClassSession(?string $classSession): ?array
    {
        if (empty($classSession)) {
            return null;
        }

        if (is_numeric($classSession)) {
            // The same shift PK repeats on nearly every row the batch path walks;
            // one lookup per distinct PK per request is plenty.
            static $masters = [];
            if (!array_key_exists($classSession, $masters)) {
                $masters[$classSession] = ClassSessionMaster::find($classSession);
            }
            $master = $masters[$classSession];

            return ($master && $master->start_time && $master->end_time)
                ? ['start' => date('H:i', strtotime($master->start_time)), 'end' => date('H:i', strtotime($master->end_time))]
                : null;
        }

        foreach ([' - ', ' to ', '-'] as $separator) {
            if (!str_contains($classSession, $separator)) {
                continue;
            }

            $parts = explode($separator, $classSession);
            if (count($parts) !== 2) {
                continue;
            }

            $start = strtotime(trim($parts[0]));
            $end = strtotime(trim($parts[1]));

            return ($start !== false && $end !== false)
                ? ['start' => date('H:i', $start), 'end' => date('H:i', $end)]
                : null;
        }

        return null;
    }

    /** Seconds since midnight, or false when the value cannot be read as a time. */
    private static function toSeconds(?string $time): int|false
    {
        if (empty($time)) {
            return false;
        }

        // "14:05" / "14:05:00" first — strtotime() would also accept these, but it
        // resolves them against today, which is needless work for a plain clock time.
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($time), $m)) {
            [$h, $i, $s] = [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)];

            if ($h <= 23 && $i <= 59 && $s <= 59) {
                return ($h * 3600) + ($i * 60) + $s;
            }
        }

        $timestamp = strtotime($time);
        if ($timestamp === false) {
            return false;
        }

        return ((int) date('H', $timestamp) * 3600) + ((int) date('i', $timestamp) * 60) + (int) date('s', $timestamp);
    }
}
