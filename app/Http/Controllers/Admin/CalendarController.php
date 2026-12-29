<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\FeedbackReportCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\{ClassSessionMaster, CourseGroupTimetableMapping, CourseMaster, FacultyMaster, VenueMaster, SubjectMaster, SubjectModuleMaster, CalendarEvent, Holiday, SectorMaster};
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Models\User;
use App\Services\FacultyFeedbackReportService;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\PdfPageNumbers;
use App\Services\Timetable\WeeklyInfoSheetBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;




class CalendarController extends Controller
{
    /**
     * (timetable_pk, faculty_pk) for legacy sessions, expanded from timetable.faculty_master.
     *
     * Replaces a cross join against every faculty_master row filtered by JSON_CONTAINS. That
     * made MySQL build the full faculty x session product — 38,198 rows to keep 81 — and no
     * amount of rewriting the join predicate fixed it: the optimiser kept faculty_master in an
     * upstream hash join with no condition and re-evaluated the table function once per row
     * (`loops=38198`). Expressed as a self-contained derived table it has no correlation to the
     * outer query, so it is materialised once (~700 rows) and joined on timetable_pk.
     * Measured on the student feedback page: 125 ms -> 13 ms.
     *
     * The original predicate was:
     *     (JSON_VALID(fm) AND JSON_CONTAINS(fm, JSON_QUOTE(CAST(f.pk AS CHAR))))
     *  OR (NOT JSON_VALID(fm) AND CAST(fm AS CHAR) = CAST(f.pk AS CHAR))
     *
     * Two of its behaviours are deliberately preserved rather than "fixed", because changing
     * them would change which sessions a trainee is asked to give feedback for:
     *
     *  1. JSON_QUOTE means only JSON *string* elements ever matched. 47 timetable rows store
     *     faculty_master as a bare JSON number (e.g. `3`), which IS JSON_VALID — so the first
     *     branch applies, JSON_CONTAINS(3, '"3"') is false, and the NOT JSON_VALID fallback
     *     never runs. Those sessions match no faculty at all today, so no feedback is ever
     *     requested for them. The `JSON_TYPE(...) = 'STRING'` guard reproduces that exactly.
     *     (Reported separately as a data/logic bug — fixing it here would silently start
     *     asking trainees for feedback on 47 more sessions.)
     *  2. The comparison was textual, so "012" would not have matched pk 12; the
     *     round-trip CAST check keeps that. No such value exists in the data today.
     *
     * A JSON value that is valid but not an array (a bare `"5"`, `3`, an object) is wrapped
     * into a one-element array first, because JSON_TABLE's '$[*]' returns no row for a scalar.
     * That keeps the bare string `"5"`, which the original matched through JSON_CONTAINS, and
     * leaves quirk 1 intact: a wrapped number is still rejected by the STRING guard. Each JSON
     * function gets a CASE-guarded argument, as in TEACHING_FACULTY_JSON_TABLE. An array row
     * pays one extra JSON parse for the type check: measured on dev (653 rows, 400 alternated
     * runs, twice) at about +0.7 ms minimum and +1.5 ms median for this derived table, with the
     * same 698 pairs as before.
     *
     * @see studentFeedback()
     */
    /*
     * NOT bounded by tt.feedback_checkbox = 1, deliberately.
     *
     * Adding that predicate looks free — every consumer already applies it to the outer query, and
     * measured against the consumers' join it changes nothing (677 pairs either way, 21 fewer rows
     * expanded). It was tried and reverted: StudentFeedbackFacultyExpansionTest pins these derived
     * tables as reproducing the original JSON_CONTAINS predicate EXACTLY, not merely once the
     * consumer has filtered, and the narrowed version fails that assertion (plus the synthetic
     * shape provider, whose fixture has no feedback_checkbox column).
     *
     * The equivalence contract is worth more than the ~6% of rows the bound would skip today
     * (653 timetable rows, 613 carrying feedback). Revisit only together with the tests, and only
     * if timetable growth makes the expansion actually cost something.
     */
    private const OLD_FACULTY_JSON_TABLE = "(
        SELECT tt.pk AS timetable_pk, CAST(jt.faculty_txt AS UNSIGNED) AS faculty_pk
        FROM timetable tt
        CROSS JOIN JSON_TABLE(
            CASE JSON_TYPE(CASE WHEN JSON_VALID(tt.faculty_master) THEN tt.faculty_master END)
                WHEN 'ARRAY' THEN tt.faculty_master
                ELSE CASE
                    WHEN JSON_VALID(tt.faculty_master)
                        THEN JSON_ARRAY(CAST(CASE WHEN JSON_VALID(tt.faculty_master) THEN tt.faculty_master ELSE 'null' END AS JSON))
                    ELSE JSON_ARRAY(CAST(tt.faculty_master AS CHAR))
                END
            END,
            '$[*]' COLUMNS (
                faculty_txt VARCHAR(64) PATH '$',
                faculty_el  JSON        PATH '$'
            )
        ) jt
        WHERE JSON_TYPE(jt.faculty_el) = 'STRING'
          AND CAST(CAST(jt.faculty_txt AS UNSIGNED) AS CHAR) = jt.faculty_txt
    ) AS fj";

    /**
     * (timetable_pk, faculty_pk) for Teaching faculty, expanded from timetable.faculty_details.
     *
     * Must select the pairs the original predicate did:
     *   JSON_CONTAINS(faculty_details, JSON_OBJECT('faculty_pk', f.pk, 'role', 'Teaching'))
     * Reading role through a JSON_TABLE column is NOT equivalent: the column compares with a
     * case- and trailing-space-insensitive collation, and BIGINT coerces "12", 12.5 and true to
     * integers, all of which JSON_CONTAINS rejects; and '$[*]' alone misses a bare object, a
     * listed id or a nested array, which it accepts.
     *
     * So JSON_TABLE only proposes candidate ids, and the original JSON_CONTAINS decides. The
     * candidates cover a bare object (wrapped into an array), an id given as a list, and one
     * level of array nesting. Deeper nesting is not proposed, so it matches nothing where the
     * original matched: never looser, and no such row is written by buildFacultyDetails() or
     * exists in the data. DISTINCT keeps one row per (session, faculty), as the original join did.
     *
     * Kept to a single SELECT on purpose: a UNION with a faculty_master fallback was exact for
     * every shape, but MySQL then materialises it in full for each prepared page query, which
     * made the student feedback page ~10x slower.
     *
     * Every JSON function (JSON_TYPE, CAST AS JSON, JSON_TABLE, JSON_CONTAINS) is handed
     * CASE WHEN JSON_VALID(x) THEN x ELSE '[]' END rather than the raw column, so it receives
     * valid JSON by construction. faculty_details is TEXT, so invalid JSON is possible. On
     * MySQL 8.0.39 a single CASE around the calls was already enough, for stored values and
     * for literals alike: no constant-folding error was reproduced. Guarding each argument is
     * defensive, so correctness does not rest on evaluation order, and it measured
     * cost-neutral. StudentFeedbackFacultyExpansionTest pins that invalid JSON (stored or
     * literal) is tolerated; the earlier single-CASE form passes it too, so those tests do not
     * detect a return to that form.
     */
    private const TEACHING_FACULTY_JSON_TABLE = "(
        SELECT DISTINCT tt.pk AS timetable_pk, COALESCE(jt.pk_listed, jt.pk_nested, jt.pk) AS faculty_pk
        FROM timetable tt
        CROSS JOIN JSON_TABLE(
            CASE JSON_TYPE(CASE WHEN JSON_VALID(tt.faculty_details) THEN tt.faculty_details ELSE '[]' END)
                 WHEN 'ARRAY'  THEN CASE WHEN JSON_VALID(tt.faculty_details) THEN tt.faculty_details ELSE '[]' END
                 WHEN 'OBJECT' THEN JSON_ARRAY(CAST(CASE WHEN JSON_VALID(tt.faculty_details) THEN tt.faculty_details ELSE '[]' END AS JSON))
                 ELSE '[]' END,
            '$[*]' COLUMNS (
                pk BIGINT PATH '$.faculty_pk' NULL ON EMPTY NULL ON ERROR,
                NESTED PATH '$.faculty_pk[*]' COLUMNS (pk_listed BIGINT PATH '$' NULL ON EMPTY NULL ON ERROR),
                NESTED PATH '$[*]' COLUMNS (pk_nested BIGINT PATH '$.faculty_pk' NULL ON EMPTY NULL ON ERROR)
            )
        ) jt
        WHERE COALESCE(jt.pk_listed, jt.pk_nested, jt.pk) IS NOT NULL
          AND JSON_CONTAINS(
                CASE WHEN JSON_VALID(tt.faculty_details) THEN tt.faculty_details ELSE '[]' END,
                JSON_OBJECT('faculty_pk', COALESCE(jt.pk_listed, jt.pk_nested, jt.pk), 'role', 'Teaching')
              ) = 1
    ) AS fd";

    /**
     * Limit timetable rows to sessions assigned to the given faculty.
     */
    /**
     * Is this the Academic Timetable view — the whole Academy's sessions rather
     * than the viewer's own?
     *
     * The faculty dashboard has two timetable cards: "My Timetable" opens this
     * page as it has always worked (the faculty's own classes, teaching or
     * supporting), and "Academic Timetable" opens the same page unscoped, the way
     * an admin login sees it. The second asks with ?scope=academy, carried by the
     * page's own AJAX calls.
     *
     * Only a faculty-portal viewer may ask: every other role already reaches the
     * timetable through its own course scope, and this must not widen that. A
     * trainee login never may, whatever roles it holds: the OT branch here gave
     * every Officer Trainee every course's sessions (PR #334 F-047).
     */
    private function wantsAcademyScope(?Request $request = null): bool
    {
        $request ??= request();

        return $request->input('scope') === 'academy'
            && is_faculty_portal_user()
            && ! isTraineeLogin();
    }

    /** Widest range the events feed answers; a month view asks for six weeks. */
    private const FEED_MAX_RANGE_DAYS = 62;

    /**
     * The events feed's [start, end] as Y-m-d: the requested range when both ends
     * are readable dates, clamped to FEED_MAX_RANGE_DAYS, else the current month.
     * Array or junk input no longer reaches whereDate() (PR #334 F-047).
     *
     * @return array{0: string, 1: string}
     */
    private function feedRange(Request $request): array
    {
        $start = is_string($request->input('start')) ? strtotime($request->input('start')) : false;
        $end = is_string($request->input('end')) ? strtotime($request->input('end')) : false;

        if ($start === false || $end === false || $end < $start) {
            return [Carbon::now()->startOfMonth()->toDateString(), Carbon::now()->endOfMonth()->toDateString()];
        }

        $end = min($end, $start + self::FEED_MAX_RANGE_DAYS * 86400);

        return [date('Y-m-d', $start), date('Y-m-d', $end)];
    }

    private function scopeTimetableForFaculty($query, int $facultyPk)
    {
        return $query->where(function ($q) use ($facultyPk) {
            $q->where('timetable.faculty_master', $facultyPk)
                ->orWhereRaw('JSON_CONTAINS(COALESCE(NULLIF(timetable.faculty_master, ""), "[]"), ?)', ['"'.$facultyPk.'"'])
                ->orWhereRaw('FIND_IN_SET(?, timetable.faculty_master)', [$facultyPk])
                ->orWhereRaw('JSON_CONTAINS(COALESCE(NULLIF(timetable.internal_faculty, ""), "[]"), ?)', ['"'.$facultyPk.'"'])
                ->orWhereRaw('FIND_IN_SET(?, timetable.internal_faculty)', [$facultyPk]);
        });
    }

    /**
     * Limit a timetable query to the sessions the signed-in user may see -
     * mirrors fullCalendarDetails(): a trainee their own groups' sessions, a
     * faculty-portal user the sessions they teach, staff their role's courses
     * (none restricted for Admin / Super Admin / PA, see get_Role_by_course()).
     * Shared by downloadTimetablePdf() and weeklyInfoPdf().
     */
    private function scopeTimetableToUser($events)
    {
        if (hasRole('Student-OT')) {
            $studentPk = auth()->user()->user_id;
            $events = $events
                ->join('course_group_timetable_mapping', 'course_group_timetable_mapping.timetable_pk', '=', 'timetable.pk')
                ->join('student_course_group_map', 'student_course_group_map.group_type_master_course_master_map_pk', '=', 'course_group_timetable_mapping.group_pk')
                ->where('student_course_group_map.student_master_pk', $studentPk);
        } elseif (is_faculty_portal_user()) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $events = $this->scopeTimetableForFaculty($events, $facultyPk);
            } else {
                $events = $events->whereRaw('1 = 0');
            }
        } else {
            $dataCourseId = get_Role_by_course();
            if (!empty($dataCourseId)) {
                $events = $events->whereIn('timetable.course_master_pk', $dataCourseId);
            }
        }

        return $events;
    }

    /**
     * Whether the signed-in user may read this course's info sheet: an editor of
     * the course (canEditWeeklyInfo()), or a user whose timetable scope above
     * includes it - staff by their role's courses, trainees and faculty by a
     * session of that course they attend or teach.
     */
    private function canViewCourseInfoSheet(int $courseId): bool
    {
        // Fail closed without a signed-in user: get_Role_by_course() returns []
        // - "every course" - when nobody is authenticated.
        if ($courseId <= 0 || !auth()->check()) {
            return false;
        }
        if ($this->canEditWeeklyInfo($courseId)) {
            return true;
        }
        if (hasRole('Student-OT') || is_faculty_portal_user()) {
            return $this->scopeTimetableToUser(DB::table('timetable'))
                ->where('timetable.course_master_pk', $courseId)
                ->exists();
        }
        $roleCourses = get_Role_by_course();

        return empty($roleCourses) || in_array($courseId, array_map('intval', $roleCourses), true);
    }

    public function index(Request $request)
    {
        // OT (Officer Trainee) users get their own dedicated calendar page — unless
        // they asked for the Academic Timetable, which is this page showing the
        // whole Academy rather than the sessions of the groups they belong to.
        if (hasRole('Student-OT') && ! $this->wantsAcademyScope($request)) {
            return redirect()->route('calendar.ot.index');
        }

        \Log::info('CalendarController index: User authenticated via middleware', [
            'user' => auth()->user()->user_name,
            'user_id' => auth()->id(),
            'session_id' => session()->getId()
        ]);

        $data_course_id = get_Role_by_course();

        // Base course scope (role / faculty / student), WITHOUT the end-date
        // condition — so we can branch it into Active vs Archived below.
        $courseBase = CourseMaster::where('course_master.active_inactive', 1);

        // Training-admin roles manage events and must see courses by role mapping, not timetable.
        $isTrainingAdmin = hasRole('Training') || hasRole('Training-Induction') || hasRole('Training MCTP Admin') || hasRole('Training IST');

        // The Academic Timetable view is the Academy's, so it keeps every active
        // course in the picker rather than the viewer's own.
        $academyScope = $this->wantsAcademyScope($request);
        $calendarScope = $academyScope ? 'academy' : '';

        // Faculty see courses from their timetable / coordinator assignments, not role mapping.
        if (!$academyScope && is_faculty_portal_user() && !$isTrainingAdmin) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $facultyCourseIds = app(FacultyFeedbackReportService::class)->getAccessibleCourseIds($facultyPk);
                $courseBase = $facultyCourseIds->isNotEmpty()
                    ? $courseBase->whereIn('course_master.pk', $facultyCourseIds)
                    : $courseBase->whereRaw('1 = 0');
            } else {
                $courseBase = $courseBase->whereRaw('1 = 0');
            }
        } elseif (!$academyScope && !hasRole('Student-OT') && !empty($data_course_id)) {
            // Students are scoped by enrolment (the join below), not by role. Skipping the
            // role-course filter for them avoids get_Role_by_course()'s [-1] (students have
            // no Spatie role), which would otherwise wipe out their course list.
            $courseBase = $courseBase->whereIn('course_master.pk', $data_course_id);
        }

        if (hasRole('Student-OT') && ! $academyScope) {
            $courseBase = $courseBase->leftJoin(
                'student_master_course__map',
                'student_master_course__map.course_master_pk',
                '=',
                'course_master.pk'
            )
                ->where('student_master_course__map.student_master_pk', auth()->user()->user_id);
        }

        // start_year: the weekly timetable numbers weeks from the course start, as the printed sheet does.
        $courseSelect = ['course_master.pk', 'course_name', 'couse_short_name', 'course_year', 'start_year'];
        $today = today();

        // Active = running/upcoming courses (end date today or later).
        $courseMaster = (clone $courseBase)
            ->whereDate('end_date', '>=', $today)
            ->select($courseSelect)
            ->get();

        // Archived = courses that have already ended.
        $archivedCourseMaster = (clone $courseBase)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', $today)
            ->select($courseSelect)
            ->get();
        // print_r($courseMaster);die;

        $facultyMaster = FacultyMaster::where('active_inactive', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderby('full_name', 'ASC')
            ->get();

        $internal_faculty = FacultyMaster::where('active_inactive', 1)
            ->where('faculty_type', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderby('full_name', 'ASC')
            ->get();

        $subjects = SubjectModuleMaster::where('active_inactive', 1)
            ->select('pk', 'module_name')
            ->get();

        $venueMaster = VenueMaster::where('active_inactive', 1)
            ->select('venue_id', 'venue_name')
            ->orderby('venue_name', 'ASC')
            ->get();

        $classSessionMaster = ClassSessionMaster::where('active_inactive', 1)
            ->select('pk', 'shift_name', 'shift_time', 'start_time', 'end_time')
            ->get();

        $sectors = SectorMaster::query()->active()->get(['pk', 'sector_name']);
        $facultyRoles = ['Teaching', 'Sectional', 'Administration'];

        \Log::info('Calendar data loaded successfully', [
            'courses_count' => $courseMaster->count(),
            'user' => auth()->user()->user_name
        ]);

        return view('admin.calendar.index', compact(
            'courseMaster',
            'archivedCourseMaster',
            'facultyMaster',
            'subjects',
            'venueMaster',
            'classSessionMaster',
            'internal_faculty',
            'sectors',
            'facultyRoles',
            'calendarScope'
        ));
    }

    /**
     * Dedicated full-page "Add Event" form (replaces the in-calendar modal for
     * creating events). Loads the same masters the modal used, plus sectors and
     * the static faculty-role list, and renders admin.calendar.create-event.
     */
    public function createEvent(Request $request)
    {
        $data_course_id = get_Role_by_course();

        $courseMaster = CourseMaster::where('course_master.active_inactive', 1)
            ->whereDate('end_date', '>=', today());

        $isTrainingAdmin = hasRole('Training') || hasRole('Training-Induction') || hasRole('Training MCTP Admin') || hasRole('Training IST');

        if (is_faculty_portal_user() && !$isTrainingAdmin) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $facultyCourseIds = app(FacultyFeedbackReportService::class)->getAccessibleCourseIds($facultyPk);
                $courseMaster = $facultyCourseIds->isNotEmpty()
                    ? $courseMaster->whereIn('course_master.pk', $facultyCourseIds)
                    : $courseMaster->whereRaw('1 = 0');
            } else {
                $courseMaster = $courseMaster->whereRaw('1 = 0');
            }
        } elseif (!empty($data_course_id)) {
            $courseMaster = $courseMaster->whereIn('course_master.pk', $data_course_id);
        }

        $courseMaster = $courseMaster->select('course_master.pk', 'course_name', 'couse_short_name', 'course_year')
            ->get();

        $facultyMaster = FacultyMaster::where('active_inactive', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderby('full_name', 'ASC')
            ->get();

        $subjects = SubjectModuleMaster::where('active_inactive', 1)
            ->select('pk', 'module_name')
            ->get();

        $venueMaster = VenueMaster::where('active_inactive', 1)
            ->select('venue_id', 'venue_name')
            ->orderby('venue_name', 'ASC')
            ->get();

        $classSessionMaster = ClassSessionMaster::where('active_inactive', 1)
            ->select('pk', 'shift_name', 'shift_time', 'start_time', 'end_time')
            ->get();

        $sectors = SectorMaster::query()->active()->get(['pk', 'sector_name']);

        // No roles master exists yet — fixed list per product decision.
        $facultyRoles = ['Teaching', 'Sectional', 'Administration'];

        // Optional date prefill (e.g. arriving from a calendar day click).
        $prefillDate = $request->filled('date')
            ? Carbon::parse($request->date)->format('Y-m-d')
            : null;

        return view('admin.calendar.create-event', compact(
            'courseMaster',
            'facultyMaster',
            'subjects',
            'venueMaster',
            'classSessionMaster',
            'sectors',
            'facultyRoles',
            'prefillDate'
        ));
    }

    /**
     * Dedicated OT (Officer Trainee / Student-OT) calendar page.
     * Mirrors index() but is always scoped to the logged-in student and
     * renders its own blade with its own (OT) data endpoints.
     */
    public function otIndex(Request $request)
    {
        \Log::info('CalendarController otIndex: OT calendar accessed', [
            'user' => auth()->user()->user_name,
            'user_id' => auth()->id(),
            'session_id' => session()->getId()
        ]);

        // The OT page is always for a Student-OT, who has no Spatie role — so
        // get_Role_by_course() would return [-1] and wipe out the list. Scope by
        // enrolment (the join below) only, never by the role-course filter.
        //
        // No end_date restriction: a student must still see their enrolled
        // course timetable after the course has ended (to review past sessions,
        // give feedback, etc.). The enrolment mapping is the only scope.
        $courseMaster = CourseMaster::where('course_master.active_inactive', 1);

        // OT page is always scoped to the student's active course mappings.
        $courseMaster = $courseMaster->leftJoin(
            'student_master_course__map',
            'student_master_course__map.course_master_pk',
            '=',
            'course_master.pk'
        )
            ->where('student_master_course__map.student_master_pk', auth()->user()->user_id)
            ->where('student_master_course__map.active_inactive', 1);

        $courseMaster = $courseMaster->select('course_master.pk', 'course_name', 'couse_short_name', 'course_year')
            ->orderBy('course_master.end_date', 'desc')
            ->orderBy('course_master.pk', 'asc')
            ->get();

        $facultyMaster = FacultyMaster::where('active_inactive', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderby('full_name', 'ASC')
            ->get();

        $internal_faculty = FacultyMaster::where('active_inactive', 1)
            ->where('faculty_type', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderby('full_name', 'ASC')
            ->get();

        $subjects = SubjectModuleMaster::where('active_inactive', 1)
            ->select('pk', 'module_name')
            ->get();

        $venueMaster = VenueMaster::where('active_inactive', 1)
            ->select('venue_id', 'venue_name')
            ->orderby('venue_name', 'ASC')
            ->get();

        $classSessionMaster = ClassSessionMaster::where('active_inactive', 1)
            ->select('pk', 'shift_name', 'shift_time', 'start_time', 'end_time')
            ->get();

        $sectors = SectorMaster::query()->active()->get(['pk', 'sector_name']);
        $facultyRoles = ['Teaching', 'Sectional', 'Administration'];

        return view('admin.calendar.ot-index', compact(
            'courseMaster',
            'facultyMaster',
            'subjects',
            'venueMaster',
            'classSessionMaster',
            'internal_faculty',
            'sectors',
            'facultyRoles'
        ));
    }
    public function weeklyTimetable(Request $request)
    {
        // Determine weekStart (Monday) from request or default to current week
        $weekStart = $request->week_start
            ? Carbon::parse($request->week_start)->startOfWeek()
            : Carbon::now()->startOfWeek();

        // We'll consider monday-sunday display (7 days) but fetch full week for safety
        $weekEnd = $weekStart->copy()->endOfWeek();

        // Build time slots (example: 09:00 - 18:00 hourly). Adjust as needed.
        $timeSlots = [];
        $startTime = Carbon::createFromTime(0, 0);
        $endTime = Carbon::createFromTime(23, 0);

        while ($startTime <= $endTime) {
            $timeSlots[] = $startTime->format('H:i'); // 24-hour format
            $startTime->addHour();
        }

        // Fetch events from timetable table for the week
        $events = DB::table('timetable')
            ->leftJoin('faculty_master', 'timetable.faculty_master', '=', 'faculty_master.pk')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id');

        $data_course_id = get_Role_by_course();
        // The Academic Timetable view (?scope=academy) is the whole Academy's, so
        // the faculty narrowing is skipped for it.
        if (! $this->wantsAcademyScope($request) && is_faculty_portal_user()) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $events = $this->scopeTimetableForFaculty($events, $facultyPk);
            } else {
                $events = $events->whereRaw('1 = 0');
            }
        } elseif (! $this->wantsAcademyScope($request) && !hasRole('Student-OT') && !empty($data_course_id)) {
            $events = $events->whereIn('timetable.course_master_pk', $data_course_id);
        }

        $events = $events->whereBetween('timetable.START_DATE', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->select(
                'timetable.pk',
                'timetable.subject_topic',
                'timetable.class_session',
                'timetable.START_DATE',
                'timetable.END_DATE',
                'faculty_master.full_name as faculty_name',
                'venue_master.venue_name as venue_name'
            )
            ->get();

        // Normalize events to array (JSON friendly) and ensure START_DATE is Y-m-d
        $events = $events->map(function ($e) {
            return [
                'pk' => $e->pk,
                'subject_topic' => $e->subject_topic,
                'class_session' => $e->class_session,
                'START_DATE' => Carbon::parse($e->START_DATE)->toDateString(),
                'END_DATE' => $e->END_DATE ? Carbon::parse($e->END_DATE)->toDateString() : null,
                'faculty_name' => $e->faculty_name,
                'venue_name' => $e->venue_name,
            ];
        });

        return response()->json([
            'weekStart' => $weekStart->toDateString(), // yyyy-mm-dd
            'weekEnd' => $weekEnd->toDateString(),
            'timeSlots' => $timeSlots,
            'events' => $events->values(), // collection -> array
        ]);
    }
    public function getSubjectName(Request $request)
    {
        $dataId = $request->input('data_id');

        // Change the field name accordingly (assuming subject_module_master.pk = $dataId)
        $modules = SubjectMaster::where('active_inactive', 1)
            //   ->where('subject_module_master_pk', $dataId)
            ->get();


        return response()->json($modules);
    }
    public function store(Request $request)
    {
        abort_unless(hasRole('Training') || hasRole('Super Admin') || hasRole('Admin') || hasRole('Training MCTP Admin') || hasRole('Training IST') || hasRole('Training-Induction'), 403);
        // print_r($request->all());die;
        $validated = $request->validate([
            'Course_name' => 'required|integer',
            'subject_name' => 'required|integer',
            'subject_module' => 'required|integer',
            'topic' => 'nullable|string',
            'group_type' => 'required|string',
            'type_names' => 'required|array|min:1',
            'type_names.*' => 'required|integer',
            'faculty' => 'required|array|min:1',
            'faculty.*' => 'required|integer',
            'faculty_type' => 'nullable|integer',
            'faculty_row_type' => 'nullable|array',
            'faculty_role' => 'nullable|array',
            // Stored as posted and shown in the Timetable Session Report (PR #334 F-024).
            'faculty_role.*' => 'nullable|string|in:' . implode(',', \App\Services\Timetable\FacultySessionScope::FILTER_ROLES),
            'faculty_feedback_remark' => 'nullable|array',
            'faculty_feedback_rating' => 'nullable|array',
            'sector' => 'nullable|integer',
            'vanue' => 'required|integer',
            'shift' => 'required_if:shift_type,1',
            'start_time' => 'required_if:shift_type,2',
            'end_time' => 'required_if:shift_type,2',
            'break_type' => 'nullable|in:tea,lunch,snacks',
            'break_start_time' => 'nullable',
            'break_end_time' => 'nullable',
        ], [
            'type_names.required' => 'The Group type names field is required.',
            'type_names.min' => 'Please select at least one Group type name.',
            'faculty.required' => 'The Faculty field is required.',
            'faculty.min' => 'Please select at least one Faculty.',
        ]);

        // Per-faculty rows from the full-page form (null for the legacy modal).
        $facultyDetails = $this->buildFacultyDetails($request);

        $event = new CalendarEvent();
        $event->course_master_pk = $request->Course_name;
        $event->subject_master_pk = $request->subject_name;
        $event->subject_module_master_pk = $request->subject_module;
        $event->subject_topic = $request->topic;
        $event->course_group_type_master = $request->group_type;
        $event->group_name = json_encode(array_values($request->type_names ?? []));
        // array_values: dynamic faculty rows submit keyed arrays (faculty[2] etc.)
        // — store a clean sequential JSON array for existing reads.
        $event->faculty_master = json_encode(array_values($request->input('faculty', [])));
        // Keep the single faculty_type column populated for existing reads:
        // explicit value (modal) or the first faculty row's type (new form).
        $event->faculty_type = $request->faculty_type
            ?? ($facultyDetails[0]['faculty_type'] ?? null);
        // Internal faculty: explicit list (modal) or rows flagged Internal (type 1).
        $internalFaculty = $request->internal_faculty
            ?? collect($facultyDetails)->where('faculty_type', 1)->pluck('faculty_pk')->values()->all();
        $event->internal_faculty = json_encode($internalFaculty ?? []);
        $event->faculty_details = $facultyDetails ? json_encode($facultyDetails) : null;
        $event->sector_pk = $request->sector ?: null;
        // Break section: a break is present when a break type is chosen.
        $event->break_type = $request->break_type ?: null;
        $event->break_start_time = $request->break_start_time ?: null;
        $event->break_end_time = $request->break_end_time ?: null;
        $event->is_break = ($request->break_type || $request->boolean('is_break')) ? 1 : 0;
        $event->venue_id = $request->vanue;
        // $event->START_DATE = $request->start_datetime;
        $event->START_DATE = Carbon::parse($request->start_datetime)
            ->timezone('Asia/Kolkata')
            ->format('Y-m-d');
        // $event->END_DATE = $request->start_datetime;
        $event->END_DATE = Carbon::parse($request->start_datetime)
            ->timezone('Asia/Kolkata')
            ->format('Y-m-d');
        $event->session_type = $request->shift_type;
        if ($request->shift_type == 1) {
            $event->class_session = $request->shift;
        } else {
            if ($request->has('fullDayCheckbox') && $request->fullDayCheckbox == 1) {
                $event->full_day = $request->fullDayCheckbox;
            }
            $startTime = Carbon::parse($request->start_time)->format('h:i A');
            $endTime = Carbon::parse($request->end_time)->format('h:i A');
            $event->class_session = $startTime . ' - ' . $endTime;
        }

        if ($facultyDetails) {
            // Per-faculty feedback (new form) — keep event-level flags in sync.
            $feedbacks = collect($facultyDetails)->pluck('feedback');
            $hasRemark = $feedbacks->contains('remark') || $feedbacks->contains('both');
            $hasRating = $feedbacks->contains('rating') || $feedbacks->contains('both');
            $event->feedback_checkbox = ($hasRemark || $hasRating) ? 1 : 0;
            $event->Ratting_checkbox = $hasRating ? 1 : 0;
            $event->Remark_checkbox = $hasRemark ? 1 : 0;
            $event->Faculty_feedback = json_encode($facultyDetails);
        } else {
            $event->feedback_checkbox = $request->has('feedback_checkbox') ? 1 : 0;
            $event->Ratting_checkbox = $request->has('ratingCheckbox') ? 1 : 0;
            $event->Remark_checkbox = $request->has('remarkCheckbox') ? 1 : 0;
        }
        $event->Bio_attendance = $request->boolean('bio_attendanceCheckbox') ? 1 : 0;
        $event->active_inactive = $request->active_inactive ?? 1;

        $event->save();

        $group_pks = $request->type_names ?? [];

        foreach ($group_pks as $group_pk) {
            CourseGroupTimetableMapping::create([
                'group_pk' => $group_pk,
                'course_group_type_master' => $request->group_type,
                'Programme_pk' => $request->Course_name,
                'timetable_pk' => $event->pk,
            ]);
        }

        $this->syncSupportingFacultyFeedback($event, $facultyDetails);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Event created successfully']);
        }

        return redirect()->route('calendar.index')->with('success', 'Event created successfully.');
    }

    /**
     * Assemble the per-faculty detail rows from the full-page Add Event form's
     * parallel arrays (faculty[], faculty_row_type[], faculty_role[],
     * faculty_feedback[]). Returns [] when those arrays are absent (legacy modal).
     */
    /**
     * Sync supporting_faculty_feedback rows whenever a timetable event is saved.
     *
     * Logic:
     *   - Guest (type 2) / Research (type 3) faculty  → main faculty (gets rated)
     *   - Internal (type 1) faculty                   → supporting faculty (gives rating)
     *   - For every Internal × External pair, insert a pending row (is_submitted = 0).
     *   - Already-submitted rows (is_submitted = 1) are never touched.
     *   - Pairs removed from the timetable get soft-deleted (active_inactive = 0).
     */
    private function syncSupportingFacultyFeedback(CalendarEvent $event, array $facultyDetails): void
    {
        if (empty($facultyDetails)) {
            return;
        }

        // Teaching role → main faculty (gets rated by supporting faculty)
        // Any other role (Sectional, Administration, etc.) → supporting faculty (gives rating)
        $mainFaculty       = collect($facultyDetails)
            ->where('role', 'Teaching')
            ->pluck('faculty_pk')->all();
        $supportingFaculty = collect($facultyDetails)
            ->filter(fn($d) => !empty($d['role']) && $d['role'] !== 'Teaching')
            ->pluck('faculty_pk')->all();

        $now = now();

        // Soft-delete pending rows whose faculty pairs are no longer valid.
        // Runs even when one side is empty (e.g. all roles set to none).
        $deleteQuery = DB::table('supporting_faculty_feedback')
            ->where('timetable_pk', $event->pk)
            ->where('is_submitted', 0);

        if (empty($supportingFaculty) || empty($mainFaculty)) {
            // One side is completely gone — soft-delete all pending rows for this timetable
            $deleteQuery->update(['active_inactive' => 0, 'modified_date' => $now]);
            return;
        }

        // Partial removal — only rows whose faculty is no longer in either list
        $deleteQuery->where(function ($q) use ($supportingFaculty, $mainFaculty) {
            $q->whereNotIn('supporting_faculty_master_pk', $supportingFaculty)
              ->orWhereNotIn('main_faculty_master_pk', $mainFaculty);
        })->update(['active_inactive' => 0, 'modified_date' => $now]);

        // Insert or reactivate pairs
        foreach ($supportingFaculty as $supportingPk) {
            foreach ($mainFaculty as $mainPk) {
                // Reactivate soft-deleted pending row if it exists
                $reactivated = DB::table('supporting_faculty_feedback')
                    ->where('timetable_pk', $event->pk)
                    ->where('main_faculty_master_pk', $mainPk)
                    ->where('supporting_faculty_master_pk', $supportingPk)
                    ->where('is_submitted', 0)
                    ->where('active_inactive', 0)
                    ->update(['active_inactive' => 1, 'modified_date' => $now]);

                // No existing row — insert fresh
                if (!$reactivated) {
                    DB::table('supporting_faculty_feedback')->insertOrIgnore([
                        'timetable_pk'                 => $event->pk,
                        'course_master_pk'             => $event->course_master_pk,
                        'session_type'                 => $event->session_type,
                        'main_faculty_master_pk'       => $mainPk,
                        'supporting_faculty_master_pk' => $supportingPk,
                        'is_submitted'                 => 0,
                        'active_inactive'              => 1,
                        'created_by'                   => auth()->id(),
                        'created_date'                 => $now,
                        'modified_date'                => $now,
                    ]);
                }
            }
        }
    }

    private function buildFacultyDetails(Request $request): array
    {
        $facultyIds      = $request->input('faculty', []);
        $rowTypes        = $request->input('faculty_row_type', []);
        $roles           = $request->input('faculty_role', []);
        $feedbackRemarks = $request->input('faculty_feedback_remark', []);
        $feedbackRatings = $request->input('faculty_feedback_rating', []);

        // Only treat as the new format when at least one per-row attribute is sent.
        if (empty($rowTypes) && empty($roles) && empty($feedbackRemarks) && empty($feedbackRatings)) {
            return [];
        }

        $details = [];
        foreach ($facultyIds as $i => $facultyPk) {
            if ($facultyPk === null || $facultyPk === '') {
                continue;
            }
            $role      = $roles[$i] ?? null;
            $hasRemark = ($role === 'Teaching') && !empty($feedbackRemarks[$i]);
            $hasRating = ($role === 'Teaching') && !empty($feedbackRatings[$i]);
            if ($hasRemark && $hasRating) {
                $feedback = 'both';
            } elseif ($hasRemark) {
                $feedback = 'remark';
            } elseif ($hasRating) {
                $feedback = 'rating';
            } else {
                $feedback = 'none';
            }
            $details[] = [
                'faculty_pk'   => (int) $facultyPk,
                'faculty_type' => isset($rowTypes[$i]) && $rowTypes[$i] !== '' ? (int) $rowTypes[$i] : null,
                'role'         => $role,
                'feedback'     => $feedback,
            ];
        }

        return $details;
    }



    public function fullCalendarDetails(Request $request)
    {

        $event = new CalendarEvent();


        $events = DB::table('timetable')
            ->join('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id');

        // Student-OT Role — narrowed to the groups they belong to, except on the
        // Academic Timetable view, which is the whole Academy.
        if (hasRole('Student-OT') && ! $this->wantsAcademyScope($request)) {

            $student_pk = auth()->user()->user_id;

            $events = $events
                ->join('course_group_timetable_mapping', 'course_group_timetable_mapping.timetable_pk', '=', 'timetable.pk')
                ->join('student_course_group_map', 'student_course_group_map.group_type_master_course_master_map_pk', '=', 'course_group_timetable_mapping.group_pk')
                ->where('student_course_group_map.student_master_pk', $student_pk);
        }

        // Scope events by user type (faculty assignments vs training-admin course
        // alignment). The Academic Timetable view (?scope=academy) takes neither —
        // it is the whole Academy's timetable.
        if ($this->wantsAcademyScope($request)) {
            // no narrowing
        } elseif (is_faculty_portal_user()) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $events = $this->scopeTimetableForFaculty($events, $facultyPk);
            } else {
                $events = $events->whereRaw('1 = 0');
            }
        } else {
            $data_course_id = get_Role_by_course();
            if (!hasRole('Student-OT') && !empty($data_course_id)) {
                $events = $events->whereIn('timetable.course_master_pk', $data_course_id);
            }
        }

        [$rangeStart, $rangeEnd] = $this->feedRange($request);


        // Filter by course if provided
        if ($request->has('course_id') && $request->course_id) {
            $events = $events->where('timetable.course_master_pk', $request->course_id);
        }

        $events = $events
            ->whereDate('START_DATE', '>=', $rangeStart)
            ->whereDate('END_DATE', '<=', $rangeEnd)
            ->select(
                'timetable.*',
                'venue_master.venue_name as venue_name'
            )
            ->get();

        // Keep the raw rows so breaks can be emitted as their own calendar entries.
        $timetableRows = $events;

        // Array of some sample colors
        $colors = ['#ffffff'];

        $sessionMastersByShiftTime = ClassSessionMaster::query()
            ->select('pk', 'shift_time', 'start_time', 'end_time')
            ->get()
            ->keyBy(function ($row) {
                return trim((string) $row->shift_time);
            });

        // Group names for every session in range, in one query: the weekly
        // timetable labels each card with its group ("A", "B", "Full Group").
        $groupIdsOf = function ($event) {
            $ids = json_decode((string) ($event->group_name ?? ''), true);
            return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
        };
        $allGroupIds = $events->flatMap($groupIdsOf)->unique()->values()->all();
        $groupNamesById = $allGroupIds
            ? DB::table('group_type_master_course_master_map')->whereIn('pk', $allGroupIds)->pluck('group_name', 'pk')->all()
            : [];

        // Assign random color to each event
        $events = $events->map(function ($event) use ($colors, $sessionMastersByShiftTime, $groupIdsOf, $groupNamesById) {
            // Get faculty names from JSON (handle both old integer and new JSON array format)
            $facultyIds = json_decode($event->faculty_master, true);
            $facultyNames = '';
            if (is_array($facultyIds) && !empty($facultyIds)) {
                $orderedIds = implode(',', array_map('intval', $facultyIds));
                $facultyNames = DB::table('faculty_master')
                    ->whereIn('pk', $facultyIds)
                    ->orderByRaw("FIELD(pk, {$orderedIds})")
                    ->pluck('full_name')
                    ->implode(', ');
            } elseif (!is_array($facultyIds) && !empty($event->faculty_master)) {
                $facultyNames = DB::table('faculty_master')
                    ->where('pk', $event->faculty_master)
                    ->value('full_name') ?? '';
            }

            $timing = $this->resolveFullCalendarEventTiming($event, $sessionMastersByShiftTime);

            return [
                'id' => $event->pk,
                'title' => $event->subject_topic,
                'start' => $timing['start'],
                'end'   => $timing['end'],
                'vanue'   => $event->venue_name,
                'faculty_name'   => $facultyNames,
                'backgroundColor' => $colors[array_rand($colors)],
                'borderColor' => $colors[array_rand($colors)],
                'textColor' => '#111827',
                'allDay' => $timing['allDay'],
                'display' => 'block',
                'class_session_debug' => $event->class_session,
                'session_type' => $event->session_type ?? null,
                'group_name'   => collect($groupIdsOf($event))
                    ->map(fn ($id) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) ($groupNamesById[$id] ?? ''))))
                    ->filter()->unique()->implode(', '),
                'edit_url'     => route('calendar.event.edit.page', encrypt($event->pk)),
            ];
        });

        // Fetch holidays
        $holidays = Holiday::active()
            ->whereBetween('holiday_date', [$rangeStart, $rangeEnd])
            ->get()
            ->map(function ($holiday) {
                $backgroundColor = '';
                $textColor = '#fff';

                switch ($holiday->holiday_type) {
                    case 'gazetted':
                        $backgroundColor = '#dc3545'; // Red for Gazetted
                        break;
                    case 'restricted':
                        $backgroundColor = '#ffc107'; // Yellow/Amber for Restricted
                        $textColor = '#000';
                        break;
                    case 'optional':
                        $backgroundColor = '#17a2b8'; // Info color for Optional
                        break;
                }

                return [
                    'id' => 'holiday_' . $holiday->id,
                    'title' => $holiday->holiday_name . ' (' . ucfirst($holiday->holiday_type) . ')',
                    'start' => $holiday->holiday_date->format('Y-m-d'),
                    // End must be exclusive for all-day events (+1 day)
                    'end' => $holiday->holiday_date->copy()->addDay()->format('Y-m-d'),
                    'backgroundColor' => $backgroundColor,
                    'borderColor' => $backgroundColor,
                    'textColor' => $textColor,
                    'display' => 'block',
                    'type' => 'holiday',
                    'holiday_type' => $holiday->holiday_type,
                    'description' => $holiday->description,
                    'allDay' => true
                ];
            });

        // Emit breaks (tea / lunch / snacks) as their own entries so they
        // appear in both the calendar and the Weekly Timetable table.
        $breaks = $this->buildBreakEvents($timetableRows);

        // Merge events, breaks and holidays
        $allEvents = $events->merge($breaks)->merge($holidays);

        return response()->json($allEvents);
    }

    /**
     * Build synthetic calendar entries for any timetable row that carries a
     * break (tea / lunch / snacks). A break is stored on the event row itself
     * (break_type / break_start_time / break_end_time) rather than as its own
     * timetable record, so we surface it here as a separate timed event.
     */
    private function buildBreakEvents($rows)
    {
        $breaks = collect();

        foreach ($rows as $row) {
            $hasBreak = !empty($row->is_break) || !empty($row->break_type);
            if (!$hasBreak || empty($row->break_start_time) || empty($row->break_end_time)) {
                continue;
            }

            try {
                $date    = Carbon::parse($row->START_DATE)->format('Y-m-d');
                $startCarbon = Carbon::parse($row->break_start_time);
                $endCarbon   = Carbon::parse($row->break_end_time);
            } catch (\Exception $e) {
                continue;
            }

            $sessionLabel = $startCarbon->format('h:i A') . ' - ' . $endCarbon->format('h:i A');
            $title        = ucfirst($row->break_type ?: 'break') . ' Break';

            $breaks->push([
                'id'                  => 'break_' . $row->pk,
                'title'               => $title,
                'start'               => $date . 'T' . $startCarbon->format('H:i:s'),
                'end'                 => $date . 'T' . $endCarbon->format('H:i:s'),
                'vanue'               => '',
                'faculty_name'        => '',
                'group_name'          => '',
                'class_session'       => $sessionLabel,
                'class_session_debug' => $sessionLabel,
                'backgroundColor'     => '#fff7ed',
                'borderColor'         => '#fed7aa',
                'textColor'           => '#9a3412',
                'allDay'              => false,
                'display'             => 'block',
                'is_break'            => true,
                'break_type'          => $row->break_type,
                'type'                => 'break',
            ]);
        }

        return $breaks;
    }
    function SingleCalendarDetails(Request $request)
    {
        $eventId = $request->id;

        $eventQuery = DB::table('timetable')
            ->join('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->where('timetable.pk', $eventId);

        // ?scope=academy — the Academic Timetable view, unscoped (see wantsAcademyScope()).
        if ($this->wantsAcademyScope($request)) {
            // no narrowing
        } elseif (is_faculty_portal_user()) {
            $facultyPk = get_auth_faculty_master_pk();
            if ($facultyPk) {
                $eventQuery = $this->scopeTimetableForFaculty($eventQuery, $facultyPk);
            } else {
                $eventQuery->whereRaw('1 = 0');
            }
        } else {
            $data_course_id = get_Role_by_course();
            if (!hasRole('Student-OT') && !empty($data_course_id)) {
                $eventQuery->whereIn('timetable.course_master_pk', $data_course_id);
            }
        }

        $event = $eventQuery->select(
                'timetable.pk',
                'timetable.class_session',
                'timetable.subject_topic',
                'timetable.START_DATE',
                'timetable.END_DATE',
                'timetable.faculty_master',
                'timetable.faculty_details',
                'venue_master.venue_name as venue_name',
                'timetable.group_name',
                'timetable.internal_faculty'
            )
            ->first();

        if (!$event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        $groupIds = json_decode($event->group_name, true) ?? [];
        $internalFacultyIds = json_decode($event->internal_faculty, true) ?? [];

        // Handle both old integer format and new JSON array format
        $facultyIds = json_decode($event->faculty_master, true);
        if (!is_array($facultyIds)) {
            // Old format: integer value, convert to array
            $facultyIds = $event->faculty_master ? [$event->faculty_master] : [];
        }

        $groupNames = DB::table('group_type_master_course_master_map')
            ->whereIn('pk', $groupIds ?: [])
            ->pluck('group_name');

        $internalFacultyNames = DB::table('faculty_master')
            ->whereIn('pk', $internalFacultyIds ?: [])
            ->pluck('full_name');

        // Build faculty name list with role in parentheses if available
        $facultyDetails = json_decode($event->faculty_details, true) ?? [];
        $facultyDetailMap = collect($facultyDetails)->keyBy('faculty_pk'); // pk => detail row

        $orderedFacultyIds = $facultyIds ?: [];
        $facultyOrderSql   = !empty($orderedFacultyIds)
            ? 'FIELD(pk, ' . implode(',', array_map('intval', $orderedFacultyIds)) . ')'
            : 'pk';
        $facultyRows = DB::table('faculty_master')
            ->whereIn('pk', $orderedFacultyIds)
            ->orderByRaw($facultyOrderSql)
            ->get(['pk', 'full_name']);

        $facultyNames = $facultyRows->map(function ($f) use ($facultyDetailMap) {
            $detail = $facultyDetailMap->get($f->pk);
            $role   = $detail['role'] ?? null;
            return $role ? $f->full_name . ' (' . $role . ')' : $f->full_name;
        })->implode(', ');

        return response()->json([
            'id'               => $event->pk,
            'topic'            => $event->subject_topic ?? '',
            'start'            => $event->START_DATE,
            'faculty_name'     => $facultyNames,
            'internal_faculty' => $internalFacultyNames->implode(', '),
            'venue_name'       => $event->venue_name ?? '',
            'class_session'    => $event->class_session ?? '',
            'group_name'       => $groupNames->implode(', ') ?? '',
            'edit_url'         => route('calendar.event.edit.page', encrypt($event->pk)),
        ]);
    }
    /**
     * OT calendar events feed. Always scoped to the logged-in student's groups.
     * Independent endpoint for the dedicated OT calendar page.
     */
    public function otFullCalendarDetails(Request $request)
    {
        $student_pk = auth()->user()->user_id;

        $events = DB::table('timetable')
            ->join('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->join('course_group_timetable_mapping', 'course_group_timetable_mapping.timetable_pk', '=', 'timetable.pk')
            ->join('student_course_group_map', 'student_course_group_map.group_type_master_course_master_map_pk', '=', 'course_group_timetable_mapping.group_pk')
            ->where('student_course_group_map.student_master_pk', $student_pk);

        $cuurent_month_start_date = Carbon::now()->startOfMonth()->toDateString();
        $cuurent_month_end_date = Carbon::now()->endOfMonth()->toDateString();
        if (($request->start) && ($request->end)) {
        } else {
            $request->start = $cuurent_month_start_date;
            $request->end = $cuurent_month_end_date;
        }

        // Filter by course if provided
        if ($request->has('course_id') && $request->course_id) {
            $events = $events->where('timetable.course_master_pk', $request->course_id);
        }

        $events = $events
            ->whereDate('START_DATE', '>=', $request->start)
            ->whereDate('END_DATE', '<=', $request->end)
            ->select(
                'timetable.*',
                'venue_master.venue_name as venue_name'
            )
            ->get();

        // Keep the raw rows so breaks can be emitted as their own calendar entries.
        $timetableRows = $events;

        // Array of some sample colors
        $colors = ['#ffffff'];

        // Assign color to each event
        $events = $events->map(function ($event) use ($colors) {
            $startDateTime = $event->START_DATE;
            $endDateTime = $event->END_DATE;
            $allDay = false;

            // Get faculty names from JSON (handle both old integer and new JSON array format)
            $facultyIds = json_decode($event->faculty_master, true);
            $facultyNames = '';
            if (is_array($facultyIds) && !empty($facultyIds)) {
                $orderedIds = implode(',', array_map('intval', $facultyIds));
                $facultyNames = DB::table('faculty_master')
                    ->whereIn('pk', $facultyIds)
                    ->orderByRaw("FIELD(pk, {$orderedIds})")
                    ->pluck('full_name')
                    ->implode(', ');
            } elseif (!is_array($facultyIds) && !empty($event->faculty_master)) {
                $facultyNames = DB::table('faculty_master')
                    ->where('pk', $event->faculty_master)
                    ->value('full_name') ?? '';
            }

            // Check if class_session exists and contains a time range with dash
            if (!empty($event->class_session) && strpos($event->class_session, '-') !== false) {
                $timeRange = trim($event->class_session);
                $parts = explode('-', $timeRange);

                if (count($parts) === 2) {
                    $startTime = trim($parts[0]);
                    $endTime = trim($parts[1]);

                    $startTimestamp = strtotime($startTime);
                    $endTimestamp = strtotime($endTime);

                    if ($startTimestamp !== false && $endTimestamp !== false) {
                        $startTime24 = date('H:i', $startTimestamp);
                        $endTime24 = date('H:i', $endTimestamp);

                        $startDateTime = $event->START_DATE . 'T' . $startTime24 . ':00';
                        $endDateTime = $event->END_DATE . 'T' . $endTime24 . ':00';
                        $allDay = false;
                    } else {
                        $allDay = true;
                    }
                } else {
                    $allDay = true;
                }
            } else {
                $allDay = true;
            }

            if ($allDay) {
                try {
                    $startDateTime = Carbon::parse($event->START_DATE)->format('Y-m-d');
                    $endDateTime = Carbon::parse($event->END_DATE ?: $event->START_DATE)
                        ->addDay()
                        ->format('Y-m-d');
                } catch (\Exception $e) {
                    $startDateTime = $event->START_DATE;
                    $endDateTime = Carbon::parse($event->START_DATE)->addDay()->format('Y-m-d');
                }
            }

            return [
                'id' => $event->pk,
                'title' => $event->subject_topic,
                'start' => $startDateTime,
                'end'   => $endDateTime,
                'vanue'   => $event->venue_name,
                'faculty_name'   => $facultyNames,
                'backgroundColor' => $colors[array_rand($colors)],
                'borderColor' => $colors[array_rand($colors)],
                'textColor' => '#111827',
                'allDay' => $allDay,
                'display' => 'block',
                'class_session_debug' => $event->class_session,
            ];
        });

        // Fetch holidays
        $holidays = Holiday::active()
            ->whereBetween('holiday_date', [$request->start, $request->end])
            ->get()
            ->map(function ($holiday) {
                $backgroundColor = '';
                $textColor = '#fff';

                switch ($holiday->holiday_type) {
                    case 'gazetted':
                        $backgroundColor = '#dc3545';
                        break;
                    case 'restricted':
                        $backgroundColor = '#ffc107';
                        $textColor = '#000';
                        break;
                    case 'optional':
                        $backgroundColor = '#17a2b8';
                        break;
                }

                return [
                    'id' => 'holiday_' . $holiday->id,
                    'title' => $holiday->holiday_name . ' (' . ucfirst($holiday->holiday_type) . ')',
                    'start' => $holiday->holiday_date->format('Y-m-d'),
                    'end' => $holiday->holiday_date->copy()->addDay()->format('Y-m-d'),
                    'backgroundColor' => $backgroundColor,
                    'borderColor' => $backgroundColor,
                    'textColor' => $textColor,
                    'display' => 'block',
                    'type' => 'holiday',
                    'holiday_type' => $holiday->holiday_type,
                    'description' => $holiday->description,
                    'allDay' => true
                ];
            });

        $breaks = $this->buildBreakEvents($timetableRows);

        $allEvents = $events->merge($breaks)->merge($holidays);

        return response()->json($allEvents);
    }

    /**
     * OT single event details. Separate endpoint for the OT calendar page;
     * shares the read-only detail logic with SingleCalendarDetails().
     */
    public function otSingleCalendarDetails(Request $request)
    {
        $eventId = $request->id;

        $event = DB::table('timetable')
            ->join('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->leftJoin('subject_master', 'timetable.subject_master_pk', '=', 'subject_master.pk')
            ->leftJoin('subject_module_master', 'timetable.subject_module_master_pk', '=', 'subject_module_master.pk')
            ->where('timetable.pk', $eventId)
            ->select(
                'timetable.pk',
                'timetable.class_session',
                'timetable.subject_topic',
                'timetable.START_DATE',
                'timetable.END_DATE',
                'timetable.faculty_master',
                'timetable.group_name',
                'timetable.internal_faculty',
                'venue_master.venue_name as venue_name',
                'subject_master.subject_name as subject_name',
                'subject_module_master.module_name as module_name'
            )
            ->first();

        if (!$event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        $groupIds = json_decode($event->group_name, true) ?? [];
        $internalFacultyIds = json_decode($event->internal_faculty, true) ?? [];

        $facultyIds = json_decode($event->faculty_master, true);
        if (!is_array($facultyIds)) {
            $facultyIds = $event->faculty_master ? [$event->faculty_master] : [];
        }

        $groupNames = DB::table('group_type_master_course_master_map')
            ->whereIn('pk', $groupIds ?: [])
            ->pluck('group_name');

        $internalFacultyNames = DB::table('faculty_master')
            ->whereIn('pk', $internalFacultyIds ?: [])
            ->pluck('full_name');

        $facultyNames = DB::table('faculty_master')
            ->whereIn('pk', $facultyIds ?: [])
            ->pluck('full_name');

        return response()->json([
            'id' => $event->pk,
            // Card header = subject/module name; falls back to topic when missing.
            'title' => $event->subject_name ?: ($event->module_name ?: $event->subject_topic),
            'subject_name' => $event->subject_name ?? '',
            'module_name' => $event->module_name ?? '',
            'topic' => $event->subject_topic ?? '',
            'start' => $event->START_DATE,
            'faculty_name' => $facultyNames->implode(', '),
            'internal_faculty' => $internalFacultyNames->implode(', '),
            'venue_name' => $event->venue_name ?? '',
            'class_session' => $event->class_session ?? '',
            'group_name' => $groupNames->implode(', ') ?? '',
        ]);
    }

    /* =====================================================================
     |  Event Card — printable / downloadable PDF representation
     |  (additive: does not alter the existing calendar/timetable workflow)
     * ===================================================================== */

    /**
     * Gather the full data set rendered on the Event Card (preview + PDF).
     * Mirrors SingleCalendarDetails() but adds the optional presentation
     * fields and resolves human-readable course/faculty/group names.
     */
    private function buildEventCardData($id)
    {
        $row = DB::table('timetable')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->where('timetable.pk', $id)
            ->select('timetable.*', 'venue_master.venue_name as venue_name')
            ->first();

        if (!$row) {
            return null;
        }

        // (array) cast keeps optional columns null-safe even before the migration runs.
        $event = (array) $row;

        $groupIds = json_decode($event['group_name'] ?? '', true) ?: [];
        $internalFacultyIds = json_decode($event['internal_faculty'] ?? '', true) ?: [];

        // faculty_master supports both legacy integer and new JSON-array formats
        $facultyIds = json_decode($event['faculty_master'] ?? '', true);
        if (!is_array($facultyIds)) {
            $facultyIds = !empty($event['faculty_master']) ? [$event['faculty_master']] : [];
        }

        $groupNames = DB::table('group_type_master_course_master_map')
            ->whereIn('pk', $groupIds ?: [])->pluck('group_name');
        $internalFacultyNames = DB::table('faculty_master')
            ->whereIn('pk', $internalFacultyIds ?: [])->pluck('full_name');
        $facultyNames = DB::table('faculty_master')
            ->whereIn('pk', $facultyIds ?: [])->pluck('full_name');

        $courseName = null;
        if (!empty($event['course_master_pk'])) {
            $courseName = DB::table('course_master')->where('pk', $event['course_master_pk'])->value('course_name');
        }

        // custom_fields → normalize to an array of {label, value} pairs
        $customFields = [];
        $rawCustom = $event['custom_fields'] ?? null;
        if (!empty($rawCustom)) {
            $decoded = is_array($rawCustom) ? $rawCustom : json_decode($rawCustom, true);
            if (is_array($decoded)) {
                $isList = array_keys($decoded) === range(0, count($decoded) - 1);
                if ($isList) {
                    foreach ($decoded as $rowItem) {
                        if (is_array($rowItem) && (isset($rowItem['label']) || isset($rowItem['value']))) {
                            $customFields[] = [
                                'label' => (string) ($rowItem['label'] ?? ''),
                                'value' => is_array($rowItem['value'] ?? null) ? implode(', ', $rowItem['value']) : (string) ($rowItem['value'] ?? ''),
                            ];
                        }
                    }
                } else {
                    foreach ($decoded as $label => $value) {
                        $customFields[] = [
                            'label' => (string) $label,
                            'value' => is_array($value) ? implode(', ', $value) : (string) $value,
                        ];
                    }
                }
            }
        }

        return [
            'id'                => $event['pk'],
            'topic'             => $event['subject_topic'] ?: ($courseName ?: 'Event'),
            'course_name'       => $courseName,
            'start_date'        => $event['START_DATE'] ?? null,
            'end_date'          => $event['END_DATE'] ?? null,
            'class_session'     => $event['class_session'] ?? '',
            'faculty_name'      => $facultyNames->implode(', '),
            'internal_faculty'  => $internalFacultyNames->implode(', '),
            'group_name'        => $groupNames->implode(', '),
            'venue_name'        => $event['venue_name'] ?? '',
            // optional presentation fields (nullable)
            'event_banner'      => $event['event_banner'] ?? null,
            'event_category'    => $event['event_category'] ?? null,
            'organizer'         => $event['organizer'] ?? null,
            'contact_info'      => $event['contact_info'] ?? null,
            'qr_code_data'      => $event['qr_code_data'] ?? null,
            'event_description' => $event['event_description'] ?? null,
            'custom_fields'     => $customFields,
        ];
    }

    /**
     * Event Card page — preview with View / Download / Print / Share actions.
     */
    public function eventCard($id)
    {
        $event = $this->buildEventCardData($id);
        abort_if(!$event, 404, 'Event not found');

        $pdfUrl = route('calendar.event.card.pdf', ['id' => $id]);

        return view('admin.calendar.event-card-preview', compact('event', 'pdfUrl', 'id'));
    }

    /**
     * Stream / download the Event Card as a print-ready A4 PDF.
     * ?download=1 forces an attachment; otherwise the PDF is streamed inline
     * (used by the preview iframe and the Print action). ?orientation=landscape
     * switches the page orientation.
     */
    public function eventCardPdf($id, Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $student_pk = auth()->user()->user_id;

        // Resolve the course up-front so the timetable window can default to the
        // course's own start/end dates instead of a hard-coded month.
        $course = null;
        if ($request->filled('course_id')) {
            $course = CourseMaster::where('pk', $request->course_id)
                ->select('course_name', 'couse_short_name', 'course_year', 'start_year', 'end_date')
                ->first();
        }

        // Date range: an explicit request range wins; otherwise align to the
        // course's start/end dates, falling back to the current month.
        $start = $request->start
            ?: (($course && !empty($course->start_year))
                ? Carbon::parse($course->start_year)->toDateString()
                : Carbon::now()->startOfMonth()->toDateString());
        $end = $request->end
            ?: (($course && !empty($course->end_date))
                ? Carbon::parse($course->end_date)->toDateString()
                : Carbon::now()->endOfMonth()->toDateString());

        $events = DB::table('timetable')
            ->join('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->join('course_group_timetable_mapping', 'course_group_timetable_mapping.timetable_pk', '=', 'timetable.pk')
            ->join('student_course_group_map', 'student_course_group_map.group_type_master_course_master_map_pk', '=', 'course_group_timetable_mapping.group_pk')
            ->where('student_course_group_map.student_master_pk', $student_pk)
            ->whereDate('timetable.START_DATE', '>=', $start)
            ->whereDate('timetable.END_DATE', '<=', $end);

        if ($request->filled('course_id')) {
            $events = $events->where('timetable.course_master_pk', $request->course_id);
        }

        $events = $events
            ->select('timetable.*', 'venue_master.venue_name as venue_name')
            ->orderBy('timetable.START_DATE')
            ->get();

        // Resolve the course name for every course referenced by the events, so
        // each card can show its own course even when the range spans several.
        $courseNameMap = CourseMaster::whereIn('pk', $events->pluck('course_master_pk')->filter()->unique()->values())
            ->pluck('course_name', 'pk');
        $multiCourse = $courseNameMap->count() > 1;

        // Parse a session label ("0930 - 1030", "09:00 AM - 12:00 PM") into
        // start/end minutes-from-midnight. Returns null when no time is present.
        $parseTimes = function ($label) {
            if (!preg_match_all('/(\d{1,2})[:.]?(\d{2})\s*(am|pm)?/i', (string) $label, $mm, PREG_SET_ORDER)) {
                return null;
            }
            $toMin = function ($m) {
                $h   = (int) $m[1];
                $min = (int) $m[2];
                $ap  = isset($m[3]) ? strtolower($m[3]) : '';
                if ($ap === 'pm' && $h < 12)  { $h += 12; }
                if ($ap === 'am' && $h === 12) { $h = 0; }
                return ($h * 60) + $min;
            };
            return [
                'start' => $toMin($mm[0]),
                'end'   => isset($mm[1]) ? $toMin($mm[1]) : null,
            ];
        };

        // Tea Break / Lunch rows get merged into a full-width band.
        $isBreakTopic = function ($topic) {
            return (bool) preg_match('/\b(tea\s*break|lunch|break|recess)\b/i', (string) $topic);
        };

        // Minutes-from-midnight -> 4-digit "0930".
        $fmt4 = function ($min) {
            if ($min === null) { return ''; }
            return sprintf('%02d%02d', intdiv($min, 60) % 24, $min % 60);
        };

        // Resolve every event to start/end minutes plus display fields, per day.
        $eventsByDay = [];   // [Y-m-d] => [ ['start','end','topic',...], ... ]
        $venueCounts = [];

        foreach ($events as $event) {
            $dateKey = Carbon::parse($event->START_DATE)->format('Y-m-d');

            $facultyIds = json_decode($event->faculty_master, true);
            if (!is_array($facultyIds)) {
                $facultyIds = !empty($r->faculty_master) ? [$r->faculty_master] : [];
            }
        }

        return null;
    }

    // A cardQrSrc() helper stood here and was unreachable: nothing in app/ or resources/
    // ever called it, and it called $this->cardHttpToDataUri(), which is not defined in
    // this class or any parent - so wiring it up would have fatalled on the first call.
    // It also sent whatever the QR encodes to https://api.qrserver.com at render time.
    // Removed rather than repaired (review finding F-028): reviving it means choosing a
    // QR renderer and deciding whether that payload may leave the server, which is a
    // decision, not a repair.


    /**
     * LBSNAA header logo for the week-info PDF, as a data URI from local assets.
     */
    private function cardLbsnaaLogo(): string
    {
        // F-027: local assets only. pdf_lbsnaa_logo_src() already tries
        // images/lbsnaa_logo.{jpg,png} (and the current admin logos). This used to
        // call a cardFileToDataUri() helper that no longer exists, so every caller 500'd.
        return pdf_lbsnaa_logo_src();
    }

    /**
     * India emblem for the Event Card PDF header.
     */
    private function cardIndiaEmblem(): string
    {
        // F-027: local assets only. This used to fetch a remote image while dompdf was
        // building the document, then hand dompdf the raw URL when that call failed.
        return pdf_emblem_src();
    }

    /**
     * Longest span, in days from ?start to ?end, a range timetable PDF accepts.
     * The calendar only ever exports its visible view, and the widest of those
     * is the month grid's six weeks (activeStart to activeEnd - 1 = 41 days).
     * Every week in the range is laid out by DomPDF several times over (see
     * paginateWeeks()), so an unbounded range holds a PHP worker until the
     * time limit kills it.
     */
    private const TT_PDF_MAX_RANGE_DAYS = 42;

    /**
     * ?start / ?end of a range timetable PDF, defaulting to the current month.
     * A span past TT_PDF_MAX_RANGE_DAYS is refused with a validation error.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function timetablePdfRange(Request $request): array
    {
        $request->validate([
            'start' => 'nullable|date',
            'end'   => 'nullable|date',
        ]);

        $rangeStartDate = $request->filled('start')
            ? Carbon::parse($request->start)
            : Carbon::now()->startOfMonth();
        $rangeEndDate = $request->filled('end')
            ? Carbon::parse($request->end)
            : Carbon::now()->endOfMonth();

        if ($rangeStartDate->copy()->startOfDay()->addDays(self::TT_PDF_MAX_RANGE_DAYS)->lt($rangeEndDate->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'end' => 'The timetable PDF covers at most ' . self::TT_PDF_MAX_RANGE_DAYS . ' days; choose a shorter period.',
            ]);
        }

        return [$rangeStartDate, $rangeEndDate];
    }

    /**
     * Academic time table as a print-ready A4 portrait PDF (flat session list).
     * Renders admin.calendar.pdf.ot-timetable-pdf for the calendar's visible range.
     * ?start & ?end (YYYY-MM-DD) bound the period (at most TT_PDF_MAX_RANGE_DAYS
     * apart), ?course_id filters (same as the calendar filter), ?download=1
     * forces an attachment.
     */
    public function downloadTimetablePdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        [$rangeStartDate, $rangeEndDate] = $this->timetablePdfRange($request);

        $courseId = $request->query('course_id') ?: null;

        $events = DB::table('timetable')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id');

        // Academic Timetable view (?scope=academy) — the whole Academy's sessions,
        // so the PDF holds what the page it was exported from was showing.
        if (! $this->wantsAcademyScope($request)) {
            $events = $this->scopeTimetableToUser($events);
        }

        if ($courseId) {
            $events = $events->where('timetable.course_master_pk', $courseId);
        }

        $events = $events
            ->whereDate('timetable.START_DATE', '>=', $rangeStartDate->toDateString())
            ->whereDate('timetable.START_DATE', '<=', $rangeEndDate->toDateString())
            ->select(
                'timetable.course_master_pk',
                'timetable.subject_topic',
                'timetable.subject_master_pk',
                'timetable.class_session',
                'timetable.START_DATE',
                'timetable.faculty_master',
                'timetable.faculty_details',
                // In-house speakers for the P.T.O. sheet (WeeklyInfoSheetBuilder::facultyPksIn()).
                'timetable.internal_faculty',
                'timetable.group_name',
                'timetable.is_break',
                'timetable.break_type',
                'timetable.break_start_time',
                'timetable.break_end_time',
                'venue_master.venue_name as venue_name',
                'venue_master.venue_short_name as venue_short_name'
            )
            ->orderBy('timetable.START_DATE')
            ->orderBy('timetable.class_session')
            ->get();

        // Header course: the filter when there is one, otherwise derived from
        // the sessions themselves - see timetableCourseContext().
        $courseCtx       = $this->timetableCourseContext($events, $courseId);
        $course          = $courseCtx['course'];
        $courseStartDate = $courseCtx['startDate'];
        $courseEndDate   = $courseCtx['endDate'];
        $courseDuration  = $courseCtx['duration'];

        $toDataUri = function (string $path): string {
            if (!extension_loaded('gd') || !is_file($path)) return '';
            $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = in_array($ext, ['jpg', 'jpeg']) ? 'image/jpeg' : 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        };

        $weeks = $this->attachWeekSheets(
            $this->buildWeeksGrid($events, $rangeStartDate, $rangeEndDate, $course),
            $events,
            $course,
            $courseCtx['multiCourse']
        );

        $primaryVenue = '';
        $venueCounts  = [];
        foreach ($events as $e) {
            if (!empty($e->venue_name)) {
                $venueCounts[$e->venue_name] = ($venueCounts[$e->venue_name] ?? 0) + 1;
            }
        }
        if (!empty($venueCounts)) {
            arsort($venueCounts);
            $primaryVenue = array_key_first($venueCounts);
        }

        $data = [
            'weeks'          => $weeks,
            'rangeStart'     => $rangeStartDate->format('d M Y'),
            'rangeEnd'       => $rangeEndDate->format('d M Y'),
            'course'         => $course,
            'courseStartDate'=> $courseStartDate,
            'courseEndDate'  => $courseEndDate,
            'courseDuration' => $courseDuration,
            'multiCourse'    => $courseCtx['multiCourse'],
            'primaryVenue'   => $primaryVenue,
            'footerNote'     => '',
            'studentName'    => hasRole('Student-OT') ? (auth()->user()->user_name ?? null) : null,
            'logoLeft'       => $toDataUri(public_path('admin_assets/images/logos/logo_new.png')),
            'logoRight'      => $toDataUri(public_path('admin_assets/images/logos/timetable-constitution-75.png'))
                ?: $toDataUri(public_path('admin_assets/images/logos/Azadi-Ka-Amrit-Mahotsav-Logo.png')),
            'titleHindi'     => $toDataUri(public_path('admin_assets/images/logos/lbsnaa-title-hi.png')),
        ];

        $data['weeks'] = $this->paginateWeeks($data);

        $pdf = Pdf::loadView('admin.calendar.pdf.ot-timetable-pdf', $data)
            ->setPaper('legal', 'portrait')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled'      => false,
                // Never true: isPhpEnabled makes the renderer a PHP
                // execution context for the whole view, so any raw block
                // that later appears in an export blade would execute.
                // Page numbers are stamped on the canvas after render
                // instead - see PdfPageNumbers.
                'isPhpEnabled'         => false,
                'dpi'                  => 96,
            ]);

        $pdf = PdfPageNumbers::stamp($pdf, 16, 14, [0.4, 0.4, 0.4]);

        $fileName = 'time-table-' . $rangeStartDate->format('Y-m-d') . '.pdf';

        return $request->boolean('download')
            ? $pdf->download($fileName)
            : $pdf->stream($fileName);
    }

    /**
     * OT (Student-OT) timetable PDF for the dedicated OT calendar's Download
     * button. Always scoped to the logged-in student's groups (mirrors
     * otFullCalendarDetails) and renders the same ot-timetable-pdf template
     * via buildWeeksGrid(). Accepts ?start, ?end (YYYY-MM-DD, at most
     * TT_PDF_MAX_RANGE_DAYS apart) and ?course_id.
     */
    public function otDownloadPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        [$rangeStartDate, $rangeEndDate] = $this->timetablePdfRange($request);

        $courseId  = $request->query('course_id') ?: null;
        $studentPk = auth()->user()->user_id;

        $events = DB::table('timetable')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->join('course_group_timetable_mapping', 'course_group_timetable_mapping.timetable_pk', '=', 'timetable.pk')
            ->join('student_course_group_map', 'student_course_group_map.group_type_master_course_master_map_pk', '=', 'course_group_timetable_mapping.group_pk')
            ->where('student_course_group_map.student_master_pk', $studentPk);

        if ($courseId) {
            $events = $events->where('timetable.course_master_pk', $courseId);
        }

        $events = $events
            ->whereDate('timetable.START_DATE', '>=', $rangeStartDate->toDateString())
            ->whereDate('timetable.START_DATE', '<=', $rangeEndDate->toDateString())
            ->select(
                'timetable.pk',
                'timetable.course_master_pk',
                'timetable.subject_topic',
                'timetable.subject_master_pk',
                'timetable.class_session',
                'timetable.START_DATE',
                'timetable.faculty_master',
                'timetable.faculty_details',
                // In-house speakers for the P.T.O. sheet (WeeklyInfoSheetBuilder::facultyPksIn()).
                'timetable.internal_faculty',
                'timetable.group_name',
                'timetable.is_break',
                'timetable.break_type',
                'timetable.break_start_time',
                'timetable.break_end_time',
                'venue_master.venue_name as venue_name',
                'venue_master.venue_short_name as venue_short_name'
            )
            ->distinct()
            ->orderBy('timetable.START_DATE')
            ->orderBy('timetable.class_session')
            ->get();

        // Header course: the filter when there is one, otherwise derived from
        // the sessions themselves - see timetableCourseContext().
        $courseCtx       = $this->timetableCourseContext($events, $courseId);
        $course          = $courseCtx['course'];
        $courseStartDate = $courseCtx['startDate'];
        $courseEndDate   = $courseCtx['endDate'];
        $courseDuration  = $courseCtx['duration'];

        $toDataUri = function (string $path): string {
            if (!extension_loaded('gd') || !is_file($path)) return '';
            $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = in_array($ext, ['jpg', 'jpeg']) ? 'image/jpeg' : 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        };

        $weeks = $this->attachWeekSheets(
            $this->buildWeeksGrid($events, $rangeStartDate, $rangeEndDate, $course),
            $events,
            $course,
            $courseCtx['multiCourse']
        );

        $primaryVenue = '';
        $venueCounts  = [];
        foreach ($events as $e) {
            if (!empty($e->venue_name)) {
                $venueCounts[$e->venue_name] = ($venueCounts[$e->venue_name] ?? 0) + 1;
            }
        }
        if (!empty($venueCounts)) {
            arsort($venueCounts);
            $primaryVenue = array_key_first($venueCounts);
        }

        $data = [
            'weeks'          => $weeks,
            'rangeStart'     => $rangeStartDate->format('d M Y'),
            'rangeEnd'       => $rangeEndDate->format('d M Y'),
            'course'         => $course,
            'courseStartDate'=> $courseStartDate,
            'courseEndDate'  => $courseEndDate,
            'courseDuration' => $courseDuration,
            'multiCourse'    => $courseCtx['multiCourse'],
            'primaryVenue'   => $primaryVenue,
            'footerNote'     => '',
            'studentName'    => auth()->user()->user_name ?? null,
            'logoLeft'       => $toDataUri(public_path('admin_assets/images/logos/logo_new.png')),
            'logoRight'      => $toDataUri(public_path('admin_assets/images/logos/timetable-constitution-75.png'))
                ?: $toDataUri(public_path('admin_assets/images/logos/Azadi-Ka-Amrit-Mahotsav-Logo.png')),
            'titleHindi'     => $toDataUri(public_path('admin_assets/images/logos/lbsnaa-title-hi.png')),
        ];

        $data['weeks'] = $this->paginateWeeks($data);

        $pdf = Pdf::loadView('admin.calendar.pdf.ot-timetable-pdf', $data)
            ->setPaper('legal', 'portrait')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled'      => false,
                // Never true: isPhpEnabled makes the renderer a PHP
                // execution context for the whole view, so any raw block
                // that later appears in an export blade would execute.
                // Page numbers are stamped on the canvas after render
                // instead - see PdfPageNumbers.
                'isPhpEnabled'         => false,
                'dpi'                  => 96,
            ]);

        $pdf = PdfPageNumbers::stamp($pdf, 16, 14, [0.4, 0.4, 0.4]);

        $fileName = 'time-table-' . $rangeStartDate->format('Y-m-d') . '.pdf';

        return $request->boolean('download')
            ? $pdf->download($fileName)
            : $pdf->stream($fileName);
    }

    /** Preview page: shows the timetable PDF in-browser with a Download button. */
    public function previewTimetablePdf(Request $request)
    {
        $streamUrl   = route('calendar.timetable.pdf',   $request->only(['start', 'end', 'course_id', 'scope']));
        $downloadUrl = route('calendar.timetable.pdf',   array_merge($request->only(['start', 'end', 'course_id', 'scope']), ['download' => 1]));
        $title = 'Time Table';
        return view('admin.calendar.pdf.preview', compact('streamUrl', 'downloadUrl', 'title'));
    }

    /** Preview page: shows the weekly timetable PDF in-browser with a Download button. */
    public function previewWeeklyTimetablePdf(Request $request)
    {
        $streamUrl   = route('calendar.weekly-timetable.pdf',   $request->only(['week_start', 'course_id']));
        $downloadUrl = route('calendar.weekly-timetable.pdf',   array_merge($request->only(['week_start', 'course_id']), ['download' => 1]));
        $title = 'Weekly Time Table';
        return view('admin.calendar.pdf.preview', compact('streamUrl', 'downloadUrl', 'title'));
    }

    /**
     * Whole-week timetable as a print-ready A4 landscape PDF (Time × Mon–Fri grid).
     * Mirrors the on-screen "Weekly Timetable" list view. ?week_start=YYYY-MM-DD
     * selects the week, ?course_id filters (same as the calendar filter),
     * ?download=1 forces an attachment.
     */
    public function weeklyTimetablePdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $weekStart = $request->filled('week_start')
            ? Carbon::parse($request->week_start)->startOfWeek(Carbon::MONDAY)
            : Carbon::now()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $courseId = $request->query('course_id') ?: null;

        $weekRows = DB::table('timetable')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->whereBetween('timetable.START_DATE', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->when($courseId, function ($q) use ($courseId) {
                $q->where('timetable.course_master_pk', $courseId);
            })
            ->select(
                'timetable.pk',
                'timetable.course_master_pk',
                'timetable.subject_topic',
                'timetable.subject_master_pk',
                'timetable.class_session',
                'timetable.START_DATE',
                'timetable.faculty_master',
                'timetable.faculty_details',
                // In-house speakers for the P.T.O. sheet (WeeklyInfoSheetBuilder::facultyPksIn()).
                'timetable.internal_faculty',
                'timetable.group_name',
                'timetable.is_break',
                'timetable.break_type',
                'timetable.break_start_time',
                'timetable.break_end_time',
                'venue_master.venue_name as venue_name',
                'venue_master.venue_short_name as venue_short_name'
            )
            ->orderBy('timetable.START_DATE')
            ->get();

        // Programme details: the filter when there is one, otherwise derived
        // from the week's own sessions - see timetableCourseContext().
        $courseCtx       = $this->timetableCourseContext($weekRows, $courseId);
        $course          = $courseCtx['course'];
        $multiCourse     = $courseCtx['multiCourse'];
        $courseStartDate = $courseCtx['startDate'];
        $courseEndDate   = $courseCtx['endDate'];
        $courseDuration  = $courseCtx['duration'];

        // Most common venue across the week.
        $primaryVenue = '';
        $venueCounts  = [];
        foreach ($weekRows as $r) {
            if (!empty($r->venue_name)) {
                $venueCounts[$r->venue_name] = ($venueCounts[$r->venue_name] ?? 0) + 1;
            }
        }
        if (!empty($venueCounts)) {
            arsort($venueCounts);
            $primaryVenue = array_key_first($venueCounts);
        }

        // Embed logos as base64 data URIs — DomPDF can't reliably resolve
        // Windows filesystem paths used in <img src>.
        $toDataUri = function (string $path): string {
            if (!is_file($path)) {
                return '';
            }
            $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = in_array($ext, ['jpg', 'jpeg']) ? 'image/jpeg' : 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        };

        $data = [
            'weeks'           => $this->attachWeekSheets(
                $this->buildWeeksGrid($weekRows, $weekStart, $weekEnd, $course),
                $weekRows,
                $course,
                $multiCourse
            ),
            'rangeStart'      => $weekStart->format('d M Y'),
            'rangeEnd'        => $weekEnd->format('d M Y'),
            'course'          => $course,
            'courseStartDate' => $courseStartDate,
            'courseEndDate'   => $courseEndDate,
            'courseDuration'  => $courseDuration,
            'multiCourse'     => $multiCourse,
            'primaryVenue'    => $primaryVenue,
            'footerNote'      => trim((string) $request->input('note', '')),
            'studentName'     => auth()->user()->user_name ?? '',
            'logoLeft'        => $toDataUri(public_path('admin_assets/images/logos/logo_new.png')),
            'logoRight'       => $toDataUri(public_path('admin_assets/images/logos/timetable-constitution-75.png'))
                ?: $toDataUri(public_path('admin_assets/images/logos/Azadi-Ka-Amrit-Mahotsav-Logo.png')),
            'titleHindi'      => $toDataUri(public_path('admin_assets/images/logos/lbsnaa-title-hi.png')),
        ];

        $data['weeks'] = $this->paginateWeeks($data);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.calendar.pdf.ot-timetable-pdf', $data)
            ->setPaper('legal', 'portrait')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled'      => false,
                // Never true: isPhpEnabled makes the renderer a PHP
                // execution context for the whole view, so any raw block
                // that later appears in an export blade would execute.
                // Page numbers are stamped on the canvas after render
                // instead - see PdfPageNumbers.
                'isPhpEnabled'         => false,
                'dpi'                  => 96,
            ]);

        $pdf = PdfPageNumbers::stamp($pdf, 16, 14, [0.4, 0.4, 0.4]);

        $fileName = 'time-table-' . now()->format('Y-m-d_His') . '.pdf';

        return $request->boolean('download')
            ? $pdf->download($fileName)
            : $pdf->stream($fileName);
    }

    /**
     * Largest number of cohort groups the GROUP column will split a time band
     * into. The printed timetable splits a band into one sub-row per group
     * (A / B); past a handful of groups - a week of eighteen language classes,
     * say - one sub-row each is unreadable, so the band stays single and the
     * group name is printed inside the cell instead.
     */
    private const TT_MAX_GROUP_ROWS = 4;

    /** A band this short that no session starts in is a changeover, not a row. */
    private const TT_CHANGEOVER_MINUTES = 10;

    /**
     * Build the $weeks array expected by ot-timetable-pdf.blade.php.
     *
     * Each entry covers one Mon-Sun week within [$rangeStart, $rangeEnd].
     * The vertical axis is (time band x cohort group): sessions are laid onto
     * shared time boundaries so a longer session spans several bands, and a
     * band whose sessions split the cohort is subdivided into one sub-row per
     * group, giving the GROUP column of the printed timetable. A session that
     * applies to the whole cohort spans every sub-row of the bands it covers.
     */
    private function buildWeeksGrid($events, Carbon $rangeStart, Carbon $rangeEnd, $course = null): array
    {
        $groupMeta   = $this->timetableGroupMeta($events);
        $groupAxis   = $this->timetableGroupAxis($groupMeta);
        $facultyMeta = $this->timetableFacultyMeta($events);
        $courseNames = $this->timetableCourseNames($events);

        $weeks  = [];
        $cursor = $rangeStart->copy()->startOfWeek(Carbon::MONDAY);

        while ($cursor->lte($rangeEnd)) {
            $weekEnd = $cursor->copy()->addDays(6);

            $weekEvents = collect($events)->filter(function ($e) use ($cursor, $weekEnd) {
                $d = Carbon::parse($e->START_DATE);
                return $d->between($cursor, $weekEnd);
            });

            // Mon-Fri is the printed week. Saturday and Sunday are appended
            // only when they actually carry sessions, so a normal week keeps
            // the five-column proportions of the printed sheet.
            $weekendUsed = [6 => false, 7 => false];
            foreach ($weekEvents as $e) {
                $dow = (int) Carbon::parse($e->START_DATE)->dayOfWeekIso;
                if ($dow >= 6) {
                    $weekendUsed[$dow] = true;
                }
            }

            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $dow = $i + 1;
                if ($dow >= 6 && !$weekendUsed[$dow]) {
                    continue;
                }
                $d = $cursor->copy()->addDays($i);
                $days[] = [
                    'key'     => $dow,
                    'dayName' => $d->format('l'),
                    'label'   => $d->format('d.m.Y'),
                ];
            }

            // ---- Collect timed items per day and the boundaries they imply ----
            $itemsByDay   = [];
            $untimedByDay = [];
            foreach ($days as $day) {
                $itemsByDay[$day['key']]   = [];
                $untimedByDay[$day['key']] = [];
            }
            $boundaries = [];

            foreach ($weekEvents as $r) {
                $dow = (int) Carbon::parse($r->START_DATE)->dayOfWeekIso;
                if (!isset($itemsByDay[$dow])) {
                    continue;
                }

                [$groupIds, $wholeCohort] = $this->timetableRowGroups($r, $groupMeta);
                $faculty = $this->timetableRowFaculty($r, $facultyMeta);

                // The GROUP rows this session's band should offer: the axis of
                // every type it names, plus its own groups, so a group whose
                // type cannot be resolved still gets a row of its own rather
                // than dropping the session off the sheet.
                $axisIds = $groupIds;
                foreach ($this->timetableGroupIds($r) as $gid) {
                    foreach ($groupAxis[$gid] ?? [] as $sibling) {
                        $axisIds[] = $sibling;
                    }
                }
                $axisIds = array_values(array_unique($axisIds));

                $slot = trim((string) $r->class_session);
                [$sFrom, $sTo] = $this->splitSessionTime($slot);
                $sStart = $this->parseToMinutes($sFrom);
                $sEnd   = $this->parseToMinutes($sTo);

                $session = [
                    'topic'       => trim((string) $r->subject_topic) ?: 'Session',
                    'faculty'     => $faculty['list'],
                    'initials'    => $faculty['initials'],
                    'venue'       => trim((string) ($r->venue_name ?? '')),
                    'isBreak'     => false,
                    'course'      => $courseNames[(int) ($r->course_master_pk ?? 0)] ?? '',
                    'groups'      => $groupIds,
                    'groupIds'    => $this->timetableGroupIds($r),
                    'axis'        => $axisIds,
                    // Every group named on the row, "Full Group" included. The
                    // kept ids above have it stripped out because a whole-cohort
                    // session spans all the group sub-rows - but the sheet still
                    // has to say who the session is for, and the calendar's own
                    // event detail names it the same way.
                    'groupNames'  => $this->timetableGroupNames($this->timetableGroupIds($r), $groupMeta),
                    'wholeCohort' => $wholeCohort,
                ];

                if ($sStart !== null && $sEnd !== null && $sEnd > $sStart) {
                    $session['start'] = $sStart;
                    $session['end']   = $sEnd;
                    $session['time']  = $this->fmtMinutes($sStart) . '-' . $this->fmtMinutes($sEnd);
                    $itemsByDay[$dow][] = $session;
                    $boundaries[$sStart] = true;
                    $boundaries[$sEnd]   = true;
                } else {
                    $session['time'] = $slot;
                    $untimedByDay[$dow][] = $session;
                }

                $bk = $this->buildBreakInterval($r);
                if ($bk) {
                    $itemsByDay[$dow][] = [
                        'topic'       => $bk['topic'],
                        'faculty'     => [],
                        'initials'    => '',
                        'venue'       => '',
                        'isBreak'     => true,
                        'course'      => '',
                        'groups'      => [],
                        'groupIds'    => [],
                        'axis'        => [],
                        'groupNames'  => '',
                        'wholeCohort' => true,
                        'time'        => $bk['time'],
                        'start'       => $bk['start'],
                        'end'         => $bk['end'],
                    ];
                    $boundaries[$bk['start']] = true;
                    $boundaries[$bk['end']]   = true;
                }
            }

            $bs = array_keys($boundaries);
            sort($bs, SORT_NUMERIC);
            $bandCount = max(0, count($bs) - 1);

            // ---- Which groups split each time band ----
            // The axis is the course's own groups, not the ones a session
            // happens to single out: the printed sheet lists A and B down the
            // left and lets a session for everybody span both rows. A band is
            // split whenever the sessions in it belong to a type offering two
            // to four groups - past that, one sub-row each is unreadable and
            // the band stays single, naming the group inside the cell instead.
            $bandGroups = [];
            for ($i = 0; $i < $bandCount; $i++) {
                $seen = [];
                foreach ($days as $day) {
                    foreach ($itemsByDay[$day['key']] as $it) {
                        if (!empty($it['isBreak']) || empty($it['axis'])) {
                            continue;
                        }
                        if ($it['start'] < $bs[$i + 1] && $it['end'] > $bs[$i]) {
                            foreach ($it['axis'] as $gid) {
                                $seen[$gid] = true;
                            }
                        }
                    }
                }
                $ids = array_keys($seen);
                usort($ids, function ($a, $b) use ($groupMeta) {
                    return strnatcasecmp(
                        $groupMeta[$a]->group_name ?? '',
                        $groupMeta[$b]->group_name ?? ''
                    );
                });

                $bandGroups[$i] = (count($ids) >= 2 && count($ids) <= self::TT_MAX_GROUP_ROWS)
                    ? $ids
                    : [];
            }

            // ---- What an unsplit band puts in the GROUP column ----
            // A band nobody splits still has to say who it is for. Where every
            // session in it names the same group - "Full Group" for most of this
            // database - that name goes in the GROUP column, as on the issued
            // sheet where the column is filled on every row. Only a band whose
            // sessions disagree (a dozen parallel language classes) leaves the
            // column blank and names the groups inside the cells instead.
            $bandSolo = [];
            for ($i = 0; $i < $bandCount; $i++) {
                $bandSolo[$i] = '';
                if (!empty($bandGroups[$i])) {
                    continue;
                }
                // Compared by printed label, not by pk: two courses on one sheet
                // each carry their own "Full Group" row, and the column should
                // still read "Full Group" rather than fall back to the cells.
                $labels = [];
                foreach ($days as $day) {
                    foreach ($itemsByDay[$day['key']] as $it) {
                        if (!empty($it['isBreak']) || empty($it['groupIds'])) {
                            continue;
                        }
                        if ($it['start'] < $bs[$i + 1] && $it['end'] > $bs[$i]) {
                            $own = [];
                            foreach ($it['groupIds'] as $gid) {
                                $label = $this->timetableGroupLabel($gid, $groupMeta);
                                if ($label !== '') {
                                    $own[] = $label;
                                }
                            }
                            sort($own);
                            $labels[implode(' / ', $own)] = true;
                        }
                    }
                }
                unset($labels['']);
                if (count($labels) === 1) {
                    $bandSolo[$i] = array_key_first($labels);
                }
            }

            $showGroupCol = false;
            foreach ($bandGroups as $i => $g) {
                if (!empty($g) || $bandSolo[$i] !== '') {
                    $showGroupCol = true;
                    break;
                }
            }

            // ---- Flat sub-row axis: one entry per (band, group) ----
            $subRows = [];
            for ($i = 0; $i < $bandCount; $i++) {
                $gs = $bandGroups[$i];
                $n  = max(1, count($gs));
                for ($k = 0; $k < $n; $k++) {
                    $gid = $gs[$k] ?? null;
                    $subRows[] = [
                        'band'       => $i,
                        'group'      => $gid,
                        'groupLabel' => $gid !== null ? $this->timetableGroupLabel($gid, $groupMeta) : '',
                    ];
                }
            }
            $subCount = count($subRows);

            // ---- Lay every item onto the sub-row axis ----
            $cellGrid = [];
            foreach ($days as $day) {
                $cellGrid[$day['key']] = [];
                for ($s = 0; $s < $subCount; $s++) {
                    $cellGrid[$day['key']][$s] = [
                        'state'   => 'show',
                        'rowspan' => 1,
                        'isBreak' => false,
                        'events'  => [],
                    ];
                }

                foreach ($itemsByDay[$day['key']] as $it) {
                    // Sub-rows this item occupies.
                    $hit = [];
                    for ($s = 0; $s < $subCount; $s++) {
                        $b = $subRows[$s]['band'];
                        if ($bs[$b] < $it['start'] || $bs[$b + 1] > $it['end']) {
                            continue;
                        }
                        $g = $subRows[$s]['group'];
                        if ($it['wholeCohort'] || empty($it['groups']) || $g === null
                            || in_array($g, $it['groups'], false)) {
                            $hit[] = $s;
                        }
                    }
                    if (!$hit) {
                        continue;
                    }

                    // Emit one cell per contiguous run of occupied sub-rows.
                    $runStart = $hit[0];
                    $prev     = $hit[0];
                    $runs     = [];
                    for ($x = 1; $x < count($hit); $x++) {
                        if ($hit[$x] !== $prev + 1) {
                            $runs[] = [$runStart, $prev];
                            $runStart = $hit[$x];
                        }
                        $prev = $hit[$x];
                    }
                    $runs[] = [$runStart, $prev];

                    foreach ($runs as $run) {
                        $a = $run[0];
                        $z = $run[1];
                        $span = $z - $a + 1;
                        // The GROUP column names the cohort only on a sub-row
                        // that belongs to one group. Where the band is not
                        // split - the usual case, and every untimed row - the
                        // groups are printed inside the cell instead, or the
                        // sheet says nothing at all about who the session is
                        // for. Only a cell the GROUP column already labels
                        // stays quiet, so it cannot contradict that label.
                        $cellGrid[$day['key']][$a]['events'][] = [
                            'topic'      => $it['topic'],
                            'faculty'    => $it['faculty'],
                            'initials'   => $it['initials'],
                            'venue'      => $it['venue'],
                            'isBreak'    => $it['isBreak'],
                            'course'     => $it['course'],
                            'time'       => $it['time'],
                            'groupNames' => ($subRows[$a]['group'] === null
                                    && ($bandSolo[$subRows[$a]['band']] ?? '') === '')
                                ? $it['groupNames'] : '',
                        ];
                        if ($span > $cellGrid[$day['key']][$a]['rowspan']) {
                            $cellGrid[$day['key']][$a]['rowspan'] = $span;
                        }
                        if ($it['isBreak']) {
                            $cellGrid[$day['key']][$a]['isBreak'] = true;
                        }
                        for ($k = $a + 1; $k <= $z; $k++) {
                            $cellGrid[$day['key']][$k]['state'] = 'skip';
                        }
                    }
                }

                // ---- Make the column cover its sub-rows exactly once ----
                // Two sessions overlapping in one day - a long one from 1000 and
                // a second starting at 1100 - leave the column inconsistent: the
                // later one writes its events into a cell the earlier one's
                // rowspan already hides, and marks rows 'skip' that no cell
                // spans. A row with such a hole prints one cell short, so every
                // day column after it slides left and the last one falls off the
                // sheet. Re-walk the column so each run has exactly one printed
                // cell, carrying the events of everything inside it.
                $pending = 0;
                $holder  = null;
                for ($s = 0; $s < $subCount; $s++) {
                    if ($pending > 0) {
                        if ($holder !== null && !empty($cellGrid[$day['key']][$s]['events'])) {
                            foreach ($cellGrid[$day['key']][$s]['events'] as $ev) {
                                $cellGrid[$day['key']][$holder]['events'][] = $ev;
                            }
                            $cellGrid[$day['key']][$s]['events'] = [];
                            if (!empty($cellGrid[$day['key']][$s]['isBreak'])) {
                                $cellGrid[$day['key']][$holder]['isBreak'] = true;
                            }
                        }
                        $cellGrid[$day['key']][$s]['state'] = 'skip';
                        $pending--;
                        continue;
                    }

                    $cellGrid[$day['key']][$s]['state']   = 'show';
                    $cellGrid[$day['key']][$s]['rowspan'] = max(
                        1,
                        min($cellGrid[$day['key']][$s]['rowspan'], $subCount - $s)
                    );
                    $pending = $cellGrid[$day['key']][$s]['rowspan'] - 1;
                    $holder  = $s;
                }
            }

            // ---- Fold changeover gaps and group-split breaks ----
            // The issued sheet prints "0940 to 1040" then "1050 to 1150": the
            // ten-minute changeover between them is not a row of its own, even
            // where a longer session runs straight through it. And a tea break
            // that every open day shares is one band across the sheet, not an
            // A cell and a B cell per day. Both come out of the sub-row axis as
            // extra rows, so those rows are dropped here and every cell whose
            // rowspan crossed one is shortened by one, keeping the columns whole.
            $bandRows = [];
            foreach ($subRows as $s => $sr) {
                $bandRows[$sr['band']][] = $s;
            }
            $dropped = [];
            foreach ($bandRows as $b => $rowsOfBand) {
                // A short gap that no session starts in: every cell is either
                // spanned from above or empty.
                if ($bs[$b + 1] - $bs[$b] <= self::TT_CHANGEOVER_MINUTES) {
                    $gap = true;
                    foreach ($days as $day) {
                        foreach ($rowsOfBand as $s) {
                            if (!empty($cellGrid[$day['key']][$s]['events'])) {
                                $gap = false;
                                break 2;
                            }
                        }
                    }
                    if ($gap) {
                        foreach ($rowsOfBand as $s) {
                            $dropped[$s] = true;
                        }
                        continue;
                    }
                }

                // A break split by group: on every day the band is spanned from
                // above, holds only a break covering exactly the band, or is
                // empty. The first sub-row stays and becomes the break band.
                $n = count($rowsOfBand);
                if ($n < 2) {
                    continue;
                }
                $first   = $rowsOfBand[0];
                $isBreak = true;
                $anyBreak = false;
                foreach ($days as $day) {
                    $col = $cellGrid[$day['key']];
                    $c   = $col[$first];
                    if ($c['state'] === 'skip') {
                        foreach ($rowsOfBand as $s) {
                            if ($col[$s]['state'] !== 'skip') {
                                $isBreak = false;
                                break 2;
                            }
                        }
                        continue;
                    }
                    if (!empty($c['events'])) {
                        foreach ($c['events'] as $ev) {
                            if (empty($ev['isBreak'])) {
                                $isBreak = false;
                                break 2;
                            }
                        }
                        if ($c['rowspan'] !== $n) {
                            $isBreak = false;
                            break;
                        }
                        $anyBreak = true;
                        continue;
                    }
                    foreach ($rowsOfBand as $s) {
                        if ($col[$s]['state'] !== 'show' || !empty($col[$s]['events']) || $col[$s]['rowspan'] !== 1) {
                            $isBreak = false;
                            break 2;
                        }
                    }
                }
                if ($isBreak && $anyBreak) {
                    foreach (array_slice($rowsOfBand, 1) as $s) {
                        $dropped[$s] = true;
                    }
                }
            }

            // Bottom-up, so the span found for each dropped row is still current.
            $droppedRows = array_keys($dropped);
            rsort($droppedRows, SORT_NUMERIC);
            foreach ($days as $day) {
                foreach ($droppedRows as $s) {
                    if ($cellGrid[$day['key']][$s]['state'] !== 'skip') {
                        continue;
                    }
                    for ($h = $s - 1; $h >= 0; $h--) {
                        $hc = $cellGrid[$day['key']][$h];
                        if ($hc['state'] === 'show' && $h + $hc['rowspan'] - 1 >= $s) {
                            $cellGrid[$day['key']][$h]['rowspan']--;
                            break;
                        }
                    }
                }
            }

            // ---- Drop bands nothing occupies ----
            // A gap between two sessions otherwise prints as an empty band. A
            // row crossed by a rowspan always has a 'skip' cell, so dropping
            // only all-'show'-and-empty rows never breaks the spans above.
            //
            // The decision is per band, not per sub-row: a band that runs at
            // all prints its whole GROUP axis, so a band where A has a session
            // and B has none still shows B's row, empty. Dropping it would
            // leave the sheet saying B does not exist at that hour.
            $bandUsed = [];
            for ($s = 0; $s < $subCount; $s++) {
                foreach ($days as $day) {
                    $c = $cellGrid[$day['key']][$s];
                    if ($c['state'] === 'skip' || !empty($c['events'])) {
                        $bandUsed[$subRows[$s]['band']] = true;
                        break;
                    }
                }
            }

            $keep = [];
            for ($s = 0; $s < $subCount; $s++) {
                if (!empty($bandUsed[$subRows[$s]['band']]) && empty($dropped[$s])) {
                    $keep[] = $s;
                }
            }

            // Kept sub-rows per band, so a TIME cell's rowspan matches what is
            // actually printed rather than what was laid out.
            $keptPerBand = [];
            $firstKeptOfBand = [];
            foreach ($keep as $s) {
                $b = $subRows[$s]['band'];
                $keptPerBand[$b] = ($keptPerBand[$b] ?? 0) + 1;
                if (!isset($firstKeptOfBand[$b])) {
                    $firstKeptOfBand[$b] = $s;
                }
            }

            // ---- Emit rows ----
            $rows = [];
            foreach ($keep as $s) {
                $b  = $subRows[$s]['band'];
                $sr = $subRows[$s];

                // Break band: every day still open at this row shows only a
                // break. Days covered by a rowspan from above are untouched,
                // which is why the printed band stops short of them.
                $openDays = [];
                $allBreak = true;
                $anyBreak = false;
                // A band cell is one row tall. Where a break runs past this
                // sub-row - another day's session boundary falling inside the
                // break splits it across two - the flat band would print only
                // the first row while the rows below stayed marked skip with
                // nothing spanning them, and that hole slides the day columns
                // of every later row. Such a break prints as ordinary cells.
                $oneRowDeep = true;
                foreach ($days as $day) {
                    $c = $cellGrid[$day['key']][$s];
                    if ($c['state'] === 'skip') {
                        continue;
                    }
                    $openDays[] = $day['key'];
                    if ($c['rowspan'] > 1) {
                        $oneRowDeep = false;
                    }
                    // A day with nothing scheduled at break time is still on
                    // break, so it joins the band rather than vetoing it.
                    foreach ($c['events'] as $ev) {
                        if (empty($ev['isBreak'])) {
                            $allBreak = false;
                            break 2;
                        }
                        $anyBreak = true;
                    }
                }

                if ($allBreak && $anyBreak && $oneRowDeep && !empty($openDays)) {
                    $label = '';
                    foreach ($days as $day) {
                        $c = $cellGrid[$day['key']][$s];
                        if ($c['state'] !== 'skip' && !empty($c['events'])) {
                            $label = $c['events'][0]['topic']
                                . '  ' . $this->fmtMinutes($bs[$b])
                                . ' to ' . $this->fmtMinutes($bs[$b + 1]) . ' hrs';
                            break;
                        }
                    }

                    // The band is one cell per contiguous run of open day
                    // columns, so a rowspan sitting mid-week cannot be
                    // swallowed by a single colspan.
                    $segments = [];
                    $run      = 0;
                    $firstSeg = true;
                    $lead     = $showGroupCol ? 2 : 1;
                    // TIME and GROUP only join the first run when that run
                    // starts on the first day. With a rowspan holding Monday
                    // they are a cell of their own, or the band would claim
                    // Monday's column and push the row past the sheet.
                    if (!in_array($days[0]['key'] ?? null, $openDays, true)) {
                        $segments[] = ['colspan' => $lead, 'label' => ''];
                        $lead = 0;
                    }
                    foreach ($days as $day) {
                        if (in_array($day['key'], $openDays, true)) {
                            $run++;
                            continue;
                        }
                        if ($run > 0) {
                            $segments[] = [
                                'colspan' => $run + ($firstSeg ? $lead : 0),
                                'label'   => $firstSeg ? $label : '',
                            ];
                            $firstSeg = false;
                            $run = 0;
                        }
                    }
                    if ($run > 0) {
                        $segments[] = [
                            'colspan' => $run + ($firstSeg ? $lead : 0),
                            'label'   => $firstSeg ? $label : '',
                        ];
                    }

                    $rows[] = ['type' => 'band', 'segments' => $segments];
                    continue;
                }

                $cells = [];
                foreach ($days as $day) {
                    $cells[$day['key']] = $cellGrid[$day['key']][$s];
                }

                $rows[] = [
                    'type'        => 'row',
                    'band'        => $b,
                    'showTime'    => ($firstKeptOfBand[$b] ?? null) === $s,
                    'timeRowspan' => $keptPerBand[$b] ?? 1,
                    // TIME swallows the GROUP column only on a band that is not
                    // split by group at all - which is 'group' being null, not
                    // the label being blank. A band whose first group has no
                    // name in group_type_master_course_master_map prints a blank
                    // label, and reading that as "no GROUP column here" gave the
                    // TIME cell colspan 2 while the sub-rows it spans each still
                    // emitted their own GROUP cell: every day column on those
                    // rows shifted one to the right and the last day fell off
                    // the sheet.
                    // TIME swallows GROUP only when the column has nothing
                    // to show for this band.
                    'timeColspan' => ($showGroupCol && $sr['group'] === null
                                         && ($bandSolo[$b] ?? '') === '') ? 2 : 1,
                    'from'        => $this->fmtMinutes($bs[$b]),
                    'to'          => $this->fmtMinutes($bs[$b + 1]),
                    'groupLabel'  => $sr['group'] !== null ? $sr['groupLabel'] : ($bandSolo[$b] ?? ''),
                    'cells'       => $cells,
                ];
            }

            // ---- Re-seat each band's TIME cell ----
            // firstKeptOfBand / keptPerBand count sub-rows, but a sub-row that
            // turned out to be a break band prints as one full-width cell and
            // carries no TIME. When that was the band's first sub-row the TIME
            // cell disappeared and every row left in the band printed one cell
            // short, sliding its day columns left. Now that the row types are
            // known, the cell goes on the band's first printed row and spans
            // exactly the rows that remain.
            $bandFirstRow = [];
            $bandRowCount = [];
            foreach ($rows as $i => $r) {
                if ($r['type'] !== 'row' || !isset($r['band'])) {
                    continue;
                }
                $bandRowCount[$r['band']] = ($bandRowCount[$r['band']] ?? 0) + 1;
                if (!isset($bandFirstRow[$r['band']])) {
                    $bandFirstRow[$r['band']] = $i;
                }
            }
            foreach ($rows as $i => $r) {
                if ($r['type'] !== 'row' || !isset($r['band'])) {
                    continue;
                }
                $rows[$i]['showTime']    = $bandFirstRow[$r['band']] === $i;
                $rows[$i]['timeRowspan'] = $bandRowCount[$r['band']];
            }

            // ---- Untimed (shift-based) sessions as a trailing row ----
            $hasUntimed = false;
            foreach ($days as $day) {
                if (!empty($untimedByDay[$day['key']])) {
                    $hasUntimed = true;
                    break;
                }
            }
            if ($hasUntimed) {
                // These rows have no boundaries to label the TIME cell with.
                // Where they all carry the same slot text ("Full Day", a shift
                // name) that text is the honest label; a mixed row leaves the
                // cell blank rather than claiming one session's hours for all.
                $untimedLabels = [];
                foreach ($days as $day) {
                    foreach ($untimedByDay[$day['key']] as $it) {
                        $lbl = trim((string) ($it['time'] ?? ''));
                        if ($lbl !== '') {
                            $untimedLabels[$lbl] = true;
                        }
                    }
                }
                $untimedLabel = count($untimedLabels) === 1 ? array_key_first($untimedLabels) : '';

                $cells = [];
                foreach ($days as $day) {
                    $evs = [];
                    foreach ($untimedByDay[$day['key']] as $it) {
                        $evs[] = [
                            'topic'      => $it['topic'],
                            'faculty'    => $it['faculty'],
                            'initials'   => $it['initials'],
                            'venue'      => $it['venue'],
                            'isBreak'    => false,
                            'course'     => $it['course'],
                            'time'       => $it['time'],
                            'groupNames' => $it['groupNames'],
                        ];
                    }
                    $cells[$day['key']] = [
                        'state'   => 'show',
                        'rowspan' => 1,
                        'isBreak' => false,
                        'events'  => $evs,
                    ];
                }
                $rows[] = [
                    'type'        => 'row',
                    'showTime'    => true,
                    'timeRowspan' => 1,
                    'timeColspan' => $showGroupCol ? 2 : 1,
                    'from'        => $untimedLabel,
                    'to'          => '',
                    'groupLabel'  => '',
                    'cells'       => $cells,
                ];
            }

            // ---- VENUES line ----
            // The issued sheet closes the grid with one row naming where each
            // group sits - "VENUES: Full Group: VH, Group-A: VH, Group B: TH" -
            // using venue_master.venue_short_name. A group is listed against the
            // venue most of its sessions run in.
            $venueTally = [];
            foreach ($weekEvents as $r) {
                $short = trim((string) ($r->venue_short_name ?? '')) ?: trim((string) ($r->venue_name ?? ''));
                if ($short === '') {
                    continue;
                }
                foreach ($this->timetableGroupIds($r) as $gid) {
                    $name = trim((string) ($groupMeta[$gid]->group_name ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $venueTally[$name][$short] = ($venueTally[$name][$short] ?? 0) + 1;
                }
            }

            $venueParts = [];
            if ($venueTally) {
                // "Full Group" leads, as on the issued sheet; the rest follow in
                // the order the GROUP column would print them.
                uksort($venueTally, function ($a, $b) {
                    $fa = strtolower($a) === 'full group';
                    $fb = strtolower($b) === 'full group';
                    return $fa === $fb ? strnatcasecmp($a, $b) : ($fa ? -1 : 1);
                });
                foreach ($venueTally as $name => $counts) {
                    arsort($counts);
                    $venueParts[] = $name . ': ' . array_key_first($counts);
                }
            }

            $weekNumber = $cursor->isoWeek;
            if ($course && !empty($course->start_year)) {
                $courseMonday = Carbon::parse($course->start_year)->startOfWeek(Carbon::MONDAY);
                $rel = intdiv((int) $courseMonday->diffInDays($cursor, false), 7) + 1;
                if ($rel >= 1) {
                    $weekNumber = $rel;
                }
            }

            $rangeLabel = $cursor->format('j M') . ' - ' . min($weekEnd, $rangeEnd)->format('j M Y');

            $weeks[] = [
                'weekNumber'   => $weekNumber,
                'weekStart'    => $cursor->toDateString(),
                'rangeLabel'   => $rangeLabel,
                'showGroupCol' => $showGroupCol,
                'venueLine'    => $venueParts ? implode(', ', $venueParts) : '',
                'days'         => $days,
                'rows'         => $rows,
                '_hasEvents'   => $weekEvents->isNotEmpty(),
            ];

            $cursor->addWeek();
        }

        $nonEmpty = array_values(array_filter($weeks, static fn ($w) => $w['_hasEvents']));

        $weeks = !empty($nonEmpty)
            ? $nonEmpty
            : (empty($weeks) ? [] : [$weeks[0]]);

        foreach ($weeks as &$week) {
            unset($week['_hasEvents']);
        }
        unset($week);

        return $weeks;
    }

    /**
     * Short course name per course pk, for the cell line a multi-course sheet
     * prints under the topic. The short name is used where there is one - the
     * full course name does not fit a day column.
     */
    private function timetableCourseNames($events): array
    {
        $ids = [];
        foreach ($events as $e) {
            $cid = (int) ($e->course_master_pk ?? 0);
            if ($cid) {
                $ids[$cid] = true;
            }
        }
        if (!$ids) {
            return [];
        }

        $names = [];
        foreach (DB::table('course_master')->whereIn('pk', array_keys($ids))->get(['pk', 'course_name', 'couse_short_name']) as $c) {
            $names[(int) $c->pk] = trim((string) ($c->couse_short_name ?: $c->course_name));
        }

        return $names;
    }

    /**
     * Course the printed header names, with its dates already formatted.
     *
     * An explicit ?course_id wins. With no filter the sheet used to print no
     * course at all, even when every session on it belonged to one course - so
     * the course is derived from the sessions themselves, and only a period
     * genuinely spanning several courses falls back to naming the course per
     * cell (multiCourse).
     *
     * Shared by downloadTimetablePdf(), otDownloadPdf() and weeklyTimetablePdf().
     */
    /**
     * What a printed week carries beyond its grid, from course_week_notes: the
     * VENUES line and numbered notes typed for that week, and the P.T.O. info
     * sheet. A stored venue line replaces the derived one. Only a single-course
     * sheet has a back page - counsellors and moderators belong to one course.
     */
    /*
     * Printed page of ot-timetable-pdf.blade.php, in points: US Legal portrait
     * under its @page margins (27pt top, 20pt bottom), and the 3pt gap above
     * each grid table.
     */
    private const TT_PAGE_HEIGHT   = 1008.0;
    private const TT_PAGE_MARGINS  = 47.0;
    private const TT_TABLE_GAP     = 3.0;

    /**
     * Split each week's grid into page-sized segments, so DomPDF never breaks a
     * table itself.
     *
     * DomPDF cannot carry a rowspan over a page break: the rows continuing on
     * the next page lose the spanned cell, every cell after it slides one
     * column left, and sessions print under the wrong day. So the rows are cut
     * here - before a band where possible - and a cell or TIME label running
     * across a cut is closed on one page and repeated on the next. Each segment
     * prints as its own table under a repeated column head.
     *
     * Heights are not guessed: the week is laid out by DomPDF itself on one
     * very tall page and the row heights read back, then laid out again with
     * the cuts applied (a repeated cell can make its row taller) until the
     * cuts stop moving.
     *
     * Each layout is a full DomPDF render paid inside the request, so the
     * passes are bounded (TT_MAX_FIT_PASSES) and the finished plan is cached
     * against the exact rows and header it was measured from: the preview
     * page's iframe and its Download button ask for the same PDF twice.
     */
    private function paginateWeeks(array $data): array
    {
        $weeks = $data['weeks'] ?? [];
        $last  = count($weeks) - 1;
        foreach ($weeks as $i => $week) {
            $weeks[$i]['pages'] = [$week['rows']];
            if (!$week['rows']) {
                continue;
            }
            // Same condition as the view's P.T.O. line: every week but the last,
            // and any week followed by its info sheet.
            $pto  = $i < $last || !empty($week['sheet']);
            $plan = $this->cachedFit($data, $week, $pto);
            if ($plan !== null) {
                $weeks[$i]['rows']  = $plan['rows'];
                $weeks[$i]['pages'] = $this->applyCuts($weeks[$i], $plan['cuts']);
            }
        }

        return $weeks;
    }

    /** Bump when the layout logic changes, so cached plans are not reused. */
    private const TT_FIT_VERSION = 3;

    /**
     * fitPages(), remembered for an hour against everything it measured.
     *
     * studentName is not printed, so it stays out of the key and a plan
     * measured for one user's download serves every other user's. footerNote
     * and the P.T.O. flag are in it: the note prints inside the last page's
     * grid, and both decide how much room that page has to leave.
     */
    private function cachedFit(array $data, array $week, bool $pto = false): ?array
    {
        try {
            $key = 'timetable-pdf-fit:' . md5(serialize([
                self::TT_FIT_VERSION,
                @filemtime(resource_path('views/admin/calendar/pdf/ot-timetable-pdf.blade.php')),
                array_diff_key($data, ['weeks' => true, 'studentName' => true]),
                $week,
                $pto,
            ]));
            $hit = \Illuminate\Support\Facades\Cache::get($key);
            if (is_array($hit) && isset($hit['rows'], $hit['cuts'])) {
                return $hit;
            }
        } catch (\Throwable $e) {
            return $this->fitPages($data, $week, $pto);
        }

        $plan = $this->fitPages($data, $week, $pto);
        if ($plan !== null) {
            try {
                \Illuminate\Support\Facades\Cache::put($key, $plan, now()->addHour());
            } catch (\Throwable $e) {
                // An unwritable cache only costs the next request a re-measure.
            }
        }

        return $plan;
    }

    /*
     * Room a cut can add to the row it lands on - the "(contd.)" line of a
     * reopened cell - held back when planning, so a plan usually fits on its
     * first layout instead of costing another.
     */
    private const TT_CONTD_ALLOWANCE = 12.0;

    /*
     * Height of the "P.T.O." line under the last page's grid, which measure mode
     * does not print: 11pt bold at line-height 1.16 (12.8pt) plus its 4pt top
     * margin, rounded up.
     */
    private const TT_PTO_ALLOWANCE = 18.0;

    /** A cell continued over a cut repeats its sessions only up to this many. */
    private const TT_REPEAT_MAX_EVENTS = 3;
    private const TT_MAX_FIT_PASSES  = 6;

    /**
     * Rows (possibly with over-tall rows split) and the cuts that let every
     * page of the week fit, verified against DomPDF's own layout. Pages are
     * settled front to back: a page is kept once its rows - laid out with the
     * cuts applied, repeated cells included - measure within the page; the
     * rows after it are then planned again from the new layout.
     * Null when the week cannot be measured, so it prints unsplit as before.
     *
     * The last page also has to hold what prints after the grid's last row -
     * the VENUES and notes rows (measured) and, when $pto, the P.T.O. line - or
     * that closing content spills onto a page of its own.
     *
     * @return array{rows: array, cuts: int[]}|null
     */
    private function fitPages(array $data, array $week, bool $pto = false): ?array
    {
        $measure = $this->measureWeek($data, array_merge($week, ['pages' => [$week['rows']]]));
        if (!$measure) {
            return null;
        }
        $page    = self::TT_PAGE_HEIGHT - self::TT_PAGE_MARGINS;
        $capOf   = fn (bool $first) => $first
            ? $page - $measure['firstTop'] - $measure['head']
            : $page - self::TT_TABLE_GAP - $measure['head'];
        $tailOf  = fn (array $m) => $m['tail'] + ($pto ? self::TT_PTO_ALLOWANCE : 0.0);
        $tail    = $tailOf($measure);

        // A row taller than a page cannot be cut between rows, and DomPDF then
        // prints the column head alone, a blank page, and the row with no day
        // header - a multi-course band can run dozens of parallel sessions. Its
        // sessions are spread over continued rows first.
        for ($round = 0; $round < 3; $round++) {
            $split = $this->splitTallRows($week, $measure['rows'], $capOf(false) - self::TT_CONTD_ALLOWANCE);
            if ($split === null) {
                break;
            }
            $week['rows'] = $split;
            $remeasured = $this->measureWeek($data, array_merge($week, ['pages' => [$week['rows']]]));
            if (!$remeasured) {
                return null;
            }
            $measure['rows'] = $remeasured['rows'];
            $tail = $tailOf($remeasured);
        }

        $rows  = $week['rows'];
        $n     = count($rows);
        $fixed = [];          // cuts already proven to fit
        $from  = 0;           // first row of the page being settled
        $lastTry = null;

        // A week that fits its first page needs no cut and no second layout.
        if (array_sum($measure['rows']) + $tail <= $capOf(true)) {
            return ['rows' => $rows, 'cuts' => []];
        }

        // By reference: $tail is re-read from every new layout below.
        $planFrom = function (array $heights, int $at) use ($rows, $capOf, &$tail) {
            return $this->chooseCuts(
                $rows,
                $heights,
                $at,
                $capOf($at === 0) - self::TT_CONTD_ALLOWANCE,
                $capOf(false) - self::TT_CONTD_ALLOWANCE,
                $tail
            );
        };

        for ($guard = 0; $guard < self::TT_MAX_FIT_PASSES; $guard++) {
            $plan = array_merge($fixed, $planFrom($measure['rows'], $from));

            $check = $this->measureWeek($data, array_merge($week, ['pages' => $this->applyCuts($week, $plan)]));
            if (!$check) {
                return null;
            }
            $measure['rows'] = $check['rows'];
            $tail = $tailOf($check);

            // Walk the pages from the one being settled; keep each that fits.
            // The last page carries the closing rows and P.T.O. as well.
            $bounds   = array_merge([0], $plan, [$n]);
            $overflow = null;
            for ($pi = 0; $pi < count($bounds) - 1; $pi++) {
                [$a, $b] = [$bounds[$pi], $bounds[$pi + 1]];
                if ($a < $from) {
                    continue;
                }
                $height = array_sum(array_slice($check['rows'], $a, $b - $a)) + ($b === $n ? $tail : 0.0);
                if ($height > $capOf($a === 0) && $b - $a > 1) {
                    $overflow = [$a, $b];
                    break;
                }
                if ($b < $n) {
                    $fixed[] = $b;
                }
                $from = $b;
            }
            if ($overflow === null) {
                return ['rows' => $rows, 'cuts' => $fixed];
            }

            // Re-plan from the overflowing page with the heights just measured.
            // If that would choose the same end again, end it a row earlier.
            [$a, $b] = $overflow;
            $retry = $planFrom($check['rows'], $a);
            if (($retry[0] ?? $n) >= $b && $lastTry === [$a, $b]) {
                $end = $b - 1;
                while ($end > $a + 1 && $rows[$end]['type'] !== 'row') {
                    $end--;
                }
                $fixed[] = $end;
                $from = $end;
            }
            $lastTry = [$a, $b];
        }

        // Out of passes: keep the pages already proven and plan the rest from the
        // latest heights, rather than leaving it to DomPDF to break unplanned.
        $cuts = array_values(array_unique(array_merge($fixed, $planFrom($measure['rows'], $from))));
        sort($cuts);

        return ['rows' => $rows, 'cuts' => $cuts];
    }

    /**
     * Spread the sessions of every row taller than $limit over continued rows,
     * so each fits a page. Null when no row needed it.
     */
    private function splitTallRows(array $week, array $heights, float $limit): ?array
    {
        if ($limit <= 0) {
            return null;
        }
        $rows    = $week['rows'];
        $changed = false;
        // Last row first, so the indices of the rows still to visit hold.
        for ($r = count($rows) - 1; $r >= 0; $r--) {
            $h = $heights[$r] ?? 0.0;
            if ($rows[$r]['type'] !== 'row' || $h <= $limit) {
                continue;
            }
            $parts = min($this->mostEventsIn($rows[$r]), (int) ceil($h / $limit));
            if ($parts < 2) {
                continue;   // one session taller than a page: nothing to spread
            }
            $rows    = $this->splitRow($rows, $r, $parts, $week['days']);
            $changed = true;
        }

        return $changed ? $rows : null;
    }

    private function mostEventsIn(array $row): int
    {
        $most = 0;
        foreach ($row['cells'] as $cell) {
            if ($cell['state'] === 'show') {
                $most = max($most, count($cell['events']));
            }
        }

        return $most;
    }

    /**
     * Replace row $r with $k rows carrying its sessions in order. A day's
     * sessions are dealt in chunks sized for the fullest day, so a day with
     * few sessions keeps them in one cell spanning the new rows; every later
     * chunk opens with "(contd.)" and keeps the type size of the whole cell.
     * Cells and the TIME label held open from above are stretched over the
     * new rows, and a cell that spanned rows below still ends where it did.
     */
    private function splitRow(array $rows, int $r, int $k, array $days): array
    {
        $row    = $rows[$r];
        $per    = max(1, (int) ceil($this->mostEventsIn($row) / $k));
        $copies = array_fill(0, $k, $row);
        for ($i = 1; $i < $k; $i++) {
            $copies[$i]['showTime'] = false;
        }

        foreach ($days as $day) {
            $key  = $day['key'];
            $cell = $row['cells'][$key];

            if ($cell['state'] !== 'show') {
                for ($h = $r - 1; $h >= 0; $h--) {
                    if ($rows[$h]['type'] !== 'row' || $rows[$h]['cells'][$key]['state'] !== 'show') {
                        continue;
                    }
                    if ($h + $rows[$h]['cells'][$key]['rowspan'] - 1 >= $r) {
                        $rows[$h]['cells'][$key]['rowspan'] += $k - 1;
                    }
                    break;
                }
                continue;
            }

            $chunks = $cell['events'] ? array_chunk($cell['events'], $per) : [[]];
            $m      = count($chunks);
            for ($i = 0; $i < $k; $i++) {
                if ($i >= $m) {
                    $copies[$i]['cells'][$key] = array_merge($cell, ['state' => 'skip', 'events' => []]);
                    continue;
                }
                $copies[$i]['cells'][$key] = array_merge($cell, [
                    'events'  => $chunks[$i],
                    'rowspan' => $i === $m - 1 ? $cell['rowspan'] + $k - $m : 1,
                    'contd'   => $i > 0 || !empty($cell['contd']),
                    'density' => $cell['density'] ?? count($cell['events']),
                ]);
            }
        }

        if (!empty($row['showTime'])) {
            $copies[0]['timeRowspan'] = $row['timeRowspan'] + $k - 1;
        } else {
            for ($h = $r - 1; $h >= 0; $h--) {
                if ($rows[$h]['type'] !== 'row' || empty($rows[$h]['showTime'])) {
                    continue;
                }
                if ($h + $rows[$h]['timeRowspan'] - 1 >= $r) {
                    $rows[$h]['timeRowspan'] += $k - 1;
                }
                break;
            }
        }

        array_splice($rows, $r, 1, $copies);

        return $rows;
    }

    /** @return array<int, array> the week's rows, split at each cut, one array per page */
    private function applyCuts(array $week, array $cuts): array
    {
        $rows = $week['rows'];
        foreach ($cuts as $cut) {
            $rows = $this->splitRowsAt($rows, $cut, $week);
        }

        $pages = [];
        $from  = 0;
        foreach (array_merge($cuts, [count($rows)]) as $to) {
            $pages[] = array_slice($rows, $from, $to - $from);
            $from = $to;
        }

        return $pages;
    }

    /**
     * Greedy page fill over measured heights, from row $from on. A cut may fall
     * before any timed row - preferably the first row of a band - but never
     * before a break band: a band row has no cell for a session continued into it.
     * $tail is what prints after the last row (VENUES, notes, P.T.O.): when it
     * does not fit beside the last page's rows, the last band moves to a page of
     * its own rather than the tail spilling onto a page with no session on it.
     */
    private function chooseCuts(array $rows, array $heights, int $from, float $cap, float $nextCap, float $tail = 0.0): array
    {
        $cuts  = [];
        $start = $from;
        $used  = 0.0;
        $lastBandStart = null;
        $n = count($rows);
        for ($r = $from; $r < $n; $r++) {
            $h     = $heights[$r] ?? 0.0;
            $isRow = $rows[$r]['type'] === 'row';
            if ($r > $start && $isRow && $used + $h > $cap) {
                $at = !empty($rows[$r]['showTime'])
                    ? $r
                    : (($lastBandStart !== null && $lastBandStart > $start) ? $lastBandStart : $r);
                $cuts[] = $at;
                $used   = 0.0;
                for ($k = $at; $k < $r; $k++) {
                    $used += $heights[$k] ?? 0.0;
                }
                $start = $at;
                $cap   = $nextCap;
                $lastBandStart = null;
            }
            if ($isRow && !empty($rows[$r]['showTime']) && $r > $start) {
                $lastBandStart = $r;
            }
            $used += $h;
        }

        if ($tail > 0 && $used + $tail > $cap && $n - 1 > $start) {
            $at = ($lastBandStart !== null && $lastBandStart > $start) ? $lastBandStart : null;
            for ($k = $n - 1; $at === null && $k > $start; $k--) {
                if ($rows[$k]['type'] === 'row') {
                    $at = $k;
                }
            }
            if ($at !== null) {
                $cuts[] = $at;
            }
        }

        return $cuts;
    }

    /**
     * Lay one week out on a single very tall page and read back, from DomPDF's
     * own frames, how far down the first grid starts, the height of the column
     * head, and the height of every grid row in order.
     */
    private function measureWeek(array $data, array $week): ?array
    {
        $rowHeights = [];
        $headHeight = null;
        $firstTop   = null;

        try {
            $pdf = Pdf::loadView('admin.calendar.pdf.ot-timetable-pdf', array_merge($data, [
                'weeks'   => [$week],
                'measure' => true,
            ]))
                ->setPaper([0, 0, 612, 100000])
                ->setOptions([
                    'defaultFont'          => 'DejaVu Sans',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled'      => false,
                    'isPhpEnabled'         => false,
                    'dpi'                  => 96,
                ]);

            $dompdf = $pdf->getDomPDF();
            $dompdf->setCallbacks([[
                'event' => 'end_frame',
                'f'     => function ($frame) use (&$rowHeights, &$headHeight, &$firstTop) {
                    $node = $frame->get_node();
                    if ($node->nodeName !== 'tr') {
                        return;
                    }
                    $section = $node->parentNode;
                    $table   = $section ? $section->parentNode : null;
                    if (!$table || !in_array('grid', explode(' ', (string) $table->getAttribute('class')), true)) {
                        return;
                    }
                    if ($section->nodeName === 'thead') {
                        if ($headHeight === null) {
                            $headHeight = (float) $frame->get_margin_height();
                            $firstTop   = (float) $frame->get_position('y') - 27.0;
                        }
                        return;
                    }
                    $rowHeights[] = (float) $frame->get_margin_height();
                },
            ]]);
            $dompdf->render();
        } catch (\Throwable $e) {
            report($e);
            return null;
        }

        if ($headHeight === null || count($rowHeights) < count($week['rows'])) {
            return null;
        }

        return [
            'firstTop' => $firstTop,
            'head'     => $headHeight,
            'rows'     => array_slice($rowHeights, 0, count($week['rows'])),
            // The VENUES and notes rows the view closes the last page's grid with.
            'tail'     => array_sum(array_slice($rowHeights, count($week['rows']))),
        ];
    }

    /** Close every cell and TIME label spanning the cut and reopen it on the cut row. */
    private function splitRowsAt(array $rows, int $cut, array $week): array
    {
        foreach ($week['days'] as $day) {
            $key = $day['key'];
            for ($h = $cut - 1; $h >= 0; $h--) {
                if ($rows[$h]['type'] !== 'row') {
                    continue;
                }
                $cell = $rows[$h]['cells'][$key];
                if ($cell['state'] !== 'show') {
                    continue;
                }
                $end = $h + $cell['rowspan'] - 1;
                if ($end >= $cut) {
                    $before = $cut - $h;
                    $events = $cell['events'];
                    $kept   = $events;
                    // A short cell is repeated, so the next page says what
                    // continues. A long one - a multi-course band can hold
                    // dozens of parallel sessions over a dozen rows - is
                    // dealt between the pages in proportion to its rows:
                    // repeated whole it is taller than a page on every page
                    // it reaches, and DomPDF prints a lone column head and a
                    // blank page each time.
                    if (count($events) > self::TT_REPEAT_MAX_EVENTS) {
                        $take   = max(1, min(count($events) - 1, (int) ceil(count($events) * $before / $cell['rowspan'])));
                        $kept   = array_slice($events, 0, $take);
                        $events = array_slice($events, $take);
                    }
                    $density = $cell['density'] ?? count($cell['events']);
                    $rows[$h]['cells'][$key]['rowspan'] = $before;
                    $rows[$h]['cells'][$key]['events']  = $kept;
                    $rows[$h]['cells'][$key]['density'] = $density;
                    $rows[$cut]['cells'][$key] = array_merge($cell, [
                        'state'   => 'show',
                        'rowspan' => $end - $cut + 1,
                        'contd'   => true,
                        'events'  => $events,
                        'density' => $density,
                    ]);
                }
                break;
            }
        }

        for ($h = $cut - 1; $h >= 0; $h--) {
            if ($rows[$h]['type'] !== 'row' || empty($rows[$h]['showTime'])) {
                continue;
            }
            $end = $h + $rows[$h]['timeRowspan'] - 1;
            if ($end >= $cut) {
                $rows[$h]['timeRowspan'] = $cut - $h;
                $rows[$cut]['showTime']    = true;
                $rows[$cut]['timeRowspan'] = $end - $cut + 1;
            }
            break;
        }

        return $rows;
    }

    private function attachWeekSheets(array $weeks, $events, $course, bool $multiCourse = false): array
    {
        if (!$course || empty($course->pk) || $multiCourse || !Schema::hasTable('course_week_notes')) {
            return $weeks;
        }

        // The week's stored notes and its P.T.O. sheet (counsellors, faculty codes,
        // guest speakers and their moderators, signatory) print only for a reader
        // of the course - the rule weeklyInfoPdf() applies. Three routes reach this
        // with a course taken from ?course_id or from the sessions, whatever the
        // reader's scope (calendar/weekly-timetable/pdf, calendar/timetable/pdf,
        // calendar/ot/download); anyone else gets the timetable without them.
        if (!$this->canViewCourseInfoSheet((int) $course->pk)) {
            return $weeks;
        }

        $notesByWeek = DB::table('course_week_notes')
            ->where('course_master_pk', $course->pk)
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->week_start)->toDateString());

        $sheets = app(WeeklyInfoSheetBuilder::class);
        $events = collect($events);

        foreach ($weeks as &$week) {
            if (empty($week['weekStart'])) {
                continue;
            }
            $start = Carbon::parse($week['weekStart']);
            $end   = $start->copy()->addDays(6)->toDateString();
            $note  = $notesByWeek->get($start->toDateString());

            $weekEvents = $events->filter(function ($e) use ($start, $end) {
                $d = substr((string) ($e->START_DATE ?? ''), 0, 10);
                return $d >= $start->toDateString() && $d <= $end;
            });

            if ($note) {
                $venueLine = trim((string) ($note->venue_line ?? ''));
                if ($venueLine !== '') {
                    $week['venueLine'] = $venueLine;
                }
                $notes = json_decode((string) ($note->notes ?? ''), true);
                if (is_array($notes) && $notes) {
                    $lines = [];
                    foreach (array_values(array_filter(array_map('trim', $notes))) as $i => $text) {
                        $lines[] = ($i + 1) . '. ' . $text;
                    }
                    $week['footerNote'] = implode("\n", $lines);
                }
            }

            // A back page only for a week whose info sheet was filled in: built
            // from the masters alone it would add a page of unlabelled
            // counsellors and every guest of the week to sheets that never had one.
            if (!$note) {
                $week['sheet'] = null;
                continue;
            }
            $sheet = $sheets->build($weekEvents, $course, $note);
            $week['sheet'] = $sheets->isEmpty($sheet) ? null : $sheet;
        }
        unset($week);

        return $weeks;
    }

    private function timetableCourseContext($events, $courseId): array
    {
        $course = $courseId
            ? DB::table('course_master')->where('pk', $courseId)->first()
            : null;

        $courseIds = [];
        foreach ($events as $e) {
            $cid = (int) ($e->course_master_pk ?? 0);
            if ($cid) {
                $courseIds[$cid] = true;
            }
        }

        if (!$course && count($courseIds) === 1) {
            $course = DB::table('course_master')->where('pk', array_key_first($courseIds))->first();
        }

        $startDate = ($course && !empty($course->start_year))
            ? Carbon::parse($course->start_year)->format('jS F, Y') : '';
        $endDate = ($course && !empty($course->end_date))
            ? Carbon::parse($course->end_date)->format('jS F, Y') : '';

        return [
            'course'      => $course,
            'startDate'   => $startDate,
            'endDate'     => $endDate,
            'duration'    => ($startDate && $endDate) ? $startDate . ' to ' . $endDate : '',
            'multiCourse' => !$courseId && count($courseIds) > 1,
        ];
    }

    /**
     * group_type_master_course_master_map rows for every group named by the
     * given events, keyed by pk. type_name on that table holds the *pk* of
     * course_group_type_master, not a label, so the label is joined in.
     */
    private function timetableGroupMeta($events): array
    {
        $ids = [];
        foreach ($events as $e) {
            foreach ($this->timetableGroupIds($e) as $gid) {
                $ids[$gid] = true;
            }
        }
        if (!$ids) {
            return [];
        }

        return DB::table('group_type_master_course_master_map as m')
            ->leftJoin('course_group_type_master as t', 't.pk', '=', 'm.type_name')
            ->whereIn('m.pk', array_keys($ids))
            ->select('m.pk', 'm.group_name', 'm.type_name as type_pk', 'm.course_name as course_pk', 't.type_name as type_label')
            ->get()
            ->keyBy('pk')
            ->all();
    }

    /**
     * The GROUP axis each group belongs to: gid => the sibling groups that share
     * its type and course, whole-cohort rows removed.
     *
     * The printed sheet runs TIME x GROUP down the left and lists the course's
     * groups - "A" and "B" - whether or not any one session singles one out; a
     * session for everybody simply spans both rows. Those groups cannot be read
     * off the sessions, because a whole-cohort session is stored against the
     * *"Full Group"* row of its type rather than against A and B: in this
     * database courses 61 and 63 both carry Lecture Group = A / B / Full Group
     * and not one session names A or B. So the axis comes from the type the
     * session's own group belongs to.
     *
     * $groupMeta gains the sibling rows on the way past - the GROUP column has
     * to label a group no session mentions.
     */
    private function timetableGroupAxis(array &$groupMeta): array
    {
        $sets    = [];
        $types   = [];
        $courses = [];
        foreach ($groupMeta as $g) {
            $type   = (string) ($g->type_pk ?? '');
            $course = (string) ($g->course_pk ?? '');
            if ($type === '' || $course === '') {
                continue;
            }
            $sets[$type . '|' . $course] = true;
            $types[$type]     = true;
            $courses[$course] = true;
        }
        if (!$sets) {
            return [];
        }

        // Selected on the two indexed columns and paired up in PHP: a where on
        // concat(type, course) would match the exact sets but scan the table.
        $rows = DB::table('group_type_master_course_master_map as m')
            ->leftJoin('course_group_type_master as t', 't.pk', '=', 'm.type_name')
            ->whereIn('m.type_name', array_keys($types))
            ->whereIn('m.course_name', array_keys($courses))
            ->select('m.pk', 'm.group_name', 'm.type_name as type_pk', 'm.course_name as course_pk', 't.type_name as type_label')
            ->get();

        $bySet = [];
        foreach ($rows as $row) {
            $key = $row->type_pk . '|' . $row->course_pk;
            if (!isset($sets[$key])) {
                continue;
            }
            $bySet[$key][] = $row;
            if (!isset($groupMeta[(int) $row->pk])) {
                $groupMeta[(int) $row->pk] = $row;
            }
        }

        $axis = [];
        foreach ($bySet as $key => $members) {
            usort($members, static fn ($a, $b) => strnatcasecmp((string) $a->group_name, (string) $b->group_name));

            $named = [];
            foreach ($members as $member) {
                $name = strtolower(trim((string) $member->group_name));
                $type = strtolower(trim((string) $member->type_label));
                if ($name === 'full group' || $type === 'full group') {
                    continue;   // "everybody" is not a row of its own
                }
                $named[] = (int) $member->pk;
            }

            foreach ($members as $member) {
                $axis[(int) $member->pk] = $named;
            }
        }

        return $axis;
    }

    /** Decode a timetable row's group_name JSON column into integer group pks. */
    private function timetableGroupIds($row): array
    {
        $raw = $row->group_name ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }
        $ids = json_decode((string) $raw, true);
        if (!is_array($ids)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $ids)));
    }

    /**
     * A row's groups, plus whether it applies to the whole cohort. "Full Group"
     * is the academy's name for everybody, so such a session spans every group
     * sub-row rather than claiming one of its own.
     */
    private function timetableRowGroups($row, array $groupMeta): array
    {
        $ids   = $this->timetableGroupIds($row);
        $kept  = [];
        $whole = empty($ids);

        foreach ($ids as $gid) {
            $m    = $groupMeta[$gid] ?? null;
            $name = strtolower(trim((string) ($m->group_name ?? '')));
            $type = strtolower(trim((string) ($m->type_label ?? '')));
            if ($name === 'full group' || $type === 'full group') {
                $whole = true;
                continue;
            }
            $kept[] = $gid;
        }

        if (!$kept) {
            $whole = true;
        }

        return [$kept, $whole];
    }

    /**
     * Longest group label the narrow GROUP column can hold. Names that carry no
     * token to reduce to - house names such as "Stok Kangri" and
     * "Kangchendjunga" - wrap inside the column at the smaller .long size
     * rather than being cut; eight characters cut both of those down to
     * something the reader cannot tell apart from its neighbours.
     */
    private const TT_GROUP_LABEL_MAX = 16;

    /**
     * Printed label for a group. GROUP is a single-letter column on the issued
     * sheet, so only the token that tells one group from another is printed:
     * "Group 1" and "Challenges and Opportunities-1" both become "1". DomPDF
     * will not break a long word, so anything still too wide is cut rather
     * than left to spill over the TIME column.
     */
    private function timetableGroupLabel($gid, array $groupMeta): string
    {
        $name = trim((string) ($groupMeta[$gid]->group_name ?? ''));
        if ($name === '') {
            return '';
        }

        // "Group 1" / "Track A" / "Batch 2" / "Group No.01" -> the token alone.
        // The "No." matters: without it the three groups of an Ice breaking
        // type all cut down to the same "Group No" and the column says nothing.
        if (preg_match('/^(?:group|track|batch)\s*(?:no\.?|#)?\s*[-_ .]?\s*(\S{1,4})$/i', $name, $m)) {
            return strtoupper($m[1]);
        }

        // "Challenges and Opportunities-1", "SDM-6", "Hindi- A01" -> the
        // trailing token, the part that varies between the groups.
        if (preg_match('/[-_\x{2013}\x{2014}]\s*([A-Za-z0-9]{1,4})$/u', $name, $m)) {
            return strtoupper($m[1]);
        }

        return mb_strlen($name) > self::TT_GROUP_LABEL_MAX
            ? mb_substr($name, 0, self::TT_GROUP_LABEL_MAX)
            : $name;
    }

    /** Comma-joined group names, for cells that are not split by group. */
    private function timetableGroupNames(array $ids, array $groupMeta): string
    {
        $names = [];
        foreach ($ids as $gid) {
            $n = trim((string) ($groupMeta[$gid]->group_name ?? ''));
            if ($n !== '') {
                $names[] = $n;
            }
        }
        return implode(', ', $names);
    }

    /**
     * A row's faculty_master as a list of pks. Most rows hold a JSON array,
     * older ones a bare pk ("17") - which json_decode() returns as an int, so
     * an is_array() check alone drops those rows' faculty from the sheet. The
     * grid reads faculty through timetableRowFaculty(), which falls back to
     * this list for rows that have no faculty_details.
     */
    private function timetableFacultyIds($row): array
    {
        $raw = trim((string) ($row->faculty_master ?? ''));
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = [$decoded === null ? $raw : $decoded];
        }
        return array_values(array_filter(array_map('intval', $decoded)));
    }

    /** faculty_master rows for every faculty named by the given events. */
    private function timetableFacultyMeta($events): array
    {
        $ids = [];
        foreach ($events as $e) {
            foreach ($this->timetableFacultyIds($e) as $f) {
                $ids[$f] = true;
            }
            $fd = json_decode((string) ($e->faculty_details ?? ''), true);
            if (is_array($fd)) {
                foreach ($fd as $f) {
                    if (!empty($f['faculty_pk'])) {
                        $ids[(int) $f['faculty_pk']] = true;
                    }
                }
            }
        }
        if (!$ids) {
            return [];
        }

        return DB::table('faculty_master')
            ->whereIn('pk', array_keys($ids))
            ->get(['pk', 'full_name', FacultyMaster::abbreviationSelect()])
            ->keyBy('pk')
            ->all();
    }

    /**
     * Split a row's faculty into the names the sheet prints in bold and the
     * coordinator initials it prints beneath them. faculty_details carries a
     * role per faculty: "Teaching" is the session taker, "Administration" the
     * course-team coordinator. Rows predating that column fall back to
     * faculty_master, which yields names only.
     */
    private function timetableRowFaculty($row, array $facultyMeta): array
    {
        $teaching = [];
        $admin    = [];

        $details = json_decode((string) ($row->faculty_details ?? ''), true);
        if (is_array($details) && $details) {
            foreach ($details as $d) {
                $pk = (int) ($d['faculty_pk'] ?? 0);
                if (!$pk || empty($facultyMeta[$pk])) {
                    continue;
                }
                $role = strtolower(trim((string) ($d['role'] ?? '')));
                if ($role === 'administration') {
                    $admin[] = $facultyMeta[$pk];
                } else {
                    // The sheet names a speaker who has a curated code by that
                    // code - "(KP)", "(VL)" - and everyone else in full, without
                    // the courtesy title the master stores: "(R. Sudhakar)", not
                    // "(Mr R Sudhakar)". Dr and Prof are kept.
                    $teaching[] = trim((string) ($facultyMeta[$pk]->abbreviation ?? ''))
                        ?: preg_replace('/^(mr|ms|mrs|shri|smt)\.?\s+/i', '', trim((string) ($facultyMeta[$pk]->full_name ?? '')));
                }
            }
        }

        if (!$teaching && !$admin) {
            foreach ($this->timetableFacultyIds($row) as $pk) {
                if (!empty($facultyMeta[$pk])) {
                    $teaching[] = trim((string) ($facultyMeta[$pk]->full_name ?? ''));
                }
            }
        }

        $initials = [];
        foreach ($admin as $row) {
            $ini = trim((string) ($row->abbreviation ?? ''));
            if ($ini === '') {
                $ini = $this->timetableInitials((string) ($row->full_name ?? ''));
            }
            if ($ini !== '') {
                $initials[] = $ini;
            }
        }

        // 'list' keeps the takers separate: the sheet brackets each one on its
        // own - "(A K Sharma) (D Mahesh Kumar)" - rather than running them
        // together inside a single pair of brackets.
        $names = array_values(array_filter(array_unique($teaching), static fn ($n) => $n !== ''));

        return [
            'list'     => $names,
            'names'    => implode(', ', $names),
            'initials' => implode(', ', array_unique($initials)),
        ];
    }

    /**
     * "Manoj Kumar" -> "MK". Honorifics are dropped first.
     *
     * A fallback only. The printed sheet's codes are curated, not derived -
     * it has MK for D Mahesh Kumar and KP for Kranthi Kumar Pati, neither of
     * which this produces. Fill faculty_master.abbreviation to print those.
     */
    private function timetableInitials(string $name): string
    {
        $name  = preg_replace('/\b(dr|mr|mrs|ms|smt|shri|sh|prof|col|maj|capt)\.?\b/i', ' ', $name);
        $parts = preg_split('/[^A-Za-z]+/', (string) $name, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '';
        }
        $out = '';
        foreach (array_slice($parts, 0, 3) as $p) {
            $out .= strtoupper($p[0]);
        }
        return $out;
    }

    /** Convert a time-slot string to a sortable integer (minutes since midnight). */
    /** Parse a time part ("09:30 AM", "9:30", "01:00 PM") into minutes-of-day. */
    private function parseToMinutes(?string $time): ?int
    {
        $time = trim((string) $time);
        if ($time === '') {
            return null;
        }
        try {
            $c = Carbon::parse($time);
            return $c->hour * 60 + $c->minute;
        } catch (\Exception $e) {
            return null;
        }
    }

    /** Format minutes-of-day as "0930" (image style). */
    private function fmtMinutes(int $minutes): string
    {
        return sprintf('%02d%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** Break-band / cell label matching the printed timetable wording. */
    private function breakTopicLabel(?string $type): string
    {
        switch (strtolower((string) $type)) {
            case 'lunch':
                return 'Lunch Break';
            case 'snacks':
                return 'Snacks';
            case 'tea':
            default:
                return 'Tea Break';
        }
    }

    /**
     * Turn a timetable row's break fields into an interval (minutes) + label.
     * Returns null when the row has no usable break.
     */
    private function buildBreakInterval($row): ?array
    {
        $hasBreak = !empty($row->is_break ?? null) || !empty($row->break_type ?? null);
        if (!$hasBreak || empty($row->break_start_time) || empty($row->break_end_time)) {
            return null;
        }

        $start = $this->parseToMinutes($row->break_start_time);
        $end   = $this->parseToMinutes($row->break_end_time);
        if ($start === null || $end === null || $end <= $start) {
            return null;
        }

        return [
            'start' => $start,
            'end'   => $end,
            'topic' => $this->breakTopicLabel($row->break_type),
            'time'  => $this->fmtMinutes($start) . '-' . $this->fmtMinutes($end),
        ];
    }

    private function timetableSlotSortKey(string $slot): int
    {
        [$start] = $this->splitSessionTime($slot);
        if (!$start) {
            return PHP_INT_MAX;
        }
        // Try 12-hour format first
        if (preg_match('/(\d{1,2}):(\d{2})\s*(AM|PM)/i', $start, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            if (strtoupper($m[3]) === 'PM' && $h !== 12) $h += 12;
            if (strtoupper($m[3]) === 'AM' && $h === 12) $h = 0;
            return $h * 60 + $min;
        }
        // 24-hour format
        if (preg_match('/(\d{1,2}):(\d{2})/', $start, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        return PHP_INT_MAX;
    }

    /** Split "09:00 AM - 05:00 PM" into ["09:00 AM", "05:00 PM"]. */
    /**
     * Extract the per-faculty feedback type (remark/rating/both/none) from
     * the faculty_details JSON for a specific faculty PK.
     * Falls back to 'both' for legacy events that have no faculty_details.
     */
    private function resolveFacultyFeedbackType(?string $facultyDetailsJson, int $facultyPk): string
    {
        if (empty($facultyDetailsJson)) {
            return 'both';
        }
        $details = json_decode($facultyDetailsJson, true);
        if (!is_array($details)) {
            return 'both';
        }
        foreach ($details as $d) {
            if (isset($d['faculty_pk']) && (int) $d['faculty_pk'] === $facultyPk) {
                return $d['feedback'] ?? 'both';
            }
        }
        return 'both';
    }

    private function splitSessionTime(string $slot): array
    {
        // Two separators are in the data: older rows carry "03:30 PM - 04:30 PM",
        // the event form writes "15:00 to 15:55" (the calendar feed's SQL splits
        // on ' to ' for the same reason). A slot whose two ends cannot both be
        // read is treated as untimed and prints with an empty TIME cell, so the
        // word form has to be understood here too.
        $parts = preg_split('/\s*(?:[-–—]|\bto\b)\s*/iu', trim($slot), 2);
        $from  = trim($parts[0] ?? $slot);
        $to    = trim($parts[1] ?? '');
        return [$from, $to];
    }

    /**
     * The people course_coordinator_master records for a course, as the Course
     * Information sheet prints them.
     *
     * The table holds one row per assistant coordinator - every row repeats the
     * course coordinator - so all of the course's rows are read, not one.
     * Coordinator_name and Assistant_Coordinator_name hold a faculty_master pk
     * on current rows and a typed name on older ones; a pk prints as the faculty
     * member's name. Both columns are read with CourseCordinatorMaster::peopleIn(),
     * which courseIdsForUser() also uses, so the sheet names exactly the people
     * the editor grants: a comma list of pks names each of them, and a typed
     * name with a comma in it stays one person.
     *
     * Order: the order the rows were entered (pk), then the order within a
     * row's list. A person prints once - a faculty member by pk, a typed name
     * by its text - so two different faculty members who share a name both
     * print. Director and Joint Director are course-level values that
     * saveWeeklyInfo() writes to every row; the first row that has one is used.
     *
     * @return array{coordinators: string[], assistants: string[], director: ?string, jointDirector: ?string}
     */
    private function courseCoordinatorPeople(int $courseId): array
    {
        $rows = DB::table('course_coordinator_master')
            ->where('courses_master_pk', $courseId)
            ->orderBy('pk')
            ->get(['Coordinator_name', 'Assistant_Coordinator_name', 'director_name', 'joint_director_name']);

        $split = fn ($value): array => \App\Models\CourseCordinatorMaster::peopleIn($value);

        $facultyPks = [];
        foreach ($rows as $row) {
            foreach (array_merge($split($row->Coordinator_name), $split($row->Assistant_Coordinator_name)) as $part) {
                if (ctype_digit($part)) {
                    $facultyPks[(int) $part] = true;
                }
            }
        }
        $facultyNames = $facultyPks
            ? FacultyMaster::whereIn('pk', array_keys($facultyPks))->pluck('full_name', 'pk')->all()
            : [];

        $people = function (string $column) use ($rows, $split, $facultyNames): array {
            $out = [];
            foreach ($rows as $row) {
                foreach ($split($row->{$column}) as $part) {
                    if (ctype_digit($part)) {
                        $key  = 'pk:' . (int) $part;
                        $name = isset($facultyNames[(int) $part])
                            ? preg_replace('/\s+/', ' ', trim((string) $facultyNames[(int) $part]))
                            : $part;
                    } else {
                        $key  = 'name:' . mb_strtolower(preg_replace('/\s+/', ' ', $part));
                        $name = $part;
                    }
                    if ($name !== '' && !isset($out[$key])) {
                        $out[$key] = $name;
                    }
                }
            }
            return array_values($out);
        };

        $first = function (string $column) use ($rows): ?string {
            foreach ($rows as $row) {
                $value = trim((string) ($row->{$column} ?? ''));
                if ($value !== '') {
                    return $value;
                }
            }
            return null;
        };

        return [
            'coordinators'  => $people('Coordinator_name'),
            'assistants'    => $people('Assistant_Coordinator_name'),
            'director'      => $first('director_name'),
            'jointDirector' => $first('joint_director_name'),
        ];
    }

    /**
     * Who may edit a course's weekly info sheet: Training, Super Admin, Admin,
     * Training MCTP Admin, Training IST and Training-Induction for any course,
     * and the course's own Coordinator and Assistant Coordinators (employee
     * logins only - see CourseCordinatorMaster::courseIdsForUser()). Keep in
     * step with $canEditInfoSheet in admin/calendar/index.blade.php.
     */
    private function canEditWeeklyInfo(?int $courseId = null): bool
    {
        if (hasRole('Training') || hasRole('Super Admin') || hasRole('Admin') || hasRole('Training MCTP Admin') || hasRole('Training IST') || hasRole('Training-Induction')) {
            return true;
        }

        return $courseId !== null && $courseId > 0
            && in_array($courseId, \App\Models\CourseCordinatorMaster::courseIdsForUser(), true);
    }

    /**
     * Course Information / Faculty-for-the-week PDF for one week (?week_start) and
     * optional course (?course_id); ?download=1 forces an attachment. Opened by the
     * calendar toolbar's week-info buttons through route calendar.weekly-info.pdf.
     *
     * Restored: this method was added in e6160ae35 and later lost from main while
     * its route, its view (admin.calendar.pdf.weekly-info-pdf) and both buttons
     * stayed, so every click was an HTTP 500. It needs the two 2026_06_09
     * migrations (course_week_notes and the weekly-info columns), as
     * weeklyInfoMeta() and saveWeeklyInfo() already do.
     */
    public function weeklyInfoPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $request->validate([
            'course_id'  => 'nullable|integer',
            'week_start' => 'nullable|date',
        ]);

        $weekStart = $request->filled('week_start')
            ? Carbon::parse($request->week_start)->startOfWeek(Carbon::MONDAY)
            : Carbon::now()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $courseId = $request->query('course_id') ? (int) $request->query('course_id') : null;

        // A named course is refused outright when it is outside the user's
        // scope: its course-level fields (profile, coordinators, participant
        // count) print below. Without one, the sessions are scoped instead.
        if ($courseId !== null) {
            abort_unless($this->canViewCourseInfoSheet($courseId), 403, 'You do not have access to this course\'s info sheet.');
        }

        $sessions = DB::table('timetable')
            ->leftJoin('venue_master', 'timetable.venue_id', '=', 'venue_master.venue_id')
            ->whereBetween('timetable.START_DATE', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->when($courseId, function ($q) use ($courseId) {
                $q->where('timetable.course_master_pk', $courseId);
            }, function ($q) {
                $this->scopeTimetableToUser($q);
            })
            ->distinct()
            ->select(
                'timetable.pk',
                'timetable.subject_topic',
                'timetable.START_DATE',
                'timetable.faculty_master',
                'venue_master.venue_name as venue_name'
            )
            ->orderBy('timetable.START_DATE')
            ->get();

        // Bulk-load faculty referenced this week.
        $allFacultyIds = [];
        foreach ($sessions as $s) {
            $ids = json_decode($s->faculty_master, true);
            if (!is_array($ids)) {
                $ids = !empty($s->faculty_master) ? [$s->faculty_master] : [];
            }
            foreach ($ids as $id) {
                $allFacultyIds[$id] = true;
            }
        }
        $facultyMap = DB::table('faculty_master')
            ->whereIn('pk', array_keys($allFacultyIds) ?: [0])
            ->get()
            ->keyBy('pk');

        // One resource-person row per (faculty, session).
        $facultyRows = [];
        $venueCounts = [];
        foreach ($sessions as $s) {
            if (!empty($s->venue_name)) {
                $venueCounts[$s->venue_name] = ($venueCounts[$s->venue_name] ?? 0) + 1;
            }
            $ids = json_decode($s->faculty_master, true);
            if (!is_array($ids)) {
                $ids = !empty($s->faculty_master) ? [$s->faculty_master] : [];
            }
            foreach ($ids as $id) {
                $f = $facultyMap->get($id);
                if (!$f) {
                    continue;
                }
                $desig = trim((string) ($f->current_designation ?? ''));
                $org   = trim((string) ($f->current_department ?? ''));
                $designation = trim($desig . ($desig !== '' && $org !== '' ? ', ' : '') . $org);
                $facultyRows[] = [
                    'name'        => trim((string) ($f->full_name ?? '')) ?: trim(($f->first_name ?? '') . ' ' . ($f->last_name ?? '')),
                    'designation' => $designation,
                    'topic'       => trim((string) $s->subject_topic) ?: 'Session',
                    'date'        => Carbon::parse($s->START_DATE),
                ];
            }
        }
        usort($facultyRows, function ($a, $b) {
            return [$a['date']->timestamp, $a['name']] <=> [$b['date']->timestamp, $b['name']];
        });

        arsort($venueCounts);
        $topVenue = !empty($venueCounts) ? array_key_first($venueCounts) : null;

        // Course Information.
        $programmeName = null;
        $shortName = null;
        $period = null;
        $programmeWeek = $weekStart->isoWeek;
        $participants = null;
        $coordinator = null;
        $assistantCoordinator = null;
        $assistantCoordinators = [];
        $director = null;
        $jointDirector = null;
        $participantsProfile = null;
        $mentionOfWeek = null;

        if ($courseId) {
            $course = DB::table('course_master')->where('pk', $courseId)->first();
            if ($course) {
                $programmeName = $course->course_name ?? null;
                $shortName = $course->couse_short_name ?? null;
                $participantsProfile = $course->participants_profile ?? null;
                $start = !empty($course->start_year) ? Carbon::parse($course->start_year) : null;
                $end   = !empty($course->end_date) ? Carbon::parse($course->end_date) : null;
                if ($start) {
                    $courseMonday = $start->copy()->startOfWeek(Carbon::MONDAY);
                    $relWeek = intdiv((int) $courseMonday->diffInDays($weekStart, false), 7) + 1;
                    if ($relWeek >= 1) {
                        $programmeWeek = $relWeek;
                    }
                }
                if ($start && $end) {
                    $period = $start->format('jS M Y') . ' to ' . $end->format('jS M Y');
                } elseif ($start) {
                    $period = 'Commencing ' . $start->format('jS M Y');
                }
            }
            $participants = DB::table('student_master_course__map')
                ->where('course_master_pk', $courseId)
                ->where('active_inactive', 1)
                ->count();
            $people = $this->courseCoordinatorPeople((int) $courseId);
            $coordinator = $people['coordinators'] ? implode(', ', $people['coordinators']) : null;
            $assistantCoordinators = $people['assistants'];
            $assistantCoordinator = $assistantCoordinators ? implode(', ', $assistantCoordinators) : null;
            $director = $people['director'];
            $jointDirector = $people['jointDirector'];
            $mentionOfWeek = DB::table('course_week_notes')
                ->where('course_master_pk', $courseId)
                ->where('week_start', $weekStart->toDateString())
                ->value('mention_of_week');
        }

        $data = [
            'facultyRows'          => $facultyRows,
            'weekStart'            => $weekStart,
            'weekEnd'              => $weekEnd,
            'weekNumber'           => $programmeWeek,
            'programmeName'        => $programmeName,
            'shortName'            => $shortName,
            'period'               => $period,
            'topVenue'             => $topVenue,
            'participants'         => $participants,
            'coordinator'          => $coordinator,
            'assistantCoordinator' => $assistantCoordinator,
            'assistantCoordinators' => $assistantCoordinators,
            'director'             => $director,
            'jointDirector'        => $jointDirector,
            'participantsProfile'  => $participantsProfile,
            'mentionOfWeek'        => $mentionOfWeek,
            'lbsnaaLogoSrc'        => $this->cardLbsnaaLogo(),
            'emblemSrc'            => $this->cardIndiaEmblem(),
        ];

        $pdf = Pdf::loadView('admin.calendar.pdf.weekly-info-pdf', $data)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled'      => false, // local data-URI assets only (F-027)
                'dpi'                  => 110,
            ]);

        $fileName = 'faculty-for-the-week-' . $weekStart->format('Y-m-d') . '.pdf';

        return $request->boolean('download')
            ? $pdf->download($fileName)
            : $pdf->stream($fileName);
    }

    /**
     * Current editable values for the info sheet (course-level + the given week).
     *
     * Editors only, as saveWeeklyInfo(): the payload carries counsellors, speakers,
     * notes, signatory and every faculty code, and its one reader is the editor modal.
     */
    public function weeklyInfoMeta(Request $request)
    {
        // Validated before the access check and used as the one integer below: a raw
        // course_id[]=X would cast to 1 for the check while the queries bind X.
        $validator = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'course_id'  => 'required|integer|min:1',
            'week_start' => 'nullable|date',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'error' => $validator->errors()->has('course_id') ? 'Select a course first.' : 'Invalid week.',
            ], 422);
        }
        $courseId = (int) $request->query('course_id');
        if (!$this->canEditWeeklyInfo($courseId)) {
            return response()->json(['error' => 'You can edit the info sheet only for courses you coordinate.'], 403);
        }

        $weekStart = ($request->filled('week_start')
            ? Carbon::parse($request->week_start)
            : Carbon::now())->startOfWeek(Carbon::MONDAY)->toDateString();

        $course = DB::table('course_master')->where('pk', $courseId)->first();
        // Director and Joint Director as the PDF prints them, so the editor opens
        // on the values the sheet shows (first non-empty row in pk order).
        $people = $this->courseCoordinatorPeople((int) $courseId);
        $note = DB::table('course_week_notes')
            ->where('course_master_pk', $courseId)
            ->where('week_start', $weekStart)
            ->first();

        $decode = function ($raw) {
            $value = json_decode((string) $raw, true);
            return is_array($value) ? $value : [];
        };

        return response()->json([
            'course_id'            => (int) $courseId,
            'week_start'           => $weekStart,
            'director_name'        => $people['director'] ?? '',
            'joint_director_name'  => $people['jointDirector'] ?? '',
            'participants_profile' => $course->participants_profile ?? '',
            'sheet_title'          => $course->sheet_title ?? '',
            'mention_of_week'      => $note->mention_of_week ?? '',

            // Printed under the grid.
            'venue_line'           => $note->venue_line ?? '',
            'notes'                => $decode($note->notes ?? null),

            // The P.T.O. page.
            'outdoor_activities'    => $note->outdoor_activities ?? '',
            'language_venues'       => $decode($note->language_venues ?? null),
            'venue_legend'          => $decode($note->venue_legend ?? null),
            'faculty_legend_order'  => $decode($note->faculty_legend_order ?? null),
            // Every curated code, in the order the legend falls back to.
            'faculty_codes'         => !FacultyMaster::hasAbbreviationColumn() ? [] : DB::table('faculty_master')
                ->where('faculty_type', 1)->where('active_inactive', 1)
                ->whereNotNull('abbreviation')->where('abbreviation', '<>', '')
                ->orderBy('abbreviation')->pluck('abbreviation')->values()->all(),
            'counsellor_meta'       => $decode($note->counsellor_meta ?? null),
            'guest_moderators'      => $decode($note->guest_moderators ?? null),
            'signatory_name'        => $note->signatory_name ?? '',
            'signatory_designation' => $note->signatory_designation ?? '',
            'signatory_date'        => $note->signatory_date ?? '',

            // The rows the editor renders inputs for, read from the data so the
            // form follows whoever is on the course and teaching that week.
            'counsellors'          => $this->weeklyInfoCounsellors($courseId),
            'speakers'             => $this->weeklyInfoSpeakers($courseId, $weekStart),
            'can_edit'             => $this->canEditWeeklyInfo((int) $courseId),
        ]);
    }

    /** Cadre counsellors on this course (Counsellor Groups), for the info-sheet editor. */
    private function weeklyInfoCounsellors($courseId): array
    {
        return DB::table('group_type_master_course_master_map as g')
            ->join('faculty_master as f', 'g.facility_id', '=', 'f.pk')
            ->where('g.type_name', (int) config('timetable.counsellor_group_type', 8)) // Counsellor Group
            ->where('g.course_name', $courseId)
            ->where('g.active_inactive', 1)
            ->orderBy('g.group_name')
            ->get(['g.group_name', 'f.pk as faculty_pk', 'f.full_name', FacultyMaster::abbreviationSelect('f')])
            ->groupBy('faculty_pk')
            ->map(fn ($rows, $pk) => [
                'faculty_pk'   => (int) $pk,
                'name'         => preg_replace('/[\s\x{00A0}]+/u', ' ', trim((string) $rows->first()->full_name)),
                'abbreviation' => trim((string) ($rows->first()->abbreviation ?? '')),
                'cadres'       => $rows->pluck('group_name')
                    ->map(fn ($c) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $c)))
                    ->implode('/'),
            ])
            ->values()
            ->all();
    }

    /**
     * Faculty teaching in the given week, guests first, for the session-moderator
     * inputs. In-house speakers are offered too: the sheet lists one whenever a
     * moderator is recorded against them.
     */
    private function weeklyInfoSpeakers($courseId, string $weekStart): array
    {
        $weekEnd = Carbon::parse($weekStart)->addDays(6)->toDateString();

        $rows = DB::table('timetable')
            ->where('course_master_pk', $courseId)
            ->whereBetween('START_DATE', [$weekStart, $weekEnd])
            ->get(['START_DATE', 'class_session', 'faculty_master', 'internal_faculty']);

        $order = app(WeeklyInfoSheetBuilder::class)->facultyPksIn($rows);
        if (!$order) {
            return [];
        }

        $faculty = DB::table('faculty_master')
            ->whereIn('pk', $order)
            ->get(['pk', 'full_name', 'faculty_code', 'faculty_type'])
            ->keyBy('pk');

        $out = [];
        foreach ($order as $pk) {
            if ($f = $faculty->get($pk)) {
                $out[] = [
                    'faculty_pk' => (int) $f->pk,
                    'name'       => preg_replace('/\s+/', ' ', trim((string) $f->full_name)),
                    'code'       => trim((string) ($f->faculty_code ?? '')),
                    'guest'      => (int) $f->faculty_type === 2,
                ];
            }
        }
        usort($out, fn ($a, $b) => $b['guest'] <=> $a['guest']);

        return $out;
    }

    /**
     * Persist the info-sheet details: Director / Joint Director / Participants
     * Profile (course-level), plus everything the printed weekly sheet needs that
     * no master models - notes, venue line, counsellor labels/rooms/cadres,
     * session moderators, language venues, the outdoor block and the signatory -
     * held per course, per week.
     */
    public function saveWeeklyInfo(Request $request)
    {
        abort_unless(
            $this->canEditWeeklyInfo((int) $request->input('course_id')),
            403,
            'You do not have permission to edit this course\'s info sheet.'
        );

        $validated = $request->validate([
            // exists: the save locks this course row first (below), so it must be there.
            'course_id'            => 'required|integer|exists:course_master,pk',
            'week_start'           => 'required|date',
            'director_name'        => 'nullable|string|max:255',
            'joint_director_name'  => 'nullable|string|max:255',
            'participants_profile' => 'nullable|string',
            'sheet_title'          => 'nullable|string|max:255',
            'mention_of_week'      => 'nullable|string',

            'venue_line'           => 'nullable|string|max:1000',
            'notes'                => 'nullable|array',
            'notes.*'              => 'nullable|string|max:1000',

            'outdoor_activities'   => 'nullable|string|max:2000',

            'language_venues'            => 'nullable|array',
            'language_venues.*.language' => 'nullable|string|max:100',
            'language_venues.*.venue'    => 'nullable|string|max:200',

            'venue_legend'                => 'nullable|array',
            'venue_legend.*.abbreviation' => 'nullable|string|max:20',
            'venue_legend.*.name'         => 'nullable|string|max:200',
            'faculty_legend_order'        => 'nullable|string|max:500',

            'counsellor_meta'          => 'nullable|array',
            'counsellor_meta.*.label'  => 'nullable|string|max:60',
            'counsellor_meta.*.venue'  => 'nullable|string|max:120',
            'counsellor_meta.*.cadres' => 'nullable|string|max:200',
            'counsellor_meta.*.order'  => 'nullable|integer|min:1|max:99',

            'guest_moderators'   => 'nullable|array',
            'guest_moderators.*' => 'nullable|string|max:200',

            'signatory_name'        => 'nullable|string|max:255',
            'signatory_designation' => 'nullable|string|max:255',
            // Y-m-d only: the column is a DATE, which strict MySQL refuses in the
            // other shapes 'date' admits (21-08-2026, 08/21/2026), and the editor's
            // <input type="date"> always posts Y-m-d.
            'signatory_date'        => 'nullable|date_format:Y-m-d',
        ]);

        $courseId = (int) $validated['course_id'];
        $weekStart = Carbon::parse($validated['week_start'])->startOfWeek(Carbon::MONDAY)->toDateString();

        // Blanks are dropped before storing: an empty row would otherwise print as
        // a numbered note with no text, or a language with no venue.
        $notes = array_values(array_filter(
            array_map(fn ($n) => trim((string) $n), $validated['notes'] ?? []),
            fn ($note) => $note !== ''
        ));

        $languages = array_values(array_filter(
            array_map(fn ($row) => [
                'language' => trim((string) ($row['language'] ?? '')),
                'venue'    => trim((string) ($row['venue'] ?? '')),
            ], $validated['language_venues'] ?? []),
            fn ($row) => $row['language'] !== ''
        ));

        $venueLegend = array_values(array_filter(
            array_map(fn ($row) => [
                'abbreviation' => trim((string) ($row['abbreviation'] ?? '')),
                'name'         => trim((string) ($row['name'] ?? '')),
            ], $validated['venue_legend'] ?? []),
            fn ($row) => $row['abbreviation'] !== ''
        ));

        // "BR, SW, VL" -> ["BR","SW","VL"]: the printed order of the faculty legend.
        $legendOrder = array_values(array_unique(array_filter(
            array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) ($validated['faculty_legend_order'] ?? ''))),
            fn ($c) => $c !== ''
        )));

        $counsellors = array_filter(
            array_map(fn ($row) => array_filter([
                'label'  => trim((string) ($row['label'] ?? '')),
                'venue'  => trim((string) ($row['venue'] ?? '')),
                'cadres' => trim((string) ($row['cadres'] ?? '')),
                'order'  => isset($row['order']) && $row['order'] !== '' ? (int) $row['order'] : '',
            ], fn ($v) => $v !== ''), $validated['counsellor_meta'] ?? [])
        );

        $moderators = array_filter(
            array_map(fn ($n) => trim((string) $n), $validated['guest_moderators'] ?? []),
            fn ($name) => $name !== ''
        );

        // Empty lists are stored as NULL so "not set" and "set to nothing" read
        // the same downstream.
        $payload = [
            'mention_of_week'       => $validated['mention_of_week'] ?? null,
            'venue_line'            => $validated['venue_line'] ?? null,
            'notes'                 => $notes ? json_encode($notes) : null,
            'outdoor_activities'    => $validated['outdoor_activities'] ?? null,
            'language_venues'       => $languages ? json_encode($languages) : null,
            'venue_legend'          => $venueLegend ? json_encode($venueLegend) : null,
            'faculty_legend_order'  => $legendOrder ? json_encode($legendOrder) : null,
            'counsellor_meta'       => $counsellors ? json_encode($counsellors) : null,
            'guest_moderators'      => $moderators ? json_encode($moderators) : null,
            'signatory_name'        => $validated['signatory_name'] ?? null,
            'signatory_designation' => $validated['signatory_designation'] ?? null,
            'signatory_date'        => $validated['signatory_date'] ?? null,
            'updated_at'            => now(),
        ];

        // One sheet is saved as a whole or not at all: the three tables are
        // written together. Saves of the same course are serialised on the
        // course_master row, locked first: course_coordinator_master has no
        // unique key on courses_master_pk, so without that lock two first saves
        // of a course could both see no coordinator row and both insert one.
        // The retry covers any deadlock InnoDB still reports.
        DB::transaction(function () use ($validated, $courseId, $weekStart, $payload) {
            DB::table('course_master')->where('pk', $courseId)->lockForUpdate()->first(['pk']);

            // Course-level personnel — update existing coordinator row(s) or create one.
            // created_date has no default, so a course without a coordinator row
            // could not be saved at all while the insert left it out.
            $personnel = [
                'director_name'       => $validated['director_name'] ?? null,
                'joint_director_name' => $validated['joint_director_name'] ?? null,
            ];
            if (DB::table('course_coordinator_master')->where('courses_master_pk', $courseId)->exists()) {
                DB::table('course_coordinator_master')->where('courses_master_pk', $courseId)->update($personnel);
            } else {
                DB::table('course_coordinator_master')->insert($personnel + [
                    'courses_master_pk' => $courseId,
                    'created_date'      => now(),
                ]);
            }

            // Participants profile lives on the course.
            DB::table('course_master')->where('pk', $courseId)->update([
                'participants_profile' => $validated['participants_profile'] ?? null,
                'sheet_title'          => trim((string) ($validated['sheet_title'] ?? '')) ?: null,
            ]);

            $existingNote = DB::table('course_week_notes')
                ->where('course_master_pk', $courseId)
                ->where('week_start', $weekStart)
                ->lockForUpdate()
                ->first();
            if ($existingNote) {
                DB::table('course_week_notes')->where('id', $existingNote->id)->update($payload);
            } else {
                DB::table('course_week_notes')->insert($payload + [
                    'course_master_pk' => $courseId,
                    'week_start'       => $weekStart,
                    'created_at'       => now(),
                ]);
            }
        }, 3);

        return response()->json(['status' => 'success', 'message' => 'Info-sheet details saved.']);
    }

    public function getGroupTypes(Request $request)
    {
        $courseName = $request->course_id; // Yahan course_id me course_name aa raha hai

        $groupTypes = DB::table('group_type_master_course_master_map as gmap')
            ->join('course_group_type_master as cgroup', 'gmap.type_name', '=', 'cgroup.pk')
            ->where('gmap.course_name', $courseName)
            ->where('cgroup.active_inactive', 1)
            ->where('gmap.active_inactive', 1)
            ->select(
                'gmap.pk',
                'gmap.group_name',
                'gmap.type_name as group_type_name',
                'cgroup.type_name',
            )
            ->get();
        // print_r($groupTypes);die;
        return response()->json($groupTypes);
    }
    function event_edit($id)
    {
        $event = CalendarEvent::findOrFail($id);
        $event->START_DATE = \Carbon\Carbon::parse($event->START_DATE)->format('Y-m-d');
        $event->END_DATE   = \Carbon\Carbon::parse($event->END_DATE)->format('Y-m-d');

        $facultyMaster = json_decode($event->faculty_master, true);
        $event->faculty_master = is_array($facultyMaster)
            ? $facultyMaster
            : ($event->faculty_master ? [$event->faculty_master] : []);

        $event->internal_faculty = json_decode($event->internal_faculty, true) ?? [];
        $event->faculty_details  = json_decode($event->faculty_details, true)  ?? [];
        $event->Faculty_feedback = json_decode($event->Faculty_feedback, true)  ?? [];

        return response()->json($event);

        // return response()->json($event);
    }
    public function editEventPage(Request $request, $hash)
    {
        $returnFilters = $this->guestTaClaimReturnFilters($request->query());
        $returnUrl = $returnFilters
            ? route('guest-ta-claim.claims.create', $returnFilters)
            : route('calendar.index');
        $id    = decrypt($hash);
        $event = CalendarEvent::findOrFail($id);
        $event->START_DATE = Carbon::parse($event->START_DATE)->format('Y-m-d');
        $event->END_DATE   = Carbon::parse($event->END_DATE)->format('Y-m-d');

        $fm = json_decode($event->faculty_master, true);
        $event->faculty_master   = is_array($fm) ? $fm : ($event->faculty_master ? [$event->faculty_master] : []);
        $event->internal_faculty = json_decode($event->internal_faculty, true) ?? [];
        $event->faculty_details  = json_decode($event->faculty_details,  true) ?? [];
        $event->Faculty_feedback = json_decode($event->Faculty_feedback,  true) ?? [];
        $event->group_name       = json_decode($event->group_name,        true) ?? [];

        $courseMaster = CourseMaster::where('course_master.active_inactive', 1)
            ->select('pk', 'course_name')
            ->get();

        $facultyMaster = FacultyMaster::where('active_inactive', 1)
            ->select('pk', 'faculty_type', 'full_name')
            ->orderBy('full_name')
            ->get();

        $subjects = SubjectModuleMaster::where('active_inactive', 1)
            ->select('pk', 'module_name')
            ->get();

        $venueMaster = VenueMaster::where('active_inactive', 1)
            ->select('venue_id', 'venue_name')
            ->orderBy('venue_name')
            ->get();

        $classSessionMaster = ClassSessionMaster::where('active_inactive', 1)
            ->select('pk', 'shift_name', 'shift_time', 'start_time', 'end_time')
            ->get();

        $sectors      = SectorMaster::query()->active()->get(['pk', 'sector_name']);
        $facultyRoles = ['Teaching', 'Sectional', 'Administration'];
        $markedGroups = $this->groupsWithMarkedAttendance($event);

        return view('admin.calendar.edit-event', compact(
            'event',
            'markedGroups',
            'courseMaster',
            'facultyMaster',
            'subjects',
            'venueMaster',
            'classSessionMaster',
            'sectors',
            'facultyRoles',
            'returnFilters',
            'returnUrl'
        ));
    }

    /**
     * Current groups of the session that already have attendance marked: group pk => OTs.
     *
     * Attendance is saved against the group, so removing one of these groups from the
     * session hides its attendance. The edit page asks for confirmation first.
     *
     * @return array<int, int>
     */
    private function groupsWithMarkedAttendance(CalendarEvent $event): array
    {
        return DB::table('course_student_attendance')
            ->where('timetable_pk', $event->pk)
            ->where('course_master_pk', $event->course_master_pk)
            ->where('status', '!=', '0') // a string: status is an ENUM
            ->whereIn('group_type_master_course_master_map_pk', CourseGroupTimetableMapping::where('timetable_pk', $event->pk)->select('group_pk'))
            ->groupBy('group_type_master_course_master_map_pk')
            ->selectRaw('group_type_master_course_master_map_pk as group_pk, COUNT(DISTINCT Student_master_pk) as ots')
            ->pluck('ots', 'group_pk')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    protected function guestTaClaimReturnFilters(array $input): ?array
    {
        $filters = [
            'course_id' => $input['return_course_id'] ?? null,
            'from' => $input['return_from'] ?? null,
            'to' => $input['return_to'] ?? null,
        ];
        $validator = \Illuminate\Support\Facades\Validator::make($filters, [
            'course_id' => ['required', 'string', 'max:64'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $validator->fails() ? null : $validator->validated();
    }

    public function update_event(Request $request, $hash)
    {
        abort_unless(hasRole('Training') || hasRole('Super Admin') || hasRole('Admin') || hasRole('Training MCTP Admin') || hasRole('Training IST') || hasRole('Training-Induction') || hasRole('Ta And Training'), 403);
        $id = decrypt($hash);
        $validated = $request->validate([
            'Course_name'      => 'required|integer',
            'subject_name'     => 'required|integer',
            'subject_module'   => 'required|integer',
            'topic'            => 'nullable|string',
            'group_type'       => 'required|string',
            'type_names'       => 'required|array|min:1',
            'type_names.*'     => 'required|integer',
            'faculty'          => 'required|array|min:1',
            'faculty.*'              => 'required|integer',
            'faculty_type'           => 'nullable|integer',
            'faculty_row_type'       => 'nullable|array',
            'faculty_role'           => 'nullable|array',
            'faculty_role.*'         => 'nullable|string|in:' . implode(',', \App\Services\Timetable\FacultySessionScope::FILTER_ROLES),
            'faculty_feedback_remark' => 'nullable|array',
            'faculty_feedback_rating' => 'nullable|array',
            'sector'                 => 'nullable|integer',
            'vanue'            => 'required|integer',
            'shift'            => 'required_if:shift_type,1',
            'start_time'       => 'required_if:shift_type,2',
            'end_time'         => 'required_if:shift_type,2',
            'start_datetime'   => 'nullable|date',
            'end_datetime'     => 'nullable|date',
            'break_type'       => 'nullable|in:tea,lunch,snacks',
            'break_start_time' => 'nullable',
            'break_end_time'   => 'nullable',
        ], [
            'type_names.required' => 'The Group type names field is required.',
            'type_names.min'      => 'Please select at least one Group type name.',
            'faculty.required'    => 'The Faculty field is required.',
            'faculty.min'         => 'Please select at least one Faculty.',
        ]);

        $facultyDetails = $this->buildFacultyDetails($request);

        $event = CalendarEvent::findOrFail($id);

        // Attendance may have been marked after the edit page was opened, so the page's
        // own warning is not enough. The reloaded page has the current counts and asks.
        $removed = array_diff_key($this->groupsWithMarkedAttendance($event), array_flip($request->type_names));
        if ($removed && ! $request->boolean('confirm_group_change')) {
            throw ValidationException::withMessages([
                'type_names' => 'Attendance of ' . array_sum($removed) . ' OT(s) is already marked for the group you are removing. Nothing was saved. Submit again to confirm the change.',
            ]);
        }

        $event->course_master_pk          = $request->Course_name;
        $event->subject_master_pk         = $request->subject_name;
        $event->subject_module_master_pk  = $request->subject_module;
        $event->subject_topic             = $request->topic;
        $event->course_group_type_master  = $request->group_type;
        $event->group_name                = json_encode(array_values($request->type_names ?? []));
        $event->faculty_master            = json_encode(array_values($request->input('faculty', [])));
        $event->faculty_type              = $request->faculty_type ?? ($facultyDetails[0]['faculty_type'] ?? null);
        $internalFaculty = $request->internal_faculty
            ?? collect($facultyDetails)->where('faculty_type', 1)->pluck('faculty_pk')->values()->all();
        $event->internal_faculty          = json_encode($internalFaculty ?? []);
        $event->faculty_details           = $facultyDetails ? json_encode($facultyDetails) : null;
        $event->sector_pk                 = $request->sector ?: null;
        $event->break_type                = $request->break_type ?: null;
        $event->break_start_time          = $request->break_start_time ?: null;
        $event->break_end_time            = $request->break_end_time ?: null;
        $event->is_break                  = ($request->break_type || $request->boolean('is_break')) ? 1 : 0;
        $event->venue_id                  = $request->vanue;
        $event->START_DATE                = Carbon::parse($request->start_datetime)->timezone('Asia/Kolkata')->format('Y-m-d');
        $event->END_DATE                  = Carbon::parse($request->start_datetime)->timezone('Asia/Kolkata')->format('Y-m-d');
        $event->session_type              = $request->shift_type;

        if ($request->shift_type == 1) {
            $event->full_day      = 0;
            $event->class_session = $request->shift;
        } else {
            $event->full_day      = $request->has('fullDayCheckbox') ? 1 : 0;
            $startTime = Carbon::parse($request->start_time)->format('h:i A');
            $endTime   = Carbon::parse($request->end_time)->format('h:i A');
            $event->class_session = $startTime . ' - ' . $endTime;
        }

        if ($facultyDetails) {
            $feedbacks = collect($facultyDetails)->pluck('feedback');
            $hasRemark = $feedbacks->contains('remark') || $feedbacks->contains('both');
            $hasRating = $feedbacks->contains('rating') || $feedbacks->contains('both');
            $event->feedback_checkbox = ($hasRemark || $hasRating) ? 1 : 0;
            $event->Ratting_checkbox  = $hasRating ? 1 : 0;
            $event->Remark_checkbox   = $hasRemark ? 1 : 0;
            $event->Faculty_feedback  = json_encode($facultyDetails);
        } else {
            $event->feedback_checkbox = $request->has('feedback_checkbox') ? 1 : 0;
            $event->Ratting_checkbox  = $request->has('ratingCheckbox') ? 1 : 0;
            $event->Remark_checkbox   = $request->has('remarkCheckbox') ? 1 : 0;
        }
        $event->Bio_attendance  = $request->boolean('bio_attendanceCheckbox') ? 1 : 0;
        $event->active_inactive = $request->active_inactive ?? 1;

        $event->save();
        CourseGroupTimetableMapping::where('timetable_pk', $event->pk)->delete();

        // ✅ Insert new mappings
        $group_pks = $request->type_names ?? [];

        foreach ($group_pks as $group_pk) {
            CourseGroupTimetableMapping::create([
                'group_pk' => $group_pk,
                'course_group_type_master' => $request->group_type,
                'Programme_pk' => $request->Course_name,
                'timetable_pk' => $event->pk,
            ]);
        }

        $this->syncSupportingFacultyFeedback($event, $facultyDetails);

        $returnFilters = $this->guestTaClaimReturnFilters($request->all());
        if ($returnFilters) {
            return redirect()->route('guest-ta-claim.claims.create', $returnFilters)
                ->with('gtc_success', 'Event updated successfully.');
        }

        return redirect()->route('calendar.index')->with('success', 'Event updated successfully.');
    }
    public function delete_event($id)
    {
        abort_unless(hasRole('Training') || hasRole('Super Admin') || hasRole('Admin') || hasRole('Training MCTP Admin') || hasRole('Training IST') || hasRole('Training-Induction'), 403);
        $event = CalendarEvent::findOrFail($id);
        $event->delete();
        return response()->json(['status' => 'success']);
    }

    public function feedbackList()
    {
        $user = auth()->user();
        $facultyPk = $user->user_id; // same as faculty_master.pk (agar alag ho to bataana)
        // echo $facultyPk; die;
        $data_course_id =  get_Role_by_course();
        $query = DB::table('timetable as t')
            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
            ->join('faculty_master as f', 't.faculty_master', '=', 'f.pk')
            ->join('subject_master as s', 't.subject_master_pk', '=', 's.pk')
            ->leftJoin('topic_feedback as tf', 'tf.timetable_pk', '=', 't.pk');
        $query->whereExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('topic_feedback as tf')
                ->whereColumn('tf.timetable_pk', 't.pk');
        });
        if ($data_course_id != '') {
            $query = $query->whereIn('t.course_master_pk', $data_course_id);
        }
        $query->select([
            't.pk as event_id',
            'c.course_name',
            'f.full_name as faculty_name',
            's.subject_name',
            't.subject_topic',
            DB::raw('ROUND(AVG(tf.rating), 1) as average_rating'),
        ])
            ->groupBy('t.pk', 'c.course_name', 'f.full_name', 's.subject_name', 't.subject_topic');

        // ✅ Faculty ko sirf apna data dikhana
        if (hasRole('Internal Faculty') || hasRole('Guest Faculty')) {
            $query->where('t.faculty_master', $facultyPk);
        }

        // ✅ Admin ko sabka dikhe
        $events = $query->orderByDesc('t.pk')->paginate(10);
        $activeEvents = $events; // For blade compatibility
        $archivedEvents = null; // Provided to avoid undefined variable in blade

        // Filters: courses, faculties, subjects (for dropdowns)
        $courses = CourseMaster::where('active_inactive', 1);
        if (!empty($data_course_id)) {
            $courses->whereIn('pk', $data_course_id);
        }
        $courses = $courses->select(['pk as id', 'course_name as name'])
            ->orderBy('course_name')
            ->get();

        $faculties = FacultyMaster::where('active_inactive', 1)
            ->select(['pk as id', 'full_name as name'])
            ->orderBy('full_name')
            ->get();

        $subjects = SubjectMaster::where('active_inactive', 1)
            ->select(['pk as id', 'subject_name as name'])
            ->orderBy('subject_name')
            ->get();

        return view('admin.feedback.index', compact('activeEvents', 'archivedEvents', 'events', 'courses', 'faculties', 'subjects'));
    }
    public function getEventFeedback($id)
    {
        $user = auth()->user();
        $facultyPk = $user->user_id;

        $query = DB::table('topic_feedback as tf')
            ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
            ->select([
                'tf.rating',
                'tf.remark',
                'tf.presentation',
                'tf.content'
            ])
            ->where('tf.timetable_pk', $id);

        // Faculty ko sirf apna timetable ka feedback dikhana
        if (hasRole('Faculty')) {
            $query->where('t.faculty_master', $facultyPk);
        }

        return response()->json($query->get());
    }

    public function allFeedback()
    {
        $user = auth()->user();
        $facultyPk = $user->user_id;

        $query = DB::table('topic_feedback as tf')
            ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
            ->join('faculty_master as f', 't.faculty_master', '=', 'f.pk')
            ->select([
                't.pk as event_id',
                'c.course_name',
                'f.full_name as faculty_name',
                't.subject_topic',
                'tf.rating',
                'tf.remark',
                'tf.presentation',
                'tf.content',
                'tf.created_date'
            ]);

        // Faculty ko sirf apna feedback dikhana
        if (hasRole('Internal Faculty') || hasRole('Guest Faculty')) {
            $query->where('t.faculty_master', $facultyPk);
        }

        // Admin ko sabka dikhe
        return response()->json($query->orderByDesc('tf.created_date')->get());
    }

    /**
     * Resolve the authenticated student's full name (first + middle + last) from
     * student_master, keyed by the auth user_id (= student_master.pk). Falls back
     * to the login username. Used by the three feedback screens so the blade can
     * show whose account the listing belongs to.
     */
    private function feedbackStudentFullName($student_pk): string
    {
        $name = DB::table('student_master')
            ->where('pk', $student_pk)
            ->selectRaw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(middle_name,''),' ',COALESCE(last_name,''))) as full_name")
            ->value('full_name');

        return $name !== null && trim($name) !== '' ? $name : (string) (auth()->user()->user_name ?? '');
    }

    public function studentFeedback()
    {
        // user_id is a student_master.pk only for an Officer Trainee login
        // (user_category 'S'); for staff and faculty it can equal some trainee's
        // pk. Same rule as studentFacultyFeedback() (PR #334 F-034).
        abort_unless(auth_student_master_pk() !== null, 403); // the one trainee identity rule (PR #334 F-074)

        try {
            $student_pk = auth()->user()->user_id;
            $sessionEndRaw = "
                CASE
                    WHEN t.class_session LIKE '% - %' THEN
                        STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                    WHEN t.class_session LIKE '% to %' THEN
                        STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                    ELSE NULL
                END as session_end_time
            ";
            $sessionEndTimeoutRaw = "
                TIMESTAMP(
                    t.END_DATE,
                    CASE
                        WHEN t.class_session LIKE '% - %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                        WHEN t.class_session LIKE '% to %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                        ELSE NULL
                    END
                ) <= NOW()
            ";
            $commonSelect = [
                't.pk as timetable_pk',
                't.subject_topic',
                't.Ratting_checkbox',
                't.feedback_checkbox',
                't.Remark_checkbox',
                't.faculty_details',
                't.faculty_master as faculty_json',
                'f.pk as faculty_pk',
                'f.full_name as faculty_name',
                'c.course_name',
                DB::raw('t.START_DATE as from_date'),
                't.class_session',
                DB::raw($sessionEndRaw),
            ];

            // OLD LOGIC: timetables from old backend — faculty in faculty_master field, no faculty_details
            $oldPendingQuery = DB::table('timetable as t')
                ->select(array_merge($commonSelect, [DB::raw("IFNULL(v.venue_name, '') as venue_name")]))
                // Join the pre-expanded (session, faculty) pairs instead of cross-joining every
                // faculty_master row and testing JSON_CONTAINS on each — see
                // self::OLD_FACULTY_JSON_TABLE for why this shape and what it preserves.
                ->join(DB::raw(self::OLD_FACULTY_JSON_TABLE), 'fj.timetable_pk', '=', 't.pk')
                ->join('faculty_master as f', 'f.pk', '=', DB::raw('fj.faculty_pk'))
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->join('student_master_course__map as smcm', function ($join) use ($student_pk) {
                    $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                        ->where('smcm.student_master_pk', '=', $student_pk)
                        ->where('smcm.active_inactive', '=', 1);
                })
                ->where('t.feedback_checkbox', 1)
                ->where(function ($q) {
                    $q->whereNull('t.faculty_details')
                      ->orWhere('t.faculty_details', '')
                      ->orWhereRaw('NOT JSON_VALID(t.faculty_details)');
                })
                ->whereNotExists(function ($sub) use ($student_pk) {
                    $sub->select(DB::raw(1))
                        ->from('topic_feedback as tf')
                        ->whereColumn('tf.timetable_pk', 't.pk')
                        ->where('tf.student_master_pk', $student_pk)
                        ->whereColumn('tf.faculty_pk', 'f.pk')
                        ->where('tf.is_submitted', 1);
                })
                ->whereRaw($sessionEndTimeoutRaw);

            // NEW LOGIC: timetables from new backend — faculty in faculty_details JSON with role=Teaching
            $newPendingQuery = DB::table('timetable as t')
                ->select(array_merge($commonSelect, ['v.venue_name']))
                // Same rewrite as the old-logic branch — see self::TEACHING_FACULTY_JSON_TABLE,
                // which also applies the role = 'Teaching' filter.
                ->join(DB::raw(self::TEACHING_FACULTY_JSON_TABLE), 'fd.timetable_pk', '=', 't.pk')
                ->join('faculty_master as f', 'f.pk', '=', DB::raw('fd.faculty_pk'))
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->join('student_master_course__map as smcm', function ($join) use ($student_pk) {
                    $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                        ->where('smcm.student_master_pk', '=', $student_pk)
                        ->where('smcm.active_inactive', '=', 1);
                })
                ->where('t.feedback_checkbox', 1)
                ->whereRaw('JSON_VALID(t.faculty_details) = 1')
                ->join('course_student_attendance as csa', function ($join) use ($student_pk) {
                    $join->on('csa.timetable_pk', '=', 't.pk')
                        ->where('csa.Student_master_pk', '=', $student_pk)
                        ->where('csa.status', '1');
                })
                ->whereNotExists(function ($sub) use ($student_pk) {
                    $sub->select(DB::raw(1))
                        ->from('topic_feedback as tf')
                        ->whereColumn('tf.timetable_pk', 't.pk')
                        ->where('tf.student_master_pk', $student_pk)
                        ->whereColumn('tf.faculty_pk', 'f.pk')
                        ->where('tf.is_submitted', 1);
                })
                ->whereRaw($sessionEndTimeoutRaw);

            if (hasRole('Student-OT')) {
                $newPendingQuery
                    ->join('course_group_timetable_mapping as cgtm', 'cgtm.timetable_pk', '=', 't.pk')
                    ->join('student_course_group_map as scgm', function ($join) use ($student_pk) {
                        $join->on('scgm.group_type_master_course_master_map_pk', '=', 'cgtm.group_pk')
                             ->where('scgm.student_master_pk', $student_pk);
                    });
            }

            $pendingData = $oldPendingQuery->get()
                ->merge($newPendingQuery->get())
                ->unique(function ($item) {
                    return $item->timetable_pk . '_' . $item->faculty_pk;
                })
                ->sortBy('from_date')
                ->values()
                ->map(function ($item) {
                    $item->faculty_feedback_type = $this->resolveFacultyFeedbackType($item->faculty_details, $item->faculty_pk);
                    return $item;
                });

            $submittedData = DB::table('topic_feedback as tf')
                ->select([
                    'tf.pk as feedback_pk',
                    'tf.timetable_pk',
                    'tf.topic_name',
                    'tf.presentation',
                    'tf.content',
                    'tf.remark',
                    'tf.rating',
                    'tf.is_submitted',
                    'tf.created_date',
                    'tf.faculty_pk',
                    't.subject_topic',
                    // Get faculty name from faculty_master using tf.faculty_pk
                    'fm.full_name as faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                    't.Ratting_checkbox',
                    't.Remark_checkbox',
                ])
                ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk') // JOIN ON tf.faculty_pk
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->where('tf.student_master_pk', $student_pk)
                ->where('tf.is_submitted', 1)
                ->orderByDesc('tf.created_date')
                ->get();

            $payload = [
                'username' => auth()->user()->user_name,
            ];

            $encrypted = Crypt::encryptString(json_encode($payload));

            $otUrl = route('feedback.get.studentFacultyFeedback', ['data' => $encrypted]);

            $authFullName = $this->feedbackStudentFullName($student_pk);

            return view('admin.feedback.student_feedback', compact(
                'pendingData',
                'submittedData',
                'otUrl',
                'authFullName'
            ));
        } catch (\Throwable $e) {
            logger()->error('Error in studentFeedback: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }

    public function studentFacultyFeedback(Request $request)
    {
        try {
            // Allow authenticated users (from dashboard) OR token-based access (from external links)
            if ($request->has('token')) {
                // ================= TOKEN AUTH =================
                $key = config('services.moodle.key');
                $iv  = config('services.moodle.iv');

                $username = openssl_decrypt(
                    base64_decode($request->token),
                    'AES-128-CBC',
                    $key,
                    0,
                    $iv
                );

                if (!$username) {
                    abort(403, 'Invalid token');
                }

                $user = User::where('user_name', trim($username))->firstOrFail();
                Auth::login($user);
            } elseif (!Auth::check()) {
                abort(403, 'Missing token or authentication');
            }
            // If no token but already authenticated, continue with current user

            // user_id is a student_master.pk only for an Officer Trainee login
            // (user_category 'S'); for staff and faculty it is an employee /
            // faculty pk that can equal some trainee's pk. Refuse rather than
            // show that trainee's submitted feedback.
            abort_unless(auth_student_master_pk() !== null, 403); // the one trainee identity rule (PR #334 F-074)

            $student_pk = auth()->user()->user_id;

            // ================= PENDING FEEDBACK =================
            $pendingQuery = DB::table('timetable as t')
                ->select([
                    't.pk as timetable_pk',
                    't.subject_topic',
                    't.Ratting_checkbox',
                    't.feedback_checkbox',
                    't.Remark_checkbox',
                    't.faculty_details',
                    't.faculty_master as faculty_json', // Keep original JSON
                    'f.pk as faculty_pk', // Get individual faculty PK
                    'f.full_name as faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                    DB::raw("
                    STR_TO_DATE(
                        TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                        '%h:%i %p'
                    ) as session_end_time
                "),
                ])
                // ===== FACULTY (JSON + SINGLE VALUE SUPPORT) =====
                ->leftJoin('faculty_master as f', function ($join) {
                    $join->whereRaw("
                    (
                        JSON_VALID(t.faculty_master)
                        AND JSON_CONTAINS(
                            t.faculty_master,
                            JSON_QUOTE(CAST(f.pk AS CHAR))
                        )
                    )
                    OR
                    (
                        NOT JSON_VALID(t.faculty_master)
                        AND CAST(t.faculty_master AS CHAR) = CAST(f.pk AS CHAR)
                    )
                ");
                })
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->join('student_master_course__map as smcm', function ($join) use ($student_pk) {
                    $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                        ->where('smcm.student_master_pk', $student_pk)
                        ->where('smcm.active_inactive', 1);
                })
                ->join('course_student_attendance as csa', function ($join) use ($student_pk) {
                    $join->on('csa.timetable_pk', '=', 't.pk')
                        ->where('csa.Student_master_pk', $student_pk)
                        ->where('csa.status', '1');
                })
                ->where('t.feedback_checkbox', 1)
                ->where('t.active_inactive', 1)
                // Only show Teaching-role faculty at OT end — strict filter.
                ->whereRaw("
                    JSON_VALID(t.faculty_details) = 1
                    AND JSON_CONTAINS(
                        t.faculty_details,
                        JSON_OBJECT('faculty_pk', f.pk, 'role', 'Teaching')
                    ) = 1
                ")
                ->whereNotExists(function ($sub) use ($student_pk) {
                    $sub->select(DB::raw(1))
                        ->from('topic_feedback as tf')
                        ->whereColumn('tf.timetable_pk', 't.pk')
                        ->where('tf.student_master_pk', $student_pk)
                        ->where('tf.faculty_pk', DB::raw('f.pk')) // Check for this specific faculty
                        ->where('tf.is_submitted', 1);
                })
                ->whereRaw("
                TIMESTAMP(
                    t.END_DATE,
                    STR_TO_DATE(
                        TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                        '%h:%i %p'
                    )
                ) <= NOW()
            ");

            // ===== OT GROUP FILTER =====
            if (hasRole('Student-OT')) {
                $pendingQuery
                    ->join('course_group_timetable_mapping as cgtm', 'cgtm.timetable_pk', '=', 't.pk')
                    ->join('student_course_group_map as scgm', 'scgm.group_type_master_course_master_map_pk', '=', 'cgtm.group_pk')
                    ->where('scgm.student_master_pk', $student_pk);
            }

            $pendingData = $pendingQuery
                ->orderBy('t.START_DATE', 'asc')
                ->orderBy('session_end_time', 'asc')
                ->get()
                ->unique(fn($item) => $item->timetable_pk . '_' . $item->faculty_pk)
                ->map(function ($item) {
                    $item->faculty_feedback_type = $this->resolveFacultyFeedbackType($item->faculty_details, $item->faculty_pk);
                    return $item;
                })
                ->values();

            // ================= SUBMITTED FEEDBACK =================
            $submittedData = DB::table('topic_feedback as tf')
                ->select([
                    'tf.pk as feedback_pk',
                    'tf.timetable_pk',
                    'tf.topic_name',
                    'tf.presentation',
                    'tf.content',
                    'tf.remark',
                    'tf.rating',
                    'tf.is_submitted',
                    'tf.created_date',
                    'tf.faculty_pk',
                    't.subject_topic',
                    // Get faculty name from faculty_master using tf.faculty_pk
                    'fm.full_name as faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                    't.Ratting_checkbox',
                    't.Remark_checkbox',
                ])
                ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk') // JOIN ON tf.faculty_pk
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->where('tf.student_master_pk', $student_pk)
                ->where('tf.is_submitted', 1)
                ->orderByDesc('tf.created_date')
                ->get();

            $authFullName = $this->feedbackStudentFullName($student_pk);

            return view(
                'admin.feedback.student_feedback',
                compact('pendingData', 'submittedData', 'authFullName')
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            // A 403 must stay a 403, not become a redirect back.
            throw $e;
        } catch (\Throwable $e) {
            logger()->error('Error in studentFacultyFeedback: ' . $e->getMessage());
            return back()->with('error', 'Something went wrong');
        }
    }

 /**
  * Student session-feedback listing, doubling as the SSO entry point.
  *
  * An external site (e.g. Moodle) redirects here with ?username=<user_name>.
  * On that first hop we log the user in, stash the username in the session,
  * then redirect back to this same route WITHOUT the query string so the
  * username never lingers in the address bar. The clean follow-up request is
  * authenticated (via the session) and renders the listing.
  *
  * SECURITY: the username arrives in plaintext, so anyone can impersonate any
  * user simply by editing the query string. This is intentional for now per
  * request. Before exposing this beyond a trusted/internal redirect, switch to
  * an encrypted token like studentFacultyFeedback() does.
  */
 public function studentFeedback_url(Request $request)
  {
        // SSO hop: ?username=<user_name> present → log in, stash, strip the query.
        if ($request->filled('username')) {
            $username = trim((string) $request->query('username'));

            $user = User::where('user_name', $username)->firstOrFail();
            Auth::login($user);

            // Keep the username available in the session for downstream use.
            session(['feedback_username' => $username]);

            // Redirect to the same route with no query string → clean URL.
            return redirect()->route('feedback.get.studentFeedbackUrl');
        }

        // Clean request: ensure we have an authenticated user. Fall back to the
        // username stashed on the SSO hop if the session somehow lost the login.
        if (!auth()->check() && ($stashed = session('feedback_username'))) {
            if ($user = User::where('user_name', trim($stashed))->first()) {
                Auth::login($user);
            }
        }

        if (!auth()->check()) {
            return redirect()->route('login');
        }

        try {
            $student_pk = auth()->user()->user_id;
            $pendingQuery = DB::table('timetable as t')
                ->select([
                    't.pk as timetable_pk',
                    't.subject_topic',
                    't.Ratting_checkbox',
                    't.feedback_checkbox',
                    't.Remark_checkbox',
                    't.faculty_details',
                    't.faculty_master as faculty_json', // Keep original JSON
                    'f.pk as faculty_pk', // Get individual faculty PK
                    'f.full_name as faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                    // Add field to extract session end time for sorting (handles both "HH:MM AM - HH:MM PM" and "HH:MM to HH:MM")
                    DB::raw("
                    CASE
                        WHEN t.class_session LIKE '% - %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                        WHEN t.class_session LIKE '% to %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                        ELSE NULL
                    END as session_end_time
                ")
                ])
                ->leftJoin('faculty_master as f', function ($join) {
                    $join->whereRaw("
                    (
                        JSON_VALID(t.faculty_master)
                        AND JSON_CONTAINS(
                            t.faculty_master,
                            JSON_QUOTE(CAST(f.pk AS CHAR))
                        )
                    )
                    OR
                    (
                        NOT JSON_VALID(t.faculty_master)
                        AND CAST(t.faculty_master AS CHAR) = CAST(f.pk AS CHAR)
                    )
                ");
                })
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->join('student_master_course__map as smcm', function ($join) use ($student_pk) {
                    $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                        ->where('smcm.student_master_pk', '=', $student_pk)
                        ->where('smcm.active_inactive', '=', 1);
                })
                ->where('t.feedback_checkbox', 1)
                ->join('course_student_attendance as csa', function ($join) use ($student_pk) {
                    $join->on('csa.timetable_pk', '=', 't.pk')
                        ->where('csa.Student_master_pk', '=', $student_pk)
                        ->where('csa.status', '1');
                })
                ->whereNotExists(function ($sub) use ($student_pk) {
                    $sub->select(DB::raw(1))
                        ->from('topic_feedback as tf')
                        ->whereColumn('tf.timetable_pk', 't.pk')
                        ->where('tf.student_master_pk', $student_pk)
                        ->where('tf.faculty_pk', DB::raw('f.pk')) // Check for this specific faculty
                        ->where('tf.is_submitted', 1);
                })
                // Only show Teaching-role faculty — strict filter.
                ->whereRaw("
                    JSON_VALID(t.faculty_details) = 1
                    AND JSON_CONTAINS(
                        t.faculty_details,
                        JSON_OBJECT('faculty_pk', f.pk, 'role', 'Teaching')
                    ) = 1
                ")
                // Show only sessions whose end time has passed (handles both "HH:MM AM - HH:MM PM" and "HH:MM to HH:MM")
                ->whereRaw("
                TIMESTAMP(
                    t.END_DATE,
                    CASE
                        WHEN t.class_session LIKE '% - %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                        WHEN t.class_session LIKE '% to %' THEN
                            STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                        ELSE NULL
                    END
                ) <= NOW()
            ");

            if (hasRole('Student-OT')) {
                $pendingQuery
                    ->join('course_group_timetable_mapping as cgtm', 'cgtm.timetable_pk', '=', 't.pk')
                    ->join('student_course_group_map as scgm', 'scgm.group_type_master_course_master_map_pk', '=', 'cgtm.group_pk')
                    ->where('scgm.student_master_pk', $student_pk);
            }

            $pendingData = $pendingQuery
                ->orderBy('t.START_DATE', 'asc')
                ->orderBy('session_end_time', 'asc')
                ->get()
                ->unique(function ($item) {
                    // Ensure each faculty-timetable combination is unique
                    return $item->timetable_pk . '_' . $item->faculty_pk;
                })
                ->map(function ($item) {
                    $item->faculty_feedback_type = $this->resolveFacultyFeedbackType($item->faculty_details, $item->faculty_pk);
                    return $item;
                })
                ->values(); // Reset array keys

            $submittedData = DB::table('topic_feedback as tf')
                ->select([
                    'tf.pk as feedback_pk',
                    'tf.timetable_pk',
                    'tf.topic_name',
                    'tf.presentation',
                    'tf.content',
                    'tf.remark',
                    'tf.rating',
                    'tf.is_submitted',
                    'tf.created_date',
                    'tf.faculty_pk',
                    't.subject_topic',
                    // Get faculty name from faculty_master using tf.faculty_pk
                    'fm.full_name as faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                    't.Ratting_checkbox',
                    't.Remark_checkbox',
                ])
                ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk') // JOIN ON tf.faculty_pk
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->where('tf.student_master_pk', $student_pk)
                ->where('tf.is_submitted', 1)
                ->orderByDesc('tf.created_date')
                ->get();

            $payload = [
                'username' => auth()->user()->user_name,
            ];

            $encrypted = Crypt::encryptString(json_encode($payload));

            $otUrl = route('feedback.get.studentFacultyFeedback', ['data' => $encrypted]);

            $authFullName = $this->feedbackStudentFullName($student_pk);

            return view('admin.feedback.student_feedback_url', compact(
                'pendingData',
                'submittedData',
                'otUrl',
                'authFullName'
            ));
        } catch (\Throwable $e) {
            logger()->error('Error in studentFeedback: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }




    // public function submitFeedback(Request $request)
    // {
    //     $request->validate([
    //         'timetable_pk' => 'required|array|min:1',
    //     ]);

    //     $studentId = auth()->user()->user_id;
    //     $now = now();

    //     // 👇 If individual button clicked
    //     if ($request->has('submit_index')) {
    //         $indexes = [$request->submit_index];
    //     }
    //     // 👇 Bulk submit
    //     else {
    //         $indexes = array_keys($request->timetable_pk);
    //     }

    //     $inserted = 0;

    //     foreach ($indexes as $i) {

    //         $content      = $request->content[$i] ?? null;
    //         $presentation = $request->presentation[$i] ?? null;
    //         $remarks      = $request->remarks[$i] ?? null;

    //         // ⛔ Skip empty rows
    //         if (empty($content) && empty($presentation) && empty($remarks)) {
    //             continue;
    //         }

    //         // ✅ Validate only filled fields
    //         $rules = [];
    //         if ($content) {
    //             $rules["content.$i"] = 'in:1,2,3,4,5';
    //         }
    //         if ($presentation) {
    //             $rules["presentation.$i"] = 'in:1,2,3,4,5';
    //         }
    //         if ($remarks) {
    //             $rules["remarks.$i"] = 'string|max:255';
    //         }

    //         if ($rules) {
    //             $request->validate($rules);
    //         }

    //         DB::table('topic_feedback')->insert([
    //             'timetable_pk'      => $request->timetable_pk[$i],
    //             'student_master_pk' => $studentId,
    //             'topic_name'        => $request->topic_name[$i] ?? '',
    //             'faculty_pk'        => $request->faculty_pk[$i] ?? null,
    //             'content'           => $content,
    //             'presentation'      => $presentation,
    //             'remark'            => $remarks,
    //             'created_date'      => $now,
    //             'modified_date'     => $now,
    //         ]);

    //         $inserted++;
    //     }

    //     if ($inserted === 0) {
    //         return back()->withErrors(['error' => 'Please fill at least one feedback before submitting.']);
    //     }

    //     return back()->with('success', 'Feedback submitted successfully!');
    // }

    public function submitFeedback(Request $request)
    {

        // dd($request->all());
        $request->validate([
            'timetable_pk' => 'required|array|min:1',
        ]);

        // Same rule as studentFacultyFeedback(): only a trainee's user_id is a
        // student_master.pk.
        abort_unless(auth_student_master_pk() !== null, 403); // the one trainee identity rule (PR #334 F-074)

        $studentId = auth()->user()->user_id;
        $now = now();

        $indexes = $request->has('submit_index')
            ? [$request->submit_index]
            : array_keys($request->timetable_pk);

        $inserted = 0;
        $errors = [];

        foreach ($indexes as $i) {
            // Get the combined timetable_pk_faculty_pk value
            $combinedPk = $request->timetable_pk[$i] ?? null;

            if (!$combinedPk || strpos($combinedPk, '_') === false) {
                $errors[] = "Invalid feedback data at index $i";
                continue;
            }

            // Split the combined PK
            list($timetablePk, $facultyPk) = explode('_', $combinedPk, 2);

            if (!$timetablePk || !$facultyPk) {
                $errors[] = "Missing timetable or faculty information at index $i";
                continue;
            }

            // Check if feedback already exists for this specific combination
            $existingFeedback = DB::table('topic_feedback')
                ->where('timetable_pk', $timetablePk)
                ->where('student_master_pk', $studentId)
                ->where('faculty_pk', $facultyPk)
                ->where('is_submitted', 1)
                ->first();

            if ($existingFeedback) {
                $errors[] = "Feedback already submitted for this faculty";
                continue;
            }

            // Get rating values
            $content = $request->content[$i] ?? null;
            $presentation = $request->presentation[$i] ?? null;
            $remarks = $request->remarks[$i] ?? null;
            $ratingCheckbox = $request->Ratting_checkbox[$i] ?? 0;
            $remarkCheckbox = $request->Remark_checkbox[$i] ?? 0;

            // A row with no rating and no remark: on a bulk submit it is a session the student
            // has not done yet (skipped); on an individual submit it is an error (stored, it
            // would close the session with empty feedback for good) - except when the faculty
            // takes no feedback ("none"): that row shows no field, so empty is its only submit.
            if (!$content && !$presentation && empty(trim((string) $remarks))) {
                if (!$request->has('submit_index')) {
                    continue;
                }
                $facultyDetails = DB::table('timetable')->where('pk', $timetablePk)->value('faculty_details');
                if ($this->resolveFacultyFeedbackType($facultyDetails, (int) $facultyPk) !== 'none') {
                    $errors[] = 'Please give a rating or a remark before submitting';
                    continue;
                }
            }

            // Validate that ratings are provided if rating checkbox is enabled
            if ($ratingCheckbox == 1) {
                if (!$content && !$presentation) {
                    $errors[] = "Please provide content or presentation rating";
                    continue;
                }
            }

            // Validate that remarks are provided if remark checkbox is enabled
            // if ($remarkCheckbox == 1 && empty($remarks)) {
            //     $errors[] = "Please provide remarks";
            //     continue;
            // }

            // Calculate overall rating
            $overallRating = null;
            if ($content && $presentation) {
                $overallRating = ($content + $presentation) / 2;
            } elseif ($content) {
                $overallRating = $content;
            } elseif ($presentation) {
                $overallRating = $presentation;
            }

            // Insert the feedback
            DB::table('topic_feedback')->insert([
                'timetable_pk' => $timetablePk,
                'student_master_pk' => $studentId,
                'topic_name' => $request->topic_name[$i] ?? '',
                'faculty_pk' => $facultyPk,
                'content' => $content,
                'presentation' => $presentation,
                'remark' => $remarks,
                'rating' => $overallRating,
                'is_submitted' => 1,
                'created_date' => $now,
                'modified_date' => $now,
            ]);

            $inserted++;
        }

        // New feedback invalidates the cached report lookups (faculty lists, topic lists,
        // pending counters). Bumping the generation once after the loop is enough — it
        // retires every cached entry at a stroke.
        if ($inserted > 0) {
            FeedbackReportCache::bust();
        }

        // Summarise errors: show each distinct reason once with a count, so the
        // flash message stays short instead of repeating the same line per row.
        $errorSummary = '';
        if (!empty($errors)) {
            $errorSummary = collect($errors)
                ->countBy()
                ->map(fn($count, $reason) => $count > 1 ? "$reason ($count)" : $reason)
                ->implode('; ');
        }

        if ($inserted === 0) {
            $errorMessage = $errorSummary !== '' ? $errorSummary : 'Please submit at least one feedback.';
            return back()->withErrors([
                'error' => $errorMessage
            ]);
        }

        // If some succeeded but some failed
        if (!empty($errors) && $inserted > 0) {
            $failedCount = count($errors);
            $successMessage = "Successfully submitted $inserted feedback(s). " .
                "$failedCount item(s) failed: $errorSummary";
            return back()->with('success', $successMessage);
        }

        return back()->with('success', 'Feedback submitted successfully.');
    }

    /**
     * Build ISO start/end for FullCalendar (timed slots in week view).
     */
    private function resolveFullCalendarEventTiming($event, $sessionMastersByShiftTime): array
    {
        $dateStart = Carbon::parse($event->START_DATE)->toDateString();
        $dateEnd = Carbon::parse($event->END_DATE ?: $event->START_DATE)->toDateString();

        if (!empty($event->full_day) && (int) $event->full_day === 1) {
            return $this->allDayFullCalendarRange($dateStart, $dateEnd);
        }

        $timeRangeStr = trim((string) ($event->class_session ?? ''));

        if ((int) ($event->session_type ?? 0) === 1 && $timeRangeStr !== '') {
            $master = $sessionMastersByShiftTime->get($timeRangeStr)
                ?? $sessionMastersByShiftTime->firstWhere('pk', $timeRangeStr);
            if ($master) {
                if (!empty($master->start_time) && !empty($master->end_time)) {
                    $timeRangeStr = trim($master->start_time) . ' - ' . trim($master->end_time);
                } elseif (!empty($master->shift_time)) {
                    $timeRangeStr = trim($master->shift_time);
                }
            }
        }

        $times = $this->parseClassSessionTimeRange($timeRangeStr);
        if ($times) {
            $startDateTime = $dateStart . 'T' . $times['start'];
            $endDateTime = $dateEnd . 'T' . $times['end'];

            if ($times['end'] <= $times['start'] && $dateStart === $dateEnd) {
                $endDateTime = Carbon::parse($dateEnd)->addDay()->format('Y-m-d') . 'T' . $times['end'];
            }

            return [
                'start' => $startDateTime,
                'end' => $endDateTime,
                'allDay' => false,
            ];
        }

        return $this->allDayFullCalendarRange($dateStart, $dateEnd);
    }

    private function allDayFullCalendarRange(string $dateStart, string $dateEnd): array
    {
        $end = Carbon::parse($dateEnd)->addDay()->format('Y-m-d');

        return [
            'start' => $dateStart,
            'end' => $end,
            'allDay' => true,
        ];
    }

    /**
     * @return array{start: string, end: string}|null 24h times as H:i:s
     */
    private function parseClassSessionTimeRange(string $timeRangeStr): ?array
    {
        if ($timeRangeStr === '' || !preg_match('/[-–—]/u', $timeRangeStr)) {
            return null;
        }

        $parts = preg_split('/\s*[-–—]\s*/u', $timeRangeStr, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $start = $this->parseTimeTo24Hour(trim($parts[0]));
        $end = $this->parseTimeTo24Hour(trim($parts[1]));

        if (!$start || !$end) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    private function parseTimeTo24Hour(string $timeStr): ?string
    {
        try {
            return Carbon::parse($timeStr)->format('H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    // =========================================================
    // FACULTY INTERNAL FEEDBACK
    // =========================================================

    public function facultyInternalFeedback(Request $request)
    {
        try {
            // Admin can pass ?faculty_pk=X to view any faculty's feedback
            $isAdminRole = hasRole('Super Admin') || hasRole('Admin') || hasRole('Training') || hasRole('Super-Admin');

            if ($request->filled('faculty_pk') && $isAdminRole) {
                $supporting_faculty_pk = (int) $request->faculty_pk;
            } else {
                $supporting_faculty_pk = get_auth_faculty_master_pk();
            }

            // Only true admins (with no faculty record) see all data; a faculty whose
            // pk lookup fails gets an empty result set, not everyone else's data.
            $isAdmin = $isAdminRole && !$supporting_faculty_pk;

            // ================= PENDING FEEDBACK =================
            $pendingQuery = DB::table('supporting_faculty_feedback as sff')
                ->select([
                    'sff.pk as feedback_pk',
                    'sff.timetable_pk',
                    'sff.main_faculty_master_pk',
                    'sff.supporting_faculty_master_pk',
                    'fm.full_name as main_faculty_name',
                    'sf.full_name as supporting_faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    't.subject_topic',
                    't.class_session',
                    't.Ratting_checkbox',
                    't.Remark_checkbox',
                    't.faculty_details',
                    DB::raw('t.START_DATE as from_date'),
                ])
                ->join('timetable as t', 'sff.timetable_pk', '=', 't.pk')
                ->join('faculty_master as fm', 'sff.main_faculty_master_pk', '=', 'fm.pk')
                ->join('faculty_master as sf', 'sff.supporting_faculty_master_pk', '=', 'sf.pk')
                ->join('course_master as c', 'sff.course_master_pk', '=', 'c.pk')
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->where('sff.is_submitted', 0)
                ->where('sff.active_inactive', 1);

            if (!$isAdmin) {
                $pendingQuery->where('sff.supporting_faculty_master_pk', $supporting_faculty_pk)
                    ->whereRaw("
                        TIMESTAMP(
                            t.END_DATE,
                            CASE
                                WHEN t.class_session LIKE '% - %' THEN
                                    STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                                WHEN t.class_session LIKE '% to %' THEN
                                    STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                                ELSE NULL
                            END
                        ) <= NOW()
                    ");
            }

            $pendingData = $pendingQuery->orderBy('t.START_DATE', 'asc')->get()
                ->map(function ($item) {
                    $item->faculty_feedback_type = $this->resolveFacultyFeedbackType(
                        $item->faculty_details,
                        (int) $item->main_faculty_master_pk
                    );
                    return $item;
                });

            // ================= SUBMITTED FEEDBACK =================
            $submittedData = DB::table('supporting_faculty_feedback as sff')
                ->select([
                    'sff.pk as feedback_pk',
                    'sff.timetable_pk',
                    'sff.content',
                    'sff.presentation',
                    'sff.remark',
                    'sff.rating',
                    'sff.modified_date as submitted_date',
                    'sff.main_faculty_master_pk',
                    'fm.full_name as main_faculty_name',
                    'sf.full_name as supporting_faculty_name',
                    'c.course_name',
                    'v.venue_name',
                    't.subject_topic',
                    't.class_session',
                    't.Ratting_checkbox',
                    't.Remark_checkbox',
                    DB::raw('t.START_DATE as from_date'),
                ])
                ->join('timetable as t', 'sff.timetable_pk', '=', 't.pk')
                ->join('faculty_master as fm', 'sff.main_faculty_master_pk', '=', 'fm.pk')
                ->join('faculty_master as sf', 'sff.supporting_faculty_master_pk', '=', 'sf.pk')
                ->join('course_master as c', 'sff.course_master_pk', '=', 'c.pk')
                ->leftJoin('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->where('sff.is_submitted', 1)
                ->when(!$isAdmin, fn($q) => $q->where('sff.supporting_faculty_master_pk', $supporting_faculty_pk))
                ->orderByDesc('sff.modified_date')
                ->get();

            return view(
                'admin.feedback.faculty_internal_feedback',
                compact('pendingData', 'submittedData', 'isAdmin')
            );
        } catch (\Throwable $e) {
            logger()->error('Error in facultyInternalFeedback: ' . $e->getMessage());
            return back()->with('error', 'Something went wrong');
        }
    }

    public function facultyPendingFeedbackCount()
    {
        try {
            $supporting_faculty_pk = get_auth_faculty_master_pk();
            if (!$supporting_faculty_pk) {
                return response()->json(['count' => 0, 'items' => []]);
            }

            $items = DB::table('supporting_faculty_feedback as sff')
                ->select([
                    'sff.pk as feedback_pk',
                    'fm.full_name as main_faculty_name',
                    't.subject_topic',
                    'c.course_name',
                    DB::raw('t.START_DATE as from_date'),
                    't.class_session',
                ])
                ->join('timetable as t', 'sff.timetable_pk', '=', 't.pk')
                ->join('faculty_master as fm', 'sff.main_faculty_master_pk', '=', 'fm.pk')
                ->join('course_master as c', 'sff.course_master_pk', '=', 'c.pk')
                ->where('sff.supporting_faculty_master_pk', $supporting_faculty_pk)
                ->where('sff.is_submitted', 0)
                ->where('sff.active_inactive', 1)
                ->whereRaw("
                    TIMESTAMP(
                        t.END_DATE,
                        CASE
                            WHEN t.class_session LIKE '% - %' THEN
                                STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', -1)), '%h:%i %p')
                            WHEN t.class_session LIKE '% to %' THEN
                                STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' to ', -1)), '%H:%i')
                            ELSE NULL
                        END
                    ) <= NOW()
                ")
                ->orderBy('t.START_DATE', 'asc')
                ->get();

            return response()->json(['count' => $items->count(), 'items' => $items]);
        } catch (\Throwable $e) {
            return response()->json(['count' => 0, 'items' => []]);
        }
    }

    public function submitFacultyInternalFeedback(Request $request)
    {
        $request->validate([
            'feedback_pk' => 'required|array|min:1',
        ]);

        $supporting_faculty_pk = get_auth_faculty_master_pk();

        if (!$supporting_faculty_pk) {
            return back()->withErrors(['error' => 'Faculty record not found. Please log in as a faculty member.']);
        }
        $now = now();

        $indexes = $request->has('submit_index')
            ? [$request->submit_index]
            : array_keys($request->feedback_pk);

        $inserted = 0;
        $errors   = [];

        foreach ($indexes as $i) {
            $feedbackPk   = $request->feedback_pk[$i] ?? null;
            $content      = $request->content[$i] ?? null;
            $presentation = $request->presentation[$i] ?? null;
            $remarks      = $request->remarks[$i] ?? null;
            $ratingCb     = $request->Ratting_checkbox[$i] ?? 0;

            if (!$feedbackPk) {
                $errors[] = "Invalid feedback row at index $i";
                continue;
            }

            // A row with no rating and no remark: skipped on a bulk submit, an error on an
            // individual one (stored, it would close the row empty) - except when the teaching
            // faculty takes no feedback ("none"): that row shows no field, so empty is its only submit.
            if (!$content && !$presentation && empty(trim((string) $remarks))) {
                if (!$request->has('submit_index')) {
                    continue;
                }
                $session = DB::table('supporting_faculty_feedback as sff')
                    ->join('timetable as t', 't.pk', '=', 'sff.timetable_pk')
                    ->where('sff.pk', $feedbackPk)
                    ->first(['t.faculty_details', 'sff.main_faculty_master_pk']);
                if (!$session || $this->resolveFacultyFeedbackType($session->faculty_details, (int) $session->main_faculty_master_pk) !== 'none') {
                    $errors[] = 'Please give a rating or a remark before submitting';
                    continue;
                }
            }

            if ($ratingCb == 1 && !$content && !$presentation) {
                $errors[] = 'Please provide content or presentation rating';
                continue;
            }

            // Verify the row belongs to this faculty and is still pending
            $row = DB::table('supporting_faculty_feedback')
                ->where('pk', $feedbackPk)
                ->where('supporting_faculty_master_pk', $supporting_faculty_pk)
                ->where('is_submitted', 0)
                ->where('active_inactive', 1)
                ->first();

            if (!$row) {
                $errors[] = 'Feedback already submitted or not found';
                continue;
            }

            $overallRating = null;
            if ($content && $presentation) {
                $overallRating = ($content + $presentation) / 2;
            } elseif ($content) {
                $overallRating = $content;
            } elseif ($presentation) {
                $overallRating = $presentation;
            }

            DB::table('supporting_faculty_feedback')
                ->where('pk', $feedbackPk)
                ->update([
                    'content'       => $content,
                    'presentation'  => $presentation,
                    'remark'        => $remarks,
                    'rating'        => $overallRating,
                    'is_submitted'  => 1,
                    'modified_date' => $now,
                ]);

            $inserted++;
        }

        $errorSummary = '';
        if (!empty($errors)) {
            $errorSummary = collect($errors)
                ->countBy()
                ->map(fn($count, $reason) => $count > 1 ? "$reason ($count)" : $reason)
                ->implode('; ');
        }

        if ($inserted === 0) {
            $msg = $errorSummary !== '' ? $errorSummary : 'Please submit at least one feedback.';
            return back()->withErrors(['error' => $msg]);
        }

        if (!empty($errors) && $inserted > 0) {
            return back()->with('success', "Successfully submitted $inserted feedback(s). " . count($errors) . " item(s) failed: $errorSummary");
        }

        return back()->with('success', 'Feedback submitted successfully.');
    }
}