<?php

namespace App\Http\Controllers\Admin\Registration;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CourseMaster;
use App\Models\StudentMasterCourseMap;
use App\Models\ServiceMaster;
use App\Models\FcRegistrationMaster;
use App\Models\StudentMaster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\StudentEnrollmentExport as StudentsExport;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\StudentEnrollmentExport;
use App\Exports\CourseParticipantExport;
use Illuminate\Validation\Rule;
use Mpdf\Mpdf;
use Yajra\DataTables\Facades\DataTables;
use App\Imports\CourseWiseOTImport;
use App\Models\CourseWiseOTList;



class EnrollementController extends Controller
{
    /**
     * Check if a student has an active course (end_date has not expired)
     * 
     * @param int $studentId
     * @return array|null Returns array with course info if active course exists, null otherwise
     */
    private function hasActiveCourse($studentId)
    {
        $currentDate = now()->toDateString();

        $activeEnrollment = StudentMasterCourseMap::with('course')
            ->where('student_master_pk', $studentId)
            ->where('active_inactive', 1)
            ->whereHas('course', function ($query) use ($currentDate) {
                $query->where(function ($q) use ($currentDate) {
                    // Course is active if end_date is null or end_date >= current date
                    $q->whereNull('end_date')
                        ->orWhere('end_date', '>=', $currentDate);
                });
            })
            ->first();

        if ($activeEnrollment && $activeEnrollment->course) {
            return [
                'course_pk' => $activeEnrollment->course->pk,
                'course_name' => $activeEnrollment->course->course_name,
                'end_date' => $activeEnrollment->course->end_date,
            ];
        }

        return null;
    }

    public function create()
    {
        $currentDate = now()->toDateString();

        // Get courses that are active AND valid (ongoing or upcoming)
        $courses = CourseMaster::where('active_inactive', 1)
            ->where(function ($q) use ($currentDate) {
                // Ongoing courses
                $q->where(function ($ongoing) use ($currentDate) {
                    $ongoing->where('start_year', '<=', $currentDate)
                        ->where(function ($end) use ($currentDate) {
                            $end->whereNull('end_date')
                                ->orWhere('end_date', '>=', $currentDate);
                        });
                })
                    // OR upcoming courses
                    ->orWhere('start_year', '>', $currentDate);
            })
            ->orderBy('course_name')
            ->get(['pk', 'course_name', 'couse_short_name']);

        $previousCoursePksQuery = StudentMasterCourseMap::query()
            ->whereNotNull('course_master_pk')
            ->select('course_master_pk')
            ->distinct();

        if (auth()->check() && !empty(auth()->user()->student_master_pk)) {
            $studentId = auth()->user()->student_master_pk;
            $previousCoursePksQuery->where('student_master_pk', $studentId);
        }

        $previousCoursePks = $previousCoursePksQuery->pluck('course_master_pk')->toArray();

        // Fetch course master rows for those pks (so blade has course->course_name etc)
        $previousCourses = CourseMaster::whereIn('pk', $previousCoursePks)
            ->orderBy('course_name')
            ->get(['pk', 'course_name', 'couse_short_name']);

        // Service master is static reference data — cached under the FC lookup
        // version so fc_flush_lookup_cache() publishes edits immediately.
        $servicesTtl = (int) config('fc.lookup_cache_ttl', 600);
        $servicesFetch = static fn () => ServiceMaster::orderBy('service_name')
            ->get(['pk', 'service_name', 'service_short_name']);

        if ($servicesTtl > 0) {
            try {
                $services = Cache::remember(
                    'fc_lookup:'.DB::getDatabaseName().':v'.fc_lookup_cache_version().':enrollment_services',
                    $servicesTtl,
                    $servicesFetch
                );
            } catch (\Throwable $e) {
                $services = $servicesFetch();
            }
        } else {
            $services = $servicesFetch();
        }

        return view(
            'admin.registration.enrollement',
            compact('courses', 'previousCourses', 'services')
        );
    }



    // public function store(Request $request)
    // {
    //     $request->validate([
    //         'course_master_pk' => 'required|integer',
    //         'selected_students' => 'required|string', // will be comma separated IDs
    //     ]);
    //     $newCoursePk = $request->input('course_master_pk');
    //     $studentIds = explode(',', $request->input('selected_students'));
    //     if (empty($studentIds)) {
    //         return back()->withErrors(['selected_students' => 'No students selected for enrollment.']);
    //     }

    //     DB::beginTransaction();
    //     try {
    //         foreach ($studentIds as $studentId) {
    //             //  Deactivate all old course enrollments for this student
    //             DB::table('student_master_course__map')
    //                 ->where('student_master_pk', $studentId)
    //                 ->update(['active_inactive' => 0]);

    //             //  Insert new enrollment record for selected course
    //             DB::table('student_master_course__map')->insert([
    //                 'student_master_pk' => $studentId,
    //                 'course_master_pk'  => $newCoursePk,
    //                 'active_inactive'   => 1,
    //                 'created_date'      => now(),
    //                 'modified_date'     => now(),
    //             ]);
    //         }

    //         DB::commit();
    //         return redirect()->back()
    //             ->with('success', 'Students enrolled successfully.')
    //             ->with('selected_course', $request->course_master_pk);
    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         return back()->withErrors(['error' => 'Enrollment failed: ' . $e->getMessage()]);
    //     }
    // }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'course_master_pk' => [
                'required',
                'integer',
                Rule::exists('course_master', 'pk')->where('active_inactive', 1)
            ],
            'selected_students' => 'required|string',
        ]);

        $newCoursePk = $validated['course_master_pk'];
        $studentIds = array_unique(array_filter(explode(',', $validated['selected_students'])));

        if (empty($studentIds)) {
            return back()->withErrors(['selected_students' => 'No valid students selected for enrollment.']);
        }

        // Validate: Check if any student has an active course (end_date not expired)
        $currentDate = now()->toDateString();
        $studentsWithActiveCourses = [];

        foreach ($studentIds as $studentId) {
            $activeCourse = $this->hasActiveCourse($studentId);

            if ($activeCourse) {
                // Get student name for error message
                $student = StudentMaster::find($studentId);
                $studentName = $student ? trim($student->first_name . ' ' . $student->last_name) : "Student ID: {$studentId}";

                $endDateFormatted = $activeCourse['end_date']
                    ? date('d-m-Y', strtotime($activeCourse['end_date']))
                    : 'No end date';

                $studentsWithActiveCourses[] = "{$studentName} is already enrolled in active course '{$activeCourse['course_name']}' (End Date: {$endDateFormatted})";
            }
        }

        // If any students have active courses, prevent enrollment
        if (!empty($studentsWithActiveCourses)) {
            $errorMessage = "Cannot enroll students. The following students already have active courses:\n" . implode("\n", $studentsWithActiveCourses);
            return back()->withErrors(['error' => $errorMessage]);
        }

        DB::beginTransaction();
        try {
            $now = now();
            $successCount = 0;

            // First, deactivate all other courses for these students
            StudentMasterCourseMap::whereIn('student_master_pk', $studentIds)
                ->where('course_master_pk', '!=', $newCoursePk)
                ->update(['active_inactive' => 0]);

            // Then, activate/insert the new course enrollment
            foreach ($studentIds as $studentId) {
                $enrollment = StudentMasterCourseMap::updateOrCreate(
                    [
                        'student_master_pk' => $studentId,
                        'course_master_pk' => $newCoursePk
                    ],
                    [
                        'active_inactive' => 1,
                        'modified_date' => $now
                    ]
                );

                // If this was newly created, set created_date
                if ($enrollment->wasRecentlyCreated) {
                    $enrollment->created_date = $now;
                    $enrollment->save();
                }

                $successCount++;
            }

            DB::commit();

            return redirect()->back()
                ->with('success', "Enrollment completed! {$successCount} students processed.")
                ->with('selected_course', $newCoursePk);
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Enrollment failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Server-side DataTables feed for the enrolment student list.
     *
     * Same filters and same underlying query as filterStudents(); this returns one
     * page at a time instead of every matching row.
     */
    public function studentsData(Request $request)
    {
        return (new \App\DataTables\FC\FcEnrollmentStudentsDataTable())->ajax($request);
    }

    /**
     * Every student pk matching the current filters.
     *
     * Backs the "select all" checkbox: with server-side paging the browser only
     * holds one page of rows, so selecting everything needs the full pk list.
     */
    public function studentsAllPks(Request $request)
    {
        $previousCourses = (array) $request->input('previous_courses', []);
        $services = array_filter((array) $request->input('services', []));

        if ($previousCourses === []) {
            return response()->json(['success' => false, 'pks' => [], 'total' => 0]);
        }

        $pks = \App\DataTables\FC\FcEnrollmentStudentsDataTable::allMatchingPks($previousCourses, $services);

        return response()->json(['success' => true, 'pks' => $pks, 'total' => count($pks)]);
    }

   public function filterStudents(Request $request)
{
    try {
        $previousCourses = $request->input('previous_courses', []);
        $services = $request->input('services', []);
        
        if (empty($previousCourses)) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one previous course'
            ]);
        }

        // Get students from selected previous courses
        $query = DB::table('student_master_course__map as smcm')
            ->join('student_master as sm', 'smcm.student_master_pk', '=', 'sm.pk')
            ->join('course_master as cm', 'smcm.course_master_pk', '=', 'cm.pk')
            ->leftJoin('service_master as svm', 'sm.service_master_pk', '=', 'svm.pk')
            ->whereIn('smcm.course_master_pk', $previousCourses)
            ->where('sm.active_inactive', 1) // Only active students
            ->select(
                'sm.pk as student_pk',
                'cm.pk as course_pk',
                // first/middle/last are not selected individually: the UI only uses the
                // concatenated student_name, and CONCAT below reads the columns directly.
                DB::raw("CONCAT(sm.first_name, ' ', COALESCE(sm.middle_name, ''), ' ', sm.last_name) as student_name"),
                'sm.generated_OT_code as ot_code',
                'cm.course_name',
                'cm.couse_short_name as course_short_name',
                'svm.service_name',
                'svm.service_short_name',
                'smcm.active_inactive as enrollment_status'
            )
            ->distinct();

        // Filter by services if provided
        if (!empty($services)) {
            $query->whereIn('sm.service_master_pk', $services);
        }

        $students = $query->get();
        
        // Transform immediately without filtering by active course
        $transformedStudents = $students->map(function ($student) {
            // Only the keys the enrolment UI actually reads. first_name / middle_name /
            // last_name and edit_url were returned but never consumed — dropping them
            // cuts this payload ~36% (219KB -> 141KB for 661 students) and avoids one
            // route() build per row.
            return [
                'student_pk' => $student->student_pk,
                'student_name' => $student->student_name,
                'ot_code' => $student->ot_code,
                'course_name' => $student->course_name,
                'course_short_name' => $student->course_short_name,
                'service_name' => $student->service_name,
                'service_short_name' => $student->service_short_name,
            ];
        });

        return response()->json([
            'success' => true,
            'students' => $transformedStudents,
            'total_count' => $students->count()
        ]);
        
    } catch (\Exception $e) {
        \Log::error('Error filtering students: ' . $e->getMessage());

        return response()->json([
            'success' => false,
            'message' => 'Error filtering students: ' . $e->getMessage()
        ]);
    }
}

    /**
     * Student–Course list (simple listing with pk values)
     */

    // public function studentCourses(Request $request)
    // {
    //     $courseId = $request->input('course_id');
    //     $status = $request->input('status');

    //     // Course dropdown (always needed)
    //     $courses = CourseMaster::where('active_inactive', 1)
    //         ->orderBy('course_name')
    //         ->pluck('course_name', 'pk');

    //     // For AJAX requests, return only the table partial
    //     if ($request->ajax()) {
    //         // Base enrollments query
    //         $enrollments = StudentMasterCourseMap::with([
    //             'studentMaster.service',
    //             'course'
    //         ])
    //             ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
    //             ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
    //             ->orderByDesc('created_date')
    //             ->get();

    //         // Count query
    //         $baseQuery = StudentMasterCourseMap::query();
    //         if ($courseId) $baseQuery->where('course_master_pk', $courseId);
    //         if ($status !== null && $status !== '') $baseQuery->where('active_inactive', $status);

    //         $filteredCount = $baseQuery->count();

    //         return response()->json([
    //             'success' => true,
    //             'html' => view('admin.registration.student_courses_table', compact('enrollments'))->render(),
    //             'filteredCount' => $filteredCount
    //         ]);
    //     }

    //     // For initial page load - empty data
    //     $enrollments = collect();
    //     $filteredCount = 0;
    //     $totalCount = StudentMasterCourseMap::count();

    //     return view('admin.registration.student_courselist', compact(
    //         'enrollments',
    //         'courses',
    //         'courseId',
    //         'totalCount',
    //         'filteredCount',
    //         'status'
    //     ));
    // }

    public function studentCourses(Request $request)
    {
        $courseId = $request->input('course_id');
        $status = $request->input('status');
        $courseStatus = $request->input('course_status', 'active');

        // Course dropdown — Active vs Archived is determined by the course end
        // date, NOT the active_inactive flag (mirrors the Course Master /
        // Faculty Database "current"/"archived" logic in
        // ScopesSessionFeedbackReports::coursesForFeedbackDatabase()):
        //   Active   = enabled courses that have not ended (end_date null or >= today)
        //   Archived = enabled courses whose end_date is in the past (< today)
        $currentDate = now()->toDateString();

        // Course master is reference data and the Active/Archived split only turns
        // over at midnight, so the dropdown is cached per (status, date). Logic and
        // result are unchanged; fc_flush_lookup_cache() publishes course edits.
        $coursesFetch = fn () => CourseMaster::query()
            ->where('active_inactive', 1)
            ->when($courseStatus === 'active', function ($q) use ($currentDate) {
                $q->where(function ($q2) use ($currentDate) {
                    // Range comparison instead of whereDate() so the index on end_date can be
                    // used; DATE(end_date) >= today is equivalent to end_date >= today 00:00:00.
                    $q2->whereNull('end_date')
                        ->orWhere('end_date', '>=', $currentDate.' 00:00:00');
                });
            })
            ->when($courseStatus === 'inactive', function ($q) use ($currentDate) {
                $q->where('end_date', '<', $currentDate.' 00:00:00');
            })
            ->orderBy('course_name')
            ->pluck('course_name', 'pk');

        $coursesTtl = (int) config('fc.lookup_cache_ttl', 600);
        if ($coursesTtl > 0) {
            try {
                $courses = Cache::remember(
                    'fc_lookup:'.DB::getDatabaseName().':v'.fc_lookup_cache_version()
                        .':student_courses_dropdown:'.$courseStatus.':'.$currentDate,
                    $coursesTtl,
                    $coursesFetch
                );
            } catch (\Throwable $e) {
                $courses = $coursesFetch();
            }
        } else {
            $courses = $coursesFetch();
        }

        // Handle AJAX request for course dropdown updates only
        if ($request->ajax() && $request->has('ajax_courses')) {
            return response()->json([
                'success' => true,
                'courses' => $courses
            ]);
        }

        // For AJAX requests from DataTables
        if ($request->ajax() && $request->has('draw')) {
            // Eager loads are constrained to the columns this grid actually renders.
            // student_master has 125 columns and every one was being hydrated and
            // serialised into the JSON for every row (~4 KB/row); the table only
            // shows display_name, email, OT code and rank. Foreign/local keys are
            // kept in each select so the relations still hydrate.
            $query = StudentMasterCourseMap::with([
                'studentMaster:pk,display_name,email,generated_OT_code,rank,service_master_pk',
                'studentMaster.service:pk,service_name',
                'course:pk,course_name,active_inactive',
            ])
                ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
                ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
                ->orderByDesc('created_date');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('student_info', function ($row) {
                    $student = $row->studentMaster;
                    return $student->display_name ?? 'N/A' .
                        ($student->email ? '<br><small class="text-muted">' . $student->email . '</small>' : '');
                })
                ->addColumn('course_name', function ($row) {
                    return $row->course->course_name ?? 'N/A';
                })
                ->addColumn('service_name', function ($row) {
                    return $row->studentMaster->service->service_name ?? 'N/A';
                })
                ->addColumn('ot_code', function ($row) {
                    $student = $row->studentMaster;
                    return $student->generated_OT_code ?? 'N/A';
                })
                ->addColumn('rank', function ($row) {
                    $student = $row->studentMaster;
                    return $student->rank ?? 'N/A';
                })
                ->addColumn('status_badge', function ($row) {
                    $badge = $row->active_inactive ? 'bg-success' : 'bg-secondary';
                    $text = $row->active_inactive ? 'Active' : 'Inactive';
                    return '<span class="badge ' . $badge . '">' . $text . '</span>';
                })
                ->addColumn('created_date_formatted', function ($row) {
                    return $row->created_date ? date('d-m-Y', strtotime($row->created_date)) : 'N/A';
                })
                ->addColumn('modified_date_formatted', function ($row) {
                    return $row->modified_date ? date('d-m-Y', strtotime($row->modified_date)) : 'N/A';
                })
                ->addColumn('actions', function ($row) {
                    $student = $row->studentMaster;
                    $course = $row->course;
                    $canEdit = $course && $course->active_inactive == 1 && $row->active_inactive == 1;

                    if ($canEdit) {
                        return '<a href="' . route('enrollment.edit', $student->pk) . '" 
                            class="btn btn-sm btn-warning edit-btn" 
                            title="Edit Enrollment">
                            <i class="fas fa-edit me-1"></i> Edit
                            </a>';
                    } else {
                        if ($course && $course->active_inactive == 0) {
                            return '<span class="badge bg-danger" title="Course is archived">Archived</span>';
                        } elseif ($row->active_inactive == 0) {
                            return '<span class="badge bg-secondary" title="Enrollment is inactive">Inactive</span>';
                        } else {
                            return '<span class="text-muted">-</span>';
                        }
                    }
                })
                // Search + sort mappings. Every visible column here is a computed
                // addColumn(), so DataTables had nothing to search against and the
                // search box silently returned the full set. These map each column
                // back to its real source so search and ordering actually work.
                ->filterColumn('student_info', function ($q, $keyword) {
                    $q->whereHas('studentMaster', function ($s) use ($keyword) {
                        $s->where('display_name', 'like', "%{$keyword}%")
                            ->orWhere('email', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('course_name', function ($q, $keyword) {
                    $q->whereHas('course', fn ($c) => $c->where('course_name', 'like', "%{$keyword}%"));
                })
                ->filterColumn('service_name', function ($q, $keyword) {
                    $q->whereHas('studentMaster.service', fn ($sv) => $sv->where('service_name', 'like', "%{$keyword}%"));
                })
                ->filterColumn('ot_code', function ($q, $keyword) {
                    $q->whereHas('studentMaster', fn ($s) => $s->where('generated_OT_code', 'like', "%{$keyword}%"));
                })
                ->filterColumn('rank', function ($q, $keyword) {
                    $q->whereHas('studentMaster', fn ($s) => $s->where('rank', 'like', "%{$keyword}%"));
                })
                ->rawColumns(['student_info', 'status_badge', 'actions'])
                ->make(true);
        }

        // For initial page load
        $totalCount = StudentMasterCourseMap::count();
        $filteredCount = 0;

        return view('admin.registration.student_courselist', compact(
            'courses',
            'courseId',
            'totalCount',
            'filteredCount',
            'status',
            'courseStatus'
        ));
    }

    /**
     * My Course Participant – replica of studentCourses().
     * Self-contained so the original Course Wise OTs List page is unaffected.
     */
    /**
     * Course scoping for the My Course Participant page.
     * Super Admin and Faculty see all courses; every other role (Admin, PA,
     * IST, Induction, etc.) is restricted to the courses mapped to their role(s).
     *
     * @return array [] = all, [-1] = none, [pks...] = restricted
     */
    private function participantCourseScope(): array
    {
        $user = auth()->user();

        if (!$user) {
            return [-1];
        }

        // Super Admin and Faculty are unrestricted on this page
        if (hasRole('Super Admin') || hasRole('Faculty')) {
            return [];
        }

        $userRoleIds = DB::table('model_has_roles')
            ->where('model_id', $user->pk)
            ->where('model_type', \App\Models\User::class)
            ->pluck('role_id')
            ->toArray();

        if (empty($userRoleIds)) {
            return [-1];
        }

        $courses = DB::table('course_master as cm')
            ->join('roles as r', 'cm.user_role_master_pk', '=', 'r.id')
            ->whereIn('r.id', $userRoleIds)
            ->pluck('cm.pk')
            ->toArray();

        return empty($courses) ? [-1] : $courses;
    }

    public function myCourseParticipant(Request $request)
    {
        // Course scoping: only Super Admin sees all; others see assigned courses only
        $data_course_id = $this->participantCourseScope();

        // Filters are visible to all users of this page
        $showFilters = true;

        // Filter inputs
        $courseId = $request->input('course_id');
        $status = $request->input('status');
        $courseStatus = $request->input('course_status', 'active');

        // Course dropdown (scoped to the user's courses + active/archived toggle)
        // Active  = flagged active AND not yet ended (end_date today or later)
        // Archived = flagged inactive OR already ended
        $courses = CourseMaster::query()
            ->when($courseStatus === 'active', fn($q) => $q->where('active_inactive', 1)
                ->where('end_date', '>=', now()->toDateString().' 00:00:00'))
            ->when($courseStatus === 'inactive', fn($q) => $q->where(fn($w) => $w->where('active_inactive', 0)
                ->orWhere('end_date', '<', now()->toDateString().' 00:00:00')))
            ->when(!empty($data_course_id), fn($q) => $q->whereIn('pk', $data_course_id))
            ->orderBy('course_name')
            ->pluck('course_name', 'pk');

        // Course IDs matching the current active/archived toggle (already scoped above).
        // Both the participant listing and the total count are restricted to these,
        // so the count reflects only active (or archived) courses.
        $statusCourseIds = $courses->keys()->all();

        // AJAX: refresh course dropdown when the active/archived toggle changes
        if ($request->ajax() && $request->has('ajax_courses')) {
            return response()->json([
                'success' => true,
                'courses' => $courses,
            ]);
        }

        // For AJAX requests from DataTables - list participants of the user's courses
        if ($request->ajax() && $request->has('draw')) {
            // Universal search term from the table header search box
            $searchTerm = $request->input('search_term');
            $searchTerm = is_string($searchTerm) ? trim($searchTerm) : '';

            $query = StudentMasterCourseMap::with([
                'studentMaster.cadre',
                'studentMaster.courseGroupMaps.groupTypeMasterCourseMasterMap',
                'course'
            ])
                ->whereIn('course_master_pk', $statusCourseIds)
                ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
                ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
                ->when($searchTerm !== '', function ($q) use ($searchTerm) {
                    // Grouped, or the OR below would match courses outside the user's own
                    $q->where(fn ($match) => $match
                        ->whereHas('studentMaster', function ($sq) use ($searchTerm) {
                            $sq->where('user_id', 'like', "%{$searchTerm}%")
                                ->orWhere('display_name', 'like', "%{$searchTerm}%")
                                ->orWhere('generated_OT_code', 'like', "%{$searchTerm}%")
                                ->orWhere('email', 'like', "%{$searchTerm}%")
                                ->orWhere('contact_no', 'like', "%{$searchTerm}%")
                                ->orWhereHas('cadre', function ($cq) use ($searchTerm) {
                                    $cq->where('cadre_name', 'like', "%{$searchTerm}%");
                                });
                        })
                        ->orWhereHas('course', function ($cq) use ($searchTerm) {
                            $cq->where('couse_short_name', 'like', "%{$searchTerm}%");
                        }));
                })
                ->orderByDesc('created_date');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('user_name', function ($row) {
                    return $row->studentMaster->user_id ?? 'N/A';
                })
                ->addColumn('name', function ($row) {
                    return $row->studentMaster->display_name ?? 'N/A';
                })
                ->addColumn('course_code', function ($row) {
                    return $row->course->couse_short_name ?? 'N/A';
                })
                ->addColumn('ot_code', function ($row) {
                    return $row->studentMaster->generated_OT_code ?? 'N/A';
                })
                ->addColumn('email_id', function ($row) {
                    return $row->studentMaster->email ?? 'N/A';
                })
                ->addColumn('mobile_no', function ($row) {
                    return $row->studentMaster->contact_no ?? 'N/A';
                })
                ->addColumn('cadre', function ($row) {
                    return $row->studentMaster->cadre->cadre_name ?? 'N/A';
                })
                ->addColumn('participant_group', function ($row) {
                    $groups = optional($row->studentMaster)->courseGroupMaps;
                    if (!$groups) {
                        return 'N/A';
                    }

                    // Only the group(s) belonging to this row's course
                    $names = $groups
                        ->filter(fn($g) => optional($g->groupTypeMasterCourseMasterMap)->course_name == $row->course_master_pk)
                        ->map(fn($g) => $g->groupTypeMasterCourseMasterMap->group_name ?? null)
                        ->filter()
                        ->unique()
                        ->implode(', ');

                    return $names !== '' ? $names : 'N/A';
                })
                ->make(true);
        }

        // For initial page load - count participants only in courses matching the
        // active/archived toggle (and any selected course / enrollment status filter).
        $totalCount = StudentMasterCourseMap::query()
            ->whereIn('course_master_pk', $statusCourseIds)
            ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
            ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
            ->count();
        $filteredCount = $totalCount;

        return view('admin.registration.my_course_participant', compact(
            'totalCount',
            'filteredCount',
            'showFilters',
            'courses',
            'courseId',
            'status',
            'courseStatus'
        ));
    }

    /**
     * Dedicated export for My Course Participant (user_name, Name, ot code, email_id, mobile no, cadre).
     * Lean output so large datasets don't exhaust memory on PDF.
     */
    public function myCourseParticipantExport(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $format = $request->input('format');

        // Course scoping (same as the listing): only Super Admin sees all
        $data_course_id = $this->participantCourseScope();

        // Same filters as the listing so the export matches what is on screen
        $courseId = $request->input('course_id');
        $status = $request->input('status');
        $courseStatus = $request->input('course_status', 'active');
        $searchTerm = $request->input('search_term');
        $searchTerm = is_string($searchTerm) ? trim($searchTerm) : '';

        // Courses matching the active/archived toggle (scoped to the user), so the
        // export is restricted to the same set of courses shown on screen.
        $statusCourseIds = CourseMaster::query()
            ->when($courseStatus === 'active', fn($q) => $q->where('active_inactive', 1)
                ->where('end_date', '>=', now()->toDateString().' 00:00:00'))
            ->when($courseStatus === 'inactive', fn($q) => $q->where(fn($w) => $w->where('active_inactive', 0)
                ->orWhere('end_date', '<', now()->toDateString().' 00:00:00')))
            ->when(!empty($data_course_id), fn($q) => $q->whereIn('pk', $data_course_id))
            ->pluck('pk')
            ->all();

        $participants = StudentMasterCourseMap::with([
            'studentMaster.cadre'
        ])
            ->whereIn('course_master_pk', $statusCourseIds)
            ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
            ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
            ->when($searchTerm !== '', function ($q) use ($searchTerm) {
                // Grouped, or the OR below would match courses outside the user's own
                $q->where(fn ($match) => $match
                    ->whereHas('studentMaster', function ($sq) use ($searchTerm) {
                        $sq->where('user_id', 'like', "%{$searchTerm}%")
                            ->orWhere('display_name', 'like', "%{$searchTerm}%")
                            ->orWhere('generated_OT_code', 'like', "%{$searchTerm}%")
                            ->orWhere('email', 'like', "%{$searchTerm}%")
                            ->orWhere('contact_no', 'like', "%{$searchTerm}%")
                            ->orWhereHas('cadre', function ($cq) use ($searchTerm) {
                                $cq->where('cadre_name', 'like', "%{$searchTerm}%");
                            });
                    })
                    ->orWhereHas('course', function ($cq) use ($searchTerm) {
                        $cq->where('couse_short_name', 'like', "%{$searchTerm}%");
                    }));
            })
            ->orderByDesc('created_date')
            ->get();

        $totalCount = $participants->count();

        if ($format === 'xlsx') {
            return Excel::download(new CourseParticipantExport($participants), 'course_participants.xlsx');
        }

        if ($format === 'csv') {
            return Excel::download(new CourseParticipantExport($participants), 'course_participants.csv');
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('admin.report.course_participant_pdf', compact('participants', 'totalCount'));
            return $pdf->setPaper('a4', 'landscape')->download('course_participants.pdf');
        }

        return back()->with('error', 'Invalid export format selected.');
    }

    public function StudenEnroll_export(Request $request)
    {
        $courseId = $request->input('course');
        $status = $request->input('status');
        $courseStatus = $request->input('course_status', 'active'); // Add course_status
        $format = $request->input('format');

        // Use the SAME query as your main page for consistency
        $enrollmentsQuery = StudentMasterCourseMap::with([
            'studentMaster.service',
            'course'
        ])
            ->when($courseId, fn($q) => $q->where('course_master_pk', $courseId))
            ->when($status !== null && $status !== '', fn($q) => $q->where('active_inactive', $status))
            ->orderByDesc('created_date');

        $enrollments = $enrollmentsQuery->get();
        $totalCount = $enrollments->count();

        // Get course name if course filter is applied
        $courseName = null;
        if ($courseId) {
            $course = CourseMaster::find($courseId);
            $courseName = $course ? $course->course_name : null;
        }

        if ($format === 'xlsx') {
            $export = new StudentEnrollmentExport($enrollments); // Pass the filtered data
            return Excel::download($export, 'student_enrollments.xlsx');
        }

        if ($format === 'csv') {
            $export = new StudentEnrollmentExport($enrollments); // Pass the filtered data
            return Excel::download($export, 'student_enrollments.csv');
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('admin.report.studentsenroll_pdf', compact(
                'enrollments',
                'courseName',
                'totalCount',
                'status'
            ));

            return $pdf->setPaper('a4', 'landscape')
                ->setOption('enable-smart-shrinking', true)
                ->setOption('viewport-size', '1280x1024')
                ->download('student_enrollments.pdf');
        }

        return back()->with('error', 'Invalid export format selected.');
    }

    // EnrollmentController.php
    public function getEnrolledStudents(Request $request)
    {
        try {
            $query = StudentMaster::with(['courses'])
                ->whereHas('courses');

            // Filter by course
            if ($request->has('course') && !empty($request->course)) {
                $query->whereHas('courses', function ($q) use ($request) {
                    $q->where('course_master_pk', $request->course);
                });
            }

            // Search by name or email
            if ($request->has('search') && !empty($request->search)) {
                $searchTerm = $request->search;
                $query->where(function ($q) use ($searchTerm) {
                    $q->where('first_name', 'like', "%{$searchTerm}%")
                        ->orWhere('last_name', 'like', "%{$searchTerm}%")
                        ->orWhere('email', 'like', "%{$searchTerm}%");
                });
            }

            $perPage = min(max((int) ($request->per_page ?? 10), 1), 100);
            $students = $query->paginate($perPage);

            // Format the data
            $formattedStudents = $students->map(function ($student) {
                $latestCourse = $student->courses->sortByDesc('pivot.created_date')->first();

                return [
                    'id' => $student->pk,
                    'name' => trim($student->first_name . ' ' . $student->last_name),
                    'email' => $student->email,
                    'phone' => $student->contact_no,
                    'course_name' => $latestCourse->course_name ?? null,
                    'enrollment_date' => $latestCourse->pivot->created_date
                        ? date('M d, Y', strtotime($latestCourse->pivot->created_date))
                        : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedStudents,
                'total' => $students->total(),
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching enrolled students',
                'error'   => $e->getMessage(), // <-- add this to debug
            ], 500);
        }
    }



    public function exportEnrolledStudents(Request $request)
    {


        $type = strtolower(trim($request->input('type', 'pdf')));
        // \Log::info("Detected cleaned export type = $type");


        try {

            $query = StudentMasterCourseMap::with([
                'studentMaster.service',
                'course'
            ])->where('active_inactive', 1);

            if ($request->has('course') && !empty($request->course)) {
                $query->where('course_master_pk', $request->course);
            }

            $enrollments = $query->get();

            $courseName = 'All Active Courses';
            if (!empty($request->course)) {
                $course = CourseMaster::find($request->course);
                $courseName = $course ? $course->course_name : 'Selected Course';
            }

            // \Log::info("Detected cleaned export type = $type");
            // \Log::info('Export params', $request->all());

            if ($type == 'excel') {
                return Excel::download(
                    new StudentEnrollmentExport($enrollments, $courseName),
                    'enrolled_students_' . str_replace([' ', '/', '\\'], '_', $courseName) . '_' . date('Y-m-d') . '.xlsx'
                );
            }

            if ($type == 'csv') {
                return Excel::download(
                    new StudentEnrollmentExport($enrollments, $courseName),
                    'enrolled_students_' . str_replace([' ', '/', '\\'], '_', $courseName) . '_' . date('Y-m-d') . '.csv'
                );
            }

            // DEFAULT PDF
            return $this->exportEnrolledStudentsPDF($enrollments, $courseName);
        } catch (\Exception $e) {
            \Log::error('Export error: ' . $e->getMessage());
            return back()->with('error', 'Error exporting: ' . $e->getMessage());
        }
    }


    // Separate method for PDF export
    // private function exportEnrolledStudentsPDF($enrollments, $courseName)
    // {
    //     $pdf = Pdf::loadView('admin.export.enrolled_students_pdf', [
    //         'enrollments' => $enrollments,
    //         'courseName' => $courseName,
    //         'exportDate' => now()->format('Y-m-d H:i:s'),
    //         'totalCount' => $enrollments->count()
    //     ]);

    //     $filename = 'enrolled_students_' . str_replace([' ', '/', '\\'], '_', $courseName) . '_' . date('Y-m-d') . '.pdf';

    //     return $pdf->setPaper('a4', 'landscape')
    //         ->setOption('enable-smart-shrinking', true)
    //         ->download($filename);
    // }

    private function exportEnrolledStudentsPDF($enrollments, $courseName)
    {
        // \Log::info("Starting PDF generation for course: $courseName");

        try {
            // DomPDF keeps every page in memory: all active enrolments (~3,750 rows, ~80 pages)
            // peak around 660 MB and take ~45 s on dev, past the 512M default.
            @set_time_limit(300);
            @ini_set('memory_limit', '1024M');
            $pdf = Pdf::loadView('admin.export.enrolled_students_pdf', [
                'enrollments' => $enrollments,
                'courseName' => $courseName,
                'exportDate' => now()->format('Y-m-d H:i:s'),
                'totalCount' => $enrollments->count()
            ]);

            // \Log::info("PDF Loaded - attempting download...");
            $filename = 'enrolled_students_' . str_replace([' ', '/', '\\'], '_', $courseName) . '_' . date('Y-m-d') . '.pdf';

            return $pdf->setPaper('a4', 'landscape')
                ->setOption('enable-smart-shrinking', true)
                ->download($filename);
        } catch (\Exception $e) {
            \Log::error("PDF EXPORT ERROR: " . $e->getMessage());
            return back()->with('error', 'PDF ERROR: ' . $e->getMessage());
        }
    }


    /**
     * Show the form for editing student information.
     */
    public function edit($studentId)
    {
        try {
            // Fetch student details
            $student = StudentMaster::findOrFail($studentId);

            // Get all active services for dropdown
            $services = ServiceMaster::where('active_inactive', 1)->get();

            // Use the correct view path
            return view('admin.registration.enrol_edit', compact('student', 'services'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route($this->editFallbackRoute())
                ->with('error', 'Student not found.');
        } catch (\Exception $e) {
            \Log::error('Error in edit method: ' . $e->getMessage());
            return redirect()->route($this->editFallbackRoute())
                ->with('error', 'Error loading student: ' . $e->getMessage());
        }
    }

    /**
     * Where edit() sends its errors. Course wise OTs List holders may open edit but not
     * New Course Enrollment, so they go back to their own list instead of a 403.
     */
    private function editFallbackRoute(): string
    {
        return hasMenuPermission('new_course_enrollment') ? 'enrollment.create' : 'student.courses';
    }
    /**
     * Update student information.
     */
   public function update(Request $request, $studentId)
{
    try {
        DB::beginTransaction();

        // Find student
        $student = StudentMaster::findOrFail($studentId);

        // Old values for locating fc_registration_master
        $oldUserId = $student->user_id;
        $oldEmail  = $student->email;

        // Validation rules for all 3 tables
        $rules = [
            'display_name' => 'nullable|string|max:100',
            'first_name'   => 'required|string|max:100',
            'middle_name'  => 'nullable|string|max:100',
            'last_name'    => 'required|string|max:100',
            'email'        => 'required|email|max:75|unique:student_master,email,' . $studentId . ',pk',
            'contact_no'   => 'required|string|max:15',
            'service_master_pk' => 'required|exists:service_master,pk',
            'web_auth'     => 'nullable|string|max:100',
            'dob'          => 'nullable|date',
            'exam_year'    => 'nullable|string|max:4',
            'rank'         => 'nullable|string|max:11',
            'user_id'      => 'required|string|max:45|unique:student_master,user_id,' . $studentId . ',pk',

            'generated_OT_code' => 'nullable|string|max:50',
        ];

        $validated = $request->validate($rules);

     
        $student->update($validated);

      
        $fc = FcRegistrationMaster::where('pk', $studentId)
            ->orWhere('user_id', $oldUserId)
            ->orWhere('email', $oldEmail)
            ->first();

        if ($fc) {
            $fc->update($validated);
        }

        // ---------------------------------------------------
        // 3) Update course_wise_ot_list
        // ---------------------------------------------------
        CourseWiseOTList::where('student_master_pk', $studentId)
            ->update([
                'generated_ot_code' => $validated['generated_OT_code']
            ]);

        DB::commit();

        return redirect()->route('student.courses')
            ->with('success', 'Student updated successfully — OT Code synced everywhere!')
            ->with('selected_course', session('selected_course'));

    } catch (\Exception $e) {
        DB::rollBack();

        return back()->withInput()->with('error', 'Update failed: ' . $e->getMessage());
    }
}




    public function import(Request $request)
    {
        $request->validate([
            'import_file' => 'required|mimes:xlsx,xls,csv|max:5120'
        ]);

        try {
            $import = new CourseWiseOTImport();

            Excel::import($import, $request->file('import_file'));

            $importedCount = $import->getImportedCount();
            $updatedCount = $import->getUpdatedCount();
            $skippedCount = $import->getSkippedCount();
            $studentUpdatedCount = $import->getStudentUpdatedCount(); // Add this line
            $errors = $import->getErrors();

            $message = "";

            if ($importedCount > 0) {
                $message .= "✅ Created {$importedCount} new records in course_wise_ot_list. ";
            }

            if ($updatedCount > 0) {
                $message .= "🔄 Updated {$updatedCount} existing records. ";
            }

            if ($studentUpdatedCount > 0) {
                $message .= "👨‍🎓 Updated OT codes for {$studentUpdatedCount} students. ";
            }

            if ($skippedCount > 0) {
                $message .= "⏭️ Skipped {$skippedCount} records (duplicates or errors). ";
            }

            if (!empty($errors)) {
                $message .= "❌ " . count($errors) . " errors occurred.";

                // Store errors in session for display
                session()->flash('import_errors', $errors);

                return back()->with('warning', trim($message));
            } else {
                return back()->with('success', trim($message));
            }
        } catch (\Exception $e) {
            \Log::error('Import Controller Error: ' . $e->getMessage());
            return back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }
}
