<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseMaster;
use Illuminate\Http\Request;
use App\Models\{CalendarEvent, GroupTypeMasterCourseMasterMap, CourseGroupTimetableMapping, StudentCourseGroupMap, ClassSessionMaster, VenueMaster, FacultyMaster, CourseStudentAttendance, Timetable, StudentMaster, MDOEscotDutyMap, StudentMedicalExemption, StudentMasterCourseMap, CourseCordinatorMaster};
use App\Services\Attendance\OtExemptionResolver;
use Yajra\DataTables\DataTables;
use Carbon\Carbon;
use App\DataTables\StudentAttendanceListDataTable;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\AttendanceDataExport;
use App\Exports\AttendanceListExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\PdfPageNumbers;

class AttendanceController extends Controller
{
    function index()
    {
        try {
            $data_course_id =  get_Role_by_course();
            // If Student-OT user accessing via user_attendance route, redirect to their attendance view
            if (hasRole('Student-OT') && request()->routeIs('attendance.user_attendance.index')) {
                $studentPk = auth()->user()->user_id;
                
                // Get the first course group mapping for this student
                $currentDate = Carbon::today();
                $studentGroupMap = StudentCourseGroupMap::with('groupTypeMasterCourseMasterMap')
                    ->where('student_master_pk', $studentPk)
                    ->whereHas('groupTypeMasterCourseMasterMap', function ($q) use ($currentDate) {
                        $q->whereHas('courseGroup', function ($query) use ($currentDate) {
                            $query->where('active_inactive', 1)
                                ->where(function ($q) use ($currentDate) {
                                    // Course is active if end_date is null or end_date >= current date
                                    $q->whereNull('end_date')
                                        ->orWhere('end_date', '>=', $currentDate);
                                });
                        });
                    })
                    ->first();
                
                if ($studentGroupMap && $studentGroupMap->groupTypeMasterCourseMasterMap) {
                    $groupPk = $studentGroupMap->groupTypeMasterCourseMasterMap->pk;
                    $coursePk = $studentGroupMap->groupTypeMasterCourseMasterMap->course_name; // This is course_pk
                    
                    // Get the first timetable for this course and group (or use 0 as default)
                    $courseGroupTimetable = CourseGroupTimetableMapping::where('group_pk', $groupPk)
                        ->where('Programme_pk', $coursePk)
                        ->orderBy('timetable_pk', 'desc')
                        ->first();
                    
                    $timetablePk = $courseGroupTimetable ? $courseGroupTimetable->timetable_pk : 0;
                    
                    return redirect()->route('attendance.OT.student_mark.student', [
                        'group_pk' => $groupPk,
                        'course_pk' => $coursePk,
                        'timetable_pk' => $timetablePk,
                        'student_pk' => $studentPk
                    ]);
                }
                
                // If no course/group found, show error message
                return redirect()->back()->with('error', 'No attendance records found. Please contact administrator.');
            }

            $sessions = ClassSessionMaster::get();
            $maunalSessions = Timetable::select('class_session')
                ->where('class_session', 'REGEXP', '[0-9]{2}:[0-9]{2} [AP]M - [0-9]{2}:[0-9]{2} [AP]M')
                ->groupBy('class_session')
                ->select('class_session')
                ->get();

            // Get courses based on attendance records for the logged-in user
            $userId = auth()->user()->user_id;
            
            // Faculty logins see only courses they are CC or ACC of (PR #335 F-008 rule 1)
            if (hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Faculty')) {
                // Get faculty PK from user_id
                $facultyPk = FacultyMaster::where(login_faculty_key_column(), $userId)->value('pk');

                if ($facultyPk) {
                    $coordinatorCourseIds = CourseCordinatorMaster::courseIdsForFaculty((int) $facultyPk);

                    if (!empty($coordinatorCourseIds)) {
                        $courseMasters = CourseMaster::whereIn('course_master.pk', $coordinatorCourseIds)
                            ->where('course_master.active_inactive', 1)
                            ->select('course_master.course_name', 'course_master.couse_short_name', 'course_master.pk')
                            ->orderBy('course_master.course_name')
                            ->get()
                            ->toArray();
                    } else {
                        $courseMasters = [];
                    }
                } else {
                    $courseMasters = [];
                }
            } else {
                // Get distinct course IDs from attendance records for this user
                $attendanceCourseIds = CourseStudentAttendance::where('Student_master_pk', $userId)
                    ->distinct()
                    ->pluck('course_master_pk')
                    ->toArray();

                // If user has attendance records, filter courses by those attendance records
                if (!empty($attendanceCourseIds)) {
                    // Get active courses that have attendance records for this user
                    $courseMasters = CourseMaster::whereIn('course_master.pk', $attendanceCourseIds)
                        ->where('course_master.active_inactive', 1)
                        ->select('course_master.couse_short_name', 'course_master.course_name', 'course_master.pk')
                        ->orderBy('course_master.couse_short_name')
                        ->get()
                        ->toArray();
                } else {
                    // Fallback to original logic if no attendance records found
                    // This handles Faculty/Admin users or users without attendance records
                    if(!empty($data_course_id)){
                        $courseMasterPK = CalendarEvent::active()->select('course_master_pk')
                                        ->whereIn('course_master_pk',$data_course_id)
                                        ->groupBy('course_master_pk')->get()->toArray();
                    }
                    else{
                        $courseMasterPK = CalendarEvent::active()->select('course_master_pk')->groupBy('course_master_pk')->get()->toArray();
                    }
                    $courseMasters = CourseMaster::whereIn('course_master.pk', $courseMasterPK)
                                ->select('course_master.couse_short_name', 'course_master.course_name', 'course_master.pk');

                            if (hasRole('Student-OT')) {
                                $courseMasters = $courseMasters->join(
                                    'student_master_course__map',
                                    'student_master_course__map.course_master_pk',
                                    '=',
                                    'course_master.pk'
                                )
                                ->where('student_master_course__map.student_master_pk', $userId);
                            }
                            $courseMasters->where('course_master.active_inactive', 1);

                            $courseMasters = $courseMasters->orderBy('course_master.couse_short_name')->get()->toArray();
                }
            }


            // Split the resolved course set into Active vs Archived (same rule as
            // Course Master): Active = running/upcoming (end date null or today+),
            // Archived = already ended. Both stay within the user's scoped set.
            $candidateCoursePks = collect($courseMasters)->pluck('pk')->filter()->all();
            $archivedCourseMasters = [];

            if (! empty($candidateCoursePks)) {
                $currentDate = Carbon::today();
                $courseSplitSelect = ['course_master.couse_short_name', 'course_master.course_name', 'course_master.pk'];

                $archivedCourseMasters = CourseMaster::whereIn('course_master.pk', $candidateCoursePks)
                    ->where('course_master.active_inactive', 1)
                    ->whereNotNull('course_master.end_date')
                    ->whereDate('course_master.end_date', '<', $currentDate)
                    ->select($courseSplitSelect)
                    ->orderBy('course_master.couse_short_name')
                    ->get()->toArray();

                $courseMasters = CourseMaster::whereIn('course_master.pk', $candidateCoursePks)
                    ->where('course_master.active_inactive', 1)
                    ->where(function ($q) use ($currentDate) {
                        $q->whereNull('course_master.end_date')
                            ->orWhereDate('course_master.end_date', '>=', $currentDate);
                    })
                    ->select($courseSplitSelect)
                    ->orderBy('course_master.couse_short_name')
                    ->get()->toArray();
            }

            return view('admin.attendance.index', compact('courseMasters', 'archivedCourseMasters', 'sessions', 'maunalSessions'));
        } catch (\Exception $e) {
            dd($e->getMessage());
            // Handle the exception
            return redirect()->route('attendance.index')->with('error', 'An error occurred: ' . $e->getMessage());
        }

    }

    function getAttendanceList(Request $request)
    {
        $currentPath = $request->input('page_context', '');
        if (empty($currentPath)) {
            $backUrl = url()->previous();
            $segments = explode('/', trim($backUrl, '/'));
            $currentPath = end($segments);
        }
        
        try {
            $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
            $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;

            // Join course_master so short/full names are always on the row for DataTables (eager loads alone are unreliable here).
            $query = CourseGroupTimetableMapping::query()
                ->leftJoin('course_master', 'course_master.pk', '=', 'course_group_timetable_mapping.Programme_pk')
                ->select(
                    'course_group_timetable_mapping.*',
                    'course_master.couse_short_name as attendance_course_short_name',
                    'course_master.course_name as attendance_course_full_name'
                )
                ->with([
                    'group',
                    'timetable',
                    'timetable.classSession:pk,shift_name,start_time,end_time',
                    'timetable.venue:venue_id,venue_name',
                ]);

            $isSendNotice = ($currentPath === 'send_notice');

            // Send Direct Notice should only ever list sessions for currently active
            // courses (also excludes orphaned mappings with no matching course_master,
            // which otherwise show up as a blank "N/A" course name). "Active" here
            // matches the Course dropdown on this same page: the flag AND not already
            // ended — a course can be flagged active_inactive=1 long after its
            // end_date has passed.
            if ($isSendNotice) {
                $query->where('course_master.active_inactive', 1)
                    ->where(function ($q) {
                        $q->whereNull('course_master.end_date')
                          ->orWhere('course_master.end_date', '>=', now()->toDateString());
                    });
            }

            $query->whereHas('timetable', function ($q) use ($fromDate, $toDate, $request, $isSendNotice) {
                // Send Direct Notice lists course-groups independent of any session, so
                // it is not narrowed by date / session / attendance-type (it still
                // requires the mapping to have a timetable for the notice payload).
                if ($isSendNotice) {
                    return;
                }

                if ($fromDate) {
                    $q->whereDate('START_DATE', '>=', $fromDate);
                }
                if ($toDate) {
                    $q->whereDate('END_DATE', '<=', $toDate);
                }

                $this->applyTimetableFilters($q, $request);
            });

            $this->applyInternalFacultyCourseScope($query);

            if (!empty($request->programme)) {
                $query->where('Programme_pk', $request->programme);
            }

            // Group lives on the mapping, not the timetable, so it filters here.
            if (filled($request->input('group_pk'))) {
                $query->where('group_pk', $request->input('group_pk'));
            }

            // Send Direct Notice: collapse the per-session rows to one row per
            // course-group, keeping the latest mapping row as the representative.
            if ($isSendNotice) {
                $query->whereRaw('course_group_timetable_mapping.pk = (SELECT MAX(m2.pk) FROM course_group_timetable_mapping m2 WHERE m2.Programme_pk = course_group_timetable_mapping.Programme_pk AND m2.group_pk = course_group_timetable_mapping.group_pk)');
            }

            return DataTables::of($query)
                ->addIndexColumn()
                // Global search box: every visible column is a computed / relation
                // value (topic, date, session, venue, group, course, faculty), so
                // Yajra's default per-column search can't reach them. Resolve the term
                // against each column's real underlying source so the search box
                // filters on ALL columns of the table.
                ->filter(function ($query) use ($request) {
                    $search = trim((string) $request->input('search.value', ''));
                    if ($search === '') {
                        return;
                    }

                    $like = '%' . $search . '%';

                    // Faculty is stored as faculty PK(s) on the timetable (a single id
                    // or a JSON array like ["4","86"]) but shown as names — resolve the
                    // matching PKs first, then match them inside the id columns with a
                    // digit-boundary regex so "6" can't false-match inside "86".
                    $facultyPks = array_map('intval', FacultyMaster::where('full_name', 'like', $like)->pluck('pk')->all());

                    $query->where(function ($q) use ($like, $facultyPks) {
                        // Course Name
                        $q->where('course_master.course_name', 'like', $like)
                          ->orWhere('course_master.couse_short_name', 'like', $like)
                          // Group
                          ->orWhereHas('group', function ($gq) use ($like) {
                              $gq->where('group_name', 'like', $like);
                          })
                          // Venue (nested under the timetable)
                          ->orWhereHas('timetable.venue', function ($vq) use ($like) {
                              $vq->where('venue_name', 'like', $like);
                          })
                          // Topic, Session, Date + Faculty — all on the timetable row
                          ->orWhereHas('timetable', function ($tq) use ($like, $facultyPks) {
                              $tq->where('subject_topic', 'like', $like)
                                 ->orWhere('class_session', 'like', $like)
                                 ->orWhereRaw("DATE_FORMAT(START_DATE, '%d/%m/%Y') LIKE ?", [$like])
                                 ->orWhereRaw("DATE_FORMAT(END_DATE, '%d/%m/%Y') LIKE ?", [$like])
                                 ->orWhere('START_DATE', 'like', $like)
                                 ->orWhere('END_DATE', 'like', $like);

                              if (!empty($facultyPks)) {
                                  $pattern = '(^|[^0-9])(' . implode('|', $facultyPks) . ')([^0-9]|$)';
                                  $tq->orWhere(function ($fq) use ($pattern) {
                                      $fq->where('faculty_master', 'REGEXP', $pattern)
                                         ->orWhere('internal_faculty', 'REGEXP', $pattern);
                                  });
                              }
                          });
                    });
                }, true)
                ->addColumn('programme_name', function ($row) {
                    return $this->formatAttendanceCourseCell(
                        $row->attendance_course_short_name ?? null,
                        $row->attendance_course_full_name ?? null
                    );
                })
                ->addColumn('mannual_starttime', function ($row) {
                    $startDate = optional($row->timetable)->START_DATE;
                    $endDate   = optional($row->timetable)->END_DATE;

                    $startTime = $startDate ? format_date($startDate, 'd/m/Y') : '';
                    $endTime   = $endDate   ? format_date($endDate, 'd/m/Y') : '';

                    return $startTime && $endTime
                        ? $startTime . ' to ' . $endTime
                        : $startTime . $endTime;

                })
                ->addColumn('session_time', content: function ($row) {
                    $classSession = optional($row->timetable)->class_session ?? '';
                    return $classSession;
                })

                ->addColumn('venue_name', fn($row) => optional($row->timetable)->venue->venue_name ?? 'N/A')
                ->addColumn('group_name', function ($row) {
                    return $row->group->group_name ?? 'NO GROUP';
                })

                ->addColumn('subject_topic', function ($row) {
                    $topic = optional($row->timetable)->subject_topic;
                    if ($topic === null || $topic === '') {
                        return 'N/A';
                    }
                    $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $topic)));

                    return Str::words($plain, 50, '…');
                })
                ->addColumn('faculty_name', function ($row) {
                    return $this->resolveTimetableFacultyNames($row->timetable);
                })
                ->addColumn('eligible_ot', function ($row) use ($currentPath) {
                    // Only the Send Direct Notice listing needs this count; skip the
                    // extra per-row query for every other context.
                    if ($currentPath !== 'send_notice') {
                        return 0;
                    }

                    return StudentCourseGroupMap::where('group_type_master_course_master_map_pk', $row->group_pk)
                        ->where('active_inactive', 1)
                        ->count();
                })
                ->addColumn('status', function ($row) {
                    // Marked once every student in the group+course has a saved row (status != 0).
                    // OTs added to the group later without a status are named under the badge.
                    $gap = $this->lateGapLabel($row);

                    return $this->isAttendanceMarked($row)
                        ? '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle rounded-1 px-3 py-1 fw-medium">Marked</span>'
                            . ($gap !== '' ? '<div class="small text-warning-emphasis mt-1">' . e($gap) . '</div>' : '')
                        : '<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-1 px-3 py-1 fw-medium">Not Marked</span>';
                })
                ->addColumn('actions', function ($row) use ($currentPath) {
                    // Admin action = stacked pencil "Edit/Mark Attendance" link; label
                    // reads "Edit" once every student in the group+course has a saved
                    // row (status != 0), otherwise "Mark".
                    $isMarked = $this->isAttendanceMarked($row);
                    $markBtnClass = $isMarked ? 'btn btn-success btn-sm' : 'btn btn-primary btn-sm';
                    $markTitle = $isMarked ? 'Attendance Marked' : 'Mark Attendance';
                    $markLabel = $isMarked ? 'Edit Attendance' : 'Mark Attendance';

        // if ($currentPath === 'user_attendance') {
             if (hasRole('Student-OT')) {
            // Student-OT User Page - Show only their own attendance
            $studentPk = auth()->user()->user_id;
            $params = [
                'group_pk' => $row->group_pk,
                'course_pk' => $row->Programme_pk,
                'timetable_pk' => $row->timetable_pk,
                'student_pk' => $studentPk,
            ];
            // Open the detail page scoped to THIS row's session date, so it shows
            // that date's attendance instead of defaulting to today (which is why
            // it was landing on "No attendance records found").
            $sessionDate = optional($row->timetable)->START_DATE;
            if ($sessionDate) {
                $params['filter_date'] = date('Y-m-d', strtotime($sessionDate));
            }
            return '<a href="' . route('attendance.OT.student_mark.student', $params)
                . '" class="btn btn-primary btn-sm 1">Show My Attendance</a>';
        } elseif (hasRole('Guest Faculty') || hasRole('Internal Faculty')) {
            // Faculty User Page
            return '<a href="' . route('attendance.student_mark', [
                'group_pk' => $row->group_pk,
                'course_pk' => $row->Programme_pk,
                'timetable_pk' => $row->timetable_pk
            ]) . '" class="' . $markBtnClass . '">Show Attendance</a>';
        }else if($currentPath === 'send_notice'){
            return '<a href="' . route('send.notice.list.page', [
            'group_pk' => $row->group_pk,
            'course_pk' => $row->Programme_pk,
            'timetable_pk' => $row->timetable_pk
        ]) . '" class="btn btn-link btn-sm text-primary text-decoration-none d-inline-flex flex-column align-items-center lh-1 p-1" title="Send Notice"><i class="material-icons material-symbols-rounded" style="font-size: 2rem;">send</i><span class="small mt-1">Notice</span></a>';
        }else if(hasRole('Training-Induction') || hasRole('Staff') || hasRole('Admin')){
             return '<a href="' . route('attendance.mark', [
            'group_pk' => $row->group_pk,
            'course_pk' => $row->Programme_pk,
            'timetable_pk' => $row->timetable_pk
        ]) . '" class="btn btn-link btn-sm text-primary text-decoration-none d-inline-flex flex-column align-items-center lh-1 p-1" title="' . $markTitle . '" aria-label="' . $markTitle . '"><i class="bi bi-pencil" style="font-size:1.35rem;" aria-hidden="true"></i><span class="small mt-1 text-center lh-sm">' . $markLabel . '</span></a>';
        }
        else{
            return '<a href="' . route('attendance.mark', [
            'group_pk' => $row->group_pk,
            'course_pk' => $row->Programme_pk,
            'timetable_pk' => $row->timetable_pk
        ]) . '" class="btn btn-link btn-sm text-primary text-decoration-none d-inline-flex flex-column align-items-center lh-1 p-1" title="' . $markTitle . '" aria-label="' . $markTitle . '"><i class="bi bi-pencil" style="font-size:1.35rem;" aria-hidden="true"></i><span class="small mt-1 text-center lh-sm">' . $markLabel . '</span></a>';
        }

        // Admin Page
       
    })

    ->rawColumns(['actions', 'programme_name', 'status'])
    ->make(true);

            // return view('admin.attendance.partial.attendance', compact('attendanceData'));

        } catch (\Exception $e) {
            Log::error('Error fetching attendance data: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);

        }
    }

    /**
     * Shared base query for the attendance list — applies the same date range,
     * attendance-type/session, role (Internal Faculty) and course filters used
     * by both the DataTable list and the CSV export, so the two never drift.
     */
    /**
     * Narrow a timetable query by the Attendance Type filter.
     *
     * An empty type is "All Types" and narrows nothing — that is what the grid
     * loads with, so the default view is every session in the selected period.
     * Manual / Normal narrow to their session_type, and only pin a specific
     * class_session once one has actually been picked: pinning an empty
     * session_value matched no rows and silently emptied the grid.
     */
    private function applyAttendanceTypeFilter($q, Request $request): void
    {
        $type = $request->input('attendance_type');

        if ($type === 'manual' || $type === 'normal') {
            $q->where('session_type', $type === 'manual' ? 2 : 1);

            if (filled($request->input('session_value'))) {
                $q->where('class_session', $request->input('session_value'));
            }
        } elseif ($type === 'full_day') {
            $q->where('full_day', 1);
        }
    }

    /**
     * Faculty, Internal Faculty and Guest Faculty logins only ever see courses
     * they coordinate (CC or ACC) - PR #335 F-008 rule 1. Applied to the grid, the
     * export and the filter-option lists from one place, so the panel can never
     * offer a group or faculty from a course they can't open.
     */
    private function applyInternalFacultyCourseScope($query): void
    {
        if (!hasRole('Internal Faculty') && !hasRole('Guest Faculty') && !hasRole('Faculty')) {
            return;
        }

        $facultyPk = FacultyMaster::where(login_faculty_key_column(), auth()->user()->user_id)->value('pk');

        if (!$facultyPk) {
            $query->whereRaw('1 = 0');
            return;
        }

        $coordinatorCourseIds = CourseCordinatorMaster::courseIdsForFaculty((int) $facultyPk);

        if (empty($coordinatorCourseIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereIn('Programme_pk', $coordinatorCourseIds);
    }

    /**
     * Option lists for the "More filters" panel (Topic / Venue / Faculty / Group),
     * cascaded to the selected course so every option matches real sessions.
     *
     * Deliberately NOT narrowed by the Time Period: the grid loads showing only
     * today, and lists built from one day's sessions would come up empty.
     */
    public function attendanceFilterOptions(Request $request)
    {
        try {
            $programme = $request->input('programme');

            $mappings = CourseGroupTimetableMapping::query();
            $this->applyInternalFacultyCourseScope($mappings);

            if (filled($programme)) {
                $mappings->where('Programme_pk', $programme);
            }

            $scoped = $mappings->get(['group_pk', 'timetable_pk']);

            $groups = GroupTypeMasterCourseMasterMap::whereIn('pk', $scoped->pluck('group_pk')->unique()->filter())
                ->orderBy('group_name')
                ->get(['pk', 'group_name'])
                ->map(fn ($g) => ['value' => (string) $g->pk, 'label' => $g->group_name ?: 'NO GROUP'])
                ->values();

            $timetables = CalendarEvent::whereIn('pk', $scoped->pluck('timetable_pk')->unique()->filter())
                ->get(['pk', 'subject_topic', 'venue_id', 'faculty_master', 'internal_faculty']);

            // Topic is free text: the raw value filters, a tidied one-line version
            // labels. Blank topics can't be offered — there'd be nothing to show.
            $topics = $timetables->pluck('subject_topic')
                ->filter(fn ($t) => $t !== null && trim(strip_tags((string) $t)) !== '')
                ->unique()
                ->map(fn ($t) => [
                    'value' => (string) $t,
                    'label' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $t))), 80),
                ])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            $venues = VenueMaster::whereIn('venue_id', $timetables->pluck('venue_id')->unique()->filter())
                ->orderBy('venue_name')
                ->get(['venue_id', 'venue_name'])
                ->map(fn ($v) => ['value' => (string) $v->venue_id, 'label' => $v->venue_name])
                ->values();

            $facultyPks = $timetables->flatMap(fn ($t) => array_merge(
                $this->parseFacultyIds($t->faculty_master),
                $this->parseFacultyIds($t->internal_faculty)
            ))->unique()->filter()->values();

            $faculty = FacultyMaster::whereIn('pk', $facultyPks)
                ->whereNotNull('full_name')
                ->where('full_name', '!=', '')
                ->orderBy('full_name')
                ->get(['pk', 'full_name'])
                ->map(fn ($f) => ['value' => (string) $f->pk, 'label' => $f->full_name])
                ->values();

            return response()->json([
                'status' => 'success',
                'topics' => $topics,
                'venues' => $venues,
                'faculty' => $faculty,
                'groups' => $groups,
            ]);
        } catch (\Exception $e) {
            Log::error('Error building attendance filter options: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Every filter that lives on the timetable row: attendance type/session plus
     * the Topic / Venue / Faculty narrowing from the "More filters" panel. Each
     * is skipped when empty, so an untouched panel changes nothing.
     *
     * Call this inside the whereHas('timetable', ...) closure. The Group filter
     * is NOT here — group_pk is on the mapping, so it applies to the outer query.
     */
    private function applyTimetableFilters($q, Request $request): void
    {
        $this->applyAttendanceTypeFilter($q, $request);

        if (filled($request->input('venue_id'))) {
            $q->where('venue_id', $request->input('venue_id'));
        }

        // Topic is free text on the timetable, so the dropdown's value is the
        // stored topic itself and matches exactly.
        if (filled($request->input('topic'))) {
            $q->where('subject_topic', $request->input('topic'));
        }

        $facultyPk = (int) $request->input('faculty_pk');
        if ($facultyPk > 0) {
            // Faculty ids are stored as JSON lists, so match with a digit-boundary
            // regex — a plain LIKE '%4%' would also match 84, 14, 40...
            $pattern = '(^|[^0-9])' . $facultyPk . '([^0-9]|$)';
            $q->where(function ($fq) use ($pattern) {
                $fq->where('faculty_master', 'REGEXP', $pattern)
                   ->orWhere('internal_faculty', 'REGEXP', $pattern);
            });
        }
    }

    private function buildAttendanceQuery(Request $request)
    {
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;

        // Join course_master so short/full names are always on the row (eager loads alone are unreliable here).
        $query = CourseGroupTimetableMapping::query()
            ->leftJoin('course_master', 'course_master.pk', '=', 'course_group_timetable_mapping.Programme_pk')
            ->select(
                'course_group_timetable_mapping.*',
                'course_master.couse_short_name as attendance_course_short_name',
                'course_master.course_name as attendance_course_full_name'
            )
            ->with([
                'group',
                'timetable',
                'timetable.classSession:pk,shift_name,start_time,end_time',
                'timetable.venue:venue_id,venue_name',
            ]);

        $query->whereHas('timetable', function ($q) use ($fromDate, $toDate, $request) {

            if ($fromDate) {
                $q->whereDate('START_DATE', '>=', $fromDate);
            }
            if ($toDate) {
                $q->whereDate('END_DATE', '<=', $toDate);
            }

            $this->applyTimetableFilters($q, $request);
        });

        $this->applyInternalFacultyCourseScope($query);

        if (!empty($request->programme)) {
            $query->where('Programme_pk', $request->programme);
        }

        // Group lives on the mapping, not the timetable, so it filters here.
        if (filled($request->input('group_pk'))) {
            $query->where('group_pk', $request->input('group_pk'));
        }

        return $query;
    }

    /**
     * Download the currently-filtered attendance list as a CSV (Maatwebsite
     * Excel, same export-class pattern the Mess reports use).
     */
    public function exportAttendanceList(Request $request)
    {
        try {
            $query = $this->buildAttendanceQuery($request);

            $rows = [];
            $serial = 1;

            foreach ($query->get() as $row) {
                $timetable = $row->timetable;

                // Topic (plain text)
                $topic = optional($timetable)->subject_topic;
                $topic = ($topic === null || $topic === '')
                    ? 'N/A'
                    : trim(preg_replace('/\s+/u', ' ', strip_tags((string) $topic)));

                // Date range (START_DATE to END_DATE)
                $startDate = optional($timetable)->START_DATE;
                $endDate   = optional($timetable)->END_DATE;
                $start = $startDate ? format_date($startDate, 'd/m/Y') : '';
                $end   = $endDate ? format_date($endDate, 'd/m/Y') : '';
                $date = ($start && $end) ? $start . ' to ' . $end : $start . $end;

                $courseName = trim((string) ($row->attendance_course_full_name
                    ?? $row->attendance_course_short_name ?? ''));

                $gap = $this->lateGapLabel($row);

                $rows[] = [
                    $serial++,
                    $topic,
                    $date,
                    optional($timetable)->class_session ?? '',
                    optional($timetable)->venue->venue_name ?? 'N/A',
                    $row->group->group_name ?? 'NO GROUP',
                    $courseName !== '' ? $courseName : 'N/A',
                    $this->resolveTimetableFacultyNames($timetable),
                    $this->isAttendanceMarked($row) ? 'Marked' . ($gap !== '' ? " ({$gap})" : '') : 'Pending',
                ];
            }

            $filename = 'Attendance_List_' . date('YmdHis') . '.csv';

            return Excel::download(
                new AttendanceListExport($rows),
                $filename,
                \Maatwebsite\Excel\Excel::CSV
            );
        } catch (\Exception $e) {
            Log::error('Error exporting attendance list: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while exporting the attendance list: ' . $e->getMessage());
        }
    }

    /** True when every OT due at the row's session has a saved status. */
    private function isAttendanceMarked($row): bool
    {
        return $this->attendanceCoverage($row)['marked'];
    }

    /**
     * "2 added later, no status" for a Marked session, or '' when nothing is missing.
     *
     * An OT can be entered in the group days after a session they did attend, so a
     * Marked session must still show that their attendance is missing.
     */
    private function lateGapLabel($row): string
    {
        $coverage = $this->attendanceCoverage($row);

        return $coverage['marked'] && $coverage['late_missing'] > 0
            ? $coverage['late_missing'] . ' added later, no status'
            : '';
    }

    /**
     * groupCoverage() of a list row, kept for the request: the Status and Action
     * columns both need it.
     *
     * @return array{marked: bool, late_missing: int}
     */
    private function attendanceCoverage($row): array
    {
        static $cache = [];
        $key = ($row->group_pk ?? '') . '|' . ($row->Programme_pk ?? '') . '|' . ($row->timetable_pk ?? '');

        return $cache[$key] ??= $this->groupCoverage(
            $row->group_pk,
            $row->Programme_pk,
            $row->timetable_pk,
            $row->timetable?->START_DATE
        );
    }

    private function allGroupMembersMarked($groupPk, $coursePk, $timetablePk, $sessionDate): bool
    {
        return $this->groupCoverage($groupPk, $coursePk, $timetablePk, $sessionDate)['marked'];
    }

    /**
     * Whether every OT of the group who was due at the session has a saved status, and
     * how many OTs added to the group after the session day have none.
     *
     * Saved rows of OTs who have since left the group are ignored: they stay on
     * record, so comparing plain row counts (651 saved vs 649 members) kept a fully
     * marked session at "Not Marked" forever.
     *
     * OTs added to the group after the session day are not waited for, or adding one
     * OT would turn every past session of the group back to "Not Marked". If the whole
     * group was created after the session, all of its members count.
     *
     * @return array{marked: bool, late_missing: int}
     */
    private function groupCoverage($groupPk, $coursePk, $timetablePk, $sessionDate): array
    {
        // No session date: every member is due.
        $dueBefore = Carbon::parse($sessionDate ?: '2037-12-31')->addDay()->startOfDay()->toDateTimeString();

        $c = StudentCourseGroupMap::from('student_course_group_map as m')
            ->leftJoin('course_student_attendance as a', function ($join) use ($groupPk, $coursePk, $timetablePk) {
                $join->on('a.Student_master_pk', '=', 'm.student_master_pk')
                    ->where('a.timetable_pk', $timetablePk)
                    ->where('a.course_master_pk', $coursePk)
                    ->where('a.group_type_master_course_master_map_pk', $groupPk)
                    ->where('a.status', '!=', '0'); // a string: status is an ENUM (see save())
            })
            ->where('m.group_type_master_course_master_map_pk', $groupPk)
            ->selectRaw(
                'COUNT(DISTINCT m.student_master_pk) as members,
                 COUNT(DISTINCT a.Student_master_pk) as saved,
                 COUNT(DISTINCT CASE WHEN m.created_date < ? THEN m.student_master_pk END) as due,
                 COUNT(DISTINCT CASE WHEN m.created_date < ? THEN a.Student_master_pk END) as due_saved',
                [$dueBefore, $dueBefore]
            )
            ->toBase()
            ->first();

        [$members, $saved, $due, $dueSaved] = [(int) $c->members, (int) $c->saved, (int) $c->due, (int) $c->due_saved];

        if ($due === 0) {
            return ['marked' => $members > 0 && $saved === $members, 'late_missing' => 0];
        }

        return ['marked' => $dueSaved === $due, 'late_missing' => ($members - $due) - ($saved - $dueSaved)];
    }

    function markAttendanceView($group_pk, $course_pk, $timetable_pk)
    {
        try {

$backUrl = url()->current();                 // Full previous URL
$segments = explode('/', trim(parse_url($backUrl, PHP_URL_PATH), '/')); // URL ko path me convert karke split
$currentPath = $segments[1] ?? null;
// print_r($currentPath);die;
            $courseGroup = CourseGroupTimetableMapping::with([
                'course:pk,course_name',
                'timetable',
                'timetable.faculty:pk,full_name',
                'timetable.classSession:pk,start_time,end_time'
            ])
                ->where('group_pk', $group_pk)
                ->where('Programme_pk', $course_pk)
                ->where('timetable_pk', $timetable_pk)
                ->first();

            $dataTable = new StudentAttendanceListDataTable($group_pk, $course_pk, $timetable_pk);

            // Disable "Mark Attendance" when ALL students are already saved (status != 0)
            $allMarked = $this->allGroupMembersMarked($group_pk, $course_pk, $timetable_pk, $courseGroup?->timetable?->START_DATE);

            return $dataTable->render('admin.attendance.mark-attendance', [
                'group_pk' => $group_pk,
                'course_pk' => $course_pk,
                'courseGroup' => $courseGroup,
                'currentPath' => $currentPath,
                'allMarked' => $allMarked,
                'facultyName' => $this->resolveTimetableFacultyNames($courseGroup?->timetable),
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching attendance data: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while fetching attendance data: ' . $e->getMessage());
        }
    }

    public function export(Request $request, $group_pk, $course_pk, $timetable_pk)
    {
        try {
            $format = strtolower((string) $request->get('format')) === 'pdf' ? 'pdf' : 'excel';
            $courseGroup = CourseGroupTimetableMapping::with([
                'course:pk,course_name',
                'timetable',
                'timetable.faculty:pk,full_name',
                'timetable.classSession:pk,start_time,end_time'
            ])
                ->where('group_pk', $group_pk)
                ->where('Programme_pk', $course_pk)
                ->where('timetable_pk', $timetable_pk)
                ->first();

            if (!$courseGroup) {
                return redirect()->back()->with('error', 'Course group not found.');
            }

            // Get the same data as the DataTable
            $groupTypeMaster = GroupTypeMasterCourseMasterMap::where('pk', $group_pk)
                ->where('course_name', $course_pk)
                ->first();

            if (!$groupTypeMaster) {
                return redirect()->back()->with('error', 'Group mapping not found for the selected course and group.');
            }

            $students = StudentCourseGroupMap::with([
                'studentsMaster:display_name,generated_OT_code,pk',
                'attendance' => fn($q) => $q->where('course_master_pk', $course_pk)
                                          ->where('group_type_master_course_master_map_pk', $group_pk)
                                          ->where('timetable_pk', $timetable_pk)
            ])
            ->where('group_type_master_course_master_map_pk', $groupTypeMaster->pk)
            ->get();

            // Prepare export data
            $courseName = optional($courseGroup->course)->course_name ?? 'N/A';
            $topicRaw = optional($courseGroup->timetable)->subject_topic;
            $topicName = $topicRaw ? trim(preg_replace('/\s+/u', ' ', strip_tags((string) $topicRaw))) : '';
            $topicName = $topicName !== '' ? $topicName : 'N/A';
            // Same resolver the page uses, so every mapped faculty reaches the header.
            $facultyName = $this->resolveTimetableFacultyNames($courseGroup->timetable);
            $topicDate = !empty(optional($courseGroup->timetable)->START_DATE) 
                ? Carbon::parse($courseGroup->timetable->START_DATE)->format('d-m-Y') 
                : 'N/A';
            $sessionTime = optional($courseGroup->timetable)->class_session ?? 'N/A';
            
            // Pass timetable information for exemption checking
            $timetable = $courseGroup->timetable;
            $timetableDate = $timetable ? $timetable->START_DATE : null;
            $timetableClassSession = $timetable ? $timetable->class_session : null;

            // Generate filename. Strip anything a Content-Disposition filename can't
            // carry — a course name with "/" (or the "N/A" fallback) otherwise throws.
            $safeCourse = trim(preg_replace('/[^A-Za-z0-9\-_]+/', '_', (string) $courseName), '_');
            $filename = 'Attendance_' . ($safeCourse !== '' ? $safeCourse : 'Report') . '_' . date('YmdHis');

            $export = new AttendanceDataExport($students, $courseName, $topicName, $facultyName, $topicDate, $sessionTime, $course_pk, $group_pk, $timetable_pk, $timetableDate, $timetableClassSession);

            if ($format === 'pdf') {
                @ini_set('memory_limit', '256M');
                @set_time_limit(120);

                // array() also primes the row count used by the header block.
                $rows = $export->array();

                $pdf = Pdf::loadView('admin.attendance.export_pdf', array_merge([
                    'headings'    => $export->headings(),
                    'rows'        => $rows,
                    'reportTitle' => 'Attendance Report',
                    'filterLine'  => $export->filterLine(),
                    'sessionLine' => $export->sessionLine(),
                    'printedOn'   => now()->format('d-m-Y H:i'),
                ], $this->pdfHeaderAssets()))
                    ->setPaper('a4', 'landscape')
                    // Never true: isPhpEnabled makes the renderer a PHP
                    // execution context for the whole view, so any raw
                    // block that later appears in an export blade would
                    // execute. Page numbers are stamped on the canvas
                    // after render instead - see PdfPageNumbers.
                    ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'dpi' => 96]);

                return $pdf->download($filename . '.pdf');
            }

            return Excel::download($export, $filename . '.xlsx');
        } catch (\Exception $e) {
            Log::error('Error exporting attendance data: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while exporting attendance data: ' . $e->getMessage());
        }
    }

    public function save(Request $request)
    {
        $wantsJson = $request->ajax() || $request->expectsJson();

        try {
            // The "Mark Attendance" sheet posts every OT's selection as ONE JSON field.
            // Posted as ordinary fields, a large group (641 OTs = ~1,290 fields) runs
            // past PHP's max_input_vars (1000): PHP silently drops the excess fields,
            // so only the first ~498 OTs were saved and the session never showed Marked.
            if ($request->filled('attendance_payload')) {
                $payload = json_decode((string) $request->input('attendance_payload'), true);
                if (!is_array($payload) || !isset($payload['student']) || !is_array($payload['student'])) {
                    throw new \InvalidArgumentException('The attendance sheet could not be read. Please reload the page and try again.');
                }
                $request->merge([
                    'student'                  => $payload['student'],
                    'other_exemption'          => (array) ($payload['other_exemption'] ?? []),
                    'other_exemption_comments' => (array) ($payload['other_exemption_comments'] ?? []),
                ]);
            }

            $validated = $request->validate([
                'student' => 'required|array',
                'student.*' => 'required|in:0,1,2,3,4,5,6,7', // values from radio buttons
                'other_exemption' => 'nullable|array',
                'other_exemption_comments' => 'nullable|array',
                'other_exemption_comments.*' => 'nullable|string|max:2000',
            ]);

            $group_pk = $request->group_pk; // if you have session reference
            $course_pk = $request->course_pk;
            $otherFlags = (array) $request->input('other_exemption', []);
            $otherComments = (array) $request->input('other_exemption_comments', []);

            // An OT on approved leave for this session is always Absent; otherwise an
            // OT on MDO / Escort-Moderator / Other duty, or carrying a medical
            // exemption for this session, is always Present. Neither can be changed.
            // Enforced here, not just on the page: the mark-attendance screen only
            // reverts the radio, which a crafted POST would walk straight past.
            $exemptions = new OtExemptionResolver((int) $course_pk, (int) $request->timetable_pk);

            if ($request->student) {
                // One bulk lookup instead of four queries per OT in the loops below.
                $exemptions->preload(array_keys((array) $request->student));

                // Pre-validate ALL rows before any DB write so no partial batch is committed.
                // If any row fails (e.g. Other Exemption missing reason) we return early
                // with zero records written — consistent state is guaranteed.
                foreach ($request->student as $studentPk => $attendanceStatus) {
                    // An OT on approved leave is saved Absent below; no reason is asked.
                    if (!$exemptions->isExempt((int) $studentPk)
                        && $exemptions->leaveLock((int) $studentPk) === null
                        && !empty($otherFlags[$studentPk])) {
                        $comment = isset($otherComments[$studentPk]) ? trim((string) $otherComments[$studentPk]) : '';
                        if ($comment === '') {
                            $message = 'Please enter the Other Exemption reason before saving.';
                            if ($request->ajax() || $request->expectsJson()) {
                                return response()->json(['status' => 'error', 'message' => $message], 422);
                            }
                            return redirect()->back()->with('error', $message);
                        }
                    }
                }

                // All rows passed validation — write atomically so a mid-loop failure
                // rolls back every row in this batch, not just the remaining ones.
                DB::transaction(function () use ($request, $group_pk, $course_pk, $exemptions, $otherFlags, $otherComments) {
                    foreach ($request->student as $studentPk => $attendanceStatus) {
                        // Reason column is cleared unless this OT is an Other Exemption.
                        $otherComment = null;

                        if ($exemptions->leaveLock((int) $studentPk) !== null) {
                            // Approved PT Exemption / General Leave on this session:
                            // always Absent, even with a duty / medical exemption on the
                            // same session — leave wins (client's rule).
                            // '3' as a STRING, not 3. status is ENUM('0','1',...) and MySQL
                            // reads an integer as a 1-based index into the member list.
                            $attendanceStatus = '3';
                        } elseif ($exemptions->isExempt((int) $studentPk)) {
                            // '1' as a STRING, not 1 (same ENUM reason as above): int 1
                            // silently stores '0' — Not Marked.
                            $attendanceStatus = '1'; // Present
                        } elseif (!empty($otherFlags[$studentPk])) {
                            // Reason already validated in the pre-validation pass above.
                            // The marker picks Present or Absent in the confirmation
                            // popup; anything else falls back to Absent as before.
                            // Kept as a STRING for the ENUM column (see note above).
                            $otherComment     = trim((string) ($otherComments[$studentPk] ?? ''));
                            $attendanceStatus = in_array((string) $attendanceStatus, ['1', '3'], true)
                                ? (string) $attendanceStatus
                                : '3';
                        }

                        CourseStudentAttendance::updateOrCreate(
                            [
                                'Student_master_pk'                      => $studentPk,
                                'course_master_pk'                       => $course_pk,
                                'group_type_master_course_master_map_pk' => $group_pk,
                                'timetable_pk'                           => $request->timetable_pk,
                            ],
                            [
                                'status'                   => $attendanceStatus,
                                'other_exemption_comments' => $otherComment,
                            ]
                        );
                    }
                });
            }

            $savedCount = count((array) $request->student);
            $message = $savedCount === 1
                ? 'Attendance saved successfully.'
                : "Attendance saved successfully for {$savedCount} OTs.";

            if ($wantsJson) {
                return response()->json(['status' => 'success', 'message' => $message]);
            }

            // Back to the mark sheet: it shows this message and the saved statuses.
            // The attendance list renders no flash message, so landing there looked
            // like a plain page refresh.
            return redirect()->back()->with('success', $message);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $message = 'Attendance was not saved: ' . collect($exception->errors())->flatten()->first();
            if ($wantsJson) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }
            return redirect()->back()->with('error', $message);
        } catch (\Throwable $exception) {
            Log::error('Error saving attendance: ' . $exception->getMessage());
            $message = 'An error occurred while saving attendance: ' . $exception->getMessage();
            if ($wantsJson) {
                return response()->json(['status' => 'error', 'message' => $message], 500);
            }
            return redirect()->back()->with('error', $message);
        }
    }
    //   public function OTmarkAttendanceView(Request $request, $group_pk, $course_pk, $timetable_pk, $student_pk){
    //     // Check if this is a DataTables AJAX request
    //     if ($request->ajax() || $request->has('draw')) {
    //         // This is a DataTables request, return JSON data
    //         return $this->getOTAttendanceData($request, $group_pk, $course_pk, $timetable_pk, $student_pk);
    //     }

    //     // Get student information
    //         $student = StudentMaster::where('pk', $student_pk)->firstOrFail();

    //         // Get course information
    //         $course = CourseMaster::where('pk', $course_pk)->firstOrFail();

    //         // Get filter parameters - Default to today's date if not provided
    //         $filterDate = $request->input('filter_date') ? date('Y-m-d', strtotime($request->input('filter_date'))) : Carbon::today()->format('Y-m-d');
    //         $filterSessionTime = $request->input('filter_session_time');
    //         $filterCourse = $request->input('filter_course');
    //         $archiveMode = $request->input('archive_mode', 'active'); // Default to 'active'

    //         // Get sessions for filter dropdown
    //         $sessions = ClassSessionMaster::get();
    //         $maunalSessions = Timetable::select('class_session')
    //             ->where('class_session', 'REGEXP', '[0-9]{2}:[0-9]{2} [AP]M - [0-9]{2}:[0-9]{2} [AP]M')
    //             ->groupBy('class_session')
    //             ->select('class_session')
    //             ->get();

    //         // Get archived courses for the student (only when in archive mode)
    //         $archivedCourses = [];
    //         if ($archiveMode === 'archive') {
    //             $archivedCourses = CourseMaster::join('student_master_course__map', 'student_master_course__map.course_master_pk', '=', 'course_master.pk')
    //                 ->where('student_master_course__map.student_master_pk', $student_pk)
    //                 ->whereNotNull('course_master.end_date')
    //                 ->whereDate('course_master.end_date', '<', Carbon::today())
    //                 ->select('course_master.pk', 'course_master.course_name', 'course_master.end_date')
    //                 ->orderBy('course_master.end_date', 'desc')
    //                 ->get();
    //         }

    //         // Return the view for regular page load
    //         return view('admin.attendance.ot-student-view', compact(
    //             'student',
    //             'course',
    //             'group_pk',
    //             'course_pk',
    //             'timetable_pk',
    //             'student_pk',
    //             'sessions',
    //             'maunalSessions',
    //             'archivedCourses',
    //             'archiveMode',
    //             'filterDate',
    //             'filterSessionTime',
    //             'filterCourse'
    //         ));
    //     }



    public function OTmarkAttendanceView(Request $request, $group_pk, $course_pk, $timetable_pk, $student_pk){
        // PR #334 F-044: a trainee may open only their own attendance. Outside the try,
        // whose catch (\Exception) would swallow the 403.
        if (hasRole('Student-OT') && ! $this->canViewOtStudentAttendance($student_pk)) {
            abort(403);
        }

        try {
        // Verify user has Student-OT role
            if (!hasRole('Student-OT')) {
                return redirect()->back()->with('error', 'Access denied. Student-OT role required.');
            }

            // Get student information
            $student = StudentMaster::where('pk', $student_pk)->firstOrFail();

            // Get course information
            $course = CourseMaster::where('pk', $course_pk)->firstOrFail();

            // Get filter parameters
            $filterDate = $this->otFilterDate($request);
            $filterCourse = $request->input('filter_course');
            $filterStatus = $request->input('filter_status');
            $archiveMode = $request->input('archive_mode', 'active'); // Default to 'active'

            // Get archived courses for the student (only when in archive mode)
            $archivedCourses = [];
            if ($archiveMode === 'archive') {
                $archivedCourses = CourseMaster::join('student_master_course__map', 'student_master_course__map.course_master_pk', '=', 'course_master.pk')
                    ->where('student_master_course__map.student_master_pk', $student_pk)
                    ->whereNotNull('course_master.end_date')
                    ->whereDate('course_master.end_date', '<', Carbon::today())
                    ->select('course_master.pk', 'course_master.course_name', 'course_master.end_date')
                    ->orderBy('course_master.end_date', 'desc')
                    ->get();
            }

            // Query all course group timetable mappings for this student's course and group
            $query = CourseGroupTimetableMapping::with([
                'course:pk,course_name,end_date',
                'group:pk,group_name',
                'timetable',
                'timetable.classSession:pk,shift_name,start_time,end_time',
                'timetable.venue:venue_id,venue_name',
                'timetable.faculty:pk,full_name',
            ]);

            // Apply course filter if provided (only in archive mode)
            if ($archiveMode === 'archive' && $filterCourse) {
                $query->where('Programme_pk', $filterCourse);
                // Also need to update group_pk based on the selected course
                // Get the group for this student and the selected course
                $studentGroupMap = StudentCourseGroupMap::with('groupTypeMasterCourseMasterMap')
                    ->where('student_master_pk', $student_pk)
                    ->whereHas('groupTypeMasterCourseMasterMap', function($q) use ($filterCourse) {
                        $q->where('course_name', $filterCourse);
                    })
                    ->first();
                
                if ($studentGroupMap && $studentGroupMap->groupTypeMasterCourseMasterMap) {
                    $query->where('group_pk', $studentGroupMap->groupTypeMasterCourseMasterMap->pk);
                }
            } else {
                // Default behavior: use the original course and group
                $query->where('group_pk', $group_pk)
                      ->where('Programme_pk', $course_pk);
            }

            // Apply archive/active filter for timetable records
            $query->whereHas('timetable', function ($q) use ($archiveMode) {
                if ($archiveMode === 'archive') {
                    // Archive mode: show inactive attendance records
                    $q->where('active_inactive', 0);
                } else {
                    // Active mode: show active attendance records
                    $q->where('active_inactive', 1);
                }
            });

            // Apply date filter
            if ($filterDate) {
                $query->whereHas('timetable', function ($q) use ($filterDate) {
                    $q->whereDate('START_DATE', '=', $filterDate);
                });
            }

            $courseGroups = $query->orderBy('timetable_pk', 'desc')->get();

            // Build attendance records array
            $attendanceRecords = [];
            $mdoDutyTypes = MDOEscotDutyMap::getMdoDutyTypes();
            // Medical and duty coverage for the whole set in two queries — the same
            // lookups the Excel export uses (PR #334 F-035).
            [$findMedical, $findDuty, $findLeave] = $this->otAttendanceCoverageLookups($courseGroups, $course_pk, $student_pk, $mdoDutyTypes);

            foreach ($courseGroups as $courseGroup) {
                $timetableDate = optional($courseGroup->timetable)->START_DATE;
                $timetablePk = $courseGroup->timetable_pk;

                // Use the course and group from the filtered courseGroup (or fallback to original)
                $currentCoursePk = $courseGroup->Programme_pk ?? $course_pk;
                $currentGroupPk = $courseGroup->group_pk ?? $group_pk;

                // Get attendance record
                $attendance = CourseStudentAttendance::where([
                    ['Student_master_pk', '=', $student_pk],
                    ['course_master_pk', '=', $currentCoursePk],
                    ['group_type_master_course_master_map_pk', '=', $currentGroupPk],
                    ['timetable_pk', '=', $timetablePk]
                ])->first();

                // Initialize record data
                $record = [
                    'date' => $timetableDate ? format_date($timetableDate, 'd/m/Y') : 'N/A',
                    'session_time' => optional($courseGroup->timetable)->class_session ?? 'N/A',
                    'venue' => optional($courseGroup->timetable)->venue->venue_name ?? 'N/A',
                    'group' => optional($courseGroup->group)->group_name ?? 'N/A',
                    'topic' => optional($courseGroup->timetable)->subject_topic ?? 'N/A',
                    'faculty' => $this->resolveTimetableFacultyNames($courseGroup->timetable),
                    'attendance_status' => 'Not Marked',
                    'duty_type' => null,
                    'exemption_type' => null,
                    'exemption_document' => null,
                    'exemption_comment' => null,
                ];

                // Format session time if classSession exists
                if ($courseGroup->timetable && $courseGroup->timetable->classSession) {
                    $record['session_time'] = optional($courseGroup->timetable->classSession)->start_time . ' - ' . optional($courseGroup->timetable->classSession)->end_time;
                }

                // A duty or exemption overlapping this session always counts as Present, and
                // it outranks the saved row: a duty assigned AFTER attendance was marked would
                // otherwise leave the OT showing the stale Late/Absent it was saved with.
                // AttendanceController::save applies the same precedence when writing.
                if ($timetableDate) {
                    // Check medical exemption — the OtExemptionResolver rule, the one
                    // save() and the admin grid use (PR #334 F-004).
                    $medicalExemption = $findMedical($timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                    if ($medicalExemption) {
                        $record['attendance_status'] = 'Present';
                        $record['exemption_type'] = 'Medical';
                        $record['exemption_document'] = $medicalExemption->Doc_upload;
                        $record['exemption_pk'] = $medicalExemption->pk;
                        $record['exemption_comment'] = $medicalExemption->Description;
                    } else {
                        // Check MDO/Escort/Other duties
                        // Check MDO
                        if (!empty($mdoDutyTypes['mdo'])) {
                            $mdoDuty = $findDuty('mdo', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($mdoDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $mdoDuty->Time_from,
                                $mdoDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['duty_type'] = 'MDO';
                            }
                        }

                        // Check Escort
                        if (!$record['duty_type'] && !empty($mdoDutyTypes['escort'])) {
                            $escortDuty = $findDuty('escort', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($escortDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $escortDuty->Time_from,
                                $escortDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['duty_type'] = 'Escort';
                            }
                        }

                        // Check Other
                        if (!$record['duty_type'] && !empty($mdoDutyTypes['other'])) {
                            $otherDuty = $findDuty('other', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($otherDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $otherDuty->Time_from,
                                $otherDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['exemption_type'] = 'Other';
                                $record['exemption_comment'] = $otherDuty->Remark ?? null;
                            }
                        }
                    }
                }

                // Approved leave → Absent, even over a duty / exemption found above (leave wins).
                $this->applyOtLeave($record, $findLeave, $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                // The saved status applies only when no duty or exemption covers the session.
                if ($attendance && $record['duty_type'] === null && $record['exemption_type'] === null) {
                    $status = $attendance->status;
                    switch ($status) {
                        case 1:
                            $record['attendance_status'] = 'Present';
                            // An Other Exemption can also be saved as Present (chosen in the
                            // mark-attendance confirmation popup); surface its reason too.
                            if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                                $record['exemption_type'] = 'Other Exemption';
                                $record['exemption_comment'] = $attendance->other_exemption_comments;
                            }
                            break;
                        case 2:
                            $record['attendance_status'] = 'Late';
                            break;
                        case 3:
                            $record['attendance_status'] = 'Absent';
                            // Other Exemption is stored as Absent + a typed reason;
                            // surface it in the Exemption / Comment columns.
                            if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                                $record['exemption_type'] = 'Other Exemption';
                                $record['exemption_comment'] = $attendance->other_exemption_comments;
                            }
                            break;
                        case 4:
                            $record['attendance_status'] = 'Present';
                            $record['duty_type'] = 'MDO';
                            break;
                        case 5:
                            $record['attendance_status'] = 'Present';
                            $record['duty_type'] = 'Escort';
                            break;
                        case 6:
                            $record['attendance_status'] = 'Present';
                            $record['exemption_type'] = 'Medical';
                            // Get medical exemption details
                            if ($timetableDate) {
                                $medicalExemption = $findMedical($timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                                if ($medicalExemption) {
                                    $record['exemption_document'] = $medicalExemption->Doc_upload;
                                    $record['exemption_pk'] = $medicalExemption->pk;
                                    $record['exemption_comment'] = $medicalExemption->Description;
                                }
                            }
                            break;
                        case 7:
                            $record['attendance_status'] = 'Present';
                            $record['exemption_type'] = 'Other';
                            // Get other exemption details
                            if ($timetableDate) {
                                $otherDutyType = $mdoDutyTypes['other'] ?? null;
                                if ($otherDutyType) {
                                    $otherExemption = MDOEscotDutyMap::where([
                                        ['course_master_pk', '=', $currentCoursePk],
                                        ['mdo_duty_type_master_pk', '=', $otherDutyType],
                                        ['selected_student_list', '=', $student_pk]
                                    ])->whereDate('mdo_date', '=', $timetableDate)->first();

                                    if ($otherExemption) {
                                        $record['exemption_comment'] = $otherExemption->Remark ?? null;
                                    }
                                }
                            }
                            break;
                    }
                }

                $attendanceRecords[] = $record;
            }

            // Apply attendance status filter
            if ($filterStatus) {
                $attendanceRecords = array_filter($attendanceRecords, function($record) use ($filterStatus) {
                    return $record['attendance_status'] === $filterStatus;
                });
                $attendanceRecords = array_values($attendanceRecords); // Re-index array
            }

            return view('admin.attendance.ot-student-view', compact(
                'course',
                'student',
                'attendanceRecords',
                'filterDate',
                'filterCourse',
                'filterStatus',
                'archivedCourses',
                'archiveMode',
                'group_pk',
                'course_pk',
                'timetable_pk',
                'student_pk'
            ));

        } catch (\Exception $e) {
            Log::error('Error fetching OT student attendance: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while fetching attendance data: ' . $e->getMessage());
        }
    }

    /**
     * The medical-exemption and duty lookups behind an OT's per-session attendance
     * rows: two queries for the whole set, then in-memory closures — so neither the
     * attendance view nor its Excel export queries per session (F-278-02; PR #334
     * F-035). Shared by OTmarkAttendanceView() and buildOtStudentAttendanceData()
     * so the page and the export cannot drift.
     *
     * @return array{0: \Closure, 1: \Closure, 2: \Closure} [findMedical(date, coursePk, classSession), findDuty(dutyKey, date, coursePk), findLeave(date, coursePk, classSession)]
     */
    private function otAttendanceCoverageLookups($courseGroups, $course_pk, $student_pk, array $mdoDutyTypes): array
    {
        $timetableDates = $courseGroups->pluck('timetable')->filter()
            ->pluck('START_DATE')->filter()
            ->map(fn($d) => substr($d, 0, 10))
            ->unique()->values()->all();

        $batchCoursePks = $courseGroups->pluck('Programme_pk')->filter()
            ->push($course_pk)->unique()->values()->all();

        // Active medical exemptions for the student (1 query; date-range checked in PHP)
        $medicalExemptions = StudentMedicalExemption::where('student_master_pk', $student_pk)
            ->where('active_inactive', 1)
            ->whereIn('course_master_pk', $batchCoursePks)
            ->get();

        // MDO/escort/other duty entries for the visible session dates (1 query instead of N×3)
        $allDutyTypeIds = array_values(array_filter($mdoDutyTypes));
        $mdoDutyMap = collect();
        if (!empty($allDutyTypeIds) && !empty($timetableDates)) {
            $mdoDutyMap = MDOEscotDutyMap::where('selected_student_list', $student_pk)
                ->whereIn('course_master_pk', $batchCoursePks)
                ->whereIn('mdo_duty_type_master_pk', $allDutyTypeIds)
                ->where(function ($q) use ($timetableDates) {
                    // G8: full-day ranges so the index on mdo_date is not defeated.
                    foreach ($timetableDates as $d) {
                        $q->orWhereBetween('mdo_date', [$d . ' 00:00:00', $d . ' 23:59:59']);
                    }
                })
                ->get()
                ->groupBy(fn($r) => $r->mdo_duty_type_master_pk . '|' . $r->course_master_pk . '|' . substr($r->mdo_date, 0, 10));
        }

        // In-memory helpers — zero DB queries inside the loop.
        // Coverage by the OtExemptionResolver rule (date span on dates, then the
        // session's time window), so this export agrees with save() and the admin
        // grid for timed exemptions (PR #334 F-004). Still zero queries per row.
        $findMedical = function (?string $date, $cPk, ?string $classSession = null) use ($medicalExemptions): ?object {
            if ($date === null) {
                return null;
            }

            return OtExemptionResolver::coveringMedicalExemption(
                $medicalExemptions->filter(fn($e) => (string) $e->course_master_pk === (string) $cPk),
                $date,
                $classSession
            );
        };

        $findDuty = function (?string $dutyKey, ?string $date, $cPk, ?string $classSession = null) use ($mdoDutyMap, $mdoDutyTypes): ?object {
            if ($date === null || empty($mdoDutyTypes[$dutyKey])) {
                return null;
            }
            $key = $mdoDutyTypes[$dutyKey] . '|' . $cPk . '|' . substr($date, 0, 10);
            $group = $mdoDutyMap->get($key, collect());

            // One type can have several duties a day: prefer the one that overlaps
            // the session, as OtExemptionResolver does (PR #334 F-061).
            return ($classSession === null ? null : $group->first(fn ($d) => $this->checkTimeOverlap($classSession, $d->Time_from, $d->Time_to)))
                ?? $group->first();
        };

        // Approved PT Exemption / General Leave (one query), the same rule the
        // admin mark sheet and save() use.
        $findLeave = OtExemptionResolver::leaveLookup((int) $student_pk, $batchCoursePks);

        return [$findMedical, $findDuty, $findLeave];
    }

    /**
     * Approved leave covering this session marks the OT Absent, with the leave
     * named in the Exemption / Comment columns. Leave wins over a duty or medical
     * exemption found above (client's rule, as on the mark sheet): the Duty column
     * still names the duty, but the status is Absent and the medical document no
     * longer applies.
     */
    private function applyOtLeave(array &$record, \Closure $findLeave, ?string $date, $coursePk, ?string $classSession): void
    {
        $leave = $findLeave($date, $coursePk, $classSession);
        if ($leave !== null) {
            $record['attendance_status'] = 'Absent';
            $record['exemption_type'] = $leave['type'];
            $record['exemption_comment'] = $leave['period'];
            if (array_key_exists('exemption_document', $record)) {
                $record['exemption_document'] = null;
            }
        }
    }

    /**
     * Build the OT student's per-session attendance rows for the given filters.
     * Mirrors the data assembled in {@see OTmarkAttendanceView()} so the Excel
     * export shows exactly what the page shows.
     *
     * @return array{student: mixed, course: mixed, attendanceRecords: array, filterDate: ?string, filterStatus: ?string}
     */
    private function buildOtStudentAttendanceData(Request $request, $group_pk, $course_pk, $timetable_pk, $student_pk): array
    {
        $student = StudentMaster::where('pk', $student_pk)->firstOrFail();
        $course = CourseMaster::where('pk', $course_pk)->firstOrFail();

        $filterDate = $this->otFilterDate($request);
        $filterCourse = $request->input('filter_course');
        $filterStatus = $request->input('filter_status');
        $archiveMode = $request->input('archive_mode', 'active');

        $query = CourseGroupTimetableMapping::with([
            'course:pk,course_name,end_date',
            'group:pk,group_name',
            'timetable',
            'timetable.classSession:pk,shift_name,start_time,end_time',
            'timetable.venue:venue_id,venue_name',
            'timetable.faculty:pk,full_name',
        ]);

        if ($archiveMode === 'archive' && $filterCourse) {
            $query->where('Programme_pk', $filterCourse);
            $studentGroupMap = StudentCourseGroupMap::with('groupTypeMasterCourseMasterMap')
                ->where('student_master_pk', $student_pk)
                ->whereHas('groupTypeMasterCourseMasterMap', function ($q) use ($filterCourse) {
                    $q->where('course_name', $filterCourse);
                })
                ->first();

            if ($studentGroupMap && $studentGroupMap->groupTypeMasterCourseMasterMap) {
                $query->where('group_pk', $studentGroupMap->groupTypeMasterCourseMasterMap->pk);
            }
        } else {
            $query->where('group_pk', $group_pk)->where('Programme_pk', $course_pk);
        }

        $query->whereHas('timetable', function ($q) use ($archiveMode) {
            $q->where('active_inactive', $archiveMode === 'archive' ? 0 : 1);
        });

        if ($filterDate) {
            $query->whereHas('timetable', function ($q) use ($filterDate) {
                // G8: full-day range keeps the index on START_DATE usable.
                $q->whereBetween('START_DATE', [$filterDate . ' 00:00:00', $filterDate . ' 23:59:59']);
            });
        }

        $courseGroups = $query->orderBy('timetable_pk', 'desc')->get();

        $attendanceRecords = [];
        $mdoDutyTypes = MDOEscotDutyMap::getMdoDutyTypes();

        // --- F-278-02: Batch-load all supporting data before the loop to eliminate N+1 queries ---
        $timetablePks = $courseGroups->pluck('timetable_pk')->filter()->unique()->values()->all();

        // 1. All attendance records for the visible timetables (1 query instead of N)
        $attendanceMap = empty($timetablePks)
            ? collect()
            : CourseStudentAttendance::where('Student_master_pk', $student_pk)
                ->whereIn('timetable_pk', $timetablePks)
                ->get()
                ->keyBy('timetable_pk');

        // 2–3. Medical exemptions and duties — shared with OTmarkAttendanceView().
        [$findMedical, $findDuty, $findLeave] = $this->otAttendanceCoverageLookups($courseGroups, $course_pk, $student_pk, $mdoDutyTypes);
        // -----------------------------------------------------------------------------------------

        foreach ($courseGroups as $courseGroup) {
            $timetableDate = optional($courseGroup->timetable)->START_DATE;
            $timetablePk = $courseGroup->timetable_pk;
            $currentCoursePk = $courseGroup->Programme_pk ?? $course_pk;
            $currentGroupPk = $courseGroup->group_pk ?? $group_pk;

            $attendance = $attendanceMap->get($timetablePk);

            $record = [
                'date' => $timetableDate ? format_date($timetableDate, 'd/m/Y') : 'N/A',
                'session_time' => optional($courseGroup->timetable)->class_session ?? 'N/A',
                'venue' => optional($courseGroup->timetable)->venue->venue_name ?? 'N/A',
                'group' => optional($courseGroup->group)->group_name ?? 'N/A',
                'topic' => optional($courseGroup->timetable)->subject_topic ?? 'N/A',
                'faculty' => $this->resolveTimetableFacultyNames($courseGroup->timetable),
                'attendance_status' => 'Not Marked',
                'duty_type' => null,
                'exemption_type' => null,
                'exemption_document' => null,
                'exemption_comment' => null,
            ];

            if ($courseGroup->timetable && $courseGroup->timetable->classSession) {
                $record['session_time'] = optional($courseGroup->timetable->classSession)->start_time . ' - ' . optional($courseGroup->timetable->classSession)->end_time;
            }

            // A duty or exemption overlapping this session always counts as Present, and
            // it outranks the saved row: a duty assigned AFTER attendance was marked would
            // otherwise leave the OT showing the stale Late/Absent it was saved with.
            // AttendanceController::save applies the same precedence when writing.
            if ($timetableDate) {
                $medicalExemption = $findMedical($timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                if ($medicalExemption) {
                    $record['attendance_status'] = 'Present';
                    $record['exemption_type'] = 'Medical';
                    $record['exemption_document'] = $medicalExemption->Doc_upload;
                    $record['exemption_pk'] = $medicalExemption->pk;
                    $record['exemption_comment'] = $medicalExemption->Description;
                } else {
                    $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;

                    $mdoDuty = $findDuty('mdo', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);
                    if ($mdoDuty && $this->checkTimeOverlap($timetableClassSession, $mdoDuty->Time_from, $mdoDuty->Time_to)) {
                        $record['attendance_status'] = 'Present';
                        $record['duty_type'] = 'MDO';
                    }

                    if (!$record['duty_type']) {
                        $escortDuty = $findDuty('escort', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);
                        if ($escortDuty && $this->checkTimeOverlap($timetableClassSession, $escortDuty->Time_from, $escortDuty->Time_to)) {
                            $record['attendance_status'] = 'Present';
                            $record['duty_type'] = 'Escort';
                        }
                    }

                    if (!$record['duty_type']) {
                        $otherDuty = $findDuty('other', $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);
                        if ($otherDuty && $this->checkTimeOverlap($timetableClassSession, $otherDuty->Time_from, $otherDuty->Time_to)) {
                            $record['attendance_status'] = 'Present';
                            $record['exemption_type'] = 'Other';
                            $record['exemption_comment'] = $otherDuty->Remark ?? null;
                        }
                    }
                }
            }

            // Approved leave → Absent, even over a duty / exemption found above (leave wins).
            $this->applyOtLeave($record, $findLeave, $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

            // The saved status applies only when no duty or exemption covers the session.
            if ($attendance && $record['duty_type'] === null && $record['exemption_type'] === null) {
                switch ((int) $attendance->status) {
                    case 1:
                        $record['attendance_status'] = 'Present';
                        // An Other Exemption can also be saved as Present (chosen in the
                        // mark-attendance confirmation popup); surface its reason too.
                        if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                            $record['exemption_type'] = 'Other Exemption';
                            $record['exemption_comment'] = $attendance->other_exemption_comments;
                        }
                        break;
                    case 2:
                        $record['attendance_status'] = 'Late';
                        break;
                    case 3:
                        $record['attendance_status'] = 'Absent';
                        if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                            $record['exemption_type'] = 'Other Exemption';
                            $record['exemption_comment'] = $attendance->other_exemption_comments;
                        }
                        break;
                    case 4:
                        $record['attendance_status'] = 'Present';
                        $record['duty_type'] = 'MDO';
                        break;
                    case 5:
                        $record['attendance_status'] = 'Present';
                        $record['duty_type'] = 'Escort';
                        break;
                    case 6:
                        $record['attendance_status'] = 'Present';
                        $record['exemption_type'] = 'Medical';
                        $medicalExemption = $findMedical($timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);
                        if ($medicalExemption) {
                            $record['exemption_document'] = $medicalExemption->Doc_upload;
                            $record['exemption_pk'] = $medicalExemption->pk;
                            $record['exemption_comment'] = $medicalExemption->Description;
                        }
                        break;
                    case 7:
                        $record['attendance_status'] = 'Present';
                        $record['exemption_type'] = 'Other';
                        $otherExemption = $findDuty('other', $timetableDate, $currentCoursePk);
                        if ($otherExemption) {
                            $record['exemption_comment'] = $otherExemption->Remark ?? null;
                        }
                        break;
                }
            }

            $attendanceRecords[] = $record;
        }

        if ($filterStatus) {
            $attendanceRecords = array_values(array_filter($attendanceRecords, function ($record) use ($filterStatus) {
                return $record['attendance_status'] === $filterStatus;
            }));
        }

        return compact('student', 'course', 'attendanceRecords', 'filterDate', 'filterStatus');
    }

    /**
     * Download the OT student's attendance as a styled .xlsx (real Excel, with the
     * LBSNAA header + logos), mirroring the admin Attendance Report export.
     */
    public function exportOtStudentAttendanceExcel(Request $request, $group_pk, $course_pk, $timetable_pk, $student_pk)
    {
        // The same rule as the page and its feed, applied to every caller (PR #334
        // F-031): a trainee only their own record, anyone else only with a Training
        // Section role. The workbook carries the medical exemption description, and
        // the old check (Student-OT role only) let every non-trainee login download
        // any trainee's. Outside the try, whose catch (\Exception) would swallow it.
        if (! $this->canViewOtStudentAttendance($student_pk)) {
            abort(403);
        }

        try {
            $data = $this->buildOtStudentAttendanceData($request, $group_pk, $course_pk, $timetable_pk, $student_pk);

            $safeCode = trim(preg_replace('/[^A-Za-z0-9\-_]+/', '_', (string) ($data['student']->generated_OT_code ?? 'OT')), '_');
            $filename = 'Attendance_' . ($safeCode !== '' ? $safeCode : 'OT') . '_' . date('YmdHis') . '.xlsx';

            $export = new \App\Exports\OtStudentAttendanceExport(
                $data['attendanceRecords'],
                $data['student'],
                $data['course'],
                $data['filterDate'] ?? null,
                $data['filterStatus'] ?? null
            );

            return Excel::download($export, $filename);
        } catch (\Exception $e) {
            Log::error('Error exporting OT student attendance: ' . $e->getMessage());
            return redirect()->back()->with('error', 'An error occurred while exporting attendance: ' . $e->getMessage());
        }
    }

        private function getOTAttendanceData(Request $request, $group_pk, $course_pk, $timetable_pk, $student_pk) {
            // Get filter parameters from request - Default to today's date if not provided
            $filterDate = $this->otFilterDate($request);
            $filterSessionTime = $request->input('filter_session_time');
            $filterCourse = $request->input('filter_course');
            $archiveMode = $request->input('archive_mode', 'active');
            
            // Check if we should filter by time (only for today's date, before current time)
            $filterByTime = false;
            if ($filterDate === Carbon::today()->format('Y-m-d')) {
                $filterByTime = true;
            }

            // Query all course group timetable mappings for this student's course and group
            $query = CourseGroupTimetableMapping::with([
                'course:pk,course_name,end_date',
                'group:pk,group_name',
                'timetable',
                'timetable.classSession:pk,shift_name,start_time,end_time',
                'timetable.venue:venue_id,venue_name',
                'timetable.faculty:pk,full_name',
            ]);

            // Apply course filter if provided (only in archive mode)
            if ($archiveMode === 'archive' && $filterCourse) {
                $query->where('Programme_pk', $filterCourse);
                // Also need to update group_pk based on the selected course
                // Get the group for this student and the selected course
                $studentGroupMap = StudentCourseGroupMap::with('groupTypeMasterCourseMasterMap')
                    ->where('student_master_pk', $student_pk)
                    ->whereHas('groupTypeMasterCourseMasterMap', function($q) use ($filterCourse) {
                        $q->where('course_name', $filterCourse);
                    })
                    ->first();
                
                if ($studentGroupMap && $studentGroupMap->groupTypeMasterCourseMasterMap) {
                    $query->where('group_pk', $studentGroupMap->groupTypeMasterCourseMasterMap->pk);
                }
            } else {
                // Default behavior: use the original course and group
                $query->where('group_pk', $group_pk)
                      ->where('Programme_pk', $course_pk);
            }



            // Apply archive/active filter for timetable records
    if($archiveMode){
    $query->whereHas('timetable', function ($q) use ($archiveMode) {
            if ($archiveMode === 'archive') {
                // Archive mode: show inactive attendance records
                $q->where('active_inactive', 0);
            } else {
                // Active mode: show active attendance records
                $q->where('active_inactive', 1);
            }
        });
    }
    
    if ($filterDate) {
        $query->whereHas('timetable', function ($q) use ($filterDate) {
            // Ensure correct column casing
            $q->whereDate('START_DATE', $filterDate);
        });
    }

    if ($filterSessionTime){
                $query->whereHas('timetable', function ($q) use ($filterSessionTime) {
                    // Check if filterSessionTime is a class_session_master_pk (numeric) or a manual session string
                    if (is_numeric($filterSessionTime)) {
                        $q->where('class_session', $filterSessionTime);
                    } else {
                        $q->where('class_session', $filterSessionTime);
                    }
                });
      }

      $courseGroups = $query->orderBy('timetable_pk', 'desc')->get();
      $attendanceRecords = [];
      $mdoDutyTypes = MDOEscotDutyMap::getMdoDutyTypes();
      // Approved PT Exemption / General Leave, one query for every session listed.
      $findLeave = OtExemptionResolver::leaveLookup(
          (int) $student_pk,
          $courseGroups->pluck('Programme_pk')->filter()->push($course_pk)->unique()->values()->all()
      );
      foreach ($courseGroups as $courseGroup) {
                $timetableDate = optional($courseGroup->timetable)->START_DATE;
                $timetablePk = $courseGroup->timetable_pk;

                // Filter by time: Skip sessions that haven't ended yet (only when filtering today's date by default)
                if ($filterByTime && $timetableDate && Carbon::parse($timetableDate)->format('Y-m-d') === Carbon::today()->format('Y-m-d')) {
                    // Check if session has ended
                    $sessionEnded = false;
                    if ($courseGroup->timetable && $courseGroup->timetable->classSession && $courseGroup->timetable->classSession->end_time) {
                        $endTime = $courseGroup->timetable->classSession->end_time;
                        $currentTime = Carbon::now()->format('H:i:s');
                        if ($endTime < $currentTime) {
                            $sessionEnded = true;
                        }
                    } else {
                        // For manual sessions or sessions without end_time, include them (can't determine end time)
                        $sessionEnded = true;
                    }
                    
                    // Skip this record if session hasn't ended
                    if (!$sessionEnded) {
                        continue;
                    }
                }

                // Use the course and group from the filtered courseGroup (or fallback to original)
                $currentCoursePk = $courseGroup->Programme_pk ?? $course_pk;
                $currentGroupPk = $courseGroup->group_pk ?? $group_pk;

                // Get attendance record
                $attendance = CourseStudentAttendance::where([
                    ['Student_master_pk', '=', $student_pk],
                    ['course_master_pk', '=', $currentCoursePk],
                    ['group_type_master_course_master_map_pk', '=', $currentGroupPk],
                    ['timetable_pk', '=', $timetablePk]
                ])->first();

                // Initialize record data
                $record = [
                    'date' => $timetableDate ? format_date($timetableDate, 'd/m/Y') : 'N/A',
                    'session_time' => optional($courseGroup->timetable)->class_session ?? 'N/A',
                    'venue' => optional($courseGroup->timetable)->venue->venue_name ?? 'N/A',
                    'group' => optional($courseGroup->group)->group_name ?? 'N/A',
                    'topic' => optional($courseGroup->timetable)->subject_topic ?? 'N/A',
                    'faculty' => $this->resolveTimetableFacultyNames($courseGroup->timetable),
                    'attendance_status' => 'Not Marked',
                    'duty_type' => null,
                    'exemption_type' => null,
                    'exemption_document' => null,
                    'exemption_comment' => null,
                ];

                // Format session time if classSession exists
                if ($courseGroup->timetable && $courseGroup->timetable->classSession) {
                    $record['session_time'] = optional($courseGroup->timetable->classSession)->start_time . ' - ' . optional($courseGroup->timetable->classSession)->end_time;
                }

                // A duty or exemption overlapping this session always counts as Present, and
                // it outranks the saved row: a duty assigned AFTER attendance was marked would
                // otherwise leave the OT showing the stale Late/Absent it was saved with.
                // AttendanceController::save applies the same precedence when writing.
                if ($timetableDate) {
                    // Check medical exemption — the OtExemptionResolver rule, the one
                    // save() and the admin grid use (PR #334 F-004).
                    $medicalExemption = $this->coveringMedicalExemption($currentCoursePk, $student_pk, $courseGroup->timetable);

                    if ($medicalExemption) {
                        $record['attendance_status'] = 'Present';
                        $record['exemption_type'] = 'Medical';
                        $record['exemption_document'] = $medicalExemption->Doc_upload;
                        $record['exemption_pk'] = $medicalExemption->pk;
                        $record['exemption_comment'] = $medicalExemption->Description;
                    } else {
                        // Check MDO/Escort/Other duties
                        // Check MDO
                        if (!empty($mdoDutyTypes['mdo'])) {
                            $mdoDuty = MDOEscotDutyMap::where([
                                ['course_master_pk', '=', $currentCoursePk],
                                ['mdo_duty_type_master_pk', '=', $mdoDutyTypes['mdo']],
                                ['selected_student_list', '=', $student_pk]
                            ])->whereDate('mdo_date', '=', $timetableDate)->get()
                                ->first(fn ($d) => $this->checkTimeOverlap(optional($courseGroup->timetable)->class_session, $d->Time_from, $d->Time_to));

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($mdoDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $mdoDuty->Time_from,
                                $mdoDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['duty_type'] = 'MDO';
                            }
                        }

                        // Check Escort
                        if (!$record['duty_type'] && !empty($mdoDutyTypes['escort'])) {
                            $escortDuty = MDOEscotDutyMap::where([
                                ['course_master_pk', '=', $currentCoursePk],
                                ['mdo_duty_type_master_pk', '=', $mdoDutyTypes['escort']],
                                ['selected_student_list', '=', $student_pk]
                            ])->whereDate('mdo_date', '=', $timetableDate)->get()
                                ->first(fn ($d) => $this->checkTimeOverlap(optional($courseGroup->timetable)->class_session, $d->Time_from, $d->Time_to));

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($escortDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $escortDuty->Time_from,
                                $escortDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['duty_type'] = 'Escort';
                            }
                        }

                        // Check Other
                        if (!$record['duty_type'] && !empty($mdoDutyTypes['other'])) {
                            $otherDuty = MDOEscotDutyMap::where([
                                ['course_master_pk', '=', $currentCoursePk],
                                ['mdo_duty_type_master_pk', '=', $mdoDutyTypes['other']],
                                ['selected_student_list', '=', $student_pk]
                            ])->whereDate('mdo_date', '=', $timetableDate)->get()
                                ->first(fn ($d) => $this->checkTimeOverlap(optional($courseGroup->timetable)->class_session, $d->Time_from, $d->Time_to));

                            // Get timetable class_session for time overlap checking
                            $timetableClassSession = optional($courseGroup->timetable)->class_session ?? null;
                            
                            if ($otherDuty && $this->checkTimeOverlap(
                                $timetableClassSession,
                                $otherDuty->Time_from,
                                $otherDuty->Time_to
                            )) {
                                $record['attendance_status'] = 'Present';
                                $record['exemption_type'] = 'Other';
                                $record['exemption_comment'] = $otherDuty->Remark ?? null;
                            }
                        }
                    }
                }

                // Approved leave → Absent, even over a duty / exemption found above (leave wins).
                $this->applyOtLeave($record, $findLeave, $timetableDate, $currentCoursePk, optional($courseGroup->timetable)->class_session);

                // The saved status applies only when no duty or exemption covers the session.
                if ($attendance && $record['duty_type'] === null && $record['exemption_type'] === null) {
                    $status = $attendance->status;
                    switch ($status) {
                        case 1:
                            $record['attendance_status'] = 'Present';
                            // An Other Exemption can also be saved as Present (chosen in the
                            // mark-attendance confirmation popup); surface its reason too.
                            if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                                $record['exemption_type'] = 'Other Exemption';
                                $record['exemption_comment'] = $attendance->other_exemption_comments;
                            }
                            break;
                        case 2:
                            $record['attendance_status'] = 'Late';
                            break;
                        case 3:
                            $record['attendance_status'] = 'Absent';
                            // Other Exemption is stored as Absent + a typed reason;
                            // surface it in the Exemption / Comment columns.
                            if (trim((string) ($attendance->other_exemption_comments ?? '')) !== '') {
                                $record['exemption_type'] = 'Other Exemption';
                                $record['exemption_comment'] = $attendance->other_exemption_comments;
                            }
                            break;
                        case 4:
                            $record['attendance_status'] = 'Present';
                            $record['duty_type'] = 'MDO';
                            break;
                        case 5:
                            $record['attendance_status'] = 'Present';
                            $record['duty_type'] = 'Escort';
                            break;
                        case 6:
                            $record['attendance_status'] = 'Present';
                            $record['exemption_type'] = 'Medical';
                            // Get medical exemption details
                            if ($timetableDate) {
                                $medicalExemption = $this->coveringMedicalExemption($currentCoursePk, $student_pk, $courseGroup->timetable);

                                if ($medicalExemption) {
                                    $record['exemption_document'] = $medicalExemption->Doc_upload;
                                    $record['exemption_pk'] = $medicalExemption->pk;
                                    $record['exemption_comment'] = $medicalExemption->Description;
                                }
                            }
                            break;
                        case 7:
                            $record['attendance_status'] = 'Present';
                            $record['exemption_type'] = 'Other';
                            // Get other exemption details
                            if ($timetableDate) {
                                $otherDutyType = $mdoDutyTypes['other'] ?? null;
                                if ($otherDutyType) {
                                    $otherExemption = MDOEscotDutyMap::where([
                                        ['course_master_pk', '=', $currentCoursePk],
                                        ['mdo_duty_type_master_pk', '=', $otherDutyType],
                                        ['selected_student_list', '=', $student_pk]
                                    ])->whereDate('mdo_date', '=', $timetableDate)->first();

                                    if ($otherExemption) {
                                        $record['exemption_comment'] = $otherExemption->Remark ?? null;
                                    }
                                }
                            }
                            break;
                    }
                }

                $attendanceRecords[] = $record;
            }
       return DataTables::of(collect($attendanceRecords))
    ->addIndexColumn()

    ->addColumn('date', function ($row) {
                $date = $row['date'] ?? 'N/A';
                $time = $row['session_time'] ?? 'N/A';
                return $date . ' ' . $time;
     })

    ->addColumn('venue', content: fn ($row) => $row['venue'] ?? 'N/A')

    ->addColumn('group', fn ($row) => $row['group'] ?? 'N/A')

    ->addColumn('topic', fn ($row) => $row['topic'] ?? 'N/A')

    ->addColumn('faculty', fn ($row) => $row['faculty'] ?? 'N/A')

    ->addColumn('attendance_status', function ($row) {
        $status = $row['attendance_status'] ?? 'Not Marked';

        if ($status === 'Present') {
            $color = 'success';
            $icon  = 'bi-check-circle-fill';
        } elseif ($status === 'Late') {
            $color = 'warning';
            $icon  = 'bi-clock-fill';
        } elseif ($status === 'Absent') {
            $color = 'danger';
            $icon  = 'bi-x-octagon-fill';
        } else {
            $color = 'secondary';
            $icon  = 'bi-question-circle-fill';
        }

        return '
            <span class="badge bg-'.$color.' fw-bold py-2 px-3">
                <i class="bi '.$icon.' me-1"></i> '.$status.'
            </span>
        ';
    })
    ->rawColumns(['attendance_status'])

    ->addColumn('duty_type', fn ($row) => $row['duty_type'] ?? '')

    ->addColumn('exemption_type', fn ($row) => $row['exemption_type'] ?? '')
    
    ->addColumn('exemption_document', fn ($row) => $row['exemption_document'] ?? null)
    
    ->addColumn('exemption_comment', fn ($row) => $row['exemption_comment'] ?? null)

    ->make(true);
    }

    public function OTmarkAttendanceData(Request $request)
    {
        // PR #334 F-044: the student_pk comes from the query string, so check it
        // belongs to the caller (or that the caller is Training Section staff).
        if (! $this->canViewOtStudentAttendance($request->input('student_pk'))) {
            abort(403);
        }

        try {
            $group_pk = $request->input('group_pk');
            $course_pk = $request->input('course_pk');
            $timetable_pk = $request->input('timetable_pk');
            $student_pk = $request->input('student_pk');

            if (!$group_pk || !$course_pk || !$student_pk) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Missing required parameters'
                ], 400);
            }

            return $this->getOTAttendanceData($request, $group_pk, $course_pk, $timetable_pk, $student_pk);
        } catch (\Exception $e) {
            Log::error('Error fetching OT attendance data: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The OT attendance page / feed / export date filter as Y-m-d, today when
     * absent. Strings only: ?filter_date[]= reached strtotime(array), a TypeError
     * that their catch (\Exception) does not catch, so 500 (PR #334 F-050).
     */
    private function otFilterDate(Request $request): string
    {
        $value = $request->input('filter_date');

        return is_string($value) && $value !== '' ? date('Y-m-d', strtotime($value)) : date('Y-m-d');
    }

    /**
     * Who may read one officer trainee's attendance, medical-exemption details
     * included (PR #334 F-044). A trainee login (auth_student_master_pk(), the one
     * identity rule, F-074) sees only its own record. Any other
     * login needs an explicit Training Section role, whatever else it holds: a staff
     * login that also carries an Officer Trainee role is still staff. The page, its
     * feed and the Excel export all apply this one rule (F-031).
     */
    private function canViewOtStudentAttendance($student_pk): bool
    {
        $user = auth()->user();
        if (! $user || ! is_scalar($student_pk) || (string) $student_pk === '') {
            return false;
        }

        $ownStudentPk = auth_student_master_pk();
        if ($ownStudentPk !== null || ($user->user_category ?? '') === 'S') {
            return $ownStudentPk === (string) $student_pk;
        }

        return isTrainingSectionUser();
    }

    /**
     * Check if class_session time overlaps with duty Time_from and Time_to
     */
    protected function checkTimeOverlap(?string $classSession, ?string $dutyTimeFrom, ?string $dutyTimeTo): bool
    {
        if (empty($classSession) || empty($dutyTimeFrom) || empty($dutyTimeTo)) {
            return false;
        }

        // Parse class_session to get start and end times
        $classSessionTimes = $this->parseClassSession($classSession);
        if (!$classSessionTimes) {
            return false;
        }

        $classStartTime = $classSessionTimes['start'];
        $classEndTime = $classSessionTimes['end'];

        // Convert duty times to seconds for comparison
        $dutyStartSeconds = $this->timeToSeconds($dutyTimeFrom);
        $dutyEndSeconds = $this->timeToSeconds($dutyTimeTo);
        $classStartSeconds = $this->timeToSeconds($classStartTime);
        $classEndSeconds = $this->timeToSeconds($classEndTime);

        if ($dutyStartSeconds === false || $dutyEndSeconds === false || 
            $classStartSeconds === false || $classEndSeconds === false) {
            return false;
        }

        // Check if class session time overlaps with duty time range
        return ($classStartSeconds <= $dutyEndSeconds && $classEndSeconds >= $dutyStartSeconds);
    }

    /**
     * Parse class_session string to extract start and end times
     */
    protected function parseClassSession(?string $classSession): ?array
    {
        if (empty($classSession)) {
            return null;
        }

        // Check if class_session is a numeric ID (PK reference to ClassSessionMaster)
        if (is_numeric($classSession)) {
            $classSessionMaster = ClassSessionMaster::find($classSession);
            if ($classSessionMaster && $classSessionMaster->start_time && $classSessionMaster->end_time) {
                return [
                    'start' => date('H:i', strtotime($classSessionMaster->start_time)),
                    'end' => date('H:i', strtotime($classSessionMaster->end_time))
                ];
            }
            return null;
        }

        // Parse string format like "10:35 AM - 11:30 AM" or "10:35 - 11:30"
        $separators = [' - ', ' to ', '-'];
        $timeParts = null;
        
        foreach ($separators as $separator) {
            if (strpos($classSession, $separator) !== false) {
                $parts = explode($separator, $classSession);
                if (count($parts) === 2) {
                    $timeParts = [
                        'start' => trim($parts[0]),
                        'end' => trim($parts[1])
                    ];
                    break;
                }
            }
        }

        if (!$timeParts) {
            return null;
        }

        // Convert times to H:i format (24-hour)
        try {
            $startTime = date('H:i', strtotime($timeParts['start']));
            $endTime = date('H:i', strtotime($timeParts['end']));
            
            return [
                'start' => $startTime,
                'end' => $endTime
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Convert time string to seconds for easy comparison
     */
    protected function timeToSeconds(?string $time): int|false
    {
        if (empty($time)) {
            return false;
        }

        try {
            // First, try to parse as "H:i" or "H:i:s" format directly
            if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($time), $matches)) {
                $hours = (int)$matches[1];
                $minutes = (int)$matches[2];
                $seconds = isset($matches[3]) ? (int)$matches[3] : 0;
                
                // Validate ranges
                if ($hours >= 0 && $hours <= 23 && $minutes >= 0 && $minutes <= 59 && $seconds >= 0 && $seconds <= 59) {
                    return ($hours * 3600) + ($minutes * 60) + $seconds;
                }
            }
            
            // Fallback: Try to parse with strtotime (for formats like "10:00 AM")
            $timestamp = strtotime($time);
            if ($timestamp !== false) {
                $hours = (int)date('H', $timestamp);
                $minutes = (int)date('i', $timestamp);
                $seconds = (int)date('s', $timestamp);

                return ($hours * 3600) + ($minutes * 60) + $seconds;
            }
            
            return false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Course cell: always show course short name (`couse_short_name`), and use full name for hover tooltip.
     */
    private function formatAttendanceCourseCell(?string $shortRaw, ?string $fullRaw): string
    {
        $short = is_string($shortRaw) ? trim($shortRaw) : (is_numeric($shortRaw) ? trim((string) $shortRaw) : '');
        $full = is_string($fullRaw) ? trim($fullRaw) : (is_numeric($fullRaw) ? trim((string) $fullRaw) : '');
        if ($full === '' && $short === '') {
            return 'N/A';
        }
        // Display: always course short name (or fallback to full if short is empty)
        $display = $short !== '' ? $short : $full;
        // Hover/title: always full course name (or fallback to display)
        $title = $full !== '' ? $full : $display;

        return '<span class="attendance-course-cell text-primary fw-medium" data-tooltip="' . e($title) . '">' . e($display) . '</span>';
    }

    /**
     * timetable.faculty_master / internal_faculty are often JSON arrays of faculty PKs — not a single FK.
     */
    /**
     * Faculty ids as stored on a timetable row: normally a JSON list — ["84"]
     * or [84] — but occasionally a bare id. Returns [] for anything unparseable.
     */
    private function parseFacultyIds($raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        if (!is_array($decoded)) {
            return is_numeric($raw) ? [(int) $raw] : [];
        }

        $ids = [];
        foreach ($decoded as $id) {
            if ($id !== null && $id !== '' && is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Branded LBSNAA header images as embedded data-URIs for the PDF view
     * (mirrors the Medical Exemption Report export header).
     *
     * @return array{logoLeft:?string,logoRight:?string,titleHindi:?string}
     */
    private function pdfHeaderAssets(): array
    {
        $toDataUri = static function (string $path): ?string {
            if (! is_file($path) || ! is_readable($path)) {
                return null;
            }
            $raw = @file_get_contents($path);
            if ($raw === false) {
                return null;
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'svg' => 'image/svg+xml',
                'jpg', 'jpeg' => 'image/jpeg',
                default => 'image/png',
            };

            return 'data:' . $mime . ';base64,' . base64_encode($raw);
        };

        $rightLogo = public_path('admin_assets/images/logos/constitution-75.png');
        if (! is_file($rightLogo)) {
            $rightLogo = public_path('admin_assets/images/logos/Azadi-Ka-Amrit-Mahotsav-Logo.png');
        }

        return [
            'logoLeft'   => $toDataUri(public_path('admin_assets/images/logos/logo_new.png')),
            'logoRight'  => $toDataUri($rightLogo),
            'titleHindi' => $toDataUri(public_path('admin_assets/images/logos/lbsnaa-title-hi.png')),
        ];
    }

    /**
     * The OT's medical exemption covering one timetabled session, or null.
     *
     * Loads the active exemptions whose dates span the session's DATE (compared
     * as dates — from_date / to_date are datetimes, and comparing them raw
     * against a midnight session date kept an exemption that ended earlier that
     * day and dropped one that started later), then asks OtExemptionResolver
     * whether one covers the session's time. That is the rule save() and the
     * admin grid already apply, so the OT's own view and export can no longer
     * show Present where the saved and admin-visible status is Absent
     * (PR #334 F-004).
     */
    private function coveringMedicalExemption($coursePk, $studentPk, ?CalendarEvent $timetable): ?object
    {
        if (! $timetable || empty($timetable->START_DATE)) {
            return null;
        }

        $date = substr((string) $timetable->START_DATE, 0, 10);

        $candidates = StudentMedicalExemption::where([
            ['course_master_pk', '=', $coursePk],
            ['student_master_pk', '=', $studentPk],
            ['active_inactive', '=', 1],
        ])
            ->whereDate('from_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('to_date')->orWhereDate('to_date', '>=', $date);
            })
            ->get();

        return OtExemptionResolver::coveringMedicalExemption($candidates, $date, $timetable->class_session);
    }

    private function resolveTimetableFacultyNames(?CalendarEvent $timetable): string
    {
        if (!$timetable) {
            return 'N/A';
        }

        static $cache = [];

        $ids = [];
        foreach (['faculty_master', 'internal_faculty'] as $column) {
            $ids = array_merge($ids, $this->parseFacultyIds($timetable->{$column} ?? null));
        }

        $ids = array_values(array_unique(array_filter($ids)));
        if (!empty($ids)) {
            sort($ids);
            $cacheKey = implode(',', $ids);
            if (!array_key_exists($cacheKey, $cache)) {
                $names = FacultyMaster::whereIn('pk', $ids)
                    ->pluck('full_name')
                    ->filter(static fn ($n) => $n !== null && trim((string) $n) !== '')
                    ->values();
                $cache[$cacheKey] = $names->isNotEmpty() ? $names->implode(', ') : null;
            }
            if ($cache[$cacheKey] !== null) {
                return $cache[$cacheKey];
            }
        }

        $legacy = $timetable->faculty?->full_name;

        return ($legacy !== null && trim((string) $legacy) !== '') ? $legacy : 'N/A';
    }
}
