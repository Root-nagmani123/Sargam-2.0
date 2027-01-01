<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\BirthdayWishController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\CourseAttendanceNoticeMapController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\CourseMemoDecisionMappController;
use App\Http\Controllers\Admin\CourseRepositoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DirectoryController;
use App\Http\Controllers\Admin\DuplicateIDCardRequestController;
use App\Http\Controllers\Admin\EmployeeIDCardRequestController;
use App\Http\Controllers\Admin\Estate\EligibilityCriteriaController;
use App\Http\Controllers\Admin\Estate\EstateBlockController;
use App\Http\Controllers\Admin\Estate\EstateCampusController;
use App\Http\Controllers\Admin\Estate\EstateElectricSlabController;
use App\Http\Controllers\Admin\Estate\PayScaleController;
use App\Http\Controllers\Admin\Estate\UnitSubTypeController;
use App\Http\Controllers\Admin\Estate\UnitTypeController;
use App\Http\Controllers\Admin\EstateController;
use App\Http\Controllers\Admin\ExemptionMasterController;
use App\Http\Controllers\Admin\FacultyController;
use App\Http\Controllers\Admin\FacultyLeaveApprovalController;
use App\Http\Controllers\Admin\FacultyMDOEscortExceptionViewController;
use App\Http\Controllers\Admin\FacultyNoticeMemoViewController;
use App\Http\Controllers\Admin\FamilyIDCardRequestController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\GroupMappingController;
use App\Http\Controllers\Admin\HostelBuildingFloorMappingController;
use App\Http\Controllers\Admin\HostelBuildingFloorRoomMappingController;
use App\Http\Controllers\Admin\IssueManagement\IssueCategoryController;
use App\Http\Controllers\Admin\IssueManagement\IssueEscalationMatrixController;
use App\Http\Controllers\Admin\IssueManagement\IssueManagementController;
use App\Http\Controllers\Admin\IssueManagement\IssuePriorityController;
use App\Http\Controllers\Admin\IssueManagement\IssueSubCategoryController;
use App\Http\Controllers\Admin\IssueReportController;
use App\Http\Controllers\Admin\LeaveApplicationController;
use App\Http\Controllers\Admin\Master\AppellationMasterController;
use App\Http\Controllers\Admin\Master\DisciplineMasterController;
use App\Http\Controllers\Admin\Master\ExamBuildingMasterController;
use App\Http\Controllers\Admin\Master\ExamFloorMasterController;
use App\Http\Controllers\Admin\MDOEscrotExemptionController;
use App\Http\Controllers\Admin\MedicalExceptionFacultyViewController;
use App\Http\Controllers\Admin\MedicalExceptionOTViewController;
use App\Http\Controllers\Admin\MedicalExemptionReportController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MemoDisciplineController;
use App\Http\Controllers\Admin\MemoNoticeController;
use App\Http\Controllers\Admin\NavigationErrorController;
use App\Http\Controllers\Admin\NoticeNotificationController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OTMDOEscrotExemptionController;
use App\Http\Controllers\Admin\OTNoticeMemoViewController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\QuickLinkController;
use App\Http\Controllers\Admin\Security\CardSubTypeMasterController;
use App\Http\Controllers\Admin\Security\CardTypeMasterController;
use App\Http\Controllers\Admin\Security\DuplicateVehiclePassController;
use App\Http\Controllers\Admin\Security\EmployeeIDCardApprovalController;
use App\Http\Controllers\Admin\Security\FamilyIDCardApprovalController;
use App\Http\Controllers\Admin\Security\VehiclePassApprovalController;
use App\Http\Controllers\Admin\Security\VehiclePassConfigController;
use App\Http\Controllers\Admin\Security\VehiclePassController;
use App\Http\Controllers\Admin\Security\VehicleTypeController;
use App\Http\Controllers\Admin\Setup\CasteCategoryController;
use App\Http\Controllers\Admin\Setup\DepartmentMasterSetupController;
use App\Http\Controllers\Admin\Setup\DesignationMasterSetupController;
use App\Http\Controllers\Admin\Setup\EmployeeGroupController;
use App\Http\Controllers\Admin\Setup\EmployeeTypeController;
use App\Http\Controllers\Admin\Setup\QuickLinksSetupController;
use App\Http\Controllers\Admin\Setup\UsefulLinksSetupController;
use App\Http\Controllers\Admin\StationedLeaveMasterController;
use App\Http\Controllers\Admin\StreamController;
use App\Http\Controllers\Admin\StudentMedicalExemptionController;
use App\Http\Controllers\Admin\SubjectMasterController;
use App\Http\Controllers\Admin\SubjectModuleController;
use App\Http\Controllers\Admin\TimetableReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VenueMasterController;
use App\Http\Controllers\Admin\WhosWhoController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Faculty\SessionFeedbackReportController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\Mess\ClientTypeController;
use App\Http\Controllers\Mess\ItemCategoryController;
use App\Http\Controllers\Mess\ItemSubcategoryController;
use App\Http\Controllers\Mess\KitchenIssueController;
use App\Http\Controllers\Mess\ProcessMessBillsEmployeeController;
use App\Http\Controllers\Mess\PurchaseOrderController;
use App\Http\Controllers\Mess\ReportController;
use App\Http\Controllers\Mess\SellingVoucherDateRangeController;
use App\Http\Controllers\Mess\StoreAllocationController;
use App\Http\Controllers\Mess\StoreController;
use App\Http\Controllers\Mess\SubStoreController;
use App\Http\Controllers\Mess\VendorController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SidebarController;
use App\Http\Controllers\SidebarMenu\MenuController;
use App\Http\Controllers\SidebarMenu\MenuGroupController;
use App\Http\Controllers\SidebarMenu\SidebarCategoryController;
use App\Http\Middleware\EnsureFacultyPortalUser;
use App\Http\Middleware\EnsureMenuPermission;
use App\Http\Middleware\EnsureRoleAdmin;
use App\Models\CourseMaster;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('config:clear');
    Artisan::call('view:clear');
    Artisan::call('route:clear');
    Artisan::call('optimize:clear');

    return redirect()->back()->with('success', 'Cache cleared successfully');
});

// Read-only: list pending/ran migrations from a server with no shell/SSH access.
// Check this BEFORE run-migrations — migrate runs everything pending, not just
// whichever one you're chasing, and some pending migrations may not be reversible.
Route::middleware(['auth'])->get('migration-status', function () {
    if (! hasRole('Super Admin')) {
        abort(403);
    }
    Artisan::call('migrate:status');

    return '<pre>'.e(Artisan::output()).'</pre>';
})->name('migration.status');

// Run pending DB migrations from a server with no shell/SSH access (e.g. preprod).
// Gated to authenticated Super Admins only — this alters the schema.
Route::middleware(['auth'])->get('run-migrations', function () {
    if (! hasRole('Super Admin')) {
        abort(403);
    }
    Artisan::call('migrate', ['--force' => true]);

    return '<pre>'.e(Artisan::output()).'</pre>';
})->name('run.migrations');
// Authentication Routes
Auth::routes(['verify' => true, 'register' => false]);

// Allow GET logout (for redirect/link-based logout)
Route::get('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/');
})->name('get.logout');

// Public Routes
Route::get('/', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'authenticate'])->middleware('throttle:login')->name('post_login');

// Role and permission administration.
//
// Two gates, one per question. `EnsureMenuPermission:roles` answers "may this
// account use the Roles screen at all" - the permission the screen itself is
// listed under (menus row 157), so whoever the sidebar offers the screen to can
// read it and export it, and nobody else can. EnsureRoleAdmin answers "may this
// account CHANGE what a role can do", and only Super Admin may (PR #309 F-027 /
// PR #317 L-8): assignPermission() writes permissions onto the role named in the
// URL, so a write path open to every holder of the screen would let any holder
// amplify its own role.
//
// Both are referenced BY CLASS, not through a Kernel alias: the alias array is
// where branches conflict, and a gate that lives there can be lost in a conflict
// resolution without anything failing loudly - which is how the merge
// 4da6339c8 dropped every gate on this group (PR #311 review round 7, F-030).
Route::middleware(['auth', EnsureMenuPermission::class.':roles'])->group(function () {
    Route::middleware([EnsureRoleAdmin::class])->group(function () {
        Route::post('roles/permissions/{id}', [RoleController::class, 'assignPermission'])->name('assign.roles.permissions');
        Route::post('roles/{id}/dashboard', [RoleController::class, 'assignDashboardCard'])->name('assign.roles.dashboard');
        Route::post('dashboard-cards', [RoleController::class, 'storeDashboardCard'])->name('dashboard.cards.store');
        Route::put('dashboard-cards/{id}', [RoleController::class, 'updateDashboardCard'])->name('dashboard.cards.update');
        Route::delete('dashboard-cards/{id}', [RoleController::class, 'destroyDashboardCard'])->name('dashboard.cards.destroy');
        Route::resource('roles', RoleController::class)->only(['store', 'update', 'destroy']);
    });

    Route::get('roles/{id}/permissions/export', [RoleController::class, 'exportPermissions'])->name('roles.permissions.export');
    Route::get('roles/{id}/dashboard', [RoleController::class, 'showDashboard'])->name('roles.dashboard');
    Route::get('roles/{id}/dashboard/export', [RoleController::class, 'exportDashboardCards'])->name('roles.dashboard.export');
    // Must stay ABOVE the resource: `roles/{role}` would otherwise swallow
    // /roles/export and hand "export" to show().
    Route::get('roles/export', [RoleController::class, 'export'])->name('roles.export');
    // The remaining resource verbs - index, create, show, edit - are reads.
    Route::resource('roles', RoleController::class)->except(['store', 'update', 'destroy']);
});

// Protected Routes
Route::middleware(['auth'])->group(function () {

    Route::prefix('admin')->name('admin.')->group(function () {
        // Roles under /admin: the same screen as the un-prefixed group above, so the
        // same screen gate. store/update/destroy are additionally Super Admin only
        // through RoleController's constructor (EnsureRoleAdmin), which covers this
        // mount and the `roles/*` one alike.
        Route::middleware([EnsureMenuPermission::class.':roles'])->group(function () {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::get('roles/{id}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('roles/{id}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{id}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        // User Management. The WHOLE module, not one route of it, on the `users`
        // permission the screen is listed under (menus row 158); Super Admin passes
        // without holding it. With `auth` alone, any signed-in account could read the
        // 15,108-row directory through the index or the export, and DELETE
        // admin/users/{pk} deleted any account (PR #311 review round 7, F-016 / F-031,
        // executed). The assign-role screen writes Spatie roles onto any user id,
        // Super Admin included (PR #309 F-073); assignRoleSave() re-checks.
        Route::middleware([EnsureMenuPermission::class.':users'])->group(function () {
            Route::get('users/get-roles', [UserController::class, 'getAllRoles'])
                ->name('users.getRoles');
            Route::get('users/assign-role/{id}', [UserController::class, 'assignRole'])->name('users.assignRole');
            Route::post('users/assign-role-save', [UserController::class, 'assignRoleSave'])
                ->name('users.assignRoleSave');

            // Above the resource for consistency with users/get-roles. What keeps
            // /admin/users/export/<x> from reaching another action is the whereIn,
            // not the position: the resource's `users/{user}/edit` would match
            // export/edit if `edit` were ever added to the list. Pinned by
            // ExportRoutePermissionTest.
            Route::get('users/export/{format}', [UserController::class, 'export'])
                ->whereIn('format', ['csv', 'xlsx', 'pdf', 'print'])
                ->name('users.export');
            Route::resource('users', UserController::class);
        });

        // Route::resource('permissions', PermissionController::class);

        Route::post('quick-links', [QuickLinkController::class, 'store'])->name('quick-links.store');
        Route::delete('quick-links/{id}', [QuickLinkController::class, 'destroy'])->name('quick-links.destroy');
    });

    Route::get('/dashboard', [UserController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/admin/navigation-error', [NavigationErrorController::class, 'show'])
        ->name('admin.navigation.error');
    Route::get('/dashboard/feed', [UserController::class, 'dashboardFeed'])->name('admin.dashboard.feed');
    Route::get('/dashboard/students', [UserController::class, 'studentList'])->name('admin.dashboard.students');
    Route::get('/dashboard/ot-participants', [UserController::class, 'otParticipantsList'])->name('admin.dashboard.ot-participants');
    Route::get('/dashboard/students/export/{format}', [UserController::class, 'studentListExport'])->name('admin.dashboard.students.export');
    Route::get('/dashboard/my-counselee', [UserController::class, 'myCounselee'])->name('admin.dashboard.my-counselee');
    Route::get('/dashboard/students/{id}/detail', [UserController::class, 'studentDetail'])->name('admin.dashboard.students.detail');
    Route::post('/dashboard/report-issue', [IssueReportController::class, 'store'])->middleware('throttle:10,1')->name('admin.dashboard.report-issue');
    // Admin console for issues submitted via the dashboard "Report Issue" launcher
    // index() keeps its own in-body redirect for non-privileged users (unchanged UX);
    // every other admin action is destructive/PII-bearing and is gated by 'issue.reports.admin'.
    Route::get('/issue-reports', [IssueReportController::class, 'index'])->name('admin.issue-reports.index');
    Route::middleware(['issue.reports.admin'])->group(function () {
        Route::get('/issue-reports/filter-options', [IssueReportController::class, 'filterOptions'])->name('admin.issue-reports.filter-options');
        Route::get('/issue-reports/export', [IssueReportController::class, 'export'])->name('admin.issue-reports.export');
        Route::get('/issue-reports/export-excel', [IssueReportController::class, 'exportExcel'])->name('admin.issue-reports.export-excel');
        Route::get('/issue-reports/{id}', [IssueReportController::class, 'show'])->whereNumber('id')->name('admin.issue-reports.show');
        Route::post('/issue-reports/{id}/status', [IssueReportController::class, 'updateStatus'])->whereNumber('id')->name('admin.issue-reports.status');
        Route::delete('/issue-reports/{id}', [IssueReportController::class, 'destroy'])->whereNumber('id')->name('admin.issue-reports.destroy');
    });
    // User-facing: only the current user's own reported issues
    Route::get('/my-reported-issues', [IssueReportController::class, 'myIssues'])->name('my.issue-reports.index');
    Route::get('/my-reported-issues/filter-options', [IssueReportController::class, 'myFilterOptions'])->name('my.issue-reports.filter-options');
    Route::get('/my-reported-issues/export', [IssueReportController::class, 'myExport'])->name('my.issue-reports.export');
    Route::get('/my-reported-issues/export-excel', [IssueReportController::class, 'myExportExcel'])->name('my.issue-reports.export-excel');
    // Shared: attachment download, gated in-body to the admin or the issue's own reporter
    Route::get('/issue-reports/{id}/attachment', [IssueReportController::class, 'attachment'])->whereNumber('id')->name('issue-reports.attachment');
    Route::get('/directory/lbsnaa', [DirectoryController::class, 'lbsnaa'])->name('admin.directory.lbsnaa');
    Route::get('/directory/ot', [DirectoryController::class, 'ot'])->name('admin.directory.ot');

    // Birthday Wish Routes
    Route::get('/birthday-wishes', [BirthdayWishController::class, 'index'])->name('admin.birthday-wish.index');
    Route::post('/birthday-wishes/send-email', [BirthdayWishController::class, 'sendEmail'])->name('admin.birthday-wish.send-email');
    Route::post('/birthday-wishes/send-bulk-email', [BirthdayWishController::class, 'sendBulkEmail'])->name('admin.birthday-wish.send-bulk-email');
    Route::post('/birthday-wishes/send-notification', [BirthdayWishController::class, 'sendNotification'])->name('admin.birthday-wish.send-notification');

    // Dashboard Statistics (Batch Profile)
    // NOTE: Currently served by a Blade view; replace with controller when business logic is ready.
    Route::prefix('dashboard-statistics')->name('admin.dashboard-statistics.')->group(function () {
        Route::get('/', function () {
            return redirect()->route('admin.dashboard-statistics.charts');
        })->name('index');

        Route::get('/charts', function (Request $request) {
            $courses = CourseMaster::query()
                ->where('active_inactive', 1)
                ->orderBy('course_name')
                ->get(['pk', 'course_name']);

            $course = null;
            $chartData = [];
            $coursePk = (int) $request->query('course_master_pk', 0);

            if ($coursePk > 0) {
                $course = CourseMaster::query()->where('pk', $coursePk)->first();

                if ($course) {
                    $students = Illuminate\Support\Facades\DB::table('student_master_course__map as smcm')
                        ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')
                        ->leftJoin('stream_master as stm', 'stm.pk', '=', 'sm.highest_stream_pk')
                        ->leftJoin('cadre_master as cm', 'cm.pk', '=', 'sm.cadre_master_pk')
                        ->leftJoin('state_master as st', 'st.pk', '=', 'sm.domicile_state_pk')
                        ->where('smcm.course_master_pk', $coursePk)
                        ->where(function ($q) {
                            $q->whereNull('smcm.active_inactive')->orWhere('smcm.active_inactive', 1);
                        })
                        ->select([
                            'sm.gender',
                            'sm.dob',
                            'stm.stream_name',
                            'st.state_name',
                            Illuminate\Support\Facades\DB::raw("COALESCE(cm.cadre_name, 'Unknown') as cadre_name"),
                            Illuminate\Support\Facades\DB::raw("'Unknown' as social_group"),
                        ])
                        ->get();

                    $normalizeGender = function ($raw) {
                        $v = strtolower(trim((string) $raw));
                        if ($v === '' || $v === 'null') {
                            return 'Unknown';
                        }
                        if (in_array($v, ['1', 'm', 'male'])) {
                            return 'Male';
                        }
                        if (in_array($v, ['2', 'f', 'female'])) {
                            return 'Female';
                        }
                        if ($v === 'other' || $v === '3') {
                            return 'Other';
                        }

                        return ucfirst($v);
                    };

                    $ageBucket = function ($dob) {
                        if (! $dob) {
                            return 'Unknown';
                        }
                        try {
                            $age = Carbon::parse($dob)->age;
                        } catch (Throwable $e) {
                            return 'Unknown';
                        }
                        if ($age < 25) {
                            return '<25';
                        }
                        if ($age <= 30) {
                            return '25-30';
                        }
                        if ($age <= 35) {
                            return '31-35';
                        }
                        if ($age <= 40) {
                            return '36-40';
                        }

                        return '40+';
                    };

                    $femaleCount = 0;
                    $maleCount = 0;
                    $genderCounts = [];
                    $socialCounts = [];
                    $ageCounts = [];
                    $streamCounts = [];
                    $cadreCounts = [];
                    $domicileCounts = [];

                    foreach ($students as $s) {
                        $gender = $normalizeGender($s->gender ?? '');
                        $social = trim((string) ($s->social_group ?? '')) ?: 'Unknown';
                        $age = $ageBucket($s->dob ?? null);
                        $stream = trim((string) ($s->stream_name ?? '')) ?: 'Unknown';
                        $cadre = trim((string) ($s->cadre_name ?? '')) ?: 'Unknown';
                        $domicile = trim((string) ($s->state_name ?? '')) ?: 'Unknown';

                        $genderCounts[$gender] = ($genderCounts[$gender] ?? 0) + 1;
                        $socialCounts[$social] = $socialCounts[$social] ?? ['Female' => 0, 'Male' => 0];
                        $ageCounts[$age] = $ageCounts[$age] ?? ['Female' => 0, 'Male' => 0];
                        $cadreCounts[$cadre] = $cadreCounts[$cadre] ?? ['Female' => 0, 'Male' => 0];
                        $streamCounts[$stream] = ($streamCounts[$stream] ?? 0) + 1;
                        $domicileCounts[$domicile] = ($domicileCounts[$domicile] ?? 0) + 1;

                        if ($gender === 'Female') {
                            $femaleCount++;
                            $socialCounts[$social]['Female']++;
                            $ageCounts[$age]['Female']++;
                            $cadreCounts[$cadre]['Female']++;
                        } elseif ($gender === 'Male') {
                            $maleCount++;
                            $socialCounts[$social]['Male']++;
                            $ageCounts[$age]['Male']++;
                            $cadreCounts[$cadre]['Male']++;
                        }
                    }

                    // Sort for consistent chart ordering.
                    ksort($genderCounts);
                    arsort($streamCounts);
                    arsort($domicileCounts);
                    ksort($socialCounts);
                    ksort($cadreCounts);

                    $ageOrder = ['<25', '25-30', '31-35', '36-40', '40+', 'Unknown'];
                    $orderedAge = [];
                    foreach ($ageOrder as $label) {
                        if (isset($ageCounts[$label])) {
                            $orderedAge[$label] = $ageCounts[$label];
                        }
                    }
                    foreach ($ageCounts as $label => $v) {
                        if (! isset($orderedAge[$label])) {
                            $orderedAge[$label] = $v;
                        }
                    }
                    $ageCounts = $orderedAge;

                    $chartData = [
                        'summary' => [
                            'total_participants' => $students->count(),
                            'female_count' => $femaleCount,
                            'male_count' => $maleCount,
                            'states_count' => count($domicileCounts),
                            'cadres_count' => count($cadreCounts),
                            'streams_count' => count($streamCounts),
                        ],
                        'gender' => [
                            'labels' => array_keys($genderCounts),
                            'values' => array_values($genderCounts),
                        ],
                        'social_groups' => [
                            'categories' => array_keys($socialCounts),
                            'female' => array_values(array_map(fn ($r) => $r['Female'] ?? 0, $socialCounts)),
                            'male' => array_values(array_map(fn ($r) => $r['Male'] ?? 0, $socialCounts)),
                        ],
                        'age' => [
                            'categories' => array_keys($ageCounts),
                            'female' => array_values(array_map(fn ($r) => $r['Female'] ?? 0, $ageCounts)),
                            'male' => array_values(array_map(fn ($r) => $r['Male'] ?? 0, $ageCounts)),
                        ],
                        'stream' => [
                            'categories' => array_keys($streamCounts),
                            'values' => array_values($streamCounts),
                        ],
                        'cadre' => [
                            'categories' => array_keys($cadreCounts),
                            'female' => array_values(array_map(fn ($r) => $r['Female'] ?? 0, $cadreCounts)),
                            'male' => array_values(array_map(fn ($r) => $r['Male'] ?? 0, $cadreCounts)),
                        ],
                        'domicile' => [
                            'categories' => array_keys($domicileCounts),
                            'values' => array_values($domicileCounts),
                        ],
                    ];
                }
            }

            return view('admin.dashboard_statistics.charts', [
                'courses' => $courses,
                'course' => $course,
                'snapshot' => null,
                'chartData' => $chartData,
            ]);
        })->name('charts');

        Route::post('/save-from-course', function () {
            return redirect()->back()->withErrors(['snapshot_date' => 'Snapshot saving is not configured yet.']);
        })->name('save-from-course');
    });

    // Member Routes
    Route::prefix('member')->name('member.')->controller(MemberController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('profile/edit', function () {
            return redirect()->route('member.profile.edit', Auth::user()->user_id);
        })->name('profile.edit.self');
        Route::get('/step/{step}', 'loadStep')->name('load-step');
        Route::post('/validate-step/{step}', 'validateStep');
        // The edit wizard returns the SAME personal data as the gated documents
        // below - permanent address, current address, father's name, personal
        // email - one member per request, addressed by a raw integer pk. Gating
        // only the document routes left that open, so the wizard is gated too.
        //
        // NOT on `member.pii`, because profile/edit is self-service: the
        // redirect above sends every user to their own record. `member.record`
        // admits an entitled account to any member and everybody else to
        // exactly their own. See App\Http\Middleware\EnsureMemberRecordAccess.
        Route::middleware(['member.record'])->group(function () {
            Route::get('edit/{id}', 'edit')->name('edit');
            Route::get('profile/edit/{id}', 'editProfile')->name('profile.edit');
            Route::get('/edit-step/{step}/{id}', 'editStep')->name('edit-step');
            Route::post('/update-validate-step/{step}/{id}', 'updateValidateStep');
        });
        Route::post('/store', 'store')->name('store');
        Route::post('update', 'update')->name('update');
        // Personal-data egress AND the two destructive mutations. The reads hand
        // out a member's full profile or the whole filtered roster as a document
        // that leaves the application; the writes deactivate or delete a member
        // outright. `show` and `excel-export` pre-date this change and carry the
        // same rows as the two reads added with it - gating only the new pair
        // would be a gate in name only.
        //
        // toggle-status and destroy sat OUTSIDE both gates until this change, so
        // any authenticated account could deactivate any member and then delete
        // them. They are gated on `member.pii` rather than on `member.record`
        // deliberately: `member.record` admits an ordinary account to its OWN
        // record, and destroy() deletes that account's user_credentials row and
        // every role mapping with it, so the own-record branch would hand every
        // user a working self-delete. Deactivating and deleting an employee are
        // administrative acts, so they take the administrative entitlement.
        // See App\Http\Middleware\EnsureMemberPiiAccess for the access decision.
        Route::middleware(['member.pii'])->group(function () {
            Route::get('show/{id}', 'show')->name('show');
            // Row-level Print: one member's profile, as opposed to export/print
            // which prints the whole filtered listing.
            Route::get('print/{id}', 'printMember')->name('print');
            Route::get('excel-export', 'excelExport')->name('excel.export');
            // Grid exports: one query, one column list, four formats.
            Route::get('export/{format}', 'export')->name('export')
                ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
            Route::post('{id}/toggle-status', 'toggleStatus')->name('toggle-status');
            Route::delete('delete/{id}', 'destroy')->name('destroy');
        });
    });

    // Faculty Routes
    Route::prefix('faculty')->name('faculty.')->controller(FacultyController::class)->group(function () {

        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('edit/{id}', 'edit')->name('edit');
        Route::post('update', 'update')->name('update');
        Route::get('show/{id}', 'show')->name('show');
        Route::delete('delete/{id}', 'destroy')->name('destroy');
        // Full-detail workbook (34 columns) - kept, see the controller.
        Route::get('excel-export', 'excelExportFaculty')->name('excel.export');
        // Grid-shaped export: one action, four formats (csv | excel | pdf | print).
        Route::get('export/{format?}', 'export')->name('export');
        Route::post('check-unique', 'checkUnique')->name('checkUnique');
        Route::get('search-first-name', 'searchFirstName')->name('searchFirstName');
        Route::get('check-firstname', 'checkFirstName')->name('checkFirstName');
        Route::get('check-fullname', 'checkFullName')->name('checkFullName');
        Route::get('details/{id}', 'getFacultyDetails')->name('details');
        Route::get('download/{id}', 'downloadPDF')->name('download');

        Route::post('generate-faculty-code', 'generateFacultyCodeAjax')->name('generate.code');
        // Static view
        Route::get('print-blank', function () {
            return view('admin.faculty.blank-print');
        })->name('printBlank');
    });

    // Programme Routes
    Route::prefix('programme')->name('programme.')->controller(CourseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('edit/{id}', 'edit')->name('edit');
        Route::get('view/{id}', 'view')->name('view');
        Route::get('show/{id}', 'show')->name('show');
        Route::get('download-pdf/{id}', 'downloadPdf')->name('download.pdf');
        Route::get('debug/{id}', 'debug')->name('debug');
        Route::post('store', 'store')->name('store');
        Route::delete('delete/{id}', 'destroy')->name('destroy');
        Route::get('get-courses-by-status', 'getCoursesByStatus')->name('get.courses.by.status');
    });

    // batch route
    Route::prefix('batch')->name('batch.')->group(function () {
        Route::get('/', function () {
            return view('admin.batch.index');
        })->name('index');

        Route::get('/create', function () {
            return view('admin.batch.create');
        })->name('create');

        Route::get('/edit', function () {
            return view('admin.batch.edit');
        })->name('edit');
    });

    Route::resource('subject', SubjectMasterController::class);

    // subject route

    Route::resource('stream', StreamController::class);
    Route::resource('subject-module', SubjectModuleController::class);
    Route::resource('Venue-Master', VenueMasterController::class);

    Route::post('/admin/toggle-status', [UserController::class, 'toggleStatus'])->name('admin.toggleStatus');

    // curriculum route
    Route::prefix('curriculum')->name('curriculum.')->group(function () {
        Route::get('/', function () {
            return view('admin.curriculum.index');
        })->name('index');

        Route::get('/create', function () {
            return view('admin.curriculum.create');
        })->name('create');

        Route::get('/edit', function () {
            return view('admin.curriculum.edit');
        })->name('edit');
    });

    Route::prefix('admin')->name('admin.')->group(function () {

        Route::resource('notice', NoticeNotificationController::class)
            ->except(['show'])
            ->parameters(['notice' => 'encId']);

        Route::get('/notice/get-courses', [NoticeNotificationController::class, 'getCourses'])
            ->name('notice.getCourses');
        Route::post('/summernote/upload', [UserController::class, 'uploadPdf'])->name('summernote.upload');
    });

    // mapping routes

    Route::prefix('mapping')->name('mapping.')->group(function () {
        Route::get('/', function () {
            return view('admin.mapping.index');
        })->name('index');

        Route::get('/create', function () {
            return view('admin.mapping.create');
        })->name('create');

        Route::get('/edit', function () {
            return view('admin.mapping.edit');
        })->name('edit');
    });
    Route::prefix('calendar')->name('calendar.')->group(function () {
        Route::get('/', [CalendarController::class, 'index'])->name('index');
        Route::get('/event/create', [CalendarController::class, 'createEvent'])->name('event.create');
        Route::get('/get-subject-Name', [CalendarController::class, 'getSubjectName'])->name('get.subject.name');
        Route::post('/events', [CalendarController::class, 'store'])->name('event.store');
        Route::get('/full-calendar-details', [CalendarController::class, 'fullCalendarDetails'])->name('event.calendar-details');
        Route::get('/single-calendar-details', [CalendarController::class, 'SingleCalendarDetails'])->name('event.Singlecalendar-details');

        // Event Card — printable / downloadable PDF representation
        Route::get('/event-card/{id}', [CalendarController::class, 'eventCard'])->name('event.card');
        Route::get('/event-card/{id}/pdf', [CalendarController::class, 'eventCardPdf'])->name('event.card.pdf');

        Route::get('/event-edit/{id}', [CalendarController::class, 'event_edit'])->name('event.show');
        Route::get('/event/{hash}/edit', [CalendarController::class, 'editEventPage'])->name('event.edit.page');
        Route::post('/event-update/{hash}', [CalendarController::class, 'update_event'])->name('event.update');
        Route::get('/get-group-types', [CalendarController::class, 'getGroupTypes'])->name('get.group.types');

        Route::delete('/event-delete/{id}', [CalendarController::class, 'delete_event'])->name('event.delete');

        Route::get('/get-week', [CalendarController::class, 'weeklyTimetable'])->name('getWeek');

        // Dedicated OT (Officer Trainee / Student-OT) calendar with its own data flow
        Route::prefix('ot')->name('ot.')->group(function () {
            Route::get('/', [CalendarController::class, 'otIndex'])->name('index');
            Route::get('/full-calendar-details', [CalendarController::class, 'otFullCalendarDetails'])->name('event.calendar-details');
            Route::get('/single-calendar-details', [CalendarController::class, 'otSingleCalendarDetails'])->name('event.Singlecalendar-details');
            Route::get('/download', [CalendarController::class, 'otDownloadPdf'])->name('download');
        });
        // Academic time table (flat session list) — printable / downloadable PDF
        Route::get('/timetable/pdf', [CalendarController::class, 'downloadTimetablePdf'])->name('timetable.pdf');
        Route::get('/timetable/preview', [CalendarController::class, 'previewTimetablePdf'])->name('timetable.preview');
        // Whole-week timetable — printable / downloadable PDF
        Route::get('/weekly-timetable/pdf', [CalendarController::class, 'weeklyTimetablePdf'])->name('weekly-timetable.pdf');
        Route::get('/weekly-timetable/preview', [CalendarController::class, 'previewWeeklyTimetablePdf'])->name('weekly-timetable.preview');
        // Course Information + Resource Persons (Faculty for the Week) — printable / downloadable PDF
        Route::get('/weekly-info/pdf', [CalendarController::class, 'weeklyInfoPdf'])->name('weekly-info.pdf');
        Route::get('/weekly-info/meta', [CalendarController::class, 'weeklyInfoMeta'])->name('weekly-info.meta');
        Route::post('/weekly-info/save', [CalendarController::class, 'saveWeeklyInfo'])->name('weekly-info.save');
    });

    // Timetable Report
    Route::prefix('timetable-report')->name('timetable-report.')->group(function () {
        Route::get('/', [TimetableReportController::class, 'index'])->name('index');
        Route::get('/data', [TimetableReportController::class, 'data'])->name('data');
        Route::get('/export-pdf', [TimetableReportController::class, 'exportPdf'])->name('pdf');
        Route::get('/export-excel', [TimetableReportController::class, 'exportExcel'])->name('excel');
    });

    // Area of Expertise
    Route::prefix('expertise')->name('expertise.')->group(function () {
        Route::get('/', function () {
            return view('admin.expertise.index');
        })->name('index');

        Route::get('/create', function () {
            return view('admin.expertise.create');
        })->name('create');

        Route::get('/edit', function () {
            return view('admin.expertise.edit');
        })->name('edit');
    });

    // City route

    // The `section.index` route was removed: its closure rendered
    // view('admin.section.index'), which has never existed, so GET /section
    // returned a hard 500. Nothing referenced it — no Blade, no controller, and
    // no row in the `menus` table that drives the RBAC sidebar.

    // Group Mapping Routes
    Route::prefix('group-mapping')->name('group.mapping.')->controller(GroupMappingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('edit/{id}', 'edit')->name('edit');
        Route::post('store', 'store')->name('store');
        Route::post('import-group-mapping', 'importGroupMapping')->name('import');
        Route::post('get-group-names-by-type', 'getGroupNamesByType')->name('get.group.names.by.type');
        // Throttled: the Add Student modal fires this on a 400ms keystroke debounce,
        // so a few dozen calls a minute is normal use and anything far above that is
        // someone walking the OT-code space.
        Route::post('get-student-by-otcode', 'getStudentByOtCode')->name('get.student.by.otcode')
            ->middleware('throttle:60,1');
        Route::post('add-single-student', 'addSingleStudent')->name('add.single.student');
        Route::post('student-list', 'studentList')->name('student.list');
        Route::post('student-update', 'updateStudent')->name('student.update');
        Route::delete('student-delete', 'deleteStudent')->name('student.delete');
        Route::post('send-message', 'sendMessage')->name('send.message');
        Route::get('export-student-list/{id?}', 'exportStudentList')->name('export.student.list');
        Route::get('export-student-list-pdf/{id?}', 'exportStudentListPdf')->name('export.student.list.pdf');
        Route::get('filter-faculties', 'filterFaculties')->name('filter.faculties');
        Route::get('filter-courses', 'filterCourses')->name('filter.courses');
        Route::get('download-pdf', 'downloadPdf')->name('download.pdf');
        Route::get('download-csv', 'downloadCsv')->name('download.csv');
        Route::delete('delete/{id}', 'delete')->name('delete');
    });

    // feedback route
    Route::prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/', [FeedbackController::class, 'facultyPortalIndex'])->name('get.feedbackList');
        Route::post('/data', [FeedbackController::class, 'facultyPortalData'])->name('portal.data');
        Route::post('/export', [FeedbackController::class, 'portalExport'])->name('portal.export');
        Route::get('/print', [FeedbackController::class, 'portalPrint'])->name('portal.print');
        Route::get('/event-feedback/{id}', [CalendarController::class, 'getEventFeedback']);
        Route::get('/student-feedback', [CalendarController::class, 'studentFeedback'])->name('get.studentFeedback');
        Route::post('/submit-feedback', [CalendarController::class, 'submitFeedback'])->name('submit.feedback');
    });

    // Faculty session feedback reports (same reports as admin, scoped to faculty courses)
    Route::middleware([EnsureFacultyPortalUser::class])
        ->prefix('faculty/session-feedback')
        ->name('faculty.session_feedback.')
        ->controller(SessionFeedbackReportController::class)
        ->group(function () {
            Route::get('/details', 'details')->name('details');
            Route::get('/details/grouped', 'detailsGrouped')->name('details.grouped');
            Route::get('/details/sessions-by-course', 'detailsSessionsByCourse')->name('details.sessions_by_course');
            Route::post('/details/export/pdf', 'detailsExportPdf')->name('details.export.pdf');
            Route::post('/details/export/excel', 'detailsExportExcel')->name('details.export.excel');
            Route::post('/details/export/excel-detailed', 'detailsExportExcelDetailed')->name('details.export.excel_detailed');
            Route::get('/details/print', 'detailsPrint')->name('details.print');
            Route::get('/comments', 'commentsIndex')->name('comments');
            Route::post('/comments', 'comments')->name('comments.submit');
            Route::post('/comments/export', 'commentsExport')->name('comments.export');
            Route::get('/comments/print', 'commentsPrint')->name('comments.print');
            Route::get('/comments/suggestions', 'commentsSuggestions')->name('comments.suggestions');
            Route::get('/average', 'average')->name('average');
            Route::get('/average/export-excel', 'averageExportExcel')->name('average.export.excel');
            Route::get('/average/export-pdf', 'averageExportPdf')->name('average.export.pdf');
            Route::get('/average/print', 'averagePrint')->name('average.print');
            Route::get('/database', 'database')->name('database');
            Route::get('/database/courses', 'databaseCourses')->name('database.courses');
            Route::get('/database/data', 'databaseData')->name('database.data');
            Route::get('/database/print', 'databasePrint')->name('database.print');
            Route::get('/database/export-pdf', 'databaseExportPdf')->name('database.export.pdf');
            Route::get('/database/export-excel', 'databaseExportExcel')->name('database.export.excel');
        });

    // MDO/Escort Exemption Routes
    Route::prefix('mdo-escrot-exemption')->name('mdo-escrot-exemption.')->controller(MDOEscrotExemptionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::get('/edit-data/{id}', 'editData')->name('editData');
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
        Route::post('/update', 'update')->name('update');
        Route::post('get-student-list-according-to-course', 'getStudentListAccordingToCourse')->name('get.student.list.according.to.course');
        Route::get('/bulk-template', 'bulkTemplate')->name('bulk.template');
        Route::post('/bulk-store', 'bulkStore')->name('bulk.store');
    });

    // ============================================
    // Security Management Routes (Vehicle & Visitor Pass)
    // ============================================
    // Ye routes Route::middleware(['auth'])->group() ke andar chalne chahiye.

    // Vehicle Type Master Routes
    Route::prefix('security/vehicle-type')->name('admin.security.vehicle_type.')->controller(VehicleTypeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::post('/toggle-status/{id}', 'toggleStatus')->name('toggle.status');
    });

    // Vehicle Pass Configuration Routes
    Route::prefix('security/vehicle-pass-config')->name('admin.security.vehicle_pass_config.')->controller(VehiclePassConfigController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::post('/toggle-status/{id}', 'toggleStatus')->name('toggle.status');
    });

    // Vehicle Pass Application Routes
    Route::prefix('security/vehicle-pass')->name('admin.security.vehicle_pass.')->controller(VehiclePassController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::get('/lookup/by-id-card', 'lookupByIdCard')->name('lookup.by_id_card');
        Route::post('/store', 'store')->name('store');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Duplicate Vehicle Pass Application Routes
    Route::prefix('security/duplicate-vehicle-pass')->name('admin.security.duplicate_vehicle_pass.')->controller(DuplicateVehiclePassController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'destroy')->name('delete');
        Route::get('/api/vehicle-details', 'getVehicleDetails')->name('api.vehicle_details');
    });

    // Vehicle Pass Approval Routes
    Route::prefix('security/vehicle-pass-approval')->name('admin.security.vehicle_pass_approval.')->controller(VehiclePassApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/all', 'allApplications')->name('all');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/approve/{id}', 'approve')->name('approve');
        Route::post('/reject/{id}', 'reject')->name('reject');
    });

    // Employee ID Card Approval Routes (Approval I & II)
    Route::prefix('security/employee-idcard-approval')->name('admin.security.employee_idcard_approval.')->controller(EmployeeIDCardApprovalController::class)->group(function () {
        Route::get('/approval1', 'approval1')->name('approval1');
        Route::get('/approval2', 'approval2')->name('approval2');
        Route::get('/approval3', 'approval3')->name('approval3');
        Route::get('/all', 'all')->name('all');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/export', 'export')->name('export');
        Route::post('/approve1/{id}', 'approve1')->name('approve1');
        Route::post('/approve2/{id}', 'approve2')->name('approve2');
        Route::post('/approve3/{id}', 'approve3')->name('approve3');
        Route::post('/reject1/{id}', 'reject1')->name('reject1');
        Route::post('/reject2/{id}', 'reject2')->name('reject2');
        Route::post('/reject3/{id}', 'reject3')->name('reject3');
        Route::post('/mark-generated/{id}', 'markGenerated')->name('markGenerated');
    });

    // ID Card - Card Type Master (sec_id_cardno_master)
    Route::prefix('security/idcard-card-type')->name('admin.security.idcard_card_type.')->controller(CardTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::post('/toggle-status/{id}', 'toggleStatus')->name('toggleStatus');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // ID Card - Sub Type & Mapping Master (sec_id_cardno_config_map)
    Route::prefix('security/idcard-sub-type')->name('admin.security.idcard_sub_type.')->controller(CardSubTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Family ID Card Approval Routes
    Route::prefix('security/family-idcard-approval')->name('admin.security.family_idcard_approval.')->controller(FamilyIDCardApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/all', 'all')->name('all');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/approve/{id}', 'approve')->name('approve');
        Route::post('/reject/{id}', 'reject')->name('reject');
        Route::post('/approve-group/{id}', 'approveGroup')->name('approve_group');
        Route::post('/reject-group/{id}', 'rejectGroup')->name('reject_group');
    });

    // ============================================
    // End Security Management Routes (prefix: security/)
    // ============================================

    // Employee ID Card Request Routes (admin/employee-idcard)
    Route::prefix('admin/employee-idcard')->name('admin.employee_idcard.')->controller(EmployeeIDCardRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::get('/sub-types', 'subTypes')->name('subTypes');
        Route::get('/me', 'me')->name('me');
        Route::post('/store', 'store')->name('store');
        Route::get('/show/{id}', 'show')->name('show');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::put('/update/{id}', 'update')->name('update');
        Route::patch('/amend-dup-ext/{id}', 'amendDuplicationExtension')->name('amendDuplicationExtension');
        Route::delete('/delete/{id}', 'destroy')->name('destroy');
        Route::post('/restore/{id}', 'restore')->name('restore');
        Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');
    });

    // Duplicate ID Card Request Routes (admin/duplicate-idcard)
    Route::prefix('admin/duplicate-idcard')->name('admin.duplicate_idcard.')->controller(DuplicateIDCardRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/lookup/by-card-number', 'lookupByCardNumber')->name('lookup');
        Route::post('/store', 'store')->name('store');
        Route::get('/{id}/edit', 'edit')->name('edit');
        Route::post('/{id}/update', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // Family ID Card Request Routes (admin/family-idcard)
    Route::prefix('admin/family-idcard')->name('admin.family_idcard.')->controller(FamilyIDCardRequestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/lookup-employee-by-id', 'lookupEmployeeByIdForCreate')->name('lookup.employee_by_id');
        Route::post('/store', 'store')->name('store');
        Route::get('/export', 'export')->name('export');
        Route::get('/members/{id}', 'members')->name('members');
        Route::post('/duplicate/{id}', 'duplicateRequest')->name('duplicate');
        Route::get('/show/{familyIDCardRequest}', 'show')->name('show');
        Route::get('/edit/{familyIDCardRequest}', 'edit')->name('edit');
        Route::put('/update/{familyIDCardRequest}', 'update')->name('update');
        Route::post('/{id}/member', 'storeMember')->name('member.store');
        Route::put('/{id}/member/{memberId}', 'updateMember')->name('member.update');
        Route::delete('/{id}/member/{memberId}', 'destroyMember')->name('member.destroy');
        Route::delete('/delete/{familyIDCardRequest}', 'destroy')->name('destroy');
        Route::post('/restore/{id}', 'restore')->name('restore');
        Route::delete('/force-delete/{id}', 'forceDelete')->name('forceDelete');
    });

    // ============================================
    // End Security-related Admin Routes
    // ============================================

    // Attendance Routes
    Route::prefix('attendance')->name('attendance.')->controller(AttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/get-attendance-list', 'getAttendanceList')->name('get.attendance.list');
        Route::get('/filter-options', 'attendanceFilterOptions')->name('filter_options');
        Route::get('/export-list', 'exportAttendanceList')->name('export_list');
        Route::get('/create', 'create')->name('create');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::get('/mark/{group_pk}/{course_pk}/{timetable_pk}', 'markAttendanceView')->name('mark');
        Route::post('/save', 'save')->name('save');
        Route::get('/export/{group_pk}/{course_pk}/{timetable_pk}', 'export')->name('export');

        Route::get('/user_attendance', 'index')->name('user_attendance.index');
        Route::get('/student_mark/{group_pk}/{course_pk}/{timetable_pk}', 'markAttendanceView')->name('student_mark');
        // Route::get('/student_mark/{group_pk}/{course_pk}/{timetable_pk}/{student_pk}', 'OTmarkAttendanceView')->name('OT.student_mark.student');
        Route::get('/student_mark/{group_pk}/{course_pk}/{timetable_pk}/{student_pk}', 'OTmarkAttendanceView')->name('OT.student_mark.student');
        Route::get('/student_mark_export/{group_pk}/{course_pk}/{timetable_pk}/{student_pk}', 'exportOtStudentAttendanceExcel')->name('OT.student_mark.export');
    });

    Route::get('/getstudentmarks', [AttendanceController::class, 'OTmarkAttendanceData'])->name('ot.student.attendance.data');
    Route::prefix('student-medical-exemption')->name('student.medical.exemption.')->controller(StudentMedicalExemptionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/get-students-by-course', 'getStudentsByCourse')->name('getStudentsByCourse');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::get('/show/{id}', 'show')->name('show');
        Route::post('/update/{id}', 'update')->name('update');
        Route::get('/export', 'export')->name('export');

        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Medical Exemption Report — per-OT summary + drill-down (read-only report)
    Route::prefix('medical-exemption-report')->name('medical.exemption.report.')->controller(MedicalExemptionReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/detail/{student}/{course}', 'detail')->name('detail');
        Route::get('/detail/{student}/{course}/export', 'detailExport')->name('detail.export');
    });

    // PT Exemption Master (Leave Management)
    Route::prefix('admin/pt-exemption-master')->name('admin.pt-exemption-master.')->controller(ExemptionMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::post('/status/{id}', 'status')->name('status');
        Route::delete('/delete/{id}', 'destroy')->name('destroy');
    });

    // Stationed Leave Master (Leave Management)
    Route::prefix('admin/stationed-leave-master')->name('admin.stationed-leave-master.')->controller(StationedLeaveMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/faculties', 'faculties')->name('faculties');
        Route::post('/status/{id}', 'status')->name('status');
        Route::delete('/delete/{id}', 'destroy')->name('destroy');
    });

    // Faculty — Leave Approval (menu route: faculty-leave-approval)
    Route::controller(FacultyLeaveApprovalController::class)->group(function () {
        Route::get('/faculty-leave-approval', 'index')->name('faculty.leave-approval.index');
        Route::get('/faculty-leave-approval/export', 'export')->name('faculty.leave-approval.export');
        Route::get('/faculty-leave-approval/{id}', 'show')->name('faculty.leave-approval.show');
        Route::post('/faculty-leave-approval/{id}/approve', 'approve')->name('faculty.leave-approval.approve');
        Route::post('/faculty-leave-approval/{id}/reject', 'reject')->name('faculty.leave-approval.reject');
    });

    // Officer Trainee — Leave Application (User Side)
    Route::prefix('leave')->name('leave.')->controller(LeaveApplicationController::class)->group(function () {
        Route::get('/apply', 'apply')->name('apply');
        Route::post('/store', 'store')->name('store');
        Route::get('/my-leave', 'myLeave')->name('my-leave');
        Route::get('/my-leave/export', 'myLeaveExport')->name('my-leave.export');
        Route::get('/balance', 'balance')->name('balance');
        Route::get('/{id}/edit', 'edit')->name('edit');
        Route::put('/{id}', 'update')->name('update');
        Route::get('/{id}/view', 'view')->name('view');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // Medical Exception Views
    Route::get('/medical-exception-faculty-view', [MedicalExceptionFacultyViewController::class, 'index'])->name('medical.exception.faculty.view');

    Route::get('/medical-exception-ot-view', [MedicalExceptionOTViewController::class, 'index'])->name('medical.exception.ot.view');

    // OT MDO/Escort Exception View
    Route::get('/ot-mdo-escrot-exemption-view', [OTMDOEscrotExemptionController::class, 'index'])->name('ot.mdo.escrot.exemption.view');
    // OT acknowledges a duty (Pending -> Completed)
    Route::post('/ot-mdo-escrot-acknowledge', [OTMDOEscrotExemptionController::class, 'acknowledge'])->name('ot.mdo.escrot.acknowledge');
    // OT duty sub-pages (Today's / Pending / Completed)
    Route::get('/ot-mdo-escrot-today', [OTMDOEscrotExemptionController::class, 'today'])->name('ot.mdo.escrot.today');
    Route::get('/ot-mdo-escrot-pending', [OTMDOEscrotExemptionController::class, 'pending'])->name('ot.mdo.escrot.pending');
    Route::get('/ot-mdo-escrot-completed', [OTMDOEscrotExemptionController::class, 'completed'])->name('ot.mdo.escrot.completed');

    // Faculty MDO/Escort Exception View
    Route::get('/faculty-mdo-escort-exception-view', [FacultyMDOEscortExceptionViewController::class, 'index'])->name('faculty.mdo.escort.exception.view');

    // OT Notice / Memo View
    Route::get('/ot-notice-memo-view', [OTNoticeMemoViewController::class, 'index'])->name('ot.notice.memo.view');

    // Faculty Notice / Memo View
    Route::get('/faculty-notice-memo-view', [FacultyNoticeMemoViewController::class, 'index'])->name('faculty.notice.memo.view');

    Route::prefix('admin/course-memo-decision')
        ->name('course.memo.decision.')
        ->controller(CourseMemoDecisionMappController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/get-courses-by-status', 'getCoursesByStatus')->name('get.courses.by.status');
            Route::get('/create', 'create')->name('create');
            Route::post('/store', 'store')->name('store');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::post('/update', 'update')->name('update');
            Route::delete('/delete/{id}', 'destroy')->name('delete');
        });
    Route::prefix('admin/memo-notice-management')
        ->name('memo.notice.management.')
        ->controller(CourseAttendanceNoticeMapController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/conversation/{id}/{type}', 'conversation')->name('conversation');
            Route::get('/get_conversation_model/{id}/{type}/{user_type}', 'get_conversation_model')->name('get_conversation_model');
            Route::get('/create', 'create')->name('create');
            Route::post('/store', 'store')->name('store');
            Route::get('/Subject-by-course', 'getSubjectByCourse')->name('getSubjectByCourse'); // <-- New AJAX route
            Route::get('/Topic-by-subject', 'getTopicBysubject')->name('getTopicBysubject'); // <-- New AJAX route
            Route::get('/get-timetable-Details-By-topic', 'gettimetableDetailsBytopic')->name('gettimetableDetailsBytopic'); // <-- New AJAX route
            Route::get('/sessions-by-course', 'getSessionsByCourse')->name('getSessionsByCourse');
            Route::get('/venues-by-session', 'getVenuesBySession')->name('getVenuesBySession');
            Route::get('/timetable-by-session-venue', 'getTimetableDetailsBySessionVenue')->name('getTimetableDetailsBySessionVenue');
            Route::get('/get-template-by-course', 'getTemplateByCourse')->name('getTemplateByCourse'); // <-- Template AJAX route
            Route::get('/templates-by-type', 'getTemplatesByType')->name('getTemplatesByType'); // list templates for a course+type picker
            Route::post('/get-student-attendance-by-topic', 'getStudentAttendanceBytopic')->name('getStudentAttendanceBytopic'); // <-- New AJAX route

            // Write actions on disciplinary records. Gated as a block rather than method
            // by method — the per-method checks were applied to only some of these, so
            // creating a memo, closing a case with a marks deduction, and deleting
            // conversation messages all ran for any authenticated user. A route added
            // inside this group now inherits the check instead of having to remember it.
            // Participant-facing routes are deliberately outside it.
            Route::middleware('memo.notice.manager')->group(function () {
                Route::post('/store_memo_notice', 'store_memo_notice')->name('store_memo_notice');
                Route::post('/store_memo_status', 'store_memo_status')->name('store_memo_status');
                Route::post('/memo/update/{id}', 'updateMemoStatus')->name('update_memo_status');
                Route::get('/notice/edit/{id}', 'editNotice')->name('editNotice');
                Route::post('/notice/update-template/{id}', 'updateNoticeTemplate')->name('update_notice_template');
                Route::post('/end-chat', 'endChat')->name('endChat');
            });
            Route::post('/memo_notice_conversation', 'memo_notice_conversation')->name('memo_notice_conversation');
            Route::post('/memo_notice_conversation_student', 'memo_notice_conversation_student')->name('memo_notice_conversation_student');
            Route::post('/memo_notice_conversation_model', 'memo_notice_conversation_model')->name('memo_notice_conversation_model');
            // Reached only from the admin conversation view (conversation.blade.php);
            // the participant's own view is chat.blade.php and does not link here.
            Route::delete('/notice-delete-Message/{id}/{type}', [CourseAttendanceNoticeMapController::class, 'noticedeleteMessage'])
                ->middleware('memo.notice.manager')
                ->name('noticedeleteMessage');
            Route::delete('/record-delete/{id}/{type}', 'destroyRecord')->name('destroy');
            //  Route::get('/user_chat', function () {
            //     return view('admin.courseAttendanceNoticeMap.chat');
            // })->name('admin.courseAttendanceNoticeMap.chat');
            Route::get('/user', 'user')->name('user');
            Route::get('/conversation_student/{id}/{type}', 'conversation_student')->name('conversation_student');
            Route::post('/memo/get-data', 'getMemoData')->name('get_memo_data');
            Route::post('/memo/get-generated-data', 'getGeneratedMemoData')->name('get_generated_memo_data');
            Route::get('/export-pdf', 'exportPdf')->name('export_pdf');
            Route::get('/export-csv', 'exportCsv')->name('export_csv');
            Route::get('/messages/{id}/{type}', 'getNewMessages')->name('getNewMessages');
            Route::get('/global-search', 'globalSearch')->name('global_search');
            Route::get('/students-by-course', 'getStudentsByCourse')->name('students_by_course');
        });

    Route::get('/send_notice', [CourseAttendanceNoticeMapController::class, 'send_only_notice'])->name('send.notice.management.index');
    Route::get('/send_notice/students', [CourseAttendanceNoticeMapController::class, 'getStudentsForNotice'])->name('send.notice.students');
    Route::get('/send_notice/list/{group_pk}/{course_pk}/{timetable_pk}', [CourseAttendanceNoticeMapController::class, 'noticeListModal'])->name('send.notice.list.modal');
    Route::get('/send_notice/list-page/{group_pk}/{course_pk}/{timetable_pk}', [CourseAttendanceNoticeMapController::class, 'noticeListPage'])->name('send.notice.list.page');
    // Issues a notice against a named participant — same class of write as the actions
    // inside the memo-notice group, so it carries the same gate.
    Route::post('/send_notice_direct_save', [CourseAttendanceNoticeMapController::class, 'send_direct_notice_save'])
        ->middleware('memo.notice.manager')
        ->name('send.notice.direct.save');
    Route::get('/attendance_send_notice/{group_pk}/{course_pk}/{timetable_pk}', [CourseAttendanceNoticeMapController::class, 'view_all_notice_list'])->name('attendance.send_notice');
    Route::post('/notice_direct_save', [CourseAttendanceNoticeMapController::class, 'notice_direct_save'])->name('notice.direct.save');

    // Appellation Master

    // Appellation Master

    Route::prefix('admin/appellation')->name('master.appellation.')->middleware('auth')->group(function () {
        Route::get('/', [AppellationMasterController::class, 'index'])->name('index');
        // One action, four formats (csv | excel | pdf | print) - see the controller.
        Route::get('export/{format?}', [AppellationMasterController::class, 'export'])->name('export');
        Route::get('create', [AppellationMasterController::class, 'create'])->name('create');
        Route::get('edit/{id}', [AppellationMasterController::class, 'edit'])->name('edit');
        Route::post('store', [AppellationMasterController::class, 'store'])->name('store');
        Route::delete('delete/{id}', [AppellationMasterController::class, 'destroy'])->name('delete');
    });

    Route::prefix('admin/exam-building')->name('master.exam_building.')->group(function () {
        Route::get('/', [ExamBuildingMasterController::class, 'index'])->name('index');
        Route::get('create', [ExamBuildingMasterController::class, 'create'])->name('create');
        Route::get('edit/{id}', [ExamBuildingMasterController::class, 'edit'])->name('edit');
        Route::post('store', [ExamBuildingMasterController::class, 'store'])->name('store');
        Route::delete('delete/{id}', [ExamBuildingMasterController::class, 'destroy'])->name('delete');
    });

    Route::prefix('admin/exam-floor')->name('master.exam_floor.')->group(function () {
        Route::get('/', [ExamFloorMasterController::class, 'index'])->name('index');
        Route::get('create', [ExamFloorMasterController::class, 'create'])->name('create');
        Route::get('edit/{id}', [ExamFloorMasterController::class, 'edit'])->name('edit');
        Route::post('store', [ExamFloorMasterController::class, 'store'])->name('store');
        Route::delete('delete/{id}', [ExamFloorMasterController::class, 'destroy'])->name('delete');
    });

    Route::prefix('admin/discipline')->name('master.discipline.')->group(function () {
        Route::get('/', [DisciplineMasterController::class, 'index'])->name('index');
        Route::get('create', [DisciplineMasterController::class, 'create'])->name('create');
        Route::get('edit/{id}', [DisciplineMasterController::class, 'edit'])->name('edit');
        Route::post('store', [DisciplineMasterController::class, 'store'])->name('store');
        Route::delete('delete/{id}', [DisciplineMasterController::class, 'destroy'])->name('delete');
    });
    Route::prefix('memo/discipline')->name('memo.discipline.')->group(function () {
        Route::get('/', [MemoDisciplineController::class, 'index'])->name('index');
        // Officer Trainee: dedicated, read-only "my discipline memos" page (view own records + chat).
        Route::get('/my-memos', [MemoDisciplineController::class, 'otIndex'])->name('ot_index');
        Route::delete('/delete/{id}', [MemoDisciplineController::class, 'destroy'])->name('destroy');
        Route::get('/export-csv', [MemoDisciplineController::class, 'exportCsv'])->name('export_csv');
        Route::get('/export-pdf', [MemoDisciplineController::class, 'exportPdf'])->name('export_pdf');
        Route::post('/export-pdf-zip', [MemoDisciplineController::class, 'exportPdfZip'])->name('export_pdf_zip');
        Route::get('create', [MemoDisciplineController::class, 'create'])->name('create');
        Route::get('edit/{id}', [MemoDisciplineController::class, 'edit'])->name('edit');
        Route::post('update/{id}', [MemoDisciplineController::class, 'update'])->name('update');
        Route::post('/discipline_generate_memo_store', [MemoDisciplineController::class, 'discipline_generate_memo_store'])->name('discipline_generate_memo_store');

        Route::get('/get-student-by-course', [MemoDisciplineController::class, 'getStudentByCourse'])->name('getStudentByCourse');
        Route::get('/getMarkDeduction', [MemoDisciplineController::class, 'getMarkDeduction'])->name('getMarkDeduction');
        Route::get('/templates-by-discipline', [MemoDisciplineController::class, 'getTemplatesByDiscipline'])->name('templatesByDiscipline');

        Route::post('/send-memo', [MemoDisciplineController::class, 'sendMemo'])->name('sendMemo');
        Route::post('/send-memo-bulk', [MemoDisciplineController::class, 'sendMemoBulk'])->name('sendMemoBulk');
        Route::post('/close-memo', [MemoDisciplineController::class, 'closeMemo'])->name('closeMemo');
        Route::get('/get_conversation_model/{memoId}/{type}', [MemoDisciplineController::class, 'getConversationModel'])->name('get_conversation_model');

        Route::post('/memo-discipline-conversation-store', [MemoDisciplineController::class, 'memoDisciplineConversationStore'])->name('conversation.store');

        Route::get('/memo-discipline-show/{id}', [MemoDisciplineController::class, 'memo_show'])->name('memo.show');
        Route::get('/messages/{id}', [MemoDisciplineController::class, 'getNewMessages'])->name('getNewMessages');
    });

    Route::get('/user/chat', function () {
        return view('admin.courseAttendanceNoticeMap.chat');
    })->name('admin.courseAttendanceNoticeMap.chat');

    Route::prefix('hostel-building-map')->name('hostel.building.map.')->controller(HostelBuildingFloorMappingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');

        Route::get('assign-student', 'assignStudent')->name('assign.student');
        Route::post('assign-hostel-student-preview', 'previewAssignHostelToStudent')->name('assign.hostel.to.student.preview');
        Route::post('assign-hostel-student', 'assignHostelToStudent')->name('assign.hostel.to.student');
        Route::get('export', 'export')->name('export');
        Route::get('import', 'import')->name('import');
        Route::post('import', 'import')->name('import');
    });

    Route::prefix('hostel-building-floor-room-map')->name('hostel.building.floor.room.map.')->controller(HostelBuildingFloorRoomMappingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::get('/export', 'export')->name('export');
        Route::post('/update-comment', 'updateComment')->name('update.comment');
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
    });
});

// //fc front page route
Route::get('/fc-front', function () {
    return view('fc.front_page');
})->name('fc.front');

// The `admin.courseAttendanceNoticeMap.memo_conversation` route and its view were
// removed: the closure passed no data and the Blade was a static mockup end to end —
// a fixed course ("88th Foundation Course"), a fixed date (22/11/2013), Lorem ipsum
// topics, a named real participant, a named signatory, and an invented exemption
// table. Nothing linked to it (no Blade, no controller, no `menus` row), so it served
// only to render a fabricated disciplinary document at a live URL.

// route for admin notice/ memo conversation
// Route::get('/admin/memo-notice', function () {
//     return view('admin.courseAttendanceNoticeMap.memo_notice'); // or any other view you want to show
// })->name('admin.courseAttendanceNoticeMap.memo_notice');

// routes/web.php (admin section)

Route::prefix('admin')->group(function () {
    Route::get('/memo-notice', [MemoNoticeController::class, 'index'])->name('admin.memo-notice.index');
    Route::get('/memo-notice/create', [MemoNoticeController::class, 'create'])->name('admin.memo-notice.create');
    Route::post('/memo-notice', [MemoNoticeController::class, 'store'])->name('admin.memo-notice.store');
    Route::get('/memo-notice/preview', [MemoNoticeController::class, 'preview'])->name('admin.memo-notice.preview');
    Route::get('/memo-notice/{pk}/edit', [MemoNoticeController::class, 'edit'])->name('admin.memo-notice.edit');
    Route::post('/memo-notice/{pk}', [MemoNoticeController::class, 'update'])->name('admin.memo-notice.update');
    Route::delete('/memo-notice/{pk}', [MemoNoticeController::class, 'destroy'])->name('admin.memo-notice.destroy');
    Route::post('/memo-notice/upload-pdf', [MemoNoticeController::class, 'uploadPdf'])->name('admin.memo-notice.upload-pdf');
    Route::post('/memo-notice/{pk}/status/{status}', [MemoNoticeController::class, 'changeStatus'])->name('admin.memo-notice.status');
});

// setup route

// Setup -> Employee Type (moved to controller with modal CRUD)
Route::middleware(['auth'])->group(function () {
    Route::prefix('admin/setup/employee-type')->name('admin.setup.employee_type.')->controller(EmployeeTypeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/employee-group')->name('admin.setup.employee_group.')->controller(EmployeeGroupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/department-master')->name('admin.setup.department_master.')->controller(DepartmentMasterSetupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/designation-master')->name('admin.setup.designation_master.')->controller(DesignationMasterSetupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/caste-category')->name('admin.setup.caste_category.')->controller(CasteCategoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/caste-category')->name('admin.setup.caste_category.')->controller(CasteCategoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('admin/setup/member')->name('admin.setup.member.')->controller(MemberController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Quick Links master
    Route::prefix('admin/setup/quick-links')->name('admin.setup.quick_links.')->controller(QuickLinksSetupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::post('/reorder/{id}', 'reorder')->name('reorder');
        Route::post('/bulk-reorder', 'bulkReorder')->name('bulk-reorder');
    });

    // Useful Links master
    Route::prefix('admin/setup/useful-links')->name('admin.setup.useful_links.')->controller(UsefulLinksSetupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/update/{id}', 'update')->name('update');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::post('/bulk-reorder', 'bulkReorder')->name('bulk-reorder');
    });

    // / Faculty Dashboard Route
    Route::get('/faculty_dashboard', function () {
        return view('faculty.dashboard');
    })->name('faculty.dashboard');

    // Notification Routes
    Route::prefix('admin/notifications')->name('admin.notifications.')->controller(NotificationController::class)->group(function () {
        // Mark as read and redirect (new method with redirect)
        Route::post('/mark-read-redirect/{id}', 'markAsReadAndRedirect')->name('mark-read-redirect');

        // Mark as read (legacy method for backward compatibility)
        Route::post('/mark-read/{id}', 'markAsRead')->name('mark-read');

        // Mark all as read
        Route::post('/mark-all-read', 'markAllAsRead')->name('mark-all-read');

        // Refresh notification panels (AJAX)
        Route::get('/panels', 'panels')->name('panels');
    });

    // change password work here
    Route::get('/change_password', [UserController::class, 'change_password'])->name('admin.password.change_password');

    Route::post('/submit_change_password', [UserController::class, 'submit_change_password'])->name('admin.password.submit_change_password');

    // Report walal route

    Route::get('/faculty_view', function () {
        $courseType = request('course_type', 'current');
        $data_course_id = get_Role_by_course();

        $programsQuery = DB::table('course_master')
            ->select('pk as id', 'course_name', 'active_inactive', 'end_date');

        if ($courseType === 'current') {
            $programsQuery->where('active_inactive', 1)
                ->whereDate('end_date', '>=', Carbon::today());
        } else {
            $programsQuery->where(function ($q) {
                $q->where('active_inactive', 0)
                    ->orWhereDate('end_date', '<', Carbon::today());
            });
        }

        if (! empty($data_course_id)) {
            $programsQuery->whereIn('pk', $data_course_id);
        }

        $programs = $programsQuery->orderBy('course_name')->pluck('course_name', 'id');

        // Auto-select the latest active course (by end_date desc)
        $currentProgram = DB::table('course_master')
            ->where('active_inactive', 1)
            ->whereDate('end_date', '>=', Carbon::today())
            ->when(! empty($data_course_id), fn ($q) => $q->whereIn('pk', $data_course_id))
            ->orderBy('end_date', 'desc')
            ->value('pk');

        return view('admin.feedback.faculty_view', compact('programs', 'currentProgram'));
    })->name('admin.feedback.faculty_view');

    //  dashboard page route

    //   Route::get('/active-course', function () { DashboardController:}})->name('admin.dashboard.active_course');
    Route::get('/active-course', [DashboardController::class, 'active_course'])->name('admin.dashboard.active_course');
    Route::get('/incoming-course', [DashboardController::class, 'incoming_course'])->name('admin.dashboard.incoming_course');
    Route::get('/guest-faculty', [DashboardController::class, 'guest_faculty'])->name('admin.dashboard.guest_faculty');
    Route::get('/inhouse-faculty', [DashboardController::class, 'inhouse_faculty'])->name('admin.dashboard.inhouse_faculty');

    // Who's Who Routes
    Route::get('/faculty/whos-who', [WhosWhoController::class, 'index'])->name('admin.faculty.whos-who');
    Route::get('/faculty/whos-who/courses', [WhosWhoController::class, 'getCourses'])->name('admin.faculty.whos-who.courses');
    Route::get('/faculty/whos-who/students', [WhosWhoController::class, 'getStudents'])->name('admin.faculty.whos-who.students');
    Route::get('/faculty/whos-who/download-pdf', [WhosWhoController::class, 'downloadPdf'])->name('admin.faculty.whos-who.download-pdf');
    Route::get('/faculty/whos-who/static-info', [WhosWhoController::class, 'getStaticInfo'])->name('admin.faculty.whos-who.static-info');
    Route::get('/sessions', [DashboardController::class, 'sessions'])->name('admin.dashboard.sessions');

    Route::get('/upcoming-events', function () {
        return view('admin.dashboard.upcoming_events');
    })->name('admin.dashboard.upcoming_events');

    //    Route::get('/guest-faculty', function () {
    //      return view('admin.dashboard.guest_faculty');
    //  })->name('admin.dashboard.guest_faculty');

    //    Route::get('/inhouse-faculty', function () {
    //      return view('admin.dashboard.inhouse_faculty');
    //  })->name('admin.dashboard.inhouse_faculty');
    // });
    // course repository AJAX routes (MUST be before resource route)
    Route::get('course-repository/courses', [CourseRepositoryController::class, 'getCourses'])->name('course-repository.courses');
    Route::get('course-repository/subjects/{coursePk}', [CourseRepositoryController::class, 'getSubjectsByCourse'])->name('course-repository.subjects');
    Route::get('course-repository/topics/{subjectPk}', [CourseRepositoryController::class, 'getTopicsBySubject'])->name('course-repository.topics');
    Route::get('course-repository/session-dates', [CourseRepositoryController::class, 'getSessionDateByTopic'])->name('course-repository.session-dates');
    Route::get('course-repository/sessions-by-course-date', [CourseRepositoryController::class, 'getSessionsByCourseDate'])->name('course-repository.sessions-by-course-date');
    Route::get('course-repository/authors-by-topic', [CourseRepositoryController::class, 'getAuthorsByTopic'])->name('course-repository.authors-by-topic');
    Route::get('course-repository/groups', [CourseRepositoryController::class, 'getGroupsByCourse'])->name('course-repository.groups');
    Route::get('course-repository/timetables', [CourseRepositoryController::class, 'getTimetablesByGroup'])->name('course-repository.timetables');

    // Custom routes for document operations
    Route::post('course-repository/{pk}/upload-document', [CourseRepositoryController::class, 'uploadDocument'])->name('course-repository.upload-document');
    Route::get('course-repository/document/{pk}/edit-data', [CourseRepositoryController::class, 'getDocument'])->name('course-repository.document.edit-data');
    Route::post('course-repository/document/{pk}/update', [CourseRepositoryController::class, 'updateDocument'])->name('course-repository.document.update');
    Route::delete('course-repository/document/{pk}', [CourseRepositoryController::class, 'deleteDocument'])->name('course-repository.document.delete');
    // Both document read actions are throttled. They take a sequential primary key, so
    // without a rate limit the whole corpus is walkable by incrementing it; 120/min is
    // far above any human browsing pattern and far below a useful scrape. This bounds
    // bulk retrieval — it is not an access-control decision, which is still open.
    Route::get('course-repository/document/{pk}/download', [CourseRepositoryController::class, 'downloadDocument'])
        ->middleware('throttle:120,1')
        ->name('course-repository.document.download');
    // Inline viewer source. Exists so the in-page PDF iframe never needs a
    // public /storage URL, which the web server would serve without a session.
    Route::get('course-repository/document/{pk}/stream', [CourseRepositoryController::class, 'streamDocument'])
        ->middleware('throttle:120,1')
        ->name('course-repository.document.stream');

    // Search route
    Route::get('course-repository-search', [CourseRepositoryController::class, 'search'])->name('course-repository.search');

    // AJAX endpoints for course repository
    Route::get('course-repository/ministries-by-sector', [CourseRepositoryController::class, 'getMynostriesBySector'])->name('course-repository.ministries-by-sector');

    // course repository resource routes (MUST be after AJAX routes)
    Route::resource('course-repository', CourseRepositoryController::class, [
        'parameters' => ['course-repository' => 'pk'],
    ]);

    // upload document route

    // User view routes
    Route::get('/course-repository-user', [CourseRepositoryController::class, 'userIndex'])->name('admin.course-repository.user.index');
    Route::get('/course-repository-user/foundation-course', [CourseRepositoryController::class, 'foundationCourse'])->name('admin.course-repository.user.foundation-course');
    Route::get('/course-repository-user/foundation-course/{courseCode}', [CourseRepositoryController::class, 'foundationCourseDetail'])->name('admin.course-repository.user.foundation-course.detail');
    Route::get('/course-repository-user/foundation-course/{courseCode}/class-material-subject-wise', [CourseRepositoryController::class, 'classMaterialSubjectWise'])->name('admin.course-repository.user.class-material-subject-wise');
    Route::get('/course-repository-user/foundation-course/{courseCode}/class-material-week-wise', [CourseRepositoryController::class, 'classMaterialWeekWise'])->name('admin.course-repository.user.class-material-week-wise');
    Route::get('/course-repository-user/foundation-course/{courseCode}/week/{weekNumber}', [CourseRepositoryController::class, 'weekDetail'])->name('admin.course-repository.user.week-detail');
    Route::get('/course-repository-user/document/{documentId}/details', [CourseRepositoryController::class, 'documentDetails'])->name('admin.course-repository.user.document-details');
    Route::get('/course-repository-user/document/{documentId}/view', [CourseRepositoryController::class, 'documentView'])->name('admin.course-repository.user.document-view');
    Route::get('/course-repository-user/document/{documentId}/video', [CourseRepositoryController::class, 'documentVideo'])->name('admin.course-repository.user.document-video');
    Route::get('/course-repository-user/{pk}', [CourseRepositoryController::class, 'userShow'])->name('admin.course-repository.user.show');

    // Feedback Database Routes
    Route::prefix('faculty')->group(function () {
        Route::get('/database', [FeedbackController::class, 'database'])->name('admin.feedback.database');
        Route::get('/database/courses', [FeedbackController::class, 'getDatabaseCourses'])->name('admin.feedback.database.courses');
        Route::get('/database/data', [FeedbackController::class, 'getDatabaseData'])->name('admin.feedback.database.data');
        Route::get('/database/topics', [FeedbackController::class, 'getTopicsForCourse'])->name('admin.feedback.database.topics');
        Route::get('/database/faculties', [FeedbackController::class, 'getDatabaseFaculties'])->name('admin.feedback.database.faculties');
        Route::get('/database/export', [FeedbackController::class, 'exportDatabase'])->name('admin.feedback.database.export');
        Route::get('/database/print', [FeedbackController::class, 'printFeedbackDatabase'])->name('admin.feedback.database.print');
        Route::get('/database/export-pdf', [FeedbackController::class, 'exportFeedbackDatabasePdf'])->name('admin.feedback.database.export.pdf');
        Route::get('/database/export-excel', [FeedbackController::class, 'exportFeedbackDatabaseExcel'])->name('admin.feedback.database.export.excel');
    });
    Route::get('/feedback_average', [FeedbackController::class, 'showFacultyAverage'])->name('feedback.average');
    Route::post('/faculty_view', [FeedbackController::class, 'facultyView'])->name('admin.feedback.faculty_view');
    Route::get('/faculty_view/suggestions', [FeedbackController::class, 'getFacultySuggestions'])->name('feedback.faculty_suggestions');
    Route::post('/faculty_view/export', [FeedbackController::class, 'exportFacultyFeedback'])->name('admin.feedback.faculty_view.export');
    Route::get('/faculty_view/print', [FeedbackController::class, 'printFacultyFeedback'])->name('admin.feedback.faculty_view.print');
    Route::get('/feedback_details', [FeedbackController::class, 'feedbackDetails'])->name('admin.feedback.feedback_details');
    Route::post('/feedback_details/export', [FeedbackController::class, 'exportFeedbackDetails'])->name('admin.feedback.feedback_details.export');
    Route::get('/feedback_average/export-excel', [FeedbackController::class, 'exportExcel'])->name('feedback.average.export.excel');
    Route::get('/feedback_average/export-pdf', [FeedbackController::class, 'exportPdf'])->name('feedback.average.export.pdf');
    Route::get('/feedback_average/print', [FeedbackController::class, 'printFacultyAverage'])->name('feedback.average.print');
});

Route::get('/student-faculty-feedback', [CalendarController::class, 'studentFacultyFeedback'])->name('feedback.get.studentFacultyFeedback');
Route::middleware(['auth'])->group(function () {
    Route::get('/faculty-internal-feedback', [CalendarController::class, 'facultyInternalFeedback'])->name('feedback.get.facultyInternalFeedback');
    Route::get('/faculty-internal-feedback/pending-count', [CalendarController::class, 'facultyPendingFeedbackCount'])->name('feedback.faculty.pendingCount');
    Route::post('/faculty-internal-feedback/submit', [CalendarController::class, 'submitFacultyInternalFeedback'])->name('feedback.submit.facultyInternalFeedback');
});
Route::get('/feedback/student-feedback-url', [CalendarController::class, 'studentFeedback_url'])->name('feedback.get.studentFeedbackUrl');
// Route::get('/admin/feedback/pending-students', [FeedbackController::class, 'pendingStudents'])->name('admin.feedback.pending.students');
// Route::get('admin/get-sessions-by-course', [FeedbackController::class, 'getSessionsByCourse'])->name('admin.get.sessions.by.course');
// // Change export routes to POST
// Route::post('/admin/feedback/pending-students/export/pdf', [FeedbackController::class, 'exportPendingStudentsPDF'])
//     ->name('admin.feedback.export.pdf');

// Route::post('/admin/feedback/pending-students/export/excel', [FeedbackController::class, 'exportPendingStudentsExcel'])
//     ->name('admin.feedback.export.excel');

Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {
    // Pending Feedback Routes
    Route::get('/feedback/pending-students', [FeedbackController::class, 'pendingStudents'])
        ->name('feedback.pending.students');

    // DataTable AJAX Route (ADD THIS)
    Route::get('/feedback/pending-students/datatable', [FeedbackController::class, 'pendingStudentsDataTable'])
        ->name('feedback.pending.datatable');

    // Grouped student data for accordion view
    Route::get('/feedback/pending-students/grouped', [FeedbackController::class, 'pendingStudentsGroupedData'])
        ->name('feedback.pending.grouped');

    // Sessions by course (AJAX)
    Route::get('/get-sessions-by-course', [FeedbackController::class, 'getSessionsByCourse'])
        ->name('get.sessions.by.course');

    // Export Routes
    Route::post('/feedback/pending-students/export/pdf', [FeedbackController::class, 'exportPendingStudentsPDF'])
        ->name('feedback.export.pdf');

    Route::post('/feedback/pending-students/export/excel', [FeedbackController::class, 'exportPendingStudentsExcel'])
        ->name('feedback.export.excel');

    Route::post('/feedback/pending-students/export/excel-detailed', [FeedbackController::class, 'exportPendingStudentsExcelDetailed'])
        ->name('feedback.export.excel.detailed');

    // Print Route
    Route::get('/feedback/pending-students/print', [FeedbackController::class, 'printPendingStudents'])
        ->name('feedback.print');
});

// feedback count wise summary

Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {
    // Pending Feedback Summary Routes
    Route::get('/feedback/pending-summary', [FeedbackController::class, 'pendingFeedbackSummary'])
        ->name('feedback.pending.summary');

    Route::get('/feedback/pending-summary/datatable', [FeedbackController::class, 'pendingFeedbackSummaryDataTable'])
        ->name('feedback.summary.datatable');

    Route::post('/feedback/pending-summary/export/pdf', [FeedbackController::class, 'exportPendingSummaryPDF'])
        ->name('feedback.summary.export.pdf');

    Route::post('/feedback/pending-summary/export/excel', [FeedbackController::class, 'exportPendingSummaryExcel'])
        ->name('feedback.summary.export.excel');

    Route::post('/feedback/pending-summary/export/excel-detailed', [FeedbackController::class, 'exportPendingSummaryExcelDetailed'])
        ->name('feedback.summary.export.excel.detailed');
});
// For getting sessions by course (reuse the existing one)
Route::get('/get-sessions-by-course', [FeedbackController::class, 'getSessionsByCourse'])
    ->name('get.sessions.by.course');
// ============================================
// Issue Management Module Routes (CENTCOM)
// ============================================
Route::prefix('admin')->name('admin.')->middleware(['auth'])->group(function () {

    // Issue Management - Main Routes
    Route::get('issue-management', [IssueManagementController::class, 'index'])->name('issue-management.index');
    // Server-side rows for the All Requests grid (65k rows — never client-side).
    Route::get('issue-management/data', [IssueManagementController::class, 'indexData'])->name('issue-management.data');
    Route::get('issue-management/export/list/{format?}', [IssueManagementController::class, 'indexExport'])->name('issue-management.export.list');
    Route::get('issue-management/export/excel', [IssueManagementController::class, 'exportExcel'])->name('issue-management.export.excel');
    Route::get('issue-management/export/pdf', [IssueManagementController::class, 'exportPdf'])->name('issue-management.export.pdf');
    Route::get('issue-management/centcom', [IssueManagementController::class, 'centcom'])->name('issue-management.centcom');
    // Server-side rows for the Centcom grid, as for All Requests above.
    Route::get('issue-management/centcom/data', [IssueManagementController::class, 'centcomData'])->name('issue-management.centcom.data');
    Route::get('issue-management/centcom/export/{format?}', [IssueManagementController::class, 'centcomExport'])->name('issue-management.centcom.export');
    Route::get('issue-management/create', [IssueManagementController::class, 'create'])->name('issue-management.create');
    Route::post('issue-management', [IssueManagementController::class, 'store'])->name('issue-management.store');

    // AJAX Routes (must come BEFORE parameterized routes like {id})
    Route::get('issue-management/sub-categories/{categoryId}', [IssueManagementController::class, 'getSubCategories'])->name('issue-management.sub-categories');
    Route::get('issue-management/nodal-employees/{categoryId}', [IssueManagementController::class, 'getNodalEmployees'])->name('issue-management.nodal-employees');
    Route::get('issue-management/buildings', [IssueManagementController::class, 'getBuildings'])->name('issue-management.buildings');
    Route::get('issue-management/floors', [IssueManagementController::class, 'getFloors'])->name('issue-management.floors');
    Route::get('issue-management/rooms', [IssueManagementController::class, 'getRooms'])->name('issue-management.rooms');

    // Parameterized Routes (must come AFTER specific routes)
    Route::get('issue-management/{id}', [IssueManagementController::class, 'show'])->name('issue-management.show');
    Route::get('issue-management/{id}/edit', [IssueManagementController::class, 'edit'])->name('issue-management.edit');
    Route::put('issue-management/{id}', [IssueManagementController::class, 'update'])->name('issue-management.update');
    Route::put('issue-management/{id}/status', [IssueManagementController::class, 'status_update'])->name('issue-management.status_update');

    // AJAX Routes
    Route::get('issue-management/sub-categories/{categoryId}', [IssueManagementController::class, 'getSubCategories'])->name('issue-management.sub-categories');
    Route::post('issue-management/{id}/feedback', [IssueManagementController::class, 'addFeedback'])->name('issue-management.add-feedback');

    // Category Management
    Route::get('issue-categories', [IssueCategoryController::class, 'index'])->name('issue-categories.index');
    // Server-side rows for the grid above; the export routes stay as they are —
    // the grid links to them and reads the same ?q / ?sort / ?cols.
    Route::get('issue-categories/data', [IssueCategoryController::class, 'data'])->name('issue-categories.data');
    Route::get('issue-categories/export/{format?}', [IssueCategoryController::class, 'export'])->name('issue-categories.export');
    Route::post('issue-categories', [IssueCategoryController::class, 'store'])->name('issue-categories.store');
    Route::put('issue-categories/{id}', [IssueCategoryController::class, 'update'])->name('issue-categories.update');
    Route::delete('issue-categories/{id}', [IssueCategoryController::class, 'destroy'])->name('issue-categories.destroy');    // Sub-Category Management
    Route::get('issue-sub-categories', [IssueSubCategoryController::class, 'index'])->name('issue-sub-categories.index');
    Route::get('issue-sub-categories/data', [IssueSubCategoryController::class, 'data'])->name('issue-sub-categories.data');
    Route::get('issue-sub-categories/export/{format?}', [IssueSubCategoryController::class, 'export'])->name('issue-sub-categories.export');
    Route::post('issue-sub-categories', [IssueSubCategoryController::class, 'store'])->name('issue-sub-categories.store');
    Route::put('issue-sub-categories/{id}', [IssueSubCategoryController::class, 'update'])->name('issue-sub-categories.update');
    Route::delete('issue-sub-categories/{id}', [IssueSubCategoryController::class, 'destroy'])->name('issue-sub-categories.destroy');

    // Priority Management
    Route::get('issue-priorities', [IssuePriorityController::class, 'index'])->name('issue-priorities.index');
    Route::get('issue-priorities/data', [IssuePriorityController::class, 'data'])->name('issue-priorities.data');
    Route::get('issue-priorities/export/{format?}', [IssuePriorityController::class, 'export'])->name('issue-priorities.export');
    Route::post('issue-priorities', [IssuePriorityController::class, 'store'])->name('issue-priorities.store');
    Route::put('issue-priorities/{id}', [IssuePriorityController::class, 'update'])->name('issue-priorities.update');
    Route::delete('issue-priorities/{id}', [IssuePriorityController::class, 'destroy'])->name('issue-priorities.destroy');

    // Escalation Matrix (3-level hierarchy)
    Route::get('issue-escalation-matrix', [IssueEscalationMatrixController::class, 'index'])->name('issue-escalation-matrix.index');
    Route::get('issue-escalation-matrix/data', [IssueEscalationMatrixController::class, 'data'])->name('issue-escalation-matrix.data');
    Route::get('issue-escalation-matrix/export/{format?}', [IssueEscalationMatrixController::class, 'export'])->name('issue-escalation-matrix.export');
    Route::post('issue-escalation-matrix', [IssueEscalationMatrixController::class, 'store'])->name('issue-escalation-matrix.store');
    Route::put('issue-escalation-matrix/{categoryId}', [IssueEscalationMatrixController::class, 'update'])->name('issue-escalation-matrix.update');
});
// Mess Management (auth required — layout assumes logged-in user)
Route::prefix('admin/mess')->name('admin.mess.')->middleware(['auth'])->group(function () {
    // Master Data
    Route::resource('vendors', VendorController::class)->except(['show']);
    Route::resource('itemcategories', ItemCategoryController::class)->except(['show']);
    Route::resource('itemsubcategories', ItemSubcategoryController::class)->except(['show']);
    Route::resource('storeallocations', StoreAllocationController::class)->only(['index', 'store']);
    Route::get('storeallocations/{id}/edit', [StoreAllocationController::class, 'edit'])->name('storeallocations.edit');
    Route::put('storeallocations/{id}', [StoreAllocationController::class, 'update'])->name('storeallocations.update');
    Route::delete('storeallocations/{id}', [StoreAllocationController::class, 'destroy'])->name('storeallocations.destroy');

    // Store Management
    Route::resource('stores', StoreController::class)->except(['show']);

    Route::resource('sub-stores', SubStoreController::class)->except(['show']);

    Route::resource('client-types', ClientTypeController::class)->except(['show']);

    // Purchase Order Management
    Route::resource('purchaseorders', PurchaseOrderController::class)->except(['edit', 'update', 'destroy']);
    Route::get('purchaseorders/{id}/edit', [PurchaseOrderController::class, 'edit'])->name('purchaseorders.edit');
    Route::put('purchaseorders/{id}', [PurchaseOrderController::class, 'update'])->name('purchaseorders.update');
    Route::delete('purchaseorders/{id}', [PurchaseOrderController::class, 'destroy'])->name('purchaseorders.destroy');
    Route::post('purchaseorders/{id}/approve', [PurchaseOrderController::class, 'approve'])->name('purchaseorders.approve');
    Route::post('purchaseorders/{id}/reject', [PurchaseOrderController::class, 'reject'])->name('purchaseorders.reject');
    Route::get('purchaseorders/vendor/{vendorId}/items', [PurchaseOrderController::class, 'getVendorItems'])->name('purchaseorders.vendor.items');

    // Material Management (formerly Kitchen Issue)
    Route::get('material-management/students-by-course/{course_pk}', [KitchenIssueController::class, 'getStudentsByCourse'])->name('material-management.students-by-course');
    Route::get('material-management/buyer-names', [KitchenIssueController::class, 'getBuyerNames'])->name('material-management.buyer-names');
    Route::get('material-management/store/{storeIdentifier}/items', [KitchenIssueController::class, 'getStoreItems'])->name('material-management.store.items');
    Route::get('material-management/selling-vouchers/datatable', [KitchenIssueController::class, 'sellingVouchersDatatable'])->name('material-management.selling-vouchers-datatable');
    Route::resource('material-management', KitchenIssueController::class);
    Route::get('material-management/{id}/return', [KitchenIssueController::class, 'returnData'])->name('material-management.return');
    Route::put('material-management/{id}/return', [KitchenIssueController::class, 'updateReturn'])->name('material-management.update-return');
    Route::get('material-management/records/ajax', [KitchenIssueController::class, 'getKitchenIssueRecords'])->name('material-management.records');

    // Selling Voucher with Date Range (standalone module - design like Selling Voucher, data separate)
    Route::get('selling-voucher-date-range/students-by-course/{course_pk}', [SellingVoucherDateRangeController::class, 'getStudentsByCourse'])->name('selling-voucher-date-range.students-by-course');
    Route::get('selling-voucher-date-range/buyer-names', [SellingVoucherDateRangeController::class, 'getBuyerNames'])->name('selling-voucher-date-range.buyer-names');
    Route::get('selling-voucher-date-range/filter-buyer-names', [SellingVoucherDateRangeController::class, 'filterBuyerNames'])->name('selling-voucher-date-range.filter-buyer-names');
    Route::get('selling-voucher-date-range/store/{storeIdentifier}/items', [SellingVoucherDateRangeController::class, 'getStoreItems'])->name('selling-voucher-date-range.store.items');
    Route::get('selling-voucher-date-range/datatable', [SellingVoucherDateRangeController::class, 'datatable'])->name('selling-voucher-date-range.datatable');
    Route::resource('selling-voucher-date-range', SellingVoucherDateRangeController::class);
    Route::get('selling-voucher-date-range/{id}/return', [SellingVoucherDateRangeController::class, 'returnData'])->name('selling-voucher-date-range.return');
    Route::put('selling-voucher-date-range/{id}/return', [SellingVoucherDateRangeController::class, 'updateReturn'])->name('selling-voucher-date-range.update-return');

    // Billing & Finance
    Route::get('my-bills', [ProcessMessBillsEmployeeController::class, 'myBillsIndex'])->name('my-bills.index');
    Route::get('process-mess-bills-employee', [ProcessMessBillsEmployeeController::class, 'index'])->name('process-mess-bills-employee.index');
    Route::get('process-mess-bills-employee/modal-data', [ProcessMessBillsEmployeeController::class, 'modalData'])->name('process-mess-bills-employee.modal-data');
    Route::get('process-mess-bills-employee/{id}/payment-details', [ProcessMessBillsEmployeeController::class, 'paymentDetails'])->name('process-mess-bills-employee.payment-details');
    Route::post('process-mess-bills-employee/{id}/generate-invoice', [ProcessMessBillsEmployeeController::class, 'generateInvoice'])->name('process-mess-bills-employee.generate-invoice');
    Route::post('process-mess-bills-employee/{id}/generate-payment', [ProcessMessBillsEmployeeController::class, 'generatePayment'])->name('process-mess-bills-employee.generate-payment');
    Route::get('process-mess-bills-employee/{id}/print-receipt', [ProcessMessBillsEmployeeController::class, 'printReceipt'])->name('process-mess-bills-employee.print-receipt');
    Route::get('process-mess-bills-employee/export', [ProcessMessBillsEmployeeController::class, 'export'])->name('process-mess-bills-employee.export');

    // Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('stock-purchase-details', [ReportController::class, 'stockPurchaseDetails'])->name('stock-purchase-details');
        Route::get('stock-purchase-details/export', [ReportController::class, 'stockPurchaseDetailsExcel'])->name('stock-purchase-details.excel');
        Route::get('stock-purchase-details/export-pdf', [ReportController::class, 'stockPurchaseDetailsPdf'])->name('stock-purchase-details.pdf');
        Route::get('stock-summary', [ReportController::class, 'stockSummary'])->name('stock-summary');
        Route::get('stock-summary/export', [ReportController::class, 'stockSummaryExcel'])->name('stock-summary.excel');
        Route::get('stock-summary/export-pdf', [ReportController::class, 'stockSummaryPdf'])->name('stock-summary.pdf');
        Route::get('category-wise-print-slip', [ReportController::class, 'categoryWisePrintSlip'])->name('category-wise-print-slip');
        Route::get('category-wise-print-slip/course-buyers/{course_pk}', [ReportController::class, 'getCourseBuyerNamesByCourse'])->name('category-wise-print-slip.course-buyers');
        Route::get('category-wise-print-slip/buyers', [ReportController::class, 'getBuyerNamesForReportFilters'])->name('category-wise-print-slip.buyers');
        Route::get('category-wise-print-slip/export', [ReportController::class, 'categoryWisePrintSlipExcel'])->name('category-wise-print-slip.excel');
        Route::get('category-wise-print-slip/export-pdf', [ReportController::class, 'categoryWisePrintSlipPdf'])->name('category-wise-print-slip.pdf');
        Route::get('category-wise-print-slip/print', [ReportController::class, 'categoryWisePrintSlipPrint'])->name('category-wise-print-slip.print');
        Route::get('stock-balance-till-date', [ReportController::class, 'stockBalanceTillDate'])->name('stock-balance-till-date');
        Route::get('stock-balance-till-date/export', [ReportController::class, 'stockBalanceTillDateExcel'])->name('stock-balance-till-date.excel');
        Route::get('stock-balance-till-date/export-pdf', [ReportController::class, 'stockBalanceTillDatePdf'])->name('stock-balance-till-date.pdf');
        Route::get('purchase-sale-quantity', [ReportController::class, 'purchaseSaleQuantityReport'])->name('purchase-sale-quantity');
        Route::get('purchase-sale-quantity/export', [ReportController::class, 'purchaseSaleQuantityExcel'])->name('purchase-sale-quantity.excel');
        Route::get('purchase-sale-quantity/export-pdf', [ReportController::class, 'purchaseSaleQuantityPdf'])->name('purchase-sale-quantity.pdf');
        Route::get('low-stock', [ReportController::class, 'lowStockReport'])->name('low-stock');
        Route::get('low-stock/export-pdf', [ReportController::class, 'lowStockPdf'])->name('low-stock.pdf');
    });
});

// Estate Management Routes (auth required)
Route::middleware(['auth'])->prefix('admin/estate')->name('admin.estate.')->group(function () {
    // Estate Request for Others
    Route::get('request-for-others', [EstateController::class, 'requestForOthers'])->name('request-for-others');

    // Request For Estate (estate_home_request_details + possession)
    Route::get('request-for-estate', [EstateController::class, 'requestForEstate'])->name('request-for-estate');
    Route::get('request-for-estate/next-req-id', [EstateController::class, 'getNextRequestForEstateId'])->name('request-for-estate.next-req-id');
    // Put In HAC workflow
    Route::get('put-in-hac', [EstateController::class, 'putInHac'])->name('put-in-hac');
    Route::post('put-in-hac', [EstateController::class, 'putInHacAction'])->name('put-in-hac.action');
    Route::get('request-for-estate/employees', [EstateController::class, 'getRequestForEstateEmployees'])->name('request-for-estate.employees');
    Route::get('request-for-estate/employee-details/{pk}', [EstateController::class, 'getRequestForEstateEmployeeDetails'])->name('request-for-estate.employee-details');
    Route::get('request-details/{id}', [EstateController::class, 'requestAndChangeRequestDetails'])->name('request-details');
    Route::get('request-details/{id}', [EstateController::class, 'requestAndChangeRequestDetails'])->name('request-details');
    Route::get('request-for-estate/vacant-houses', [EstateController::class, 'getVacantHousesForEstateRequest'])->name('request-for-estate.vacant-houses');
    Route::post('request-for-estate', [EstateController::class, 'storeRequestForEstate'])->name('request-for-estate.store');
    Route::delete('request-for-estate/{id}', [EstateController::class, 'destroyRequestForEstate'])->name('request-for-estate.destroy');

    // Estate Approval Setting & Add Approved Request House
    Route::get('estate-approval-setting', [EstateController::class, 'estateApprovalSetting'])->name('estate-approval-setting');
    Route::get('add-approved-request-house', [EstateController::class, 'addApprovedRequestHouse'])->name('add-approved-request-house');
    Route::post('store-approved-request-house', [EstateController::class, 'storeApprovedRequestHouse'])->name('store-approved-request-house');
    Route::delete('estate-approval-setting/{id}', [EstateController::class, 'destroyEstateApprovalSetting'])->name('estate-approval-setting.destroy');

    Route::get('add-other-estate-request', [EstateController::class, 'addOtherEstateRequest'])->name('add-other-estate-request');
    Route::post('add-other-estate-request', [EstateController::class, 'storeOtherEstateRequest'])->name('add-other-estate-request.store');
    Route::delete('other-estate-request/{id}', [EstateController::class, 'destroyOtherEstateRequest'])->name('other-estate-request.destroy');

    // Change Requests (HAC Approved) + New requests
    // Change Requests (HAC Approved) + New requests
    Route::get('change-request-hac-approved', [EstateController::class, 'changeRequestHacApproved'])->name('change-request-hac-approved');
    Route::get('change-request/approve-details/{id}', [EstateController::class, 'getChangeRequestApproveDetails'])->name('change-request.approve-details');
    Route::get('change-request/vacant-houses', [EstateController::class, 'getChangeRequestVacantHouses'])->name('change-request.vacant-houses');
    Route::post('change-request/approve/{id}', [EstateController::class, 'approveChangeRequest'])->name('change-request.approve');
    Route::post('change-request/disapprove/{id}', [EstateController::class, 'disapproveChangeRequest'])->name('change-request.disapprove');
    Route::get('change-request/details/{id?}', [EstateController::class, 'changeRequestDetails'])->name('change-request-details');
    Route::post('change-request/details/{id}', [EstateController::class, 'updateChangeRequestDetails'])->name('change-request-details.update');
    Route::get('change-request/details/modal/{id}', [EstateController::class, 'changeRequestDetailsModal'])->name('change-request-details.modal');
    Route::get('raise-change-request/{id}', [EstateController::class, 'raiseChangeRequest'])->name('raise-change-request');
    Route::post('raise-change-request', [EstateController::class, 'storeRaiseChangeRequest'])->name('raise-change-request.store');
    Route::get('request-for-house', [EstateController::class, 'requestForHouse'])->name('request-for-house');
    Route::get('change-request/details/{id?}', [EstateController::class, 'changeRequestDetails'])->name('change-request-details');
    Route::post('change-request/details/{id}', [EstateController::class, 'updateChangeRequestDetails'])->name('change-request-details.update');
    Route::get('change-request/details/modal/{id}', [EstateController::class, 'changeRequestDetailsModal'])->name('change-request-details.modal');
    Route::get('raise-change-request/{id}', [EstateController::class, 'raiseChangeRequest'])->name('raise-change-request');
    Route::post('raise-change-request', [EstateController::class, 'storeRaiseChangeRequest'])->name('raise-change-request.store');
    Route::get('request-for-house', [EstateController::class, 'requestForHouse'])->name('request-for-house');
    Route::get('new-request/allot-details/{id}', [EstateController::class, 'getNewRequestAllotDetails'])->name('new-request.allot-details');
    Route::post('new-request/allot/{id}', [EstateController::class, 'allotNewRequest'])->name('new-request.allot');

    Route::get('add-other-estate-request', [EstateController::class, 'addOtherEstateRequest'])->name('add-other-estate-request');
    Route::post('add-other-estate-request', [EstateController::class, 'storeOtherEstateRequest'])->name('add-other-estate-request.store');
    Route::delete('other-estate-request/{id}', [EstateController::class, 'destroyOtherEstateRequest'])->name('other-estate-request.destroy');

    // Estate Possession (two different: Possession Details = LBSNAA, Estate Possession for Other = Others)
    Route::get('possession-details', [EstateController::class, 'possessionDetails'])->name('possession-details');
    Route::get('possession-details/create', [EstateController::class, 'possessionDetailsCreate'])->name('possession-details.create');
    Route::post('possession-details/store', [EstateController::class, 'storePossessionDetails'])->name('possession-details.store');
    Route::delete('possession-details/{id}', [EstateController::class, 'destroyPossessionDetails'])->name('possession-details.delete');
    // Estate Possession (two different: Possession Details = LBSNAA, Estate Possession for Other = Others)
    Route::get('possession-details', [EstateController::class, 'possessionDetails'])->name('possession-details');
    Route::get('possession-details/create', [EstateController::class, 'possessionDetailsCreate'])->name('possession-details.create');
    Route::post('possession-details/store', [EstateController::class, 'storePossessionDetails'])->name('possession-details.store');
    Route::delete('possession-details/{id}', [EstateController::class, 'destroyPossessionDetails'])->name('possession-details.delete');
    Route::get('possession-for-others', [EstateController::class, 'possessionForOthers'])->name('possession-for-others');
    Route::delete('possession/{id}', [EstateController::class, 'destroyPossession'])->name('possession-delete');
    Route::post('possession/bulk-delete', [EstateController::class, 'destroyPossessionBulk'])->name('possession-bulk-delete');

    Route::get('possession-view', [EstateController::class, 'possessionView'])->name('possession-view');
    Route::post('possession-view/store', [EstateController::class, 'storePossession'])->name('possession-view.store');
    Route::get('possession/blocks', [EstateController::class, 'getPossessionBlocks'])->name('possession.blocks');
    Route::get('possession/unit-sub-types', [EstateController::class, 'getPossessionUnitSubTypes'])->name('possession.unit-sub-types');
    Route::get('possession/houses', [EstateController::class, 'getPossessionHouses'])->name('possession.houses');

    Route::post('possession-details/bulk-delete', [EstateController::class, 'destroyPossessionDetailsBulk'])->name('possession-details.bulk-delete');

    // Update Meter
    Route::get('update-meter-reading', [EstateController::class, 'updateMeterReading'])->name('update-meter-reading');
    Route::get('list-meter-reading', [EstateController::class, 'listMeterReading'])->name('list-meter-reading');
    Route::get('list-meter-reading/data', [EstateController::class, 'getListMeterReadingData'])->name('list-meter-reading.data');
    Route::get('update-meter-reading/list', [EstateController::class, 'getMeterReadingList'])->name('update-meter-reading.list');
    Route::get('update-meter-reading/meter-reading-dates', [EstateController::class, 'getMeterReadingDates'])->name('update-meter-reading.meter-reading-dates');
    Route::get('update-meter-reading/blocks', [EstateController::class, 'getMeterReadingBlocks'])->name('update-meter-reading.blocks');
    Route::get('update-meter-reading/unit-sub-types', [EstateController::class, 'getMeterReadingUnitSubTypes'])->name('update-meter-reading.unit-sub-types');
    Route::post('update-meter-reading/store', [EstateController::class, 'storeMeterReadings'])->name('update-meter-reading.store');

    Route::get('update-meter-reading-of-other', [EstateController::class, 'updateMeterReadingOfOther'])->name('update-meter-reading-of-other');
    Route::get('update-meter-reading-of-other/list', [EstateController::class, 'getMeterReadingListOther'])->name('update-meter-reading-of-other.list');
    Route::get('update-meter-reading-of-other/meter-reading-dates', [EstateController::class, 'getMeterReadingDatesOther'])->name('update-meter-reading-of-other.meter-reading-dates');
    Route::get('update-meter-reading-of-other/blocks', [EstateController::class, 'getMeterReadingBlocksOther'])->name('update-meter-reading-of-other.blocks');
    Route::get('update-meter-reading-of-other/unit-sub-types', [EstateController::class, 'getMeterReadingUnitSubTypesOther'])->name('update-meter-reading-of-other.unit-sub-types');
    Route::post('update-meter-reading-of-other/store', [EstateController::class, 'storeMeterReadingsOther'])->name('update-meter-reading-of-other.store');

    Route::get('update-meter-no', [EstateController::class, 'updateMeterNo'])->name('update-meter-no');
    Route::get('update-meter-no/list', [EstateController::class, 'getUpdateMeterNoList'])->name('update-meter-no.list');

    // Generate Estate Bill / Estate Bill Summary (permanent/LBSNAA)
    // Generate Estate Bill / Estate Bill Summary (permanent/LBSNAA)
    Route::get('generate-estate-bill', [EstateController::class, 'generateEstateBill'])->name('generate-estate-bill');
    Route::post('generate-estate-bill/verify-selected', [EstateController::class, 'verifySelectedBillsLbsna'])->name('generate-estate-bill.verify-selected');
    Route::post('generate-estate-bill/save-as-draft', [EstateController::class, 'saveAsDraftBillsLbsna'])->name('generate-estate-bill.save-as-draft');

    // Generate Estate Bill for Other (contract employees)
    Route::get('generate-estate-bill-for-other', [EstateController::class, 'generateEstateBillForOther'])->name('generate-estate-bill-for-other');
    Route::get('generate-estate-bill-for-other/data', [EstateController::class, 'getGenerateEstateBillForOtherData'])->name('generate-estate-bill-for-other.data');
    Route::post('generate-estate-bill-for-other/verify-selected', [EstateController::class, 'verifySelectedBillsForOther'])->name('generate-estate-bill-for-other.verify-selected');
    Route::post('generate-estate-bill-for-other/save-as-draft', [EstateController::class, 'saveAsDraftBillsForOther'])->name('generate-estate-bill-for-other.save-as-draft');

    Route::get('return-house', [EstateController::class, 'returnHouse'])->name('return-house');
    Route::get('return-house/employees', [EstateController::class, 'getReturnHouseEmployees'])->name('return-house.employees');
    Route::get('return-house/request-details', [EstateController::class, 'getReturnHouseRequestDetails'])->name('return-house.request-details');
    Route::post('return-house/mark-return/{id}', [EstateController::class, 'markReturnHouse'])->name('return-house.mark-return');
    Route::post('generate-estate-bill/verify-selected', [EstateController::class, 'verifySelectedBillsLbsna'])->name('generate-estate-bill.verify-selected');
    Route::post('generate-estate-bill/save-as-draft', [EstateController::class, 'saveAsDraftBillsLbsna'])->name('generate-estate-bill.save-as-draft');

    // Generate Estate Bill for Other (contract employees)
    Route::get('generate-estate-bill-for-other', [EstateController::class, 'generateEstateBillForOther'])->name('generate-estate-bill-for-other');
    Route::get('generate-estate-bill-for-other/data', [EstateController::class, 'getGenerateEstateBillForOtherData'])->name('generate-estate-bill-for-other.data');
    Route::post('generate-estate-bill-for-other/verify-selected', [EstateController::class, 'verifySelectedBillsForOther'])->name('generate-estate-bill-for-other.verify-selected');
    Route::post('generate-estate-bill-for-other/save-as-draft', [EstateController::class, 'saveAsDraftBillsForOther'])->name('generate-estate-bill-for-other.save-as-draft');

    Route::get('return-house', [EstateController::class, 'returnHouse'])->name('return-house');
    Route::get('return-house/employees', [EstateController::class, 'getReturnHouseEmployees'])->name('return-house.employees');
    Route::get('return-house/request-details', [EstateController::class, 'getReturnHouseRequestDetails'])->name('return-house.request-details');
    Route::post('return-house/mark-return/{id}', [EstateController::class, 'markReturnHouse'])->name('return-house.mark-return');

    // Define House
    Route::get('define-house', [EstateController::class, 'defineHouse'])->name('define-house');
    Route::post('define-house', [EstateController::class, 'storeDefineHouse'])->name('define-house.store');
    Route::get('define-house/data', [EstateController::class, 'getDefineHouseData'])->name('define-house.data');
    Route::get('define-house/blocks', [EstateController::class, 'getDefineHouseBlocks'])->name('define-house.blocks');
    Route::get('define-house/{id}', [EstateController::class, 'showDefineHouse'])->name('define-house.show');
    Route::put('define-house/{id}', [EstateController::class, 'updateDefineHouse'])->name('define-house.update');
    Route::delete('define-house/{id}', [EstateController::class, 'destroyDefineHouse'])->name('define-house.destroy');

    // Define Electric Slab
    Route::get('define-electric-slab', [EstateElectricSlabController::class, 'index'])->name('define-electric-slab.index');
    Route::get('define-electric-slab/create', [EstateElectricSlabController::class, 'create'])->name('define-electric-slab.create');
    Route::post('define-electric-slab', [EstateElectricSlabController::class, 'store'])->name('define-electric-slab.store');
    Route::get('define-electric-slab/{id}/edit', [EstateElectricSlabController::class, 'edit'])->name('define-electric-slab.edit');
    Route::put('define-electric-slab/{id}', [EstateElectricSlabController::class, 'update'])->name('define-electric-slab.update');
    Route::delete('define-electric-slab/{id}', [EstateElectricSlabController::class, 'destroy'])->name('define-electric-slab.destroy');
    // Define Electric Slab
    Route::get('define-electric-slab', [EstateElectricSlabController::class, 'index'])->name('define-electric-slab.index');
    Route::get('define-electric-slab/create', [EstateElectricSlabController::class, 'create'])->name('define-electric-slab.create');
    Route::post('define-electric-slab', [EstateElectricSlabController::class, 'store'])->name('define-electric-slab.store');
    Route::get('define-electric-slab/{id}/edit', [EstateElectricSlabController::class, 'edit'])->name('define-electric-slab.edit');
    Route::put('define-electric-slab/{id}', [EstateElectricSlabController::class, 'update'])->name('define-electric-slab.update');
    Route::delete('define-electric-slab/{id}', [EstateElectricSlabController::class, 'destroy'])->name('define-electric-slab.destroy');

    // Define Estate/Campus
    Route::get('define-campus', [EstateCampusController::class, 'index'])->name('define-campus.index');
    Route::get('define-campus/create', [EstateCampusController::class, 'create'])->name('define-campus.create');
    Route::post('define-campus', [EstateCampusController::class, 'store'])->name('define-campus.store');
    Route::get('define-campus/{id}/edit', [EstateCampusController::class, 'edit'])->name('define-campus.edit');
    Route::put('define-campus/{id}', [EstateCampusController::class, 'update'])->name('define-campus.update');
    Route::delete('define-campus/{id}', [EstateCampusController::class, 'destroy'])->name('define-campus.destroy');

    // Define Unit Type
    Route::get('define-unit-type', [UnitTypeController::class, 'index'])->name('define-unit-type.index');
    Route::get('define-unit-type/create', [UnitTypeController::class, 'create'])->name('define-unit-type.create');
    Route::post('define-unit-type', [UnitTypeController::class, 'store'])->name('define-unit-type.store');
    Route::get('define-unit-type/{id}/edit', [UnitTypeController::class, 'edit'])->name('define-unit-type.edit');
    Route::put('define-unit-type/{id}', [UnitTypeController::class, 'update'])->name('define-unit-type.update');
    Route::delete('define-unit-type/{id}', [UnitTypeController::class, 'destroy'])->name('define-unit-type.destroy');

    // Define Unit Sub Type
    Route::get('define-unit-sub-type', [UnitSubTypeController::class, 'index'])->name('define-unit-sub-type.index');
    Route::get('define-unit-sub-type/create', [UnitSubTypeController::class, 'create'])->name('define-unit-sub-type.create');
    Route::post('define-unit-sub-type', [UnitSubTypeController::class, 'store'])->name('define-unit-sub-type.store');
    Route::get('define-unit-sub-type/{id}/edit', [UnitSubTypeController::class, 'edit'])->name('define-unit-sub-type.edit');
    Route::put('define-unit-sub-type/{id}', [UnitSubTypeController::class, 'update'])->name('define-unit-sub-type.update');
    Route::delete('define-unit-sub-type/{id}', [UnitSubTypeController::class, 'destroy'])->name('define-unit-sub-type.destroy');

    // Define Block/Building
    Route::get('define-block-building', [EstateBlockController::class, 'index'])->name('define-block-building.index');
    Route::get('define-block-building/create', [EstateBlockController::class, 'create'])->name('define-block-building.create');
    Route::post('define-block-building', [EstateBlockController::class, 'store'])->name('define-block-building.store');
    Route::get('define-block-building/{id}/edit', [EstateBlockController::class, 'edit'])->name('define-block-building.edit');
    Route::put('define-block-building/{id}', [EstateBlockController::class, 'update'])->name('define-block-building.update');
    Route::delete('define-block-building/{id}', [EstateBlockController::class, 'destroy'])->name('define-block-building.destroy');

    // Define Pay Scale (for eligibility)
    Route::get('define-pay-scale', [PayScaleController::class, 'index'])->name('define-pay-scale.index');
    Route::get('define-pay-scale/create', [PayScaleController::class, 'create'])->name('define-pay-scale.create');
    Route::post('define-pay-scale', [PayScaleController::class, 'store'])->name('define-pay-scale.store');
    Route::get('define-pay-scale/{id}/edit', [PayScaleController::class, 'edit'])->name('define-pay-scale.edit');
    Route::put('define-pay-scale/{id}', [PayScaleController::class, 'update'])->name('define-pay-scale.update');
    Route::delete('define-pay-scale/{id}', [PayScaleController::class, 'destroy'])->name('define-pay-scale.destroy');

    // Eligibility - Criteria
    Route::get('eligibility-criteria', [EligibilityCriteriaController::class, 'index'])->name('eligibility-criteria.index');
    Route::get('eligibility-criteria/create', [EligibilityCriteriaController::class, 'create'])->name('eligibility-criteria.create');
    Route::post('eligibility-criteria', [EligibilityCriteriaController::class, 'store'])->name('eligibility-criteria.store');
    Route::get('eligibility-criteria/{id}/edit', [EligibilityCriteriaController::class, 'edit'])->name('eligibility-criteria.edit');
    Route::put('eligibility-criteria/{id}', [EligibilityCriteriaController::class, 'update'])->name('eligibility-criteria.update');
    Route::delete('eligibility-criteria/{id}', [EligibilityCriteriaController::class, 'destroy'])->name('eligibility-criteria.destroy');

    // Estate Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('pending-meter-reading/data', [EstateController::class, 'getPendingMeterReadingData'])->name('pending-meter-reading.data');
        Route::get('pending-meter-reading', [EstateController::class, 'pendingMeterReading'])->name('pending-meter-reading');

        Route::get('house-status/data', [EstateController::class, 'getHouseStatusData'])->name('house-status.data');
        Route::get('house-status', [EstateController::class, 'houseStatus'])->name('house-status');

        Route::get('bill-report-grid/data', [EstateController::class, 'getBillReportGridData'])->name('bill-report-grid.data');
        Route::get('bill-report-grid', function () {
            abort_unless(isEstateAuthority(), 403, 'You do not have permission to access this estate section.');

            return view('admin.estate.estate_bill_report_grid');
        })->name('bill-report-grid');

        Route::get('bill-report-print/employees', [EstateController::class, 'getBillReportPrintEmployees'])->name('bill-report-print.employees');
        Route::get('bill-report-print', [EstateController::class, 'estateBillReportPrint'])->name('bill-report-print');
        Route::get('bill-report-print-all', [EstateController::class, 'estateBillReportPrintAll'])->name('bill-report-print-all');
        Route::get('bill-report-print-all-pdf', [EstateController::class, 'estateBillReportPrintAllPdf'])->name('bill-report-print-all-pdf');

        Route::get('migration-report', [EstateController::class, 'estateMigrationReport'])->name('migration-report');
        Route::get('migration-report/filter-options', [EstateController::class, 'getEstateMigrationReportFilterOptions'])->name('migration-report.filter-options');
    });
});
Route::get('/view-logs', [LogController::class, 'index']);

// Sidebar administration.
//
// Each screen is gated on the permission it is listed under, for reads and
// exports alike. Writes - store / update / destroy and the status toggles, which
// are GETs but write - are ALSO Super Admin only (PR #309 F-077):
// MenuService::update() renames the `permissions` row that follows a menu, and a
// rename moves that permission for every role holding it, so a screen holder able
// to write could turn one permission into another it was never granted.
// `sidebar.menu` and the get* lookups at the end stay open: they feed every
// user's sidebar.
Route::middleware(['auth'])->prefix('sidebar')->name('sidebar.')->group(function () {
    Route::middleware([EnsureMenuPermission::class.':topbar_category'])->group(function () {
        Route::middleware([EnsureRoleAdmin::class])->group(function () {
            Route::get('categories/status/{id}', [SidebarCategoryController::class, 'status'])->name('categories.status');
            Route::resource('categories', SidebarCategoryController::class)->only(['store', 'update', 'destroy']);
        });
        // Must stay ABOVE the resource: `categories/{category}` would otherwise
        // swallow /categories/export and hand "export" to show().
        Route::get('categories/export', [SidebarCategoryController::class, 'export'])->name('categories.export');
        Route::resource('categories', SidebarCategoryController::class)->except(['store', 'update', 'destroy']);
    });

    Route::middleware([EnsureMenuPermission::class.':sidemenu_groups'])->group(function () {
        Route::middleware([EnsureRoleAdmin::class])->group(function () {
            Route::get('menu-groups/status/{id}', [MenuGroupController::class, 'status'])->name('menu-groups.status');
            Route::resource('menu-groups', MenuGroupController::class)->only(['store', 'update', 'destroy']);
        });
        Route::get('menu-groups/export', [MenuGroupController::class, 'export'])->name('menu-groups.export');
        Route::resource('menu-groups', MenuGroupController::class)->except(['store', 'update', 'destroy']);
    });

    Route::middleware([EnsureMenuPermission::class.':menus'])->group(function () {
        Route::middleware([EnsureRoleAdmin::class])->group(function () {
            Route::get('menus/status/{id}', [MenuController::class, 'status'])->name('menus.status');
            Route::resource('menus', MenuController::class)->only(['store', 'update', 'destroy']);
        });
        Route::get('menus/export', [MenuController::class, 'export'])->name('menus.export');
        Route::resource('menus', MenuController::class)->except(['store', 'update', 'destroy']);
    });
    Route::get('groups', [SidebarController::class, 'getGroups'])->name('groups');
    Route::get('menu', [SidebarController::class, 'sidebarMenus'])->name('menu');
    Route::get('getGroups/{category_id}', [SidebarController::class, 'getCategoryGroups'])->name('getGroups');
    Route::get('getMenus/{group_id}', [SidebarController::class, 'getGroupMenus'])->name('getMenus');
});

// COE -> Question Paper Management. Each screen is gated by its sidebar menu
// permission (Super Admin always passes); the services also scope every row.
Route::middleware(['auth'])->prefix('admin/coe')->name('admin.coe.')->group(function () {
    // Inactivity screen-out (CoeIdleTimeout, partials/idle_timeout): signs out the idle user.
    Route::post('idle-timeout/sign-out', [\App\Http\Controllers\Admin\COE\IdleTimeoutController::class, 'signOut'])
        ->middleware('throttle:10,1')->name('idle-timeout.sign-out');

    // My Question Paper (Rajbhasha)
    Route::middleware('menu.permission:coe_my_question_paper_rajbhasha')->group(function () {
        Route::get('my-question-paper', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'index'])
            ->name('my-question-paper.index');
        // View Original Paper: OTP first; throttled per user on top of FreezeOtpService's own per-paper limits.
        Route::post('my-question-paper/{paper}/original-otp', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'originalOtp'])
            ->whereNumber('paper')->middleware('throttle:10,1')->name('my-question-paper.original-otp');
        Route::post('my-question-paper/{paper}/original-otp/verify', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'verifyOriginalOtp'])
            ->whereNumber('paper')->middleware('throttle:10,1')->name('my-question-paper.original-otp.verify');
        Route::get('my-question-paper/{paper}/original', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'original'])
            ->whereNumber('paper')->name('my-question-paper.original');
        Route::get('my-question-paper/{paper}/translated', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'translated'])
            ->whereNumber('paper')->name('my-question-paper.translated');
        // View Question Paper (2026-12-21): the page; the paper comes from …/original (OTP pass) / …/translated.
        Route::get('my-question-paper/{paper}/view/{which}', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'view'])
            ->whereNumber('paper')->where('which', 'original|translated')->name('my-question-paper.view');
        Route::get('my-question-paper/{paper}/translate', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'translate'])
            ->whereNumber('paper')->name('my-question-paper.translate');
        Route::post('my-question-paper/{paper}/translation', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'storeTranslation'])
            ->whereNumber('paper')->name('my-question-paper.translation.store');
        // Save as Draft on Translate Question Paper: kept for the translator until Upload Paper.
        Route::post('my-question-paper/{paper}/translation/draft', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'saveDraft'])
            ->whereNumber('paper')->middleware('throttle:30,1')->name('my-question-paper.translation.draft');
        Route::post('my-question-paper/{paper}/hidden', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'hidden'])
            ->whereNumber('paper')->middleware('throttle:60,1')->name('my-question-paper.hidden');
        Route::delete('my-question-paper/{paper}/translation', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'destroyTranslation'])
            ->whereNumber('paper')->name('my-question-paper.translation.destroy');
        Route::post('my-question-paper/{paper}/send-for-approval', [\App\Http\Controllers\Admin\COE\MyQuestionPaperController::class, 'sendForApproval'])
            ->whereNumber('paper')->name('my-question-paper.send-for-approval');
    });

    // Question Paper (administrator)
    Route::middleware('menu.permission:coe_question_paper')->group(function () {
        Route::get('question-paper', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'index'])
            ->name('question-paper.index');
        Route::get('question-paper/{paper}/original', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'original'])
            ->whereNumber('paper')->name('question-paper.original');
        Route::get('question-paper/{paper}/translated', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'translated'])
            ->whereNumber('paper')->name('question-paper.translated');
        // View Question Paper (2026-12-21): the page; the paper comes from …/original / …/translated.
        Route::get('question-paper/{paper}/view/{which}', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'view'])
            ->whereNumber('paper')->where('which', 'original|translated')->name('question-paper.view');
        Route::post('question-paper/{paper}/unfreeze', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'unfreeze'])
            ->whereNumber('paper')->name('question-paper.unfreeze');
        Route::delete('question-paper/{paper}', [\App\Http\Controllers\Admin\COE\QuestionPaperListController::class, 'destroy'])
            ->whereNumber('paper')->name('question-paper.destroy');
    });

    // Question Paper Approval (CC), 2026-12-21: the controller lists only the CC's own courses.
    Route::middleware('menu.permission:coe_cc_question_paper')->group(function () {
        Route::get('cc-question-paper', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'index'])
            ->name('cc-question-paper.index');
        Route::get('cc-question-paper/{paper}/original', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'original'])
            ->whereNumber('paper')->name('cc-question-paper.original');
        Route::get('cc-question-paper/{paper}/translated', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'translated'])
            ->whereNumber('paper')->name('cc-question-paper.translated');
        Route::get('cc-question-paper/{paper}/view/{which}', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'view'])
            ->whereNumber('paper')->where('which', 'original|translated')->name('cc-question-paper.view');
        Route::post('cc-question-paper/{paper}/approve', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'approve'])
            ->whereNumber('paper')->middleware('throttle:30,1')->name('cc-question-paper.approve');
        Route::post('cc-question-paper/{paper}/reject', [\App\Http\Controllers\Admin\COE\CcQuestionPaperController::class, 'reject'])
            ->whereNumber('paper')->middleware('throttle:30,1')->name('cc-question-paper.reject');
    });

    // Question Paper / Answer Key View, 2026-12-22: by person, not role: the controller checks
    // AnswerKeyAccess::opensKeyView() (Signature Master COE-Incharge / UDC / AAO, Rajbhasha, Super Admin).
    Route::get('question-paper-key-view', [\App\Http\Controllers\Admin\COE\KeyViewQuestionPaperController::class, 'index'])
        ->name('key-view-question-paper.index');
    Route::get('question-paper-key-view/{paper}/original', [\App\Http\Controllers\Admin\COE\KeyViewQuestionPaperController::class, 'original'])
        ->whereNumber('paper')->name('key-view-question-paper.original');
    Route::get('question-paper-key-view/{paper}/translated', [\App\Http\Controllers\Admin\COE\KeyViewQuestionPaperController::class, 'translated'])
        ->whereNumber('paper')->name('key-view-question-paper.translated');
    Route::get('question-paper-key-view/{paper}/view/{which}', [\App\Http\Controllers\Admin\COE\KeyViewQuestionPaperController::class, 'view'])
        ->whereNumber('paper')->where('which', 'original|translated')->name('key-view-question-paper.view');

    // Question Paper Management Logs
    Route::middleware('menu.permission:coe_question_paper_logs')->group(function () {
        Route::get('question-paper-logs', [\App\Http\Controllers\Admin\COE\QuestionPaperLogController::class, 'index'])
            ->name('question-paper-logs.index');
        Route::post('question-paper-logs/export/{format}', [\App\Http\Controllers\Admin\COE\QuestionPaperLogController::class, 'export'])
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('question-paper-logs.export');
    });

    // My Question Paper (faculty)
    Route::middleware('menu.permission:coe_my_question_paper_faculty')->group(function () {
        Route::get('faculty-question-paper', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'index'])
            ->name('faculty-question-paper.index');
        // CSV / Excel / PDF in the Sargam master format (POST: the page sends the rows it shows, `keys`).
        Route::post('faculty-question-paper/export/{format}', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'export'])
            ->whereIn('format', ['csv', 'excel', 'pdf'])->name('faculty-question-paper.export');
        Route::get('faculty-question-paper/{paper}/create', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'create'])
            ->whereNumber('paper')->name('faculty-question-paper.create');
        // Create multiple paper sets (A-D…): design-first, sample questions, nothing saved yet.
        Route::get('faculty-question-paper/{paper}/sets', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'sets'])
            ->whereNumber('paper')->name('faculty-question-paper.sets');
        Route::post('faculty-question-paper/{paper}/upload', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'upload'])
            ->whereNumber('paper')->name('faculty-question-paper.upload');
        // Save as Draft (Add Question Paper / Edit Original Paper): kept until Upload Paper.
        Route::post('faculty-question-paper/{paper}/draft', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'saveDraft'])
            ->whereNumber('paper')->middleware('throttle:30,1')->name('faculty-question-paper.draft');
        Route::post('faculty-question-paper/{paper}/hidden', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'hidden'])
            ->whereNumber('paper')->middleware('throttle:60,1')->name('faculty-question-paper.hidden');
        Route::get('faculty-question-paper/{paper}/original', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'original'])
            ->whereNumber('paper')->name('faculty-question-paper.original');
        Route::get('faculty-question-paper/{paper}/translated', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'translated'])
            ->whereNumber('paper')->name('faculty-question-paper.translated');
        // View Question Paper (2026-12-21): the page; the paper comes from …/original / …/translated.
        Route::get('faculty-question-paper/{paper}/view/{which}', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'view'])
            ->whereNumber('paper')->where('which', 'original|translated')->name('faculty-question-paper.view');
        // Edit Translated Paper: while it is Pending Verification (then Freeze; no trip back to Rajbhasha).
        Route::get('faculty-question-paper/{paper}/translation/edit', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'editTranslation'])
            ->whereNumber('paper')->name('faculty-question-paper.translation.edit');
        Route::post('faculty-question-paper/{paper}/translation', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'storeTranslation'])
            ->whereNumber('paper')->name('faculty-question-paper.translation.store');
        // Send to Rajbhasha (again, any number of times): while Pending Verification; Rajbhasha gets a bell.
        Route::post('faculty-question-paper/{paper}/send-back', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'sendBack'])
            ->whereNumber('paper')->middleware('throttle:20,1')->name('faculty-question-paper.send-back');
        // Update Access (2026-12-21): a published paper's viewers change and go to the CC again.
        Route::post('faculty-question-paper/{paper}/access', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'updateAccess'])
            ->whereNumber('paper')->middleware('throttle:20,1')->name('faculty-question-paper.access');
        // Edit & Self-Translate: the original, while Pending Verification; stays with the faculty, Rajbhasha not told.
        Route::get('faculty-question-paper/{paper}/self-edit', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'selfEdit'])
            ->whereNumber('paper')->name('faculty-question-paper.self.edit');
        Route::post('faculty-question-paper/{paper}/self-edit', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'storeSelfEdit'])
            ->whereNumber('paper')->name('faculty-question-paper.self.store');
        Route::post('faculty-question-paper/{paper}/self-edit/draft', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'saveSelfDraft'])
            ->whereNumber('paper')->middleware('throttle:30,1')->name('faculty-question-paper.self.draft');
        // Throttled per user on top of FreezeOtpService's own per-paper limits.
        Route::post('faculty-question-paper/{paper}/freeze-otp', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'freezeOtp'])
            ->whereNumber('paper')->middleware('throttle:10,1')->name('faculty-question-paper.freeze-otp');
        Route::post('faculty-question-paper/{paper}/freeze', [\App\Http\Controllers\Admin\COE\FacultyQuestionPaperController::class, 'freeze'])
            ->whereNumber('paper')->middleware('throttle:10,1')->name('faculty-question-paper.freeze');
    });
    // COE -> Master Data
    Route::get('examination-type', [\App\Http\Controllers\Admin\COE\ExaminationTypeController::class, 'index'])
        ->name('examination-type.index');
    Route::get('examination-type/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationTypeController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('examination-type.export');
    Route::post('examination-type', [\App\Http\Controllers\Admin\COE\ExaminationTypeController::class, 'store'])
        ->name('examination-type.store');
    Route::patch('examination-type/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\ExaminationTypeController::class, 'toggleStatus'])
        ->name('examination-type.toggle-status');
    Route::delete('examination-type/{id}', [\App\Http\Controllers\Admin\COE\ExaminationTypeController::class, 'destroy'])
        ->name('examination-type.destroy');
    // Component Exam Type Master (MCQs, Descriptive, …), 2026-12-23. Auth only, as the other masters.
    Route::get('component-exam-type', [\App\Http\Controllers\Admin\COE\ComponentExamTypeController::class, 'index'])
        ->name('component-exam-type.index');
    Route::get('component-exam-type/export/{format}', [\App\Http\Controllers\Admin\COE\ComponentExamTypeController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('component-exam-type.export');
    Route::post('component-exam-type', [\App\Http\Controllers\Admin\COE\ComponentExamTypeController::class, 'store'])
        ->name('component-exam-type.store');
    Route::patch('component-exam-type/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\ComponentExamTypeController::class, 'toggleStatus'])
        ->name('component-exam-type.toggle-status');
    Route::delete('component-exam-type/{id}', [\App\Http\Controllers\Admin\COE\ComponentExamTypeController::class, 'destroy'])
        ->name('component-exam-type.destroy');
    Route::get('examination-term', [\App\Http\Controllers\Admin\COE\ExaminationTermController::class, 'index'])
        ->name('examination-term.index');
    Route::get('examination-term/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationTermController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('examination-term.export');
    Route::post('examination-term', [\App\Http\Controllers\Admin\COE\ExaminationTermController::class, 'store'])
        ->name('examination-term.store');
    Route::patch('examination-term/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\ExaminationTermController::class, 'toggleStatus'])
        ->name('examination-term.toggle-status');
    Route::delete('examination-term/{id}', [\App\Http\Controllers\Admin\COE\ExaminationTermController::class, 'destroy'])
        ->name('examination-term.destroy');
    Route::get('component-master', [\App\Http\Controllers\Admin\COE\ComponentMasterController::class, 'index'])
        ->name('component-master.index');
    Route::get('component-master/export/{format}', [\App\Http\Controllers\Admin\COE\ComponentMasterController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('component-master.export');
    Route::post('component-master', [\App\Http\Controllers\Admin\COE\ComponentMasterController::class, 'store'])
        ->name('component-master.store');
    Route::delete('component-master/{id}', [\App\Http\Controllers\Admin\COE\ComponentMasterController::class, 'destroy'])
        ->name('component-master.destroy');
    Route::patch('component-master/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\ComponentMasterController::class, 'toggleStatus'])
        ->name('component-master.toggle-status');
    Route::get('subject-max-marks', [\App\Http\Controllers\Admin\COE\SubjectMaxMarksController::class, 'index'])
        ->name('subject-max-marks.index');
    Route::get('subject-max-marks/export/{format}', [\App\Http\Controllers\Admin\COE\SubjectMaxMarksController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('subject-max-marks.export');
    Route::post('subject-max-marks', [\App\Http\Controllers\Admin\COE\SubjectMaxMarksController::class, 'store'])
        ->name('subject-max-marks.store');
    Route::delete('subject-max-marks/{id}', [\App\Http\Controllers\Admin\COE\SubjectMaxMarksController::class, 'destroy'])
        ->name('subject-max-marks.destroy');
    Route::patch('subject-max-marks/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\SubjectMaxMarksController::class, 'toggleStatus'])
        ->name('subject-max-marks.toggle-status');
    Route::get('service-passing-marks', [\App\Http\Controllers\Admin\COE\ServicePassingMarksController::class, 'index'])
        ->name('service-passing-marks.index');
    Route::get('service-passing-marks/export/{format}', [\App\Http\Controllers\Admin\COE\ServicePassingMarksController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('service-passing-marks.export');
    Route::post('service-passing-marks', [\App\Http\Controllers\Admin\COE\ServicePassingMarksController::class, 'store'])
        ->name('service-passing-marks.store');
    Route::delete('service-passing-marks/{id}', [\App\Http\Controllers\Admin\COE\ServicePassingMarksController::class, 'destroy'])
        ->name('service-passing-marks.destroy');
    Route::patch('service-passing-marks/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\ServicePassingMarksController::class, 'toggleStatus'])
        ->name('service-passing-marks.toggle-status');
    Route::get('scriber-master', [\App\Http\Controllers\Admin\COE\ScriberMasterController::class, 'index'])
        ->name('scriber-master.index');
    Route::post('scriber-master', [\App\Http\Controllers\Admin\COE\ScriberMasterController::class, 'store'])
        ->name('scriber-master.store');
    Route::delete('scriber-master/{scriber}', [\App\Http\Controllers\Admin\COE\ScriberMasterController::class, 'destroy'])
        ->whereNumber('scriber')->name('scriber-master.destroy');
    Route::get('building', [\App\Http\Controllers\Admin\COE\BuildingController::class, 'index'])
        ->name('building.index');
    Route::get('building/export/{format}', [\App\Http\Controllers\Admin\COE\BuildingController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('building.export');
    Route::post('building', [\App\Http\Controllers\Admin\COE\BuildingController::class, 'store'])
        ->name('building.store');
    Route::patch('building/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\BuildingController::class, 'toggleStatus'])
        ->name('building.toggle-status');
    Route::delete('building/{id}', [\App\Http\Controllers\Admin\COE\BuildingController::class, 'destroy'])
        ->name('building.destroy');
    Route::get('floor', [\App\Http\Controllers\Admin\COE\FloorController::class, 'index'])
        ->name('floor.index');
    Route::get('floor/export/{format}', [\App\Http\Controllers\Admin\COE\FloorController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('floor.export');
    Route::post('floor', [\App\Http\Controllers\Admin\COE\FloorController::class, 'store'])
        ->name('floor.store');
    Route::patch('floor/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\FloorController::class, 'toggleStatus'])
        ->name('floor.toggle-status');
    Route::delete('floor/{id}', [\App\Http\Controllers\Admin\COE\FloorController::class, 'destroy'])
        ->name('floor.destroy');
    Route::get('room', [\App\Http\Controllers\Admin\COE\RoomController::class, 'index'])
        ->name('room.index');
    Route::get('room/export/{format}', [\App\Http\Controllers\Admin\COE\RoomController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('room.export');
    Route::post('room', [\App\Http\Controllers\Admin\COE\RoomController::class, 'store'])
        ->name('room.store');
    // Room's own seating layout (Excel), uploaded with Add / Edit Room.
    Route::get('room/layout-template', [\App\Http\Controllers\Admin\COE\RoomController::class, 'layoutTemplate'])
        ->name('room.layout-template');
    Route::get('room/{id}/layout', [\App\Http\Controllers\Admin\COE\RoomController::class, 'layoutFile'])
        ->name('room.layout-file');
    Route::patch('room/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\RoomController::class, 'toggleStatus'])
        ->name('room.toggle-status');
    Route::delete('room/{id}', [\App\Http\Controllers\Admin\COE\RoomController::class, 'destroy'])
        ->name('room.destroy');
    Route::get('grade-master', [\App\Http\Controllers\Admin\COE\GradeMasterController::class, 'index'])
        ->name('grade-master.index');
    Route::get('grade-master/export/{format}', [\App\Http\Controllers\Admin\COE\GradeMasterController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('grade-master.export');
    Route::post('grade-master', [\App\Http\Controllers\Admin\COE\GradeMasterController::class, 'store'])
        ->name('grade-master.store');
    Route::patch('grade-master/{id}/toggle-status', [\App\Http\Controllers\Admin\COE\GradeMasterController::class, 'toggleStatus'])
        ->name('grade-master.toggle-status');
    Route::delete('grade-master/{id}', [\App\Http\Controllers\Admin\COE\GradeMasterController::class, 'destroy'])
        ->name('grade-master.destroy');
    // Roll No <-> Unique Code Mapping: read-only, confidential (undoes the codes' anonymity) -
    // only coe_roll_code_mapping (COE; Super Admin always passes).
    Route::middleware('menu.permission:coe_roll_code_mapping')->group(function () {
        Route::get('roll-code-mapping', [\App\Http\Controllers\Admin\COE\RollCodeMappingController::class, 'index'])
            ->name('roll-code-mapping.index');
        Route::get('roll-code-mapping/export/{format}', [\App\Http\Controllers\Admin\COE\RollCodeMappingController::class, 'export'])
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('roll-code-mapping.export');
    });
    Route::get('unique-participant-code', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'index'])
        ->name('unique-participant-code.index');
    // One OT's codes (from a course count or View on the OT list).
    Route::get('unique-participant-code/ot/{student}', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'ot'])
        ->whereNumber('student')->name('unique-participant-code.ot');
    Route::post('unique-participant-code/generate', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'generate'])
        ->name('unique-participant-code.generate');
    Route::post('unique-participant-code/freeze', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'freeze'])
        ->name('unique-participant-code.freeze');
    Route::post('unique-participant-code/bulk-delete', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'bulkDestroy'])
        ->name('unique-participant-code.bulk-destroy');
    // Edit on one OT's codes: correct a pending code by hand.
    Route::put('unique-participant-code/{code}', [\App\Http\Controllers\Admin\COE\UniqueParticipantCodeController::class, 'update'])
        ->whereNumber('code')->name('unique-participant-code.update');
    // No hand edit of a code (it broke the course's sequence): delete a pending one and generate again.
    Route::get('laptop-scriber-seats', [\App\Http\Controllers\Admin\COE\LaptopScriberSeatsController::class, 'index'])
        ->name('laptop-scriber-seats.index');
    Route::post('laptop-scriber-seats', [\App\Http\Controllers\Admin\COE\LaptopScriberSeatsController::class, 'store'])
        ->name('laptop-scriber-seats.store');
    Route::delete('laptop-scriber-seats/{venue}', [\App\Http\Controllers\Admin\COE\LaptopScriberSeatsController::class, 'destroy'])
        ->whereNumber('venue')->name('laptop-scriber-seats.destroy');
    // COE -> Examination Management
    Route::get('roll-number', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'index'])
        ->name('roll-number.index');
    Route::get('roll-number/participants', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'participants'])
        ->name('roll-number.participants');
    Route::get('roll-number/template', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'importTemplate'])
        ->name('roll-number.template');
    Route::post('roll-number/generate', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'generate'])
        ->name('roll-number.generate');
    Route::post('roll-number/single', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'storeSingle'])
        ->name('roll-number.single');
    Route::post('roll-number/import', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'import'])
        ->name('roll-number.import');
    Route::post('roll-number/freeze', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'freeze'])
        ->name('roll-number.freeze');
    Route::post('roll-number/notify', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'notify'])
        ->name('roll-number.notify');
    Route::post('roll-number/bulk-delete', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'bulkDestroy'])
        ->name('roll-number.bulk-destroy');
    Route::put('roll-number/{rollNumber}', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'update'])
        ->whereNumber('rollNumber')->name('roll-number.update');
    Route::delete('roll-number/{rollNumber}', [\App\Http\Controllers\Admin\COE\RollNumberController::class, 'destroy'])
        ->whereNumber('rollNumber')->name('roll-number.destroy');
    Route::get('venue-allocation', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'index'])
        ->name('venue-allocation.index');
    Route::get('venue-allocation/components', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'components'])
        ->name('venue-allocation.components');
    Route::get('venue-allocation/drive/{id}', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'drive'])
        ->whereNumber('id')->name('venue-allocation.drive');
    Route::post('venue-allocation/drive', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'storeDrive'])
        ->name('venue-allocation.store-drive');
    Route::get('venue-allocation/{id}/invigilators', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'invigilators'])
        ->whereNumber('id')->name('venue-allocation.invigilators');
    Route::post('venue-allocation/invigilators', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'storeInvigilators'])
        ->name('venue-allocation.invigilators.store');
    Route::post('venue-allocation', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'store'])
        ->name('venue-allocation.store');
    Route::post('venue-allocation/{id}/freeze', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'freeze'])
        ->whereNumber('id')->name('venue-allocation.freeze');
    Route::post('venue-allocation/{id}/unfreeze', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'unfreeze'])
        ->whereNumber('id')->name('venue-allocation.unfreeze');
    Route::delete('venue-allocation/{id}', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'destroy'])
        ->whereNumber('id')->name('venue-allocation.destroy');
    Route::post('venue-allocation/{id}/swap', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'swap'])
        ->whereNumber('id')->name('venue-allocation.swap');
    Route::post('venue-allocation/{id}/move', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'move'])
        ->whereNumber('id')->name('venue-allocation.move');
    // Evaluation & Marks (Training Section): Director Assessment → Send to COE.
    Route::middleware('menu.permission:coe_evaluation_marks')->group(function () {
        Route::get('evaluation-marks', [\App\Http\Controllers\Admin\COE\DirectorAssessmentController::class, 'index'])
            ->name('evaluation-marks.index');
        Route::get('evaluation-marks/review', [\App\Http\Controllers\Admin\COE\DirectorAssessmentController::class, 'review'])
            ->name('evaluation-marks.review');
        Route::post('evaluation-marks', [\App\Http\Controllers\Admin\COE\DirectorAssessmentController::class, 'save'])
            ->middleware('throttle:60,1')->name('evaluation-marks.save');
    });
    Route::get('faculty-evaluation-marks', [\App\Http\Controllers\Admin\COE\EvaluationMarksController::class, 'facultyIndex'])
        ->name('faculty-evaluation-marks.index');
    // OT: their own published marksheets, main and re-exam (bell: coe_marksheet / MyMarksheet).
    // auth only, as My Exam Seat: the OT comes from the session, never from the address.
    Route::get('my-marksheet', [\App\Http\Controllers\Admin\COE\MyMarksheetController::class, 'index'])
        ->name('my-marksheet.index');
    Route::get('my-marksheet/view/{sheet}', [\App\Http\Controllers\Admin\COE\MyMarksheetController::class, 'show'])
        ->where('sheet', 'c?\d+')->name('my-marksheet.show');
    Route::get('my-marksheet/reexam/{reexam}', [\App\Http\Controllers\Admin\COE\MyMarksheetController::class, 'showReexam'])
        ->whereNumber('reexam')->name('my-marksheet.reexam');
    // OT: their own seats on frozen seating plans (bell: coe_seat_allocation).
    Route::get('my-exam-seat', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'mySeats'])
        ->name('my-exam-seat.index');
    // Faculty / MTS: their own invigilation duties on frozen seating plans (bell: coe_invigilation).
    Route::get('my-invigilation-duty', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'myDuties'])
        ->name('my-invigilation.index');
    Route::post('my-invigilation-duty/{id}/cancel', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'cancelDuty'])
        ->whereNumber('id')->middleware('throttle:10,1')->name('my-invigilation.cancel');
    Route::get('venue-allocation/{id}/print', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'printSheet'])
        ->whereNumber('id')->name('venue-allocation.print');
    Route::get('venue-allocation/{id}/export/{format}', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'seatsExport'])
        ->whereNumber('id')->whereIn('format', ['csv', 'excel', 'pdf'])->name('venue-allocation.export');
    Route::get('venue-allocation/{id}/edit', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'edit'])
        ->whereNumber('id')->name('venue-allocation.edit');
    Route::get('venue-allocation/{id}', [\App\Http\Controllers\Admin\COE\VenueAllocationController::class, 'show'])
        ->whereNumber('id')->name('venue-allocation.show');
    Route::get('examination-drive', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'index'])
        ->name('examination-drive.index');
    Route::get('examination-drive/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('examination-drive.export');
    Route::post('examination-drive', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'store'])
        ->name('examination-drive.store');
    Route::put('examination-drive/{id}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'update'])
        ->whereNumber('id')->name('examination-drive.update');
    Route::delete('examination-drive/{id}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'destroy'])
        ->whereNumber('id')->name('examination-drive.destroy');
    Route::get('examination-drive/{id}/mappings', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'mappings'])
        ->whereNumber('id')->name('examination-drive.mappings');
    Route::put('examination-drive/{id}/components', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'saveComponents'])
        ->whereNumber('id')->name('examination-drive.components.save');
    Route::put('examination-drive/{id}/components/assign-faculty', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'assignFaculty'])
        ->whereNumber('id')->name('examination-drive.components.assign-faculty');
    Route::get('examination-drive/{id}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'show'])
        ->whereNumber('id')->name('examination-drive.show');
    Route::get('examination-drive/{id}/coordinates', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'coordinates'])
        ->whereNumber('id')->name('examination-drive.coordinates');
    // Re-exam: Create Re-exam popup on the drive list (ReexamService).
    Route::middleware('menu.permission:coe_examination_drive,coe_coe_examination_drive')->group(function () {
        Route::get('examination-drive/reexam-ready', [\App\Http\Controllers\Admin\COE\ReexamController::class, 'ready'])
            ->name('examination-drive.reexam.ready');
        Route::get('examination-drive/{id}/reexam', [\App\Http\Controllers\Admin\COE\ReexamController::class, 'show'])
            ->whereNumber('id')->name('examination-drive.reexam.show');
        Route::post('examination-drive/{id}/reexam', [\App\Http\Controllers\Admin\COE\ReexamController::class, 'store'])
            ->whereNumber('id')->middleware('throttle:10,1')->name('examination-drive.reexam.store');
        Route::put('examination-drive/{id}/reexam', [\App\Http\Controllers\Admin\COE\ReexamController::class, 'update'])
            ->whereNumber('id')->middleware('throttle:20,1')->name('examination-drive.reexam.update');
        Route::get('examination-drive/{id}/reexam-result', [\App\Http\Controllers\Admin\COE\ReexamController::class, 'result'])
            ->whereNumber('id')->name('examination-drive.reexam.result');
    });
    Route::get('examination-drive/{id}/coordinates/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'coordinatesExport'])
        ->whereNumber('id')->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('examination-drive.coordinates.export');
    Route::get('faculty-examination-drive', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'facultyIndex'])
        ->name('faculty-examination-drive.index');
    Route::get('faculty-examination-drive/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'facultyExport'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('faculty-examination-drive.export');
    Route::get('coe-examination-drive', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'coeIndex'])
        ->name('coe-examination-drive.index');
    Route::get('cc-examination-drive', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'ccIndex'])
        ->name('cc-examination-drive.index');
    Route::get('cc-examination-drive/{id}/details', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'ccDetails'])
        ->whereNumber('id')->name('cc-examination-drive.details');
    Route::put('cc-examination-drive/{id}/approve', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'ccApprove'])
        ->whereNumber('id')->name('cc-examination-drive.approve');
    Route::put('cc-examination-drive/{id}/draft', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'ccDraft'])
        ->whereNumber('id')->name('cc-examination-drive.draft');
    Route::put('cc-examination-drive/{id}/reject', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'ccReject'])
        ->whereNumber('id')->name('cc-examination-drive.reject');
    Route::get('faculty-examination-drive/{id}/setup/export/{format}', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'facultySetupExport'])
        ->whereNumber('id')->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('faculty-examination-drive.setup.export');
    // Gyan (Moodle) marks for a component evaluated through Gyan (faculty setup page, Gyan panel).
    // Access is checked per component in GyanMarksService::context(); fetch / apply are throttled.
    Route::prefix('faculty-examination-drive/{drive}/gyan/{subject}/{component}')
        ->whereNumber(['drive', 'subject', 'component'])->name('gyan.')->group(function () {
            Route::get('config', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'config'])->name('config');
            Route::post('config', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'saveConfig'])->name('config.save');
            Route::get('courses', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'courses'])->name('courses');
            Route::get('activities', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'activities'])->name('activities');
            Route::get('marks', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'marks'])->name('marks');
            Route::post('fetch', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'fetch'])->middleware('throttle:10,1')->name('fetch');
            Route::post('apply', [\App\Http\Controllers\Admin\COE\GyanMarksController::class, 'apply'])->middleware('throttle:10,1')->name('apply');
        });
    Route::get('faculty-examination-drive/{id}/setup', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'facultySetup'])
        ->whereNumber('id')->name('faculty-examination-drive.setup');
    // Add Component from the setup page: saves straight into Component Master for every drive.
    Route::post('faculty-examination-drive/{id}/components', [\App\Http\Controllers\Admin\COE\ExaminationDriveController::class, 'addComponent'])
        ->whereNumber('id')->middleware('throttle:30,1')->name('faculty-examination-drive.components.store');
    // COE -> Laptop Management
    Route::get('ot-laptop-status', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'index'])
        ->name('ot-laptop-status.index');
    Route::get('ot-laptop-status/participants', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'participants'])
        ->name('ot-laptop-status.participants');
    Route::get('ot-laptop-status/scribers', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'scribers'])
        ->name('ot-laptop-status.scribers');
    Route::get('ot-laptop-status/template', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'importTemplate'])
        ->name('ot-laptop-status.template');
    Route::post('ot-laptop-status', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'store'])
        ->name('ot-laptop-status.store');
    Route::post('ot-laptop-status/import', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'import'])
        ->name('ot-laptop-status.import');
    Route::post('ot-laptop-status/bulk-delete', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'bulkDestroy'])
        ->name('ot-laptop-status.bulk-destroy');
    Route::delete('ot-laptop-status/{response}', [\App\Http\Controllers\Admin\COE\OtLaptopStatusController::class, 'destroy'])
        ->whereNumber('response')->name('ot-laptop-status.destroy');
    // COE -> Laptop Availability Form (the OT's own declaration)
    Route::get('laptop-declaration', [\App\Http\Controllers\Admin\COE\LaptopDeclarationController::class, 'index'])
        ->name('laptop-declaration.index');
    Route::post('laptop-declaration', [\App\Http\Controllers\Admin\COE\LaptopDeclarationController::class, 'store'])
        ->middleware('throttle:10,1')->name('laptop-declaration.store');

    // COE -> Result Management
    Route::middleware('menu.permission:coe_result_compilation')->group(function () {
        Route::get('result-compilation', [\App\Http\Controllers\Admin\COE\ResultCompilationController::class, 'index'])
            ->name('result-compilation.index');
        Route::get('result-compilation/participants', [\App\Http\Controllers\Admin\COE\ResultCompilationController::class, 'participants'])
            ->name('result-compilation.participants');
        Route::post('result-compilation/notify', [\App\Http\Controllers\Admin\COE\ResultCompilationController::class, 'notify'])
            ->middleware('throttle:10,1')->name('result-compilation.notify');
    });
    // Faculty end: enter and approve marks. Which columns and participants each
    // faculty gets is decided per drive mapping in ResultMarksService.
    Route::middleware('menu.permission:coe_faculty_result_entry')->group(function () {
        Route::get('faculty-result-entry', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'index'])
            ->name('faculty-result-entry.index');
        Route::post('faculty-result-entry', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'save'])
            ->name('faculty-result-entry.save');
        Route::get('faculty-result-entry/template', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'template'])
            ->name('faculty-result-entry.template');
        Route::post('faculty-result-entry/import', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'import'])
            ->middleware('throttle:10,1')->name('faculty-result-entry.import');
        // Fetch OMR Marks: the verified OMR scores of the sheet on screen, read on click (2026-12-30).
        Route::get('faculty-result-entry/omr-marks', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'omrMarks'])
            ->middleware('throttle:30,1')->name('faculty-result-entry.omr-marks');
        // Answer Key of an objective paper, when its faculty ticked Evaluating Faculty (2026-12-17).
        Route::get('faculty-result-entry/answer-key/{map}', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'answerKey'])
            ->whereNumber('map')->middleware('throttle:60,1')->name('faculty-result-entry.answer-key');
        // …and its View Question Paper page (2026-12-21): set cards and the key only.
        Route::get('faculty-result-entry/answer-key/{map}/view', [\App\Http\Controllers\Admin\COE\FacultyResultEntryController::class, 'answerKeyPage'])
            ->whereNumber('map')->middleware('throttle:60,1')->name('faculty-result-entry.answer-key.view');
    });
    // COE marks each OT Present / Absent per exam paper; Result Entry reads it (ExamAttendance).
    // '@menu': also the permission its sidebar row carries (staging's row names 'attendance_records').
    Route::middleware('menu.permission:coe_attendance_records,@menu')->group(function () {
        Route::get('attendance-records', [\App\Http\Controllers\Admin\COE\AttendanceRecordController::class, 'index'])
            ->name('attendance-records.index');
        Route::post('attendance-records', [\App\Http\Controllers\Admin\COE\AttendanceRecordController::class, 'save'])
            ->middleware('throttle:30,1')->name('attendance-records.save');
    });
    Route::get('merit-ranking', [\App\Http\Controllers\Admin\COE\MeritRankingController::class, 'index'])
        ->middleware('menu.permission:coe_merit_ranking')->name('merit-ranking.index');
    // Training section's screen; Super Admin always passes menu.permission. '@menu': also the
    // permission its sidebar row carries (a row made in the UI may name another one; COE got 403).
    Route::middleware('menu.permission:coe_marks_moderation,@menu')->group(function () {
        Route::get('marks-moderation', [\App\Http\Controllers\Admin\COE\MarksModerationController::class, 'index'])
            ->name('marks-moderation.index');
        Route::post('marks-moderation', [\App\Http\Controllers\Admin\COE\MarksModerationController::class, 'moderate'])
            ->middleware('throttle:20,1')->name('marks-moderation.moderate');
    });

    // COE -> Document Management
    Route::middleware('menu.permission:coe_signature_master')->group(function () {
        Route::get('signature-master', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'index'])
            ->name('signature-master.index');
        Route::get('signature-master/people', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'people'])
            ->name('signature-master.people');
        Route::post('signature-master', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'store'])
            ->name('signature-master.store');
        Route::patch('signature-master/{signature}/toggle-status', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'toggleStatus'])
            ->whereNumber('signature')->name('signature-master.toggle-status');
        Route::delete('signature-master/{signature}', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'destroy'])
            ->whereNumber('signature')->name('signature-master.destroy');
    });
    // The marksheet prints the signatures, so its screens may fetch the image too.
    Route::get('signature-master/{signature}/file', [\App\Http\Controllers\Admin\COE\SignatureMasterController::class, 'file'])
        // coe_my_marksheet: the OT's own published marksheet (My Marksheet) shows the three signatures.
        ->middleware('menu.permission:coe_signature_master,coe_marksheet_generation,coe_verified_marksheet,coe_my_marksheet')
        ->whereNumber('signature')->name('signature-master.file');
    Route::middleware('menu.permission:coe_marksheet_generation')->group(function () {
        Route::get('marksheet-generation', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'generation'])
            ->name('marksheet-generation.index');
        Route::get('marksheet-generation/verify', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'verify'])
            ->name('marksheet-generation.verify');
        // View & Verify Selected: the ticked OTs in the body (`codes`); in the address a whole course is "Request-URI Too Long".
        Route::post('marksheet-generation/verify', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'verifySelected'])
            ->name('marksheet-generation.verify-selected');
        Route::post('marksheet-generation/publish', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'publish'])
            ->middleware('throttle:20,1')->name('marksheet-generation.publish');
        // Verify Document's Download (CSV / Excel / PDF) and Print: the marksheets on the page (POST sheet + ots[]).
        Route::post('marksheet-generation/verify/export/{format}', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'exportVerify'])
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])->name('marksheet-generation.verify-export');
    });
    Route::get('verified-marksheet', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'verified'])
        ->middleware('menu.permission:coe_verified_marksheet')->name('verified-marksheet.index');
    // {sheet}: the examination drive id, or c<course pk> for a legacy course-wise marksheet.
    Route::get('marksheet-generation/view/{sheet}/{ot}', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'show'])
        ->middleware('menu.permission:coe_marksheet_generation,coe_verified_marksheet')->name('marksheet.show');
    // View Marksheet → Download: the marksheet as a PDF in its own LBSNAA layout (MarksheetDocument).
    Route::get('marksheet-generation/view/{sheet}/{ot}/pdf', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'download'])
        ->where('sheet', 'c?\d+')->whereNumber('ot')
        ->middleware('menu.permission:coe_marksheet_generation,coe_verified_marksheet')->name('marksheet.download');
    // Re-exam marksheets (Pass / Fail only), the Re-exam tab of the two pages above: ReexamMarksheetController.
    Route::get('marksheet-generation/reexam', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'generation'])
        ->middleware('menu.permission:coe_marksheet_generation')->name('reexam-marksheet.index');
    Route::post('marksheet-generation/reexam/publish', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'publish'])
        ->middleware(['menu.permission:coe_marksheet_generation', 'throttle:20,1'])->name('reexam-marksheet.publish');
    Route::get('verified-marksheet/reexam', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'verified'])
        ->middleware('menu.permission:coe_verified_marksheet')->name('reexam-marksheet.verified');
    Route::get('marksheet-generation/reexam/view/{reexam}/{ot}', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'show'])
        ->whereNumber(['reexam', 'ot'])
        ->middleware('menu.permission:coe_marksheet_generation,coe_verified_marksheet')->name('reexam-marksheet.show');
    // CSV / Excel / PDF in the Sargam master format (POST: the page sends the rows it shows, `keys`).
    Route::post('marksheet-generation/export/{format}', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'exportGeneration'])
        ->whereIn('format', ['csv', 'excel', 'pdf'])
        ->middleware('menu.permission:coe_marksheet_generation')->name('marksheet-generation.export');
    Route::post('verified-marksheet/export/{format}', [\App\Http\Controllers\Admin\COE\MarksheetController::class, 'exportVerified'])
        ->whereIn('format', ['csv', 'excel', 'pdf'])
        ->middleware('menu.permission:coe_verified_marksheet')->name('verified-marksheet.export');
    Route::post('marksheet-generation/reexam/export/{format}', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'exportGeneration'])
        ->whereIn('format', ['csv', 'excel', 'pdf'])
        ->middleware('menu.permission:coe_marksheet_generation')->name('reexam-marksheet.export');
    Route::post('verified-marksheet/reexam/export/{format}', [\App\Http\Controllers\Admin\COE\ReexamMarksheetController::class, 'exportVerified'])
        ->whereIn('format', ['csv', 'excel', 'pdf'])
        ->middleware('menu.permission:coe_verified_marksheet')->name('reexam-marksheet.verified-export');

    // COE -> Reports (design pages, Figma "COE Reports"; one permission for the group)
    Route::middleware('menu.permission:coe_reports')->group(function () {
        Route::get('reports', [\App\Http\Controllers\Admin\COE\CoeReportController::class, 'index'])
            ->name('reports.index');
        // Live reports, before the design pages of reports/{report}.
        Route::get('reports/director-assessment', [\App\Http\Controllers\Admin\COE\DirectorAssessmentReportController::class, 'index'])
            ->name('reports.director-assessment');
        Route::get('reports/director-assessment/export/{format}', [\App\Http\Controllers\Admin\COE\DirectorAssessmentReportController::class, 'export'])
            ->whereIn('format', ['pdf', 'excel'])->name('reports.director-assessment.export');
        Route::get('reports/reexam-tabulation', [\App\Http\Controllers\Admin\COE\ReexamTabulationReportController::class, 'index'])
            ->name('reports.reexam-tabulation');
        Route::get('reports/reexam-tabulation/export/{format}', [\App\Http\Controllers\Admin\COE\ReexamTabulationReportController::class, 'export'])
            ->whereIn('format', ['pdf', 'excel'])->name('reports.reexam-tabulation.export');
        Route::get('reports/{report}', [\App\Http\Controllers\Admin\COE\CoeReportController::class, 'show'])
            ->whereIn('report', array_keys(\App\Http\Controllers\Admin\COE\CoeReportController::REPORTS))
            ->name('reports.show');
        Route::get('reports/{report}/export/{format}', [\App\Http\Controllers\Admin\COE\CoeReportController::class, 'export'])
            ->whereIn('report', \App\Http\Controllers\Admin\COE\CoeReportController::LIVE)->whereIn('format', ['pdf', 'excel'])
            ->middleware('throttle:20,1')->name('reports.export');
    });

    // COE -> Duty Pay (Figma "COE Duty Pay"; its own sidebar section and permission)
    Route::middleware('menu.permission:coe_duty_pay')->prefix('duty-pay')->name('duty-pay.')
        ->controller(\App\Http\Controllers\Admin\COE\CoeDutyPayController::class)->group(function () {
            Route::get('settings', 'settings')->name('settings');
            Route::post('settings/rates', 'storeRate')->middleware('throttle:30,1')->name('rates.store');
            Route::post('settings/rates/{rate}/deactivate', 'deactivateRate')->whereNumber('rate')->middleware('throttle:30,1')->name('rates.deactivate');
            Route::post('settings/rates/{rate}/activate', 'activateRate')->whereNumber('rate')->middleware('throttle:30,1')->name('rates.activate');
            Route::post('settings/rules', 'saveRules')->middleware('throttle:30,1')->name('rules.save');
            Route::get('invigilation-duty', 'invigilationDuty')->name('invigilation-duty');
            Route::post('invigilation-duty/payment-status', 'paymentStatus')->middleware('throttle:30,1')->name('payment-status');
            Route::get('honorarium', 'honorarium')->name('honorarium');
            Route::get('{page}/export/{format}', 'export')->whereIn('page', ['invigilation-duty', 'honorarium'])
                ->whereIn('format', ['excel', 'pdf'])->name('export');
        });

    // COE -> Medal & Prize Management (design pages, Figma "Award Drives …" / "Section Nominations …")
    Route::middleware('menu.permission:coe_medal_prize')->group(function () {
        Route::get('medal-prize/award-drives', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'drives'])
            ->name('medal-prize.drives');
        Route::get('medal-prize/award-drives/review', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'review'])
            ->name('medal-prize.review');
        Route::get('medal-prize/prize-winners', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'winners'])
            ->name('medal-prize.winners');
        Route::get('medal-prize/award-master', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'awardMaster'])
            ->name('medal-prize.award-master');
    });
    Route::middleware('menu.permission:coe_section_nominations,coe_medal_prize')->group(function () {
        Route::get('medal-prize/nominations', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'nominations'])
            ->name('medal-prize.nominations');
        Route::get('medal-prize/published-lists', [\App\Http\Controllers\Admin\COE\MedalPrizeController::class, 'published'])
            ->name('medal-prize.published');
    });
});
