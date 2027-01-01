<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Imports\GroupMapping\GroupMappingImport;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Models\{CourseMaster, CourseGroupTypeMaster, GroupTypeMasterCourseMasterMap, StudentCourseGroupMap, StudentMasterCourseMap, VenueMaster,FacultyMaster, StudentMaster};
use App\Exports\GroupMappingListExport;
use App\Exports\GroupMappingStudentListExport;
use App\DataTables\GroupMappingDataTable;
use App\Support\DataTableRedisCache;
use Carbon\Carbon;
use App\Http\Requests\Admin\GroupMapping\BulkMessageRequest;
use App\Services\Messaging\EmailService;
use App\Services\Messaging\SmsService;
use App\Services\NotificationService;
use App\Support\PdfPageNumbers;

class GroupMappingController extends Controller
{
    protected EmailService $emailService;
    protected SmsService $smsService;

    public function __construct(EmailService $emailService, SmsService $smsService)
    {
        $this->emailService = $emailService;
        $this->smsService = $smsService;
    }

    public function index(GroupMappingDataTable $dataTable)
    {
        $data_course_id = get_Role_by_course();

        // Dropdowns are cached in Redis for speed, but the cache key embeds the
        // listing epoch. That epoch is bumped whenever a group type or group
        // mapping is created / edited / deleted / toggled (see the
        // GroupMappingDataTable::bumpListingCacheEpoch() calls in this controller
        // and in CourseGroupTypeController). So any such change invalidates this
        // cache immediately — the new/edited data shows up on the very next page
        // load, without waiting for the TTL to expire.
        $epoch = DataTableRedisCache::readListEpoch(GroupMappingDataTable::LISTING_CACHE_EPOCH_KEY);
        $cacheKey = 'group_mapping_index_dropdowns:v3:' . md5(json_encode([
            'epoch' => $epoch,
            'data_course_id' => $data_course_id,
            'date' => now()->toDateString(),
        ]));

        $dropdowns = DataTableRedisCache::remember(
            $cacheKey,
            [
                'enabled' => 'GROUP_MAPPING_DATATABLE_CACHE_ENABLED',
                'seconds' => 'GROUP_MAPPING_DATATABLE_CACHE_SECONDS',
            ],
            'GroupMappingController@indexDropdowns',
            function () {
                // Course Name filter is status-aware (mirrors the Faculty filter). On
                // page load the Active tab is selected, so seed it with active-course
                // options; the Archived tab reloads via the filter-courses endpoint.
                $courses = $this->getFilterCoursesForList('active');

                $groupTypes = CourseGroupTypeMaster::where('active_inactive', 1)
                    ->orderBy('type_name')
                    ->pluck('type_name', 'pk')
                    ->toArray();

                $facilities = FacultyMaster::where('active_inactive', 1)
                    ->orderBy('full_name')
                    ->pluck('full_name', 'pk')
                    ->toArray();

                $filterFaculties = $this->getFilterFacultiesForList('active', null, null);

                return compact('courses', 'groupTypes', 'facilities', 'filterFaculties');
            }
        );

        $courses = $dropdowns['courses'];
        $groupTypes = $dropdowns['groupTypes'];
        $facilities = $dropdowns['facilities'] ?? [];
        $filterFaculties = $dropdowns['filterFaculties'] ?? [];

        // Not cached: the Add Group Mapping / Add Student / Add in Bulk dropdowns
        // must offer every active (non-expired) course immediately after creation,
        // including ones with no group mapping yet — unlike $courses above, which
        // only lists courses that already have a mapping and is cached against the
        // mapping epoch. A null end_date means the course has no expiry.
        $today = Carbon::today();
        $allCourses = CourseMaster::where('active_inactive', '1')
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today);
            })
            ->when(!empty($data_course_id), function ($query) use ($data_course_id) {
                $query->whereIn('pk', $data_course_id);
            })
            ->orderBy('course_name')
            ->pluck('course_name', 'pk')
            ->toArray();

        return $dataTable->render('admin.group_mapping.index', compact('courses', 'allCourses', 'groupTypes', 'facilities', 'filterFaculties'));
    }

    public function filterFaculties(Request $request)
    {
        $statusFilter = $request->input('status_filter', 'active');
        $courseFilter = $request->input('course_filter');
        $groupTypeFilter = $request->input('group_type_filter');

        return response()->json([
            'faculties' => $this->getFilterFacultiesForList($statusFilter, $courseFilter, $groupTypeFilter),
        ]);
    }

    public function filterCourses(Request $request)
    {
        $statusFilter = $request->input('status_filter', 'active');

        return response()->json([
            'courses' => $this->getFilterCoursesForList($statusFilter),
        ]);
    }

    private function getFilterCoursesForList(?string $statusFilter): array
    {
        if (empty($statusFilter)) {
            $statusFilter = 'active';
        }

        $currentDate = Carbon::now()->format('Y-m-d');
        $data_course_id = get_Role_by_course();

        // On the map table, `course_name` stores the CourseMaster pk (FK via courseGroup).
        $courseIds = GroupTypeMasterCourseMasterMap::query()
            ->whereNotNull('course_name')
            ->when($statusFilter === 'active', function ($query) use ($currentDate) {
                $query->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->where(function ($q) use ($currentDate) {
                        $q->whereNull('end_date')
                            ->orWhereDate('end_date', '>=', $currentDate);
                    });
                });
            })
            ->when($statusFilter === 'archive', function ($query) use ($currentDate) {
                $query->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->whereNotNull('end_date')
                        ->whereDate('end_date', '<', $currentDate);
                });
            })
            ->when(! empty($data_course_id), function ($query) use ($data_course_id) {
                $query->whereIn('course_name', $data_course_id);
            })
            ->distinct()
            ->pluck('course_name')
            ->filter()
            ->values();

        if ($courseIds->isEmpty()) {
            return [];
        }

        return CourseMaster::whereIn('pk', $courseIds)
            ->orderBy('course_name')
            ->pluck('course_name', 'pk')
            ->toArray();
    }

    private function getFilterFacultiesForList(?string $statusFilter, $courseFilter, $groupTypeFilter): array
    {
        if (empty($statusFilter)) {
            $statusFilter = 'active';
        }

        $currentDate = Carbon::now()->format('Y-m-d');
        $data_course_id = get_Role_by_course();

        $facilityIds = GroupTypeMasterCourseMasterMap::query()
            ->whereNotNull('facility_id')
            ->when($statusFilter === 'active', function ($query) use ($currentDate) {
                $query->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->where(function ($q) use ($currentDate) {
                        $q->whereNull('end_date')
                            ->orWhereDate('end_date', '>=', $currentDate);
                    });
                });
            })
            ->when($statusFilter === 'archive', function ($query) use ($currentDate) {
                $query->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->whereNotNull('end_date')
                        ->whereDate('end_date', '<', $currentDate);
                });
            })
            ->when(! empty($data_course_id), function ($query) use ($data_course_id) {
                $query->whereHas('courseGroup', function ($courseQuery) use ($data_course_id) {
                    $courseQuery->whereIn('pk', $data_course_id);
                });
            })
            ->when(! empty($courseFilter), function ($query) use ($courseFilter) {
                $query->where('course_name', $courseFilter);
            })
            ->when(! empty($groupTypeFilter), function ($query) use ($groupTypeFilter) {
                $query->where('type_name', $groupTypeFilter);
            })
            ->distinct()
            ->pluck('facility_id')
            ->filter()
            ->values();

        if ($facilityIds->isEmpty()) {
            return [];
        }

        return FacultyMaster::whereIn('pk', $facilityIds)
            ->orderBy('full_name')
            ->pluck('full_name', 'pk')
            ->toArray();
    }


    /**
     * Show the form for creating a new group mapping.
     *
     * @return \Illuminate\View\View
     */
    function create()
    {
        // Group mappings can be created for ANY current course, so list every active
        // (non-expired) course — not just the ones tagged to the viewer's role via
        // course_master.user_role_master_pk (that supporting-section scope was hiding
        // active courses belonging to other roles). Page access is already gated by
        // route middleware. A course counts as active when active_inactive = 1 and it
        // has no end date or has not yet ended.
        $today = Carbon::today();
        $courses = CourseMaster::where('active_inactive', '1')
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today);
            })
            ->orderBy('pk', 'desc')
            ->pluck('course_name', 'pk')
            ->toArray();
        $courseGroupTypeMaster = CourseGroupTypeMaster::pluck('type_name', 'pk')->toArray();
        $facilities = FacultyMaster::where('active_inactive', 1)
            ->orderBy('full_name')
            ->pluck('full_name', 'pk')
            ->toArray();

        return view('admin.group_mapping.create', compact('courses', 'courseGroupTypeMaster', 'facilities'));
    }

    /**
     * Show the form for editing an existing group mapping.
     *
     * @param string $id Encrypted group mapping ID
     * @return \Illuminate\View\View
     */
    function edit(string $id)
    {
        $groupMapping = GroupTypeMasterCourseMasterMap::find(decrypt($id));
        $data_course_id =  get_Role_by_course();
        
        // Get active courses (active_inactive = '1' and end_date > now())
        $activeCourses = CourseMaster::where('active_inactive', '1');
        if(!empty($data_course_id))
        {
            $activeCourses = $activeCourses->whereIn('pk',$data_course_id);
        }
        $activeCourses = $activeCourses->where('end_date', '>=', now()->toDateString())
            ->orderBy('pk', 'desc')
            ->pluck('course_name', 'pk')
            ->toArray();
        
        // If editing and the current course is archived, include it in the list
        $courses = $activeCourses;
        if ($groupMapping && $groupMapping->course_name) {
            $currentCourse = CourseMaster::find($groupMapping->course_name);
            if ($currentCourse && !isset($courses[$currentCourse->pk])) {
                $courses = [$currentCourse->pk => $currentCourse->course_name] + $courses;
            }
        }
        
        $courseGroupTypeMaster = CourseGroupTypeMaster::pluck('type_name', 'pk')->toArray();

        $facilities = FacultyMaster::where('active_inactive', 1)
            ->orderBy('full_name')
            ->pluck('full_name', 'pk')
            ->toArray();

        if ($groupMapping && $groupMapping->facility_id && !isset($facilities[$groupMapping->facility_id])) {
            $Faculty= FacultyMaster::find($groupMapping->facility_id);
            if ($Faculty) {
                $facilities[$Faculty->pk] = $Faculty->full_name;
            }
        }

        return view('admin.group_mapping.create', compact('groupMapping', 'courses', 'courseGroupTypeMaster', 'facilities'));
    }

    /**
     * Store or update a group mapping in the database.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    function store(Request $request)
    {
        // Course scope, as the grid, the exports and the student writes already
        // apply (register L-53): without it any signed-in account could create or
        // rename any course's groups - and group names print on the calendar.
        // Checked before the try below, which would turn a 403 into a 500.
        $existingCourse = null;
        if ($request->pk) {
            try {
                $existingCourse = GroupTypeMasterCourseMasterMap::whereKey(decrypt($request->pk))->value('course_name');
            } catch (\Exception $e) {
                $existingCourse = null;
            }
        }
        if (! $this->courseWithinRoleScope($request->course_id)
            || ($request->pk && ! $this->courseWithinRoleScope($existingCourse))) {
            $message = 'You do not have access to the selected course.';

            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $message], 403)
                : redirect()->back()->with('error', $message)->withInput();
        }

        try {
            $request->validate([
                'course_id' => 'required|string|max:255',
                'type_id' => 'required|string|max:255',
                'group_name' => 'required|string|max:255',
                'facility_id' => 'nullable|string|max:255',
            ]);

            // Get old facility_id if updating
            $oldFacilityId = null;
            $isUpdate = false;
            if ($request->pk) {
                $groupMapping = GroupTypeMasterCourseMasterMap::find(decrypt($request->pk));
                $oldFacilityId = $groupMapping->facility_id;
                $isUpdate = true;
                $message = 'Group Mapping updated successfully.';
            } else {
                $groupMapping = new GroupTypeMasterCourseMasterMap();
                $message = 'Group Mapping created successfully.';
            }

            // Check if any details changed (for update scenario)
            $detailsChanged = false;
            if ($isUpdate) {
                $detailsChanged = (
                    $groupMapping->course_name != $request->course_id ||
                    $groupMapping->type_name != $request->type_id ||
                    $groupMapping->group_name != $request->group_name
                );
            }

            $groupMapping->course_name = $request->course_id;
            $groupMapping->type_name = $request->type_id;
            $groupMapping->group_name = $request->group_name;
            $newFacilityId = $request->facility_id ?: null;
            $groupMapping->facility_id = $newFacilityId;
            $groupMapping->save();

            // Get the course name for notification
            $course = CourseMaster::find($request->course_id);
            $courseName = $course ? $course->course_name : '';

            // Handle notifications - convert faculty PKs to user_ids and handle all scenarios
            $notificationService = app(NotificationService::class);
            
            // Convert faculty PKs to user_ids (employee_master_pk from FacultyMaster)
            $oldFacilityUserId = $oldFacilityId ? $this->convertFacultyPkToUserId((int)$oldFacilityId) : null;
            $newFacilityUserId = $newFacilityId ? $this->convertFacultyPkToUserId((int)$newFacilityId) : null;

            // Scenario 1: Faculty REMOVED - old faculty exists but new is null
            if ($oldFacilityUserId && !$newFacilityUserId) {
                $notificationService->create(
                    $oldFacilityUserId,
                    'group_mapping_removed',
                    'Group Mapping',
                    $groupMapping->pk,
                    'Removed from Group Mapping',
                    "You have been removed from the group mapping '{$request->group_name}' for course '{$courseName}'."
                );
            }
            // Scenario 2: Faculty CHANGED - old and new are different
            elseif ($oldFacilityUserId && $newFacilityUserId && $oldFacilityId != $newFacilityId) {
                // Notify old faculty they were removed
                $notificationService->create(
                    $oldFacilityUserId,
                    'group_mapping_removed',
                    'Group Mapping',
                    $groupMapping->pk,
                    'Removed from Group Mapping',
                    "You have been removed from the group mapping '{$request->group_name}' for course '{$courseName}'."
                );
                // Notify new faculty they were added
                $notificationService->create(
                    $newFacilityUserId,
                    'group_mapping_added',
                    'Group Mapping',
                    $groupMapping->pk,
                    'Added to Group Mapping',
                    "You have been added to the group mapping '{$request->group_name}' for course '{$courseName}'."
                );
            }
            // Scenario 3: Faculty ADDED - no old faculty, new faculty added (create or update)
            elseif (!$oldFacilityUserId && $newFacilityUserId) {
                $notificationService->create(
                    $newFacilityUserId,
                    'group_mapping_added',
                    'Group Mapping',
                    $groupMapping->pk,
                    'Added to Group Mapping',
                    "You have been added to the group mapping '{$request->group_name}' for course '{$courseName}'."
                );
            }
            // Scenario 4: Faculty SAME but details changed - same faculty, other details updated
            elseif ($oldFacilityUserId && $newFacilityUserId && $oldFacilityId == $newFacilityId && $detailsChanged) {
                $notificationService->create(
                    $newFacilityUserId,
                    'group_mapping_updated',
                    'Group Mapping',
                    $groupMapping->pk,
                    'Group Mapping Updated',
                    "The group mapping '{$request->group_name}' for course '{$courseName}' has been updated."
                );
            }

            GroupMappingDataTable::bumpListingCacheEpoch();

            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => $message]);
            }

            return redirect()->route('group.mapping.index')->with('success', $message);
        } catch (\Exception $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 500);
            }

            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Import group mappings from an Excel file.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    function importGroupMapping(Request $request)
    {
        try {
            $request->validate([
                'file' => 'required|mimes:xlsx,xls,csv|max:10248',
                'course_master_pk' => 'required|integer',
            ]);

            // Imports the first worksheet only (any sheet name: Worksheet, Sheet1, etc.).
            $import = new GroupMappingImport($request->course_master_pk);

            Excel::import($import, $request->file('file'));
            $failures = $import->failures;
            $importedCount = $import->importedCount;

            if (count($failures) > 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation errors found in Excel file.',
                    'failures' => $failures,
                ], 422);
            }

            if ($importedCount === 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No rows were imported. Ensure the Excel file has data rows and matches the sample format (name, otcode, group_name, group_type).',
                ], 422);
            }

            GroupMappingDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => 'success',
                'message' => "Group Mapping imported successfully. {$importedCount} record(s) added.",
                'imported_count' => $importedCount,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fetch and return a paginated list of students for a specific group mapping.
     * Filters students by both group mapping and course enrollment.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    function studentList(Request $request)
    {
        try {
            $groupMappingID = decrypt($request->groupMappingID);
            $groupMapping = GroupTypeMasterCourseMasterMap::with(['Faculty', 'courseGroup'])->findOrFail($groupMappingID);
            
            // Get the course ID from the group mapping
            $courseId = $groupMapping->course_name;
            
            // Get search query
            $searchQuery = $request->input('search', '');
            
            // Filter students by:
            // 1. Group mapping (group_type_master_course_master_map_pk)
            // 2. Course enrollment (via StudentMasterCourseMap - students must be enrolled in the course)
            $query = StudentCourseGroupMap::with('studentsMaster:display_name,email,contact_no,generated_OT_code,pk')
                ->where('group_type_master_course_master_map_pk', $groupMapping->pk);
            
            // Apply search filter if search query is provided
            if (!empty($searchQuery)) {
                $query->whereHas('studentsMaster', function($q) use ($searchQuery) {
                    $q->where('display_name', 'like', '%' . $searchQuery . '%')
                      ->orWhere('email', 'like', '%' . $searchQuery . '%')
                      ->orWhere('contact_no', 'like', '%' . $searchQuery . '%')
                      ->orWhere('generated_OT_code', 'like', '%' . $searchQuery . '%');
                });
            }
            
            $students = $query->paginate(10, ['*'], 'page', $request->page);
            
            // Render the HTML partial
            $groupMappingPk = $groupMapping->pk;
            $courseName = $groupMapping->courseGroup->course_name ?? 'N/A';
            $html = view('admin.group_mapping.student_list_ajax', [
                'students' => $students,
                'groupMappingPk' => $groupMappingPk,
                'groupName' => $groupMapping->group_name,
                'facilityName' => optional($groupMapping->Faculty)->venue_name,
                'courseName' => $courseName,
                'searchQuery' => $searchQuery,
            ])->render();

            return response()->json([
                'status' => 'success',
                'html' => $html,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function updateStudent(Request $request)
    {
        try {
            $validated = $request->validate([
                'student_id' => 'required|string',
                'display_name' => 'required|string|max:255',
                'email' => 'nullable|email|max:255',
                'contact_no' => 'nullable|string|max:20',
            ]);

            try {
                $studentId = decrypt($validated['student_id']);
            } catch (\Throwable $exception) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid student identifier.',
                ], 422);
            }

            $student = StudentMaster::findOrFail($studentId);
            $student->display_name = $validated['display_name'];
            $student->email = $validated['email'];
            $student->contact_no = $validated['contact_no'];
            $student->save();

            return response()->json([
                'status' => 'success',
                'message' => 'Student details updated successfully.',
            ]);
        } catch (\Illuminate\Validation\ValidationException $validationException) {
            throw $validationException;
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteStudent(Request $request)
    {
        try {
            $request->validate([
                'mapping_id' => 'required|string',
            ]);

            try {
                $mappingId = decrypt($request->mapping_id);
            } catch (\Throwable $exception) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid mapping identifier.',
                ], 422);
            }

            $mapping = StudentCourseGroupMap::findOrFail($mappingId);
            $mapping->delete();

            GroupMappingDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => 'success',
                'message' => 'Student removed from the group successfully.',
            ]);
        } catch (\Illuminate\Validation\ValidationException $validationException) {
            throw $validationException;
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get group names based on selected group type.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGroupNamesByType(Request $request)
    {
        try {
            $request->validate([
                'group_type_id' => 'required|integer|exists:course_group_type_master,pk',
            ]);

            $groupTypeId = $request->group_type_id;
            
            // Get group type name
            $groupType = CourseGroupTypeMaster::findOrFail($groupTypeId);
            
            // Get all group names for this group type
            $groupNames = GroupTypeMasterCourseMasterMap::where('type_name', $groupTypeId)
                ->where('active_inactive', 1)
                ->orderBy('group_name')
                ->pluck('group_name')
                ->unique()
                ->values()
                ->toArray();

            return response()->json([
                'status' => 'success',
                'group_type_name' => $groupType->type_name,
                'group_names' => $groupNames,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Add a single student to group mapping (manual entry).
     * Follows the same logic as Excel import but for a single record.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function addSingleStudent(Request $request)
    {
        try {
            // Validate input
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'otcode' => 'required|string|max:255',
                'group_name' => 'required|string|max:255',
                'course_master_pk' => 'required|integer|exists:course_master,pk',
                'group_type' => 'required|string|max:255',
            ]);

            // Trim all inputs
            $data = array_map('trim', $validated);

            // Same gap as the AJAX lookup, on a write path: 'exists:course_master,pk'
            // confirms the course exists, not that this user may add students to it.
            if (! $this->courseWithinRoleScope($data['course_master_pk'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'You do not have access to the selected course.',
                ], 403);
            }

            // Lookup: StudentMaster by OT code, scoped to the selected course
            // (see resolveEnrolledStudent() for why the course scope matters).
            [$studentMaster, $lookupError] = $this->resolveEnrolledStudent($data['otcode'], $data['course_master_pk']);

            if (!$studentMaster) {
                return response()->json([
                    'status' => 'error',
                    'message' => $lookupError,
                ], 422);
            }

            // Lookup: GroupTypeMasterCourseMasterMap by group name (case-insensitive)
         $groupMap = GroupTypeMasterCourseMasterMap::whereRaw(
                        'LOWER(group_name) = ?',
                        [strtolower($data['group_name'])]
                    )
                    ->where('course_name', $data['course_master_pk']) // 🔥 REQUIRED
                    ->where('active_inactive', 1)
                    ->first();

            // print_r($groupMap);die;

            if (!$groupMap) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Group map not found for group name: {$data['group_name']}",
                ], 422);
            }

            // Lookup: CourseGroupTypeMaster to verify group type
            $courseGroupType = CourseGroupTypeMaster::where('pk', $groupMap->type_name)->first();

            if (!$courseGroupType) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Course group type not found for type name ID: {$groupMap->type_name}",
                ], 422);
            }

            // Compare group type (case-insensitive)
            if (strcasecmp($courseGroupType->type_name, $data['group_type']) !== 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Group type mismatch: expected '{$courseGroupType->type_name}', got '{$data['group_type']}' for group '{$data['group_name']}'",
                ], 422);
            }

            // Course-enrollment membership is already guaranteed by the scoped
            // lookup above (it joins student_master_course__map on this exact
            // course_master_pk with active_inactive = 1), so no separate check
            // is needed here.

            // Check if mapping already exists (same rule as the Excel import)
            $existingMapping = StudentCourseGroupMap::where('student_master_pk', $studentMaster->pk)
                ->where('group_type_master_course_master_map_pk', $groupMap->pk)
                ->exists();

            if ($existingMapping) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Mapping already exists for student '{$data['otcode']}' and group '{$data['group_name']}'",
                ], 422);
            }

            // Create the mapping (same as Excel import)
            StudentCourseGroupMap::create([
                'student_master_pk' => $studentMaster->pk,
                'group_type_master_course_master_map_pk' => $groupMap->pk,
                'active_inactive' => 1,
                'created_date' => now(),
                'modified_date' => now(),
            ]);

            GroupMappingDataTable::bumpListingCacheEpoch();

            return response()->json([
                'status' => 'success',
                'message' => 'Student added to group successfully.',
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $validationException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validationException->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resolve a StudentMaster row by OT code, scoped to a specific course via
     * student_master_course__map. OT codes are NOT unique across the whole
     * roster — they get reused across different courses/batches — so matching
     * on OT code alone can silently resolve to a completely different
     * student's row than the one actually enrolled in the selected course.
     *
     * @return array{0: ?StudentMaster, 1: ?string} [student, errorMessage]
     */
    /**
     * The course ids this user may act on, or null when unrestricted.
     *
     * get_Role_by_course() returns [] for Admin / Super Admin / PA (no restriction),
     * [-1] for a non-admin with no mapped courses (see nothing), and a real id list
     * otherwise. Collapsing the first case to null keeps the two meanings of "empty"
     * from being confused at the call sites.
     */
    private function roleScopedCourseIds(): ?array
    {
        $ids = get_Role_by_course();

        return empty($ids) ? null : array_map('intval', $ids);
    }

    /**
     * Whether $coursePk is inside this user's course scope. Fails closed on a null
     * or unresolvable course — a mapping we cannot place in a course is not one we
     * can prove the user is allowed to read.
     */
    private function courseWithinRoleScope($coursePk): bool
    {
        $scope = $this->roleScopedCourseIds();
        if ($scope === null) {
            return true;
        }

        return $coursePk !== null && in_array((int) $coursePk, $scope, true);
    }

    private function resolveEnrolledStudent(string $otcode, $coursePk): array
    {
        $studentMaster = StudentMaster::query()
            ->join('student_master_course__map as smcm', 'smcm.student_master_pk', '=', 'student_master.pk')
            ->whereRaw('LOWER(student_master.generated_OT_code) = ?', [strtolower($otcode)])
            ->where('smcm.course_master_pk', $coursePk)
            ->where('smcm.active_inactive', 1)
            ->select('student_master.pk', 'student_master.display_name')
            ->first();

        if ($studentMaster) {
            return [$studentMaster, null];
        }

        $otCodeExists = StudentMaster::whereRaw('LOWER(generated_OT_code) = ?', [strtolower($otcode)])
            ->exists();

        return [null, $otCodeExists
            ? 'Student does not belong to selected course'
            : "Student not found for OT code: {$otcode}"];
    }

    /**
     * AJAX: look up a student's display name by OT code for the given course,
     * to autofill the (read-only) OT Name field in the Add Student modal.
     */
    public function getStudentByOtCode(Request $request)
    {
        try {
            $validated = $request->validate([
                'otcode' => 'required|string|max:255',
                'course_master_pk' => 'required|integer|exists:course_master,pk',
            ]);

            // exists: proves the course is real, not that this caller may see it.
            // Without the scope check any authenticated user could resolve OT codes
            // against courses outside their role.
            if (! $this->courseWithinRoleScope($validated['course_master_pk'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Student not found for this course.',
                ], 404);
            }

            [$studentMaster] = $this->resolveEnrolledStudent(
                trim($validated['otcode']),
                $validated['course_master_pk']
            );

            if (!$studentMaster) {
                // Deliberately NOT resolveEnrolledStudent()'s two-branch message here.
                // "not on this course" vs "no such OT code" is useful to an admin adding
                // a student, but on a keystroke-driven lookup it answers a second
                // question — whether an OT code exists at all — for anyone who asks.
                return response()->json([
                    'status' => 'error',
                    'message' => 'Student not found for this course.',
                ], 404);
            }

            return response()->json([
                'status' => 'success',
                'name' => $studentMaster->display_name,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Load one group mapping's report header + its students, shared by the Excel
     * and PDF student-list downloads so the two can't show different data.
     *
     * The student order is deliberately left as the DB returns it — that is the
     * order the View-students modal (studentList()) shows, and the report is meant
     * to mirror the view.
     *
     * @param string $id Encrypted group mapping ID
     * @return array{group: array<string, string>, students: \Illuminate\Support\Collection}
     */
    private function studentListReportData(string $id): array
    {
        $groupMapping = GroupTypeMasterCourseMasterMap::with(['courseGroup', 'courseGroupType', 'Faculty'])
            ->findOrFail(decrypt($id));

        // The listing these downloads hang off IS course-scoped — GroupMappingDataTable
        // and buildExportQuery both filter on get_Role_by_course() — so the export has to
        // be too. Without this the encrypted id acts as a permanent bearer token: anyone
        // holding one (a shared link, a browser history entry, an id from before their
        // role scope was narrowed) gets every student's name, OT code, email and phone.
        abort_unless(
            $this->courseWithinRoleScope($groupMapping->courseGroup->pk ?? null),
            403,
            'You do not have access to this group mapping.'
        );

        $students = StudentCourseGroupMap::with('studentsMaster:pk,display_name,generated_OT_code,email,contact_no')
            ->where('group_type_master_course_master_map_pk', $groupMapping->pk)
            ->get()
            ->map(fn ($map) => $map->studentsMaster)
            ->filter()
            ->values();

        return [
            'group' => [
                'course_name'     => $groupMapping->courseGroup->course_name ?? 'N/A',
                'course_duration' => $this->courseDurationLabel($groupMapping->courseGroup),
                'group_type'      => $groupMapping->courseGroupType->type_name ?? 'N/A',
                'group_name'      => $groupMapping->group_name ?: 'N/A',
                'faculty'         => $groupMapping->Faculty->full_name ?? 'N/A',
            ],
            'students' => $students,
        ];
    }

    /**
     * "01 Jun 2026 to 30 Aug 2026" for the report's highlighted header strip.
     * Courses predating the start_date column still carry start_year, so fall
     * back to it the way the other exports do.
     */
    private function courseDurationLabel($course): string
    {
        if (! $course) {
            return 'N/A';
        }

        $startRaw = $course->start_date ?? $course->start_year ?? null;
        $start = ! empty($startRaw) ? Carbon::parse($startRaw)->format('d M Y') : '';
        $end = ! empty($course->end_date) ? Carbon::parse($course->end_date)->format('d M Y') : '';

        if ($start && $end) {
            return $start . ' to ' . $end;
        }

        return $start ?: ($end ? 'Till ' . $end : 'N/A');
    }

    /** Download filename stem, e.g. "group-student-list-Alpha-Group-2026-08-18_10-30-00". */
    private function studentListFileName(array $group, string $extension): string
    {
        $slug = \Illuminate\Support\Str::slug($group['group_name'] ?? '') ?: 'group';

        return 'group-student-list-' . $slug . '-' . now()->format('Y-m-d_H-i-s') . '.' . $extension;
    }

    /**
     * Download one group mapping's student list as a styled Excel report —
     * LBSNAA header, highlighted Course Name / Course Duration / Group Type strip,
     * then the same student columns the View modal shows.
     *
     * @param string|null $id Encrypted group mapping ID
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\RedirectResponse
     */
    public function exportStudentList($id = null)
    {
        if (empty($id)) {
            return redirect()->back()->with('error', 'Group Mapping ID is required.');
        }

        try {
            ['group' => $group, 'students' => $students] = $this->studentListReportData($id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            // A 403 from the course-scope check must surface as a 403. The generic
            // handler below would otherwise rewrite it into "Invalid Group Mapping ID",
            // which reads as a bad-input problem rather than a refused one.
            throw $e;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Invalid Group Mapping ID.');
        }

        try {
            return Excel::download(
                new GroupMappingStudentListExport($students, $group, now()->format('d-m-Y H:i:s')),
                $this->studentListFileName($group, 'xlsx')
            );
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * The same student-list report as a PDF. Columns, headings and cell values all
     * come from GroupMappingStudentListExport::columnDefs(), so the PDF and the
     * sheet stay identical in column set, order and wording.
     *
     * @param string|null $id Encrypted group mapping ID
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function exportStudentListPdf($id = null)
    {
        if (empty($id)) {
            return redirect()->back()->with('error', 'Group Mapping ID is required.');
        }

        try {
            ['group' => $group, 'students' => $students] = $this->studentListReportData($id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            // A 403 from the course-scope check must surface as a 403. The generic
            // handler below would otherwise rewrite it into "Invalid Group Mapping ID",
            // which reads as a bad-input problem rather than a refused one.
            throw $e;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Invalid Group Mapping ID.');
        }

        try {
            @ini_set('memory_limit', '256M');
            @set_time_limit(120);

            $defs = GroupMappingStudentListExport::columnDefs();
            $columns = array_map(fn ($key) => [
                'key'     => $key,
                'heading' => $defs[$key]['heading'],
                'class'   => $defs[$key]['pdfClass'],
            ], array_keys($defs));

            $rows = $students->map(function ($student) use ($defs) {
                $row = [];
                foreach ($defs as $key => $def) {
                    $row[$key] = ($def['value'])($student);
                }

                return $row;
            });

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.group_mapping.student_list_pdf', [
                'columns'     => $columns,
                'rows'        => $rows,
                'group'       => $group,
                'printedOn'   => now()->format('d-m-Y H:i'),
                'reportTitle' => 'Course Group Mapping - Student List',
                // Data URI only. lbsnaaLogoDataUri() falls back to a remote URL when no
                // local file matches, and this renderer no longer fetches over the
                // network — passing that URL would leave the <img> pointing at something
                // dompdf will not load. The blade guards on an empty value and renders
                // logo-less, which is the correct outcome for a missing local asset.
                'logo'        => $this->pdfInlineLogo(),
            ])
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'defaultFont'          => 'DejaVu Sans',
                    'isHtml5ParserEnabled' => true,
                    // Both off deliberately. A report has no reason to execute PHP, and
                    // isPhpEnabled turns any raw block that later appears in the view into
                    // server-side code execution on stored data. With the logo inlined
                    // above, nothing needs fetching over the network either.
                    'isRemoteEnabled'      => false,
                    'isPhpEnabled'         => false,
                    'dpi'                  => 96,
                ]);

            return PdfPageNumbers::stamp($pdf, 18, 20, [0.4, 0.4, 0.4])
                ->download($this->studentListFileName($group, 'pdf'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }


    /**
     * Download the group mapping listing as a PDF, respecting the same
     * filters used by the DataTable (status, course, group type, search).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    /**
     * Build the filtered group-mapping query shared by the CSV and PDF exports.
     * Mirrors the filtering/search logic in GroupMappingDataTable so a download
     * returns every matching row, not just the current page.
     */
    private function buildExportQuery(Request $request, string &$statusFilter, string &$searchValue)
    {
        $statusFilter    = (string) $request->input('status_filter', '');
        $courseFilter    = $request->input('course_filter');
        $groupTypeFilter = $request->input('group_type_filter');
        $facultyFilter   = $request->input('faculty_filter');
        $searchValue     = trim((string) $request->input('search', ''));
        $currentDate     = Carbon::now()->format('Y-m-d');

        // Mirror the DataTable: default to "active" when no status is chosen.
        if (empty($statusFilter)) {
            $statusFilter = 'active';
        }

        $data_course_id = get_Role_by_course();

        return GroupTypeMasterCourseMasterMap::query()
            ->withCount('studentCourseGroupMap')
            ->with(['courseGroup', 'courseGroupType', 'Faculty'])
            ->when($statusFilter === 'active', function ($q) use ($currentDate) {
                $q->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->where(function ($inner) use ($currentDate) {
                        $inner->whereNull('end_date')
                            ->orWhereDate('end_date', '>=', $currentDate);
                    });
                });
            })
            ->when($statusFilter === 'archive', function ($q) use ($currentDate) {
                $q->whereHas('courseGroup', function ($courseQuery) use ($currentDate) {
                    $courseQuery->whereNotNull('end_date')
                        ->whereDate('end_date', '<', $currentDate);
                });
            })
            ->when(!empty($data_course_id), function ($q) use ($data_course_id) {
                $q->whereHas('courseGroup', function ($courseQuery) use ($data_course_id) {
                    $courseQuery->whereIn('pk', $data_course_id);
                });
            })
            ->when(!empty($courseFilter), function ($q) use ($courseFilter) {
                $q->where('course_name', $courseFilter);
            })
            ->when(!empty($groupTypeFilter), function ($q) use ($groupTypeFilter) {
                $q->where('type_name', $groupTypeFilter);
            })
            ->when(!empty($facultyFilter), function ($q) use ($facultyFilter) {
                $q->where('facility_id', $facultyFilter);
            })
            ->when($searchValue !== '', function ($q) use ($searchValue) {
                $q->where(function ($subQuery) use ($searchValue) {
                    $subQuery->where('group_name', 'like', "%{$searchValue}%")
                        ->orWhereHas('courseGroup', function ($courseQuery) use ($searchValue) {
                            $courseQuery->where('course_name', 'like', "%{$searchValue}%");
                        })
                        ->orWhereHas('courseGroupType', function ($typeQuery) use ($searchValue) {
                            $typeQuery->where('type_name', 'like', "%{$searchValue}%");
                        })
                        ->orWhereHas('Faculty', function ($facultyQuery) use ($searchValue) {
                            $facultyQuery->where('full_name', 'like', "%{$searchValue}%");
                        });
                });
            })
            ->orderBy('pk', 'desc');
    }

    /**
     * Exportable columns keyed by the DataTable column index they map to, so
     * downloads can honour the on-screen "Columns" show/hide selection. Status
     * (6) and Action (7) are intentionally excluded — they aren't exportable.
     */
    private function exportColumnDefinitions(): array
    {
        // `weight` drives proportional PDF column widths; `align` styles the PDF cell.
        return [
            0 => ['title' => 'S.No.',        'weight' => 5,  'align' => 'center', 'value' => fn ($row, $serial) => $serial],
            1 => ['title' => 'Course Name',  'weight' => 24, 'align' => 'left',   'value' => fn ($row) => $row->courseGroup->course_name ?? ''],
            2 => ['title' => 'Group Type',   'weight' => 14, 'align' => 'left',   'value' => fn ($row) => $row->courseGroupType->type_name ?? ''],
            3 => ['title' => 'Group Name',   'weight' => 16, 'align' => 'left',   'value' => fn ($row) => $row->group_name ?? ''],
            4 => ['title' => 'Faculty',      'weight' => 20, 'align' => 'left',   'value' => fn ($row) => $row->Faculty->full_name ?? '-'],
            5 => ['title' => 'Student Name', 'weight' => 10, 'align' => 'center', 'value' => fn ($row) => $row->student_course_group_map_count ?? 0],
            6 => ['title' => 'Status',       'weight' => 11, 'align' => 'center', 'value' => fn ($row) => (int) ($row->active_inactive ?? 0) === 1 ? 'Active' : 'Inactive'],
        ];
    }

    /**
     * Resolve which export columns to emit from the `columns` request param
     * (visible DataTable column indices). Falls back to all exportable columns.
     */
    private function resolveExportColumns(Request $request): array
    {
        $definitions = $this->exportColumnDefinitions();

        $requested = $request->input('columns');
        if (is_string($requested)) {
            $requested = array_filter(explode(',', $requested), fn ($v) => $v !== '');
        }

        if (! empty($requested) && is_array($requested)) {
            $visible = array_map('intval', $requested);
            $selected = array_filter(
                $definitions,
                fn ($index) => in_array($index, $visible, true),
                ARRAY_FILTER_USE_KEY
            );

            // Guard against an empty/garbage selection wiping every column.
            if (! empty($selected)) {
                return $selected;
            }
        }

        return $definitions;
    }

    /**
     * "Status: Active  |  Course: …  |  Group Type: …" — the applied-filter summary
     * both downloads print, built once here so the sheet and the PDF can't word it
     * differently.
     */
    private function exportFilterLine(Request $request, string $statusFilter, string $searchValue): string
    {
        $parts = ['Status: ' . ($statusFilter === 'archive' ? 'Archived' : 'Active')];

        $courseFilter = $request->input('course_filter');
        if ($courseFilter && ($label = optional(CourseMaster::find($courseFilter))->course_name)) {
            $parts[] = 'Course: ' . $label;
        }

        $groupTypeFilter = $request->input('group_type_filter');
        if ($groupTypeFilter && ($label = optional(CourseGroupTypeMaster::find($groupTypeFilter))->type_name)) {
            $parts[] = 'Group Type: ' . $label;
        }

        $facultyFilter = $request->input('faculty_filter');
        if ($facultyFilter && ($label = optional(FacultyMaster::find($facultyFilter))->full_name)) {
            $parts[] = 'Faculty: ' . $label;
        }

        if ($searchValue !== '') {
            $parts[] = 'Search: "' . $searchValue . '"';
        }

        return implode('  |  ', $parts);
    }

    /**
     * Download the listing as a styled Excel report. Named "csv" for the route/JS
     * that predate it, but it emits .xlsx — a CSV is plain text and cannot carry
     * the LBSNAA logo, title and filter header the PDF shows.
     */
    public function downloadCsv(Request $request)
    {
        try {
            $statusFilter = '';
            $searchValue  = '';
            $rows = $this->buildExportQuery($request, $statusFilter, $searchValue)->get();

            return Excel::download(
                new GroupMappingListExport(
                    $rows,
                    $this->resolveExportColumns($request),
                    $this->exportFilterLine($request, $statusFilter, $searchValue),
                    Carbon::now()->format('d M Y, h:i A')
                ),
                'course-group-mapping-' . now()->format('Y-m-d_H-i-s') . '.xlsx'
            );
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function downloadPdf(Request $request)
    {
        try {
            $statusFilter = '';
            $searchValue  = '';
            $rows = $this->buildExportQuery($request, $statusFilter, $searchValue)->get();

            // Honour the on-screen "Columns" selection; spread widths proportionally.
            $columns = $this->resolveExportColumns($request);
            $totalWeight = array_sum(array_column($columns, 'weight')) ?: 1;
            $columns = array_map(function ($column) use ($totalWeight) {
                $column['width'] = round(($column['weight'] / $totalWeight) * 100, 2);
                return $column;
            }, $columns);

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.group_mapping.pdf', [
                'rows'          => $rows,
                'columns'       => $columns,
                // Same line the Excel sheet prints — see exportFilterLine().
                'filterLine'    => $this->exportFilterLine($request, $statusFilter, $searchValue),
                'generatedAt'   => Carbon::now()->format('d M Y, h:i A'),
                'emblemSrc'     => $this->indiaEmblemDataUri(),
                'lbsnaaLogoSrc' => $this->lbsnaaLogoDataUri(),
            ])
                ->setPaper('a4', 'landscape')
                ->setOptions([
                    'defaultFont'          => 'DejaVu Sans',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled'      => false,
                    'dpi'                  => 96,
                ]);

            $filename = 'course-group-mapping-' . now()->format('Y-m-d_H-i-s') . '.pdf';

            return $pdf->download($filename);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    function delete(string $id)
    {
        try {
            
            $groupMapping = GroupTypeMasterCourseMasterMap::findOrFail(decrypt($id));
            $groupMapping->studentCourseGroupMap()->delete();
            $groupMapping->delete();

            GroupMappingDataTable::bumpListingCacheEpoch();
            
            return redirect()->route('group.mapping.index')->with('success', 'Group Mapping deleted successfully.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function sendMessage(BulkMessageRequest $request)
    {
        try {
            $groupMappingId = decrypt($request->input('group_mapping_id'));
        } catch (\Throwable $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid group mapping selection.',
            ], 422);
        }

        $encryptedStudentIds = collect($request->input('student_ids'));
        $studentIds = collect();

        foreach ($encryptedStudentIds as $encryptedId) {
            try {
                $studentIds->push(decrypt($encryptedId));
            } catch (\Throwable $exception) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'One or more selected OTs could not be verified.',
                ], 422);
            }
        }

        $studentMappings = StudentCourseGroupMap::with('studentsMaster:pk,display_name,email,contact_no')
            ->where('group_type_master_course_master_map_pk', $groupMappingId)
            ->whereIn('student_master_pk', $studentIds)
            ->get();

        if ($studentMappings->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No matching OTs were found for this group.',
            ], 422);
        }

        $matchedStudentIds = $studentMappings->pluck('student_master_pk');
        $missingSelections = $studentIds->diff($matchedStudentIds);

        if ($missingSelections->isNotEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Some selected OTs are not part of the chosen group.',
            ], 422);
        }

        $students = $studentMappings->pluck('studentsMaster')->filter();

        if ($students->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No contact records were found for the selected OTs.',
            ], 422);
        }

        $channel = $request->input('channel');
        $message = $request->input('message');

        if ($channel === 'email') {
            $emails = $students->pluck('email')->filter();

            if ($emails->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'None of the selected OTs have an email address on record.',
                ], 422);
            }

            $failed = $this->emailService->sendBulk($emails, $message);
            $sentCount = $emails->count() - count($failed);

            return response()->json([
                'status' => 'success',
                'message' => $sentCount > 0
                    ? "Email sent to {$sentCount} OT(s)."
                    : 'Unable to send email to the selected OTs.',
                'data' => [
                    'channel' => 'email',
                    'attempted' => $emails->count(),
                    'failed' => $failed,
                ],
            ], $sentCount > 0 ? 200 : 500);
        }

        $phoneNumbers = $students->pluck('contact_no')->filter();

        if ($phoneNumbers->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'None of the selected OTs have a contact number on record.',
            ], 422);
        }

        $failed = $this->smsService->sendBulk($phoneNumbers, $message);
        $sentCount = $phoneNumbers->count() - count($failed);

        if ($sentCount <= 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unable to send SMS to the selected OTs.',
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => "SMS sent to {$sentCount} OT(s).",
            'data' => [
                'channel' => 'sms',
                'attempted' => $phoneNumbers->count(),
                'failed' => $failed,
            ],
        ]);
    }

    /**
     * Convert faculty PK to user_id (employee_master_pk)
     * 
     * @param int|null $facultyPk
     * @return int|null
     */
    protected function convertFacultyPkToUserId(?int $facultyPk): ?int
    {
        if (empty($facultyPk)) {
            return null;
        }
        
        $faculty = FacultyMaster::find($facultyPk);
        if (!$faculty || !$faculty->employee_master_pk) {
            return null;
        }
        
        return (int) $faculty->employee_master_pk;
    }

    /**
     * DomPDF embeds JPEG itself, but needs the GD extension to rasterise PNG and
     * SVG. On a PHP build without GD (some XAMPP installs ship without it) a PNG
     * logo aborts the ENTIRE download with "The PHP GD extension is required" —
     * so treat those sources as unavailable and let the header render logo-less
     * rather than fail. Both PDF blades guard their <img> tags on an empty src.
     */
    private function pdfImageIsRenderable(string $path): bool
    {
        return extension_loaded('gd')
            || in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true);
    }

    private function indiaEmblemDataUri(): string
    {
        foreach ([
            public_path('admin_assets/images/logos/ashoka.png'),
            public_path('images/ashoka.png'),
        ] as $path) {
            if (! $this->pdfImageIsRenderable($path)) {
                continue;
            }
            if (is_file($path) && is_readable($path)) {
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    return 'data:image/png;base64,' . base64_encode($raw);
                }
            }
        }

        // The remote fallback is a PNG too — nothing usable left without GD.
        if (! extension_loaded('gd')) {
            return '';
        }

        // F-027: local assets only. This used to fetch a remote image while dompdf was
        // building the document, then hand dompdf the raw URL when that call failed.
        return pdf_emblem_src();
    }

    /**
     * The LBSNAA logo for a renderer that does not fetch remote URLs.
     *
     * lbsnaaLogoDataUri() ends in a remote https fallback, which is fine for the older
     * landscape export that still allows remote fetches but useless once isRemoteEnabled
     * is off. Returning an empty string instead lets the blade's `@if($logo)` guard drop
     * the <img> entirely rather than emit one dompdf will refuse to load.
     */
    private function pdfInlineLogo(): string
    {
        $logo = $this->lbsnaaLogoDataUri();

        return str_starts_with($logo, 'data:') ? $logo : '';
    }

    private function lbsnaaLogoDataUri(): string
    {
        foreach ([
            public_path('images/lbsnaa_logo.jpg'),
            public_path('images/lbsnaa_logo.png'),
            public_path('admin_assets/images/logos/logo_new.png'),
            public_path('admin_assets/images/logos/logo.png'),
            public_path('admin_assets/images/logos/logo.svg'),
        ] as $path) {
            if (! $this->pdfImageIsRenderable($path)) {
                continue;
            }
            if (is_file($path) && is_readable($path)) {
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'svg' => 'image/svg+xml',
                        'png' => 'image/png',
                        default => 'image/jpeg',
                    };
                    return 'data:' . $mime . ';base64,' . base64_encode($raw);
                }
            }
        }

        // The remote fallback is a PNG — unusable on a PHP build without GD.
        // F-027: local assets only. This used to fetch a remote image while dompdf was
        // building the document, then hand dompdf the raw URL when that call failed.
        return pdf_lbsnaa_logo_src();
    }
}
