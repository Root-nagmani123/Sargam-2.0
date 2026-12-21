<?php

use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\ClubSociety\OtNominationController;
use App\Http\Controllers\ClubSociety\OtOfficeBearerController;
use App\Http\Controllers\Admin\Master\CasteCategoryMasterController;
use App\Http\Controllers\Admin\Master\ClubSocietyMasterController;
use App\Http\Controllers\Admin\Master\ClubSocietyProgrammeMappingController;
use App\Http\Controllers\Admin\Master\ClubSocietyRoleMasterController;
use App\Http\Controllers\Admin\Master\ClubSocietyRoleProgrammeMappingController;
use App\Http\Controllers\Admin\Master\ClassSessionMasterController;
use App\Http\Controllers\Admin\Master\CourseGroupTypeController;
use App\Http\Controllers\Admin\Master\DepartmentMasterController;
use App\Http\Controllers\Admin\Master\DesignationMasterController;
use App\Http\Controllers\Admin\Master\EmployeeGroupMasterController;
use App\Http\Controllers\Admin\Master\EmployeeTypeMasterController;
use App\Http\Controllers\Admin\Master\ElectionDriveController;
use App\Http\Controllers\Admin\Master\ElectionRulesController;
use App\Http\Controllers\Admin\Master\ExemptionCategoryController;
use App\Http\Controllers\Admin\Master\FacultyExpertiseMasterController;
use App\Http\Controllers\Admin\Master\FacultyTypeMasterController;
use App\Http\Controllers\Admin\Master\HostelBuildingMasterController;
use App\Http\Controllers\Admin\Master\HouseNominationController;
use App\Http\Controllers\Admin\Master\HostelFloorMasterController;
use App\Http\Controllers\Admin\Master\HostelRoomMasterController;
use App\Http\Controllers\Admin\Master\MDODutyTypeController;
use App\Http\Controllers\Admin\Master\MedicalCaseMasterController;
use App\Http\Controllers\Admin\Master\MemoConclusionMasterController;
use App\Http\Controllers\Admin\Master\MemoTypeMasterController;
use App\Http\Controllers\Admin\Master\AppointmentOrderController;
use App\Http\Controllers\Admin\Master\NominationDrawController;
use App\Http\Controllers\Admin\Master\NominationDriveController;
use App\Http\Controllers\Admin\Master\OfficeBearerChangeController;
use App\Http\Controllers\Admin\Master\OfficeBearerController;
use App\Http\Middleware\EnsureClubSocietySuperAdmin;
use App\Http\Middleware\EnsureMenuPermission;
use Illuminate\Support\Facades\Route;

Route::prefix('master')->name('master.')->middleware('auth')->group(function () {

    // country route
    Route::prefix('country')->name('country.')->controller(LocationController::class)->group(function () {
        Route::get('/', 'countryIndex')->name('index');
        Route::get('/create', 'countryCreate')->name('create');
        Route::post('/store', 'countryStore')->name('store');
        Route::get('/edit/{id}', 'countryEdit')->name('edit');
        Route::PUT('/update/{id}', 'countryUpdate')->name('update');
        Route::delete('/delete/{id}', 'countryDelete')->name('delete');
        Route::post('/get-states-by-country', 'getStatesByCountry')->name('get.state.by.country');
        Route::post('/get-districts-by-state', 'getDistrictsByState')->name('get.district.by.state');
        Route::post('/get-cities-by-district', 'getCitiesByDistrict')->name('get.city.by.district');
    });

    // state
    Route::prefix('state')->name('state.')->controller(LocationController::class)->group(function () {
        Route::get('/', 'stateIndex')->name('index');
        Route::get('/create', 'stateCreate')->name('create');
        Route::post('/store', 'stateStore')->name('store');
        Route::get('/edit/{id}', 'stateEdit')->name('edit');
        Route::post('/update/{id}', 'stateUpdate')->name('update');
        Route::delete('/delete/{id}', 'stateDelete')->name('delete');
    });

    // district route
    Route::prefix('district')->name('district.')->controller(LocationController::class)->group(function () {

        Route::get('/', 'districtIndex')->name('index');
        Route::get('/create', 'districtCreate')->name('create');
        Route::post('/store', 'districtStore')->name('store');
        Route::get('/edit/{id}', 'districtEdit')->name('edit');
        Route::post('/update/{id}', 'districtUpdate')->name('update');
        Route::delete('/delete/{id}', 'districtDelete')->name('delete');
    });

    // city route
    Route::prefix('city')->name('city.')->controller(LocationController::class)->group(function () {
        // Route::get('/', function() {

        Route::get('/', 'cityIndex')->name('index');
        Route::get('/create', 'cityCreate')->name('create');
        Route::post('/store', 'cityStore')->name('store');
        Route::get('/edit/{id}', 'cityEdit')->name('edit');
        Route::post('/update/{id}', 'cityUpdate')->name('update');
        Route::delete('/delete/{id}', 'cityDelete')->name('delete');
        Route::post('/get-states', 'getStates')->name('getStates');
        Route::post('/get-districts', 'getDistricts')->name('getDistricts');
    });

    // Faulty Expertise Master Routes
    Route::prefix('faculty-expertise')->name('faculty.expertise.')->controller(FacultyExpertiseMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        // One action, four formats (csv | excel | pdf | print) - see ExportsMasterGrid.
        Route::get('/export/{format?}', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Class Session Master Routes
    Route::prefix('class-session')->name('class.session.')->controller(ClassSessionMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    // Course Group Type Master Routes
    Route::prefix('course-group-type')->name('course.group.type.')->controller(CourseGroupTypeController::class)
        ->group(function () {

            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/store', 'store')->name('store');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::delete('/delete/{id}', 'delete')->name('delete');

            // Ajax & Datatable
            Route::get('/grouptypeview', 'grouptypeview')->name('grouptypeview');
            Route::post('/updatestatus', 'updateStatus')->name('updatestatus');
        });

    // Duty types drive the MDO / Escort exemption rules: only Super Admin or the
    // holders of the screen's permission may open or change them.
    Route::prefix('mdo')->name('mdo_duty_type.')->middleware(EnsureMenuPermission::class.':duty_type')->controller(MDODutyTypeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/delete', 'delete')->name('delete');
        Route::post('/changeStatus', 'changeStatus')->name('status');
    });

    // Faculty Type Master Routes
    Route::prefix('faculty-type-master')->name('faculty.type.master.')->controller(FacultyTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        // One action, four formats (csv | excel | pdf | print) - see ExportsMasterGrid.
        Route::get('/export/{format?}', 'export')->name('export');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

    Route::prefix('exemption-category-master')->name('exemption.category.master.')->controller(ExemptionCategoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::post('/updatedata', 'updatedata')->name('updatedata');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        Route::get('/getcategory', 'getcategory')->name('getcategory');

    });

    Route::prefix('exemption-medical-speciality-master')->name('exemption.medical.speciality.')->controller(ExemptionCategoryController::class)->group(function () {
        Route::get('/', 'medicalSpecialityIndex')->name('index');
        Route::get('/create', 'medicalSpecialityCreate')->name('create');
        Route::post('/store', 'medicalSpecialityStore')->name('store');
        Route::get('/edit/{id}', 'medicalSpecialityEdit')->name('edit');
        Route::delete('/delete/{id}', 'medicalSpecialityDelete')->name('delete');
        Route::get('/exemption_med_spec_mst', 'exemption_med_spec_mst')->name('exemption_med_spec_mst');
        Route::post('/MedSpecExupdate', 'MedSpecExupdate')->name('MedSpecExupdate');
    });
    Route::prefix('memo-type-master')->name('memo.type.master.')->controller(MemoTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('memo-conclusion-master')->name('memo.conclusion.master.')->controller(MemoConclusionMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'destroy')->name('delete');
    });

    // Department Master
    Route::prefix('department-master')->name('department.master.')->controller(DepartmentMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        // Grid exports: one query, one column list, four formats.
        Route::get('/export/{format}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
    });

    // Designation Master
    Route::prefix('designation')->name('designation.')->controller(DesignationMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        // Grid exports: one query, one column list, four formats.
        Route::get('/export/{format}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
    });

    // Caste Category
    Route::prefix('caste-category')->name('caste.category.')->controller(CasteCategoryMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
        // Grid exports: one query, one column list, four formats.
        Route::get('/export/{format}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
    });

    // Employee Type Master
    Route::prefix('employee-type')->name('employee.type.')->controller(EmployeeTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        // Grid exports: one query, one column list, four formats.
        Route::get('/export/{format}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
    });

    // Employee Group Master
    Route::prefix('employee-group')->name('employee.group.')->controller(EmployeeGroupMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        // Grid exports: one query, one column list, four formats.
        Route::get('/export/{format}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
    });

    Route::prefix('exemption-medical-speciality-master')->name('exemption.medical.speciality.')->controller(ExemptionCategoryController::class)->group(function () {
        Route::get('/', 'medicalSpecialityIndex')->name('index');
        Route::get('/create', 'medicalSpecialityCreate')->name('create');
        Route::post('/store', 'medicalSpecialityStore')->name('store');
        Route::get('/edit/{id}', 'medicalSpecialityEdit')->name('edit');
        Route::delete('/delete/{id}', 'medicalSpecialityDelete')->name('delete');
    });
    Route::prefix('memo-type-master')->name('memo.type.master.')->controller(MemoTypeMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });
    Route::prefix('memo-conclusion-master')->name('memo.conclusion.master.')->controller(MemoConclusionMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'destroy')->name('delete');
    });

    // Club / Society screens: `auth` alone also admits OT trainees, so every group below
    // is gated on the permission its own sidebar menu migration creates (PR #340 F-001).

    // Club / Society Master (Communications -> Club/ Society -> Define Club/ Society)
    Route::prefix('club-society')->name('club.society.')->middleware(EnsureMenuPermission::class.':define_club_society')->controller(ClubSocietyMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/store', 'store')->name('store');
        Route::get('/export/{format?}', 'export')->name('export')->where('format', 'csv|excel|pdf');
        Route::get('/print', 'print')->name('print');
        Route::post('/status/{id}', 'status')->name('status');
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
    });

    // Club / Society Role Master (Communications -> Club/ Society -> Define Club/ Society Role)
    Route::prefix('club-society-role')->name('club.society.role.')->middleware(EnsureMenuPermission::class.':define_club_society_role')->controller(ClubSocietyRoleMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/store', 'store')->name('store');
        Route::get('/export/{format?}', 'export')->name('export')->where('format', 'csv|excel|pdf');
        Route::get('/print', 'print')->name('print');
        Route::post('/status/{id}', 'status')->name('status');
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
    });

    // Club / Society Programme Mapping (Communications -> Club/ Society)
    Route::prefix('club-society-programme-mapping')->name('club.society.programme.mapping.')
        ->middleware(EnsureMenuPermission::class.':club_society_programme_mapping')
        ->controller(ClubSocietyProgrammeMappingController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/store', 'store')->name('store');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::get('/export', 'export')->name('export');
            Route::get('/print', 'print')->name('print');
            Route::delete('/destroy/{id}', 'destroy')->name('destroy');
        });

    // Club / Society Role Programme Mapping (Communications -> Club/ Society)
    Route::prefix('club-society-role-programme-mapping')->name('club.society.role.programme.mapping.')
        ->middleware(EnsureMenuPermission::class.':club_society_role_programme_mapping')
        ->controller(ClubSocietyRoleProgrammeMappingController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/store', 'store')->name('store');
            Route::get('/show/{id}', 'show')->name('show');
            Route::get('/clubs/{course}', 'clubsForCourse')->name('clubs');
            Route::get('/export', 'export')->name('export');
            Route::get('/print', 'print')->name('print');
            Route::delete('/destroy/{id}', 'destroy')->name('destroy');
        });

    // Nomination Drive (Communications -> Club/ Society)
    Route::prefix('nomination-drive')->name('nomination.drive.')
        ->middleware(EnsureMenuPermission::class.':create_nomination_drive')
        ->controller(NominationDriveController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/store', 'store')->name('store');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::get('/course-setup/{course}', 'courseSetup')->name('course.setup');
            Route::post('/toggle/{id}', 'toggleStatus')->name('toggle');
            Route::get('/export', 'export')->name('export');
            Route::get('/print', 'print')->name('print');
            Route::delete('/destroy/{id}', 'destroy')->name('destroy');

            // One drive's nominee list
            Route::get('/view/{id}', 'show')->name('show');
            Route::get('/view/{id}/export', 'exportNominees')->name('nominees.export');
            Route::get('/view/{id}/print', 'printNominees')->name('nominees.print');
            Route::get('/view/{id}/nominators', 'nominators')->name('nominators');
            Route::post('/nomination/{id}/withdraw', 'withdrawNomination')->name('nomination.withdraw');
        });

    // Election Drive (Communications -> Club/ Society)
    Route::prefix('election-drive')->name('election.drive.')
        ->middleware(EnsureMenuPermission::class.':create_election_drive')
        ->controller(ElectionDriveController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/store', 'store')->name('store');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::get('/societies/{id}', 'societiesForNominationDrive')->name('societies');
            Route::post('/publish/{id}', 'publish')->name('publish');
            Route::get('/export', 'export')->name('export');
            Route::get('/print', 'print')->name('print');
            Route::delete('/destroy/{id}', 'destroy')->name('destroy');

            // One drive's nominations and its result
            Route::get('/nominations/{id}', 'showNominations')->name('nominations');
            Route::get('/nominations/{id}/export', 'exportNominations')->name('nominations.export');
            Route::get('/nominations/{id}/print', 'printNominations')->name('nominations.print');
            Route::get('/result/{id}', 'showResult')->name('result');
            Route::get('/result/{id}/export/{format}', 'exportResult')->name('result.export');
            Route::post('/result/{id}/draw-tie', 'drawTie')->name('result.draw.tie');
        });

    // Election Rules (Communications -> Club/ Society; Club/ Society Election, Phase 0).
    // Holders of `election_rules` may open it read-only; every write is Super Admin
    // only and a refusal is logged (BRD BR-01).
    Route::prefix('election-rules')->name('election.rules.')
        ->middleware(EnsureMenuPermission::class.':election_rules')
        ->controller(ElectionRulesController::class)->group(function () {
            Route::get('/', 'index')->name('index');

            Route::middleware(EnsureClubSocietySuperAdmin::class)->group(function () {
                Route::get('/employees', 'employees')->name('employees');
                Route::post('/{course}/setup', 'setup')->name('setup');
                Route::post('/{course}/copy', 'copy')->name('copy');
                Route::post('/{course}/save', 'save')->name('save');
                Route::post('/{course}/staff', 'saveStaff')->name('staff');
            });
        });

    // House Nominations (Communications -> Club/ Society; Club/ Society Election, Phase 1).
    // Holders of `house_nominations` may view; adding a DN/ADN nomination is Super Admin only.
    Route::prefix('house-nominations')->name('house.nominations.')
        ->middleware(EnsureMenuPermission::class.':house_nominations')
        ->controller(HouseNominationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{course}/export/{format}', 'export')->name('export');
            Route::post('/{course}/dn-adn', 'storeStaffNomination')
                ->middleware(EnsureClubSocietySuperAdmin::class)
                ->name('dn_adn.store');
        });

    // Nomination Randomisation (Club/ Society Election, Phase 2): Stage 1, two-post choices,
    // open seats and the Chief Steward draw. Holders of `nomination_randomisation` may view;
    // every write is Super Admin only.
    Route::prefix('nomination-randomisation')->name('election.draw.')
        ->middleware(EnsureMenuPermission::class.':nomination_randomisation')
        ->controller(NominationDrawController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/employees', 'employees')->name('employees');
            Route::get('/export/{format}', 'drivesExport')->name('drives.export');
            Route::get('/{course}/result/{format}', 'resultExport')->name('result.export');
            Route::middleware(EnsureClubSocietySuperAdmin::class)->group(function () {
                Route::post('/{course}/{house}/stage1', 'runStage1')->name('stage1');
                Route::post('/runs/{run}/two-post', 'confirmChoice')->name('two_post');
                Route::post('/choices/{choice}/fill', 'fillOpenSeat')->name('open_seat');
                Route::post('/choices/{choice}/pass', 'passOpenSeat')->name('open_seat.pass');
                Route::post('/{course}/{house}/chief', 'runChief')->name('chief');
                Route::post('/{course}/bodies/{body}/stage2', 'runStage2')->name('stage2');
                // House meeting schedule: save the draft, publish it, cancel a House's published meeting
                Route::post('/{course}/schedule', 'saveSchedule')->name('schedule.save');
                Route::post('/{course}/schedule/publish', 'publishSchedule')->name('schedule.publish');
                Route::post('/{course}/schedule/{house}/cancel', 'cancelSchedule')->name('schedule.cancel');
            });
        });

    // Reports (BRD Addendum v1.1 Feature H): Nomination Summary and its drill-down lists,
    // Super Admin only (addendum §2). Read-only.
    Route::prefix('club-society-reports')->name('club.society.reports.')
        ->middleware([EnsureMenuPermission::class.':club_society_reports', EnsureClubSocietySuperAdmin::class])
        ->controller(\App\Http\Controllers\Admin\Master\ClubSocietyReportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nominations', 'nominations')->name('nominations');
            Route::get('/export/{format}', 'export')->name('export');
            // BRD v1.2 Feature M: Activity Participation (RP3) and one OT's activities (RP4)
            Route::get('/activity-participation', 'activity')->name('activity');
            Route::get('/activity-participation/export/{format}', 'activityExport')->name('activity.export');
            Route::get('/activity-participation/ot/{student}', 'activityOt')->name('activity.ot');
        });

    // Society Activities (BRD Addendum v1.1 E-20 to E-22): every published activity of a
    // course with its goal, set-up and participants, and Hide from Explore. Super Admin only.
    Route::prefix('society-activities')->name('society.activities.')
        ->middleware([EnsureMenuPermission::class.':society_activities', EnsureClubSocietySuperAdmin::class])
        ->controller(\App\Http\Controllers\Admin\Master\SocietyActivityController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/upload-format', 'uploadFormat')->name('upload_format');
            Route::get('/{activity}', 'show')->name('show');
            Route::get('/{activity}/participants', 'participants')->name('participants');
            Route::post('/{activity}/visibility', 'visibility')->name('visibility');
            // I-02: edits after the creator's window
            Route::get('/{activity}/edit', 'edit')->name('edit');
            Route::put('/{activity}', 'update')->name('update');
            Route::get('/{activity}/students', 'students')->name('students');
            Route::post('/{activity}/upload', 'upload')->name('upload');
        });

    // Appointment order (Phase 3): preview and PDF for holders of `nomination_randomisation`;
    // saving the draft and publishing are Super Admin only.
    Route::prefix('nomination-randomisation/{course}/order')->name('election.draw.order.')
        ->middleware(EnsureMenuPermission::class.':nomination_randomisation')
        ->controller(AppointmentOrderController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/pdf', 'pdf')->name('pdf');
            Route::middleware(EnsureClubSocietySuperAdmin::class)->group(function () {
                Route::post('/', 'save')->name('save');
                Route::post('/publish', 'publish')->name('publish');
            });
        });

    // Officer Bearers (Communications -> Club/ Society) — read-only listing
    Route::prefix('officer-bearers')->name('office.bearer.')
        ->middleware(EnsureMenuPermission::class.':officer_bearers')
        ->controller(OfficeBearerController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/print', 'print')->name('print');
        });

    // Office Bearers of a course with a published order (Club/ Society Election, Phase 4;
    // BRD Feature B): list and Change History for holders of `officer_bearers`; editing
    // and the revised order are Super Admin only. History has no edit or delete route (B-23).
    Route::prefix('officer-bearers')->name('office.bearer.')
        ->middleware(EnsureMenuPermission::class.':officer_bearers')
        ->controller(OfficeBearerChangeController::class)->group(function () {
            Route::get('/course/{course}', 'course')->name('course');
            Route::get('/course/{course}/history/{format}', 'historyExport')->name('history.export');
            Route::get('/course/{course}/list/{format}', 'listExport')->name('list.export');
            Route::get('/course/{course}/orders/{order}/pdf', 'orderPdf')->name('order.pdf');
            Route::middleware(EnsureClubSocietySuperAdmin::class)->group(function () {
                Route::get('/assignments/{assignment}/edit', 'edit')->name('edit');
                Route::post('/assignments/{assignment}', 'update')->name('update');
                Route::post('/course/{course}/revised-order', 'publishRevised')->name('revised');
                // Phase 5 (Feature C): Copy to Next Course; nothing is written before the POST.
                Route::get('/course/{course}/copy', 'copyReview')->name('copy.review');
                Route::post('/course/{course}/copy', 'copy')->name('copy');
            });
        });

    // Hostel Building Master
    Route::prefix('hostel-building-master')->name('hostel.building.')->controller(HostelBuildingMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        // Grid exports: one query, one column list, four formats (ExportsMasterGrid).
        // {format} optional so the old /export link still downloads (.xlsx).
        Route::get('/export/{format?}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
        // Route::get('/get-building', 'getBuilding')->name('get.building');
    });

    // Hostel Floor Master
    Route::prefix('hostel-floor-master')->name('hostel.floor.')->controller(HostelFloorMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        // Grid exports: one query, one column list, four formats (ExportsMasterGrid).
        // {format} optional so the old /export link still downloads (.xlsx).
        Route::get('/export/{format?}', 'export')->name('export')
            ->whereIn('format', ['csv', 'excel', 'pdf', 'print']);
        Route::delete('/destroy/{id}', 'destroy')->name('destroy');
    });

    // Hostel Room Master
    Route::prefix('hostel-room-master')->name('hostel.room.')->controller(HostelRoomMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
    });

    // Medical Case Master
    Route::prefix('medical-case-master')->name('medical.case.master.')->controller(MedicalCaseMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/datatable', 'datatable')->name('datatable');
        Route::post('/store', 'store')->name('store');
        Route::get('/edit/{id}', 'edit')->name('edit');
        Route::delete('/delete/{id}', 'delete')->name('delete');
    });

});

// OT panel -> Club/ Society -> Nominations (Club/ Society Election, Phase 1; BRD Feature D).
// Gated on the OT menu permission; the controller also refuses anyone who is not an
// OT login, and takes the OT from the session, never from the request (BR-D3).
Route::prefix('club-society/nominations')->name('club.society.nominations.')
    ->middleware(['auth', EnsureMenuPermission::class.':ot_club_society_nominations'])
    ->controller(OtNominationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/candidates', 'candidates')->name('candidates');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/self', 'nominateSelf')->name('self');
            Route::post('/request', 'sendRequest')->name('request');
            Route::post('/requests/{requestPk}/accept', 'accept')->name('accept')->whereNumber('requestPk');
            Route::post('/requests/{requestPk}/decline', 'decline')->name('decline')->whereNumber('requestPk');
            Route::post('/requests/{requestPk}/withdraw', 'withdrawRequest')->name('request.withdraw')->whereNumber('requestPk');
            Route::post('/{nominationPk}/withdraw', 'withdrawNomination')->name('withdraw')->whereNumber('nominationPk');
        });
    });

// OT panel -> Club/ Society -> Other Nominations (BRD v1.2 Feature K): the OT's own House's
// submitted nominations, read-only.
Route::prefix('club-society/other-nominations')->name('club.society.other_nominations.')
    ->middleware(['auth', EnsureMenuPermission::class.':ot_club_society_other_nominations'])
    ->controller(OtNominationController::class)->group(function () {
        Route::get('/', 'others')->name('index');
    });

// OT panel -> Club/ Society -> Office Bearers (BRD §3: OTs see the list read-only; BRD v1.2
// L-05: no download or print of the list for OTs). The controller takes the OT from the
// session and shows only the courses the OT belongs to.
Route::prefix('club-society/office-bearers')->name('club.society.office.bearers.')
    ->middleware(['auth', EnsureMenuPermission::class.':ot_club_society_office_bearers'])
    ->controller(OtOfficeBearerController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{course}/print', 'print')->name('print');
        Route::get('/{course}/download/{format}', 'download')->name('download');
        Route::get('/{course}/orders/{order}/pdf', 'orderPdf')->name('order.pdf');
    });

// OT panel -> Club/ Society -> Explore Activities (every OT) and My Society Activities
// (society office bearers now, BR-E0), BRD Addendum v1.1 Feature E. The controller takes
// the OT from the session and checks the appointment on every request.
Route::prefix('club-society/activities')->name('club.society.activities.')
    ->middleware(['auth', EnsureMenuPermission::class.':ot_club_society_activities'])
    ->controller(\App\Http\Controllers\ClubSociety\OtSocietyActivityController::class)->group(function () {
        Route::get('/', 'explore')->name('index');
        Route::get('/{activity}', 'show')->name('show');
        // Feature F: Join, Request to Join, Cancel, Leave
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/{activity}/join', 'join')->name('join');
            Route::post('/{activity}/leave', 'leave')->name('leave');
            Route::post('/requests/{joinRequest}/cancel', 'cancelRequest')->name('request.cancel');
        });
    });

Route::prefix('club-society/my-activities')->name('club.society.my_activities.')
    ->middleware(['auth', EnsureMenuPermission::class.':ot_club_society_my_activities'])
    ->controller(\App\Http\Controllers\ClubSociety\OtSocietyActivityController::class)->group(function () {
        Route::get('/', 'mine')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/students', 'students')->name('students')->middleware('throttle:60,1');
        Route::get('/upload-format', 'uploadFormat')->name('upload_format');
        Route::get('/{activity}', 'view')->name('show');
        Route::get('/{activity}/edit', 'edit')->name('edit');
        Route::get('/{activity}/requests', 'requests')->name('requests');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/upload', 'upload')->name('upload');
            Route::put('/{activity}', 'update')->name('update');
            // Feature F: the creator's Join Requests
            Route::post('/{activity}/requests/approve-all', 'approveAll')->name('requests.approve_all');
            Route::post('/{activity}/requests/{joinRequest}/approve', 'approve')->name('requests.approve');
            Route::post('/{activity}/requests/{joinRequest}/decline', 'decline')->name('requests.decline');
            Route::post('/{activity}/auto-approve', 'autoApprove')->name('auto_approve');
        });
    });
