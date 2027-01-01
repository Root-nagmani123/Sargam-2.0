<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\Registration\FormController;
use App\Http\Controllers\Admin\Registration\ColumnController;
use App\Http\Controllers\Admin\Registration\FormEditController;
use App\Http\Controllers\Admin\Registration\FcExemptionMasterController;
use Mews\Captcha\Captcha;
use App\Http\Controllers\Admin\Registration\RegistrationImportController;
use App\Http\Controllers\Admin\Registration\FcRegistrationMasterController;
use App\Http\Controllers\Admin\Registration\FrontPageController;
use App\Http\Controllers\Admin\Registration\FcJoiningDocumentController;
use App\Http\Controllers\Admin\Registration\StudentImportController;
use App\Http\Controllers\Admin\Registration\StudentMasterSyncController;
use App\Http\Controllers\Admin\Registration\EnrollementController;
use App\Http\Controllers\Admin\PeerEvaluationController;
use App\Http\Controllers\Admin\PeerEventController;
use App\Http\Controllers\Admin\PeerReflectionFieldController;
use App\Http\Controllers\Admin\PeerEvaluationReportController;
use App\Http\Controllers\Admin\PeerNotSubmittedController;
use App\Http\Controllers\Admin\PeerEvaluationColumnController;
use App\Http\Middleware\EnsureMenuPermission;



//Registration

Route::middleware(['auth'])->prefix('/registration')->group(function () {
    Route::get('/forms', [FormController::class, 'index'])->name('forms.index');
    Route::get('/forms/create', [FormController::class, 'create'])->name('forms.create');
    Route::post('/forms', [FormController::class, 'store'])->name('forms.store');
    Route::get('/forms/{id}/edit', [FormController::class, 'edit'])->name('forms.edit');
    Route::put('/forms/{id}', [FormController::class, 'update'])->name('forms.update');
    Route::post('/forms/{id}/toggle-visible', [FormController::class, 'toggleVisible'])->name('forms.toggleVisible');
    // template route
    Route::get('/forms/template-create', [FormController::class, 'template_create'])->name('forms.template.create');
    // template store
    Route::post('/forms/template-store', [FormController::class, 'template_store'])->name('forms.template.store');


    // Show the form
    Route::get('/forms/new/{formid}', [FormController::class, 'createform'])->name('forms.createnew');

    // Save the form And show fc form
    Route::post('/forms/save/{formid}', [FormController::class, 'saveform'])->name('forms.save');

    Route::get('/forms/{formId}', [FormController::class, 'show'])->name('forms.show');
    // Route::get('/forms/show/{formId?}', [FormController::class, 'show'])->name('forms.show');

    Route::post('/forms/{formId}/submit', [FormController::class, 'submit'])->name('forms.submit');

    // Route::get('/forms/{id}/courselist', [FormController::class, 'courseList'])->name('forms.courseList');
    Route::get('/forms/{id}/pending', [FormController::class, 'pending'])->name('forms.pending');
    Route::post('/forms/{id}/moveup', [FormController::class, 'moveUp'])->name('forms.moveup');
    Route::post('/forms/{id}/movedown', [FormController::class, 'moveDown'])->name('forms.movedown');

    Route::get('/forms/{form}/courselist', [FormController::class, 'courseList'])->name('forms.courseList');
    Route::get('/forms/{form}/pending', [FormController::class, 'pending'])->name('forms.pending');

    Route::get('/forms/{formid}/user/{uid}/display', [FormController::class, 'display'])->name('forms.display');
    Route::get('/forms/{formid}/user/{uid}/download', [FormController::class, 'downloadPdf'])->name('forms.downloadpdf');

    //Add dynamic column to table
    Route::get('/add-column', [ColumnController::class, 'showForm'])->name('admin.column.form');
    Route::post('/add-column', [ColumnController::class, 'addColumn'])->name('admin.column.add');

    //home page
    // Route::get('/home', [FormController::class, 'home'])->name('forms.home');

    //home page user
    // Route::get('/home', [FormController::class, 'homeUser'])->name('forms.home.user');

    //main page
    Route::get('/main_page', [FormController::class, 'main_page'])->name('forms.main_page');
    //export
    Route::get('/forms/export/{formid}', [FormController::class, 'exportfcformList'])->name('forms.export');

    //Fc_form edit function

    Route::get('/forms/{form_id}/fc-form_edit', [FormEditController::class, 'fc_edit'])->name('forms.fc_edit');
    Route::post('/forms/fc-update', [FormEditController::class, 'fc_update'])->name('forms.fc_update');


    //logo registration
    Route::get('/admin/registration-page/create', [FormEditController::class, 'LogoCreate'])->name('registration-page.create');
    Route::post('/admin/registration-page/store', [FormEditController::class, 'LogoUpdate'])->name('registration-page.store');

    //generate pdf 
    Route::get('/forms/{form_id}/pdf/{user_id}', [FormController::class, 'generatePdf'])
        ->name('forms.pdf');

    //Exemption master page
    Route::get('/exemption', [FormController::class, 'exemption'])->name('forms.exemption');

    //Exemption master create

    Route::get('admin/registration/fc-exemption_master', [FcExemptionMasterController::class, 'index'])->name('admin.fc_exemption.index');
    Route::get('admin/registration/fc-exemption_master/create', [FcExemptionMasterController::class, 'create'])->name('admin.fc_exemption.create');
    Route::post('admin/registration/fc-exemption_master/store', [FcExemptionMasterController::class, 'store'])->name('admin.fc_exemption.store');
    Route::get('admin/registration/fc-exemption_master/edit/{id}', [FcExemptionMasterController::class, 'edit'])->name('admin.fc_exemption.edit');
    Route::post('admin/registration/fc-exemption_master/update/{id}', [FcExemptionMasterController::class, 'update'])->name('admin.fc_exemption.update');
    Route::delete('admin/registration/fc-exemption_master/delete/{id}', [FcExemptionMasterController::class, 'destroy'])->name('admin.fc_exemption.destroy');

    // User exemption store
    Route::get('/exemption-create', [FcExemptionMasterController::class, 'exemptioncreate'])->name('exemption.create');
    Route::post('/exemption-store', [FcExemptionMasterController::class, 'exemptionstore'])->name('exemption.store');

    // user exemption listing 
    Route::get('/exemptions_data', [FcExemptionMasterController::class, 'exemption_list'])->name('exemptions.datalist');



    //exemption datalist export
    Route::get('/admin/exemption-data/export', [FcExemptionMasterController::class, 'exemptionexport'])->name('admin.exemption.export');

    // toggle exemption php
    Route::post('/admin/fc_exemption/{id}/toggle-visible', [FcExemptionMasterController::class, 'toggleVisible'])
        ->name('admin.fc_exemption.toggleVisible');

    //captcha route
    Route::get('captcha', [FcExemptionMasterController::class, 'reloadCaptcha'])->name('reload.captcha');
});

Route::prefix('/registration')->group(function () {
    Route::get('/import', [RegistrationImportController::class, 'showForm'])->name('admin.registration.import.form');
    Route::post('/import/preview', [RegistrationImportController::class, 'preview'])->name('admin.registration.preview');
    Route::post('/import/confirm', [RegistrationImportController::class, 'importConfirmed'])->name('admin.registration.import.confirm');
});

//Fc Registration Master list
Route::prefix('/registration')->group(function () {
    Route::get('/fc_masterlist', [RegistrationImportController::class, 'fc_masterindex'])->name('admin.registration.index');
    Route::get('/fc_masteredit/{id}', [RegistrationImportController::class, 'fc_masteredit'])->name('admin.registration.edit');
    Route::put('/fc_masterupdate/{id}', [RegistrationImportController::class, 'fc_masterupdate'])->name('admin.registration.update');
    Route::delete('/fc_masterdelete/{id}', [RegistrationImportController::class, 'fc_masterdestroy'])->name('admin.registration.delete');
});

//fcmaster export

Route::get('admin/registration/export', [RegistrationImportController::class, 'export'])->name('admin.registration.export');

//fc registor form route
Route::get('/fc-register-form', function () {
    return view('fc.register_form');
})->name('fc.register_form')->middleware('auth');


//front page data route
Route::get('/registration/frontpage', [FrontPageController::class, 'index'])->name('admin.frontpage');
Route::post('/registration/frontpage', [FrontPageController::class, 'storeOrUpdate'])->name('admin.frontpage.save');

//foundation page route
Route::get('/registration/foundation-course', [FrontPageController::class, 'foundationIndex'])->name('frontpage.index');

// Auth verify user 
Route::get('/registration/fc-auth', [FrontPageController::class, 'authindex'])->name('verify.authindex');
Route::post('/registration/verify', [FrontPageController::class, 'verify'])->name('registration.verify');
Route::post('/registration/send-otp', [FrontPageController::class, 'sendRegistrationOtp'])
    ->middleware('throttle:6,1')
    ->name('registration.send_otp');

// Show the create credentials form
Route::get('/fc/create-credentials', [FrontPageController::class, 'credential_index'])->name('credential.registration.create');

// Handle form submission
Route::post('/fc/store-credentials', [FrontPageController::class, 'credential_store'])->name('credential.registration.store');

//login verify user route
Route::get('/fc/login', [FrontPageController::class, 'showLoginForm'])->name('fc.login');
Route::post('/fc/login-verify', [FrontPageController::class, 'verifyLogin'])->middleware('throttle:login')->name('fc.login.verify');

//logout (foundation-course staged user)
Route::get('/fc/logout', [FrontPageController::class, 'logout'])->name('fc.logout');

//path choose route
Route::get('/fc/choose-path', [FrontPageController::class, 'choosePath'])->name('fc.choose.path');

//page path route 
Route::get('/admin/path-page', [FrontPageController::class, 'pathPageForm'])->name('admin.path.page');
Route::post('/admin/path-page', [FrontPageController::class, 'pathPageSave'])->name('admin.path.page.save');

//delete path faq
Route::delete('/fc/faqs/{id}', [FrontPageController::class, 'destroyFaq'])->name('fc.faqs.destroy');

// view all FAQs
Route::get('/fc/all-faqs', [FrontPageController::class, 'allFaqs'])->name('fc.faqs.all');

//exemption category  index
Route::get('/exemption-category', [FrontPageController::class, 'showExemptionCategory'])->name('fc.exemption_category.index');

//exemption category index admin
Route::get('/admin/exemption-category', [FrontPageController::class, 'exemptionIndex'])->name('admin.exemptionIndex');
Route::get('/admin/exemption/create', [FrontPageController::class, 'exemptionCreate'])->name('exemptionCreate');
Route::post('/admin/exemption/store', [FrontPageController::class, 'exemptionStore'])->name('exemptionStore');
Route::get('/admin/exemption/edit/{id}', [FrontPageController::class, 'exemptionEdit'])->name('exemptionEdit');
Route::post('/admin/exemption/update/{id}', [FrontPageController::class, 'exemptionUpdate'])->name('exemptionUpdate');
Route::post('/admin/exemption/notice/update', [FrontPageController::class, 'exemptionUpdateNotice'])->name('exemptionUpdateNotice');

// show exemption application form
Route::get('/fc/exemption-application/{id}', [FrontPageController::class, 'exemptionApplication'])->name('fc.exemption_application');
// apply exemption store 
Route::post('/fc/exemption-apply/{id}', [FrontPageController::class, 'apply_exemptionstore'])->name('fc.exemption.apply');

//thanks page route
Route::get('/fc/thank-you', function () {
    return view('fc.thank_you');
})->name('fc.thank_you');

// The `fc.forget` route was removed: GET /fc/forget-password (public, no auth)
// rendered view('fc.forget'), which has never existed, so it returned a hard 500
// to anonymous visitors. It was a typo'd duplicate — one letter — of
// /fc/forgot-password below, which is the real page: it goes through
// FrontPageController@showForgotPasswordForm and renders fc.forgot_password with
// the OTP send/verify flow. Nothing referenced the broken name anywhere in the
// app, and the working route is untouched.

//status page (fc_registration_master dashboard)
Route::get('/fc/status', [FrontPageController::class, 'student_status'])->name('fc.status');
Route::get('/fc/status/data', [FrontPageController::class, 'student_statusFragment'])->name('fc.status.data');


//reset passowrd index
Route::get('/fc/forgot-password', [FrontPageController::class, 'showForgotPasswordForm'])->name('fc.password.forgot');


//reset password
Route::post('/fc/password-reset', [FrontPageController::class, 'resetPassword'])
    ->middleware('throttle:6,1')
    ->name('fc.password.reset');

//reset web-auth form verify
Route::post('/fc/verify-web-auth', [FrontPageController::class, 'verifyWebAuth'])
    ->middleware('throttle:6,1')
    ->name('fc.verify_web_auth');

// A5 — logged-in / staged FC password change with OTP
Route::post('/fc/password-change/send-otp', [FrontPageController::class, 'sendPasswordChangeOtp'])
    ->middleware('throttle:6,1')
    ->name('fc.password.change.send_otp');
Route::post('/fc/password-change', [FrontPageController::class, 'changePasswordWithOtp'])
    ->middleware('throttle:6,1')
    ->name('fc.password.change');

//joining document route
Route::get('/admin/fc/joining-documents/{formId}', [FcJoiningDocumentController::class, 'create'])->name('fc.joining.index');
Route::post('/admin/fc/joining-documents/upload', [FcJoiningDocumentController::class, 'store'])->name('fc.joining.upload');

//joining document list
Route::get('/admin/reports/joining-documents/{formId}', [FcJoiningDocumentController::class, 'fc_report_index'])->middleware('menu.permission:joining_documents_admin')->name('admin.joining-documents.index');
Route::get('/admin/reports/joining-documents/download-all/{userId}', [FcJoiningDocumentController::class, 'downloadAll'])->middleware('menu.permission:joining_documents_admin')->name('admin.joining-documents.download-all');

//remark
Route::post('/admin/joining-documents/save-remark/{user_id}', [FcJoiningDocumentController::class, 'saveRemark'])->middleware('menu.permission:joining_documents_admin')->name('admin.joining-documents.save-remark');

//student page status

Route::redirect('/foundation-course/status', '/fc/status', 301)->name('foundation.course.status');

//admin migration route
// Signed-in holders of the "Data Migration Students" menu permission only (PR #309
// review F-082). These routes used to carry `web` alone and the controller checks
// nothing, so a guest could download the officer-trainee roster (names, emails,
// mobiles) and post to the migrate endpoint. Super Admin passes EnsureMenuPermission.
Route::middleware(['auth', EnsureMenuPermission::class.':data_migration_students'])->group(function () {
    Route::get('/admin/migrate-students', [StudentImportController::class, 'index'])->name('students.index'); // index page
    Route::get('/admin/migrate-students/counts', [StudentImportController::class, 'tabCounts'])->name('students.tab.counts');
    Route::get('/admin/migrate-students/migrated', [StudentImportController::class, 'migratedIndex'])->name('students.migrated.index');
    Route::get('/admin/migrate-students/imported', [StudentImportController::class, 'migratedIndex'])->name('students.imported.index');
    Route::get('/admin/migrate-students/export/{list}/print', [StudentImportController::class, 'exportPrint'])->name('students.export.print');
    Route::get('/admin/migrate-students/export/{list}/pdf', [StudentImportController::class, 'exportPdf'])->name('students.export.pdf');
    Route::get('/admin/migrate-students/export/{list}/excel', [StudentImportController::class, 'exportExcel'])->name('students.export.excel');
    Route::post('/admin/migrate-fc-registration', [StudentImportController::class, 'migrate'])->name('admin.migrate.fc');

    // Sync Student Master: fill empty student_master columns of migrated trainees from their FC forms.
    Route::get('/admin/student-master-sync', [StudentMasterSyncController::class, 'index'])->name('students.sync.index');
    Route::get('/admin/student-master-sync/data', [StudentMasterSyncController::class, 'data'])->name('students.sync.data');
    Route::get('/admin/student-master-sync/detail/{pk}', [StudentMasterSyncController::class, 'detail'])->whereNumber('pk')->name('students.sync.detail');
    Route::post('/admin/student-master-sync/preview', [StudentMasterSyncController::class, 'preview'])->name('students.sync.preview');
    Route::post('/admin/student-master-sync', [StudentMasterSyncController::class, 'store'])->name('students.sync.store');
    Route::get('/admin/student-master-sync/runs', [StudentMasterSyncController::class, 'runs'])->name('students.sync.runs');
    Route::post('/admin/student-master-sync/runs/{run}/undo', [StudentMasterSyncController::class, 'undo'])->whereNumber('run')->name('students.sync.undo');
});

// course enrollment route
// routes/web.php
// These read and write the trainee roster (names, emails, mobiles): staff holding the
// New Course Enrollment menu permission only, not every signed-in login.
Route::middleware(['auth', EnsureMenuPermission::class.':new_course_enrollment'])->group(function () {
    Route::get('/enrollment/create', [EnrollementController::class, 'create'])->name('enrollment.create');
    Route::post('/enrollment/store', [EnrollementController::class, 'store'])->name('enrollment.store');
    Route::post('/enrollment/filter-students', [EnrollementController::class, 'filterStudents'])->name('enrollment.filterStudents');
});
// Server-side DataTables feed + full pk list for the enrolment student picker.
// Behind auth — they return the full student roster / all matching pks, so they must
// never be reachable without a session (callers are the admin enrolment page only).
Route::middleware(['auth', EnsureMenuPermission::class.':new_course_enrollment'])->group(function () {
    Route::get('/enrollment/students-data', [EnrollementController::class, 'studentsData'])->name('enrollment.studentsData');
    Route::get('/enrollment/students-all-pks', [EnrollementController::class, 'studentsAllPks'])->name('enrollment.studentsAllPks');
});

// student master course map route
Route::get('/student-courses', [EnrollementController::class, 'studentCourses'])->name('student.courses');

// my course participant (replica of student-courses, used by dashboard card)
Route::get('/my-course-participant', [EnrollementController::class, 'myCourseParticipant'])->name('my.course.participant');
Route::get('/my-course-participant/export', [EnrollementController::class, 'myCourseParticipantExport'])->name('my.course.participant.export');

// export student enrollment
Route::get('admin/student-report', [EnrollementController::class, 'StudenEnroll_index'])->name('studentEnroll.report');
Route::get('admin/student-report/export', [EnrollementController::class, 'StudenEnroll_export'])->name('studentEnroll.report.export');

//ajax list enrolled students
// Get enrolled students with filtering, and export them
Route::middleware(['auth', EnsureMenuPermission::class.':new_course_enrollment'])->group(function () {
    Route::get('/enrollment/enrolled-students', [EnrollementController::class, 'getEnrolledStudents'])
        ->name('enrollment.getEnrolled');
    Route::get('/enrollment/export-enrolled', [EnrollementController::class, 'exportEnrolledStudents'])
        ->name('enrollment.exportEnrolled');
});

// Inactive forms list
Route::get('/forms/inactive', [FormController::class, 'inactive'])->name('forms.inactive');


// Download template 1
Route::get('/download-fctemplate', [RegistrationImportController::class, 'downloadFcRegistrationTemplate'])->name('fc.download.fctemplate');
// Download template 2
Route::get('/download-template', [RegistrationImportController::class, 'downloadTemplate'])->name('fc.download.template');
// Route::post('/upload-excel', [RegistrationImportController::class, 'uploadExcel'])->name('fc.upload.excel');

// Bulk upload preview
Route::post('/registration/bulk/preview', [RegistrationImportController::class, 'previewUpload'])
    ->name('fc.preview.upload');

// Confirm and import
Route::post('/registration/bulk/confirm', [RegistrationImportController::class, 'confirmUpload'])
    ->name('fc.confirm.upload');

// Deactivate filtered records
Route::post('registration/deactivate-filtered', [RegistrationImportController::class, 'deactivateFiltered'])
    ->name('admin.registration.deactivate.filtered');


// Route::prefix('admin/peer')->group(function () {
//     Route::get('/', [PeerEvaluationController::class, 'index'])->name('peer.index');
//     Route::post('/group', [PeerEvaluationController::class, 'storeGroup'])->name('peer.group.store');
//     Route::post('/column', [PeerEvaluationController::class, 'storeColumn'])->name('peer.column.store');
//     Route::post('/toggle/{id}', [PeerEvaluationController::class, 'toggleColumn'])->name('peer.column.toggle');
//     Route::post('/store', [PeerEvaluationController::class, 'storeScore'])->name('peer.store');
// });


// Admin Routes
//
// Peer Evaluation -> Manage Groups and its member/import/submission screens.
// Gated on the menu's permission; `can:` has no super-admin bypass here, so Super
// Admin holds it by grant. Several of these URIs are registered twice in this
// file and the later one wins, so every copy carries the gate.
$peerAdmin = ['auth', 'can:peer_evaluation_admin'];

Route::middleware($peerAdmin)->prefix('admin')->group(function () {
    Route::get('/peer-evaluation', [PeerEvaluationController::class, 'index'])->name('admin.peer.index');
    Route::post('/peer/group/store', [PeerEvaluationController::class, 'storeGroup'])->name('admin.peer.group.store');
    Route::post('/peer/group/delete/{id}', [PeerEvaluationController::class, 'deleteGroup'])->name('admin.peer.group.delete');
    // storeColumn / toggleColumn / deleteColumn were registered here. The first
    // two never had a method to call (a 500 on every hit); the third backed the
    // duplicate column editor that used to sit on admin/peer-evaluation. Columns
    // are owned by PeerEvaluationColumnController (admin/peer/columns) now.
});

// User Routes
//
// 'auth' is not decoration here: user_index() and store() both read
// auth()->user()->pk to work out which groups the caller belongs to, so a guest
// request used to fatal on a null user. The POST twin of this path was a SECOND
// registration of the name peer.store - unauthenticated, and reachable directly
// even though route('peer.store') resolved to the guarded peer/store below. It
// is gone; the guarded one in the peer prefix group is the only submit endpoint.
//
// Gated on my_peer_evaluation (the "My Peer Evaluation" menu's permission, held
// by the Officer Trainee role). `can:` has no super-admin bypass here, and a
// login with no role is refused even when it is a member of the group.
Route::middleware(['auth', 'can:my_peer_evaluation'])->group(function () {
    Route::get('/peer-evaluation', [PeerEvaluationController::class, 'user_index'])->name('peer.index');
    Route::get('/peer-evaluation/group/{groupId}/members', [PeerEvaluationController::class, 'getGroupMembers'])->name('peer.group.members');
});


Route::middleware($peerAdmin)->group(function () {
    // Group Members Routes
    Route::get('/peer/group/{id}/members', [PeerEvaluationController::class, 'showGroupMembers'])->name('admin.peer.group.members');
    Route::get('/peer/group/{id}/import', [PeerEvaluationController::class, 'importMembersView'])->name('admin.peer.group.import');
    Route::post('/peer/group/{id}/add-members', [PeerEvaluationController::class, 'addMembersToGroup'])->name('admin.peer.group.add-members');
    Route::post('/admin/peer/group/{groupId}/remove-member/{memberPk}', [PeerEvaluationController::class, 'removeMemberFromGroup'])->name('admin.peer.group.remove-member');

    // Excel Import Routes
    Route::get('/peer/group/{id}/import', [PeerEvaluationController::class, 'importMembersView'])->name('admin.peer.group.import');
    Route::post('/peer/group/{id}/import-excel', [PeerEvaluationController::class, 'importExcel'])->name('admin.peer.group.import-excel');
    Route::get('/peer/download-template', [PeerEvaluationController::class, 'PeerDownloadTemplate'])->name('admin.peer.download-template');
});

// User Routes
// Route::get('/peer-evaluation', [PeerEvaluationController::class, 'index'])->name('peer.index');
// Route::post('/peer-evaluation', [PeerEvaluationController::class, 'store'])->name('peer.store');

// User-facing routes
Route::prefix('peer')->middleware(['auth', 'can:my_peer_evaluation'])->group(function () {
    Route::get('my-groups', [PeerEvaluationController::class, 'user_groups'])->name('peer.user_groups');
    // The OT's own report: what their peers scored them, once the evaluation has
    // closed. Reached from the My Peer Evaluation list, not from a menu of its
    // own - it is about one group, and that list is where the groups are.
    Route::get('report/{groupId}', [PeerEvaluationController::class, 'user_report'])->name('peer.user_report');
    Route::get('evaluate/{groupId}', [PeerEvaluationController::class, 'user_evaluation'])->name('peer.user_evaluation');
    Route::post('store', [PeerEvaluationController::class, 'store'])->name('peer.store');
});

Route::middleware($peerAdmin)->group(function () {
    // View submissions for a specific peer group
    Route::get('admin/peer/group/{group}/submissions', [PeerEvaluationController::class, 'viewSubmissions'])
        ->name('admin.peer.group.submissions');

    // Export submissions for a specific peer group
    Route::get('admin/peer/export/{groupId}', [PeerEvaluationController::class, 'exportSubmissions'])
        ->name('admin.peer.export');
});

// admin.peer.group.toggleForm was declared here pointing at a @toggleForm that
// has never existed on the controller. It only ever resolved because the real
// route below registers the same POST uri and wins the lookup - the name was a
// trap for anyone calling route('admin.peer.group.toggleForm'). The name now
// lives on the working route.

// Reflection Fields lived here (add / toggle / delete), duplicated verbatim
// further down this file. Both sets are gone: the editor they served was removed
// from admin/peer-evaluation, and PeerReflectionFieldController
// (admin/peer/reflection-fields) is the only writer now.

// Additional Admin Routes for Peer Evaluation Groups max marks
Route::middleware($peerAdmin)->group(function () {
    Route::post('/admin/peer/groups/add', [PeerEvaluationController::class, 'addGroup'])->name('admin.peer.groups.add');
    Route::post('/admin/peer/groups/update-marks', [PeerEvaluationController::class, 'updateMaxMarks'])->name('admin.peer.groups.update-marks');
});

// // Events and Courses
// Route::post('/admin/peer/event/add', [PeerEvaluationController::class, 'addEvent'])->name('admin.peer.event.add');
// Route::post('/admin/peer/course/add', [PeerEvaluationController::class, 'addCourse'])->name('admin.peer.course.add');
// Route::get('/admin/peer/courses/{eventId}', [PeerEvaluationController::class, 'getCoursesByEvent']);

// // Groups with event/course
// Route::post('/admin/peer/group/add', [PeerEvaluationController::class, 'addGroup'])->name('admin.peer.group.add');
// // Route::post('/admin/peer/group/toggle-form/{id}', [PeerEvaluationController::class, 'toggleFormStatus']);
// // Route::post('/admin/peer/group/delete/{id}', [PeerEvaluationController::class, 'deleteGroup']);

// // Columns with event/course
// Route::post('/admin/peer/column/add', [PeerEvaluationController::class, 'addColumn'])->name('admin.peer.column.add');
// Route::post('/admin/peer/column/toggle/{id}', [PeerEvaluationController::class, 'toggleColumnVisibility']);
// Route::post('/admin/peer/column/delete/{id}', [PeerEvaluationController::class, 'deleteColumn']);

// // Max marks
// Route::post('/admin/peer/groups/update-marks', [PeerEvaluationController::class, 'updateMaxMarks'])->name('admin.peer.groups.update-marks');

// Keep your existing routes for reflection fields, etc.



	



// Course CRUD routes removed: Peer Evaluation reads course_master now, and
// courses are created in Course Master (admin/programme). See
// 2026_08_24_000002_point_peer_evaluation_at_course_master.

Route::middleware($peerAdmin)->group(function () {
    // Events (now belong to courses)
    Route::post('/admin/peer/event/add', [PeerEvaluationController::class, 'addEvent'])->name('admin.peer.event.add');
    Route::get('/admin/peer/events/{courseId}', [PeerEvaluationController::class, 'getEventsByCourse']); // Changed from getCoursesByEvent

    // Groups with course/event (updated hierarchy)
    Route::post('/admin/peer/group/add', [PeerEvaluationController::class, 'addGroup'])->name('admin.peer.group.add');
    Route::post('/admin/peer/group/delete/{id}', [PeerEvaluationController::class, 'deleteGroup']);

    // Max marks
    Route::post('/admin/peer/groups/update-marks', [PeerEvaluationController::class, 'updateMaxMarks'])->name('admin.peer.groups.update-marks');
});

// The admin's master switch over an OT-facing form: the group row on Manage
// Evaluation Columns and the Status switch on Manage Groups both post here, so
// either screen's permission admits it (`can:` takes only one ability).
Route::post('/admin/peer/group/toggle-form/{id}', [PeerEvaluationController::class, 'toggleFormStatus'])
    ->middleware(['auth', \Spatie\Permission\Middleware\PermissionMiddleware::class . ':peer_evaluation_admin|peer_evaluation_columns'])
    ->name('admin.peer.group.toggleForm');

// GET /admin/peer/courses/{eventId} used to live here, pointing at
// PeerEvaluationController::getCoursesByEvent. That method does not exist - it
// was dropped when 2026_08_24_000002_point_peer_evaluation_at_course_master
// flipped the hierarchy from event->courses to course->events - so every request
// to it was a 500, and nothing in the app links to it. The live replacement is
// GET /admin/peer/events/{courseId} (getEventsByCourse), registered above.

// Enrollment edit routes
// Registered last: /enrollment/{student} would otherwise capture /enrollment/store.
// Course wise OTs List (student-courses) also links to edit, so its holders keep it.
Route::middleware(['auth', EnsureMenuPermission::class.':new_course_enrollment,course_wise_ots_list'])->group(function () {
    Route::get('/enrollment/{student}/edit', [EnrollementController::class, 'edit'])->name('enrollment.edit');
    Route::post('/enrollment/{student}', [EnrollementController::class, 'update'])->name('enrollment.update');
});

// Import to OT List
Route::post('/student-enrollment/import-to-ot-list', [EnrollementController::class, 'import'])
    ->name('student.enrollment.import');


/*
|--------------------------------------------------------------------------
| Peer Evaluation -> Manage Events
|--------------------------------------------------------------------------
| The standalone CRUD grid for peer_events. The legacy combined admin panel
| (admin.peer.index) keeps its own inline event box and its own routes; these
| belong to PeerEventController and are the ones the "Manage Events" screen and
| its exports use.
|
| Gated on the menu's permission: `can:` has no super-admin bypass here, so a
| role (Super Admin included) must be granted peer_manage_events on /roles.
*/
Route::middleware(['auth', 'can:peer_manage_events'])->prefix('admin/peer/events')->group(function () {
    Route::get('/', [PeerEventController::class, 'index'])->name('admin.peer.events.index');
    // Two segments deliberately. A single-segment path here would be swallowed by
    // the legacy `GET /admin/peer/events/{courseId}` route (getEventsByCourse),
    // which is registered earlier in this file and would answer with its own [].
    Route::get('/options/courses', [PeerEventController::class, 'coursesByStatus'])
        ->name('admin.peer.events.courses-by-status');
    Route::get('/export/{format}', [PeerEventController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])
        ->name('admin.peer.events.export');
    Route::post('/', [PeerEventController::class, 'store'])->name('admin.peer.events.store');
    Route::put('/{id}', [PeerEventController::class, 'update'])
        ->whereNumber('id')->name('admin.peer.events.update');
    Route::delete('/{id}', [PeerEventController::class, 'destroy'])
        ->whereNumber('id')->name('admin.peer.events.destroy');
});


/*
|--------------------------------------------------------------------------
| Peer Evaluation -> Manage Reflection Fields
|--------------------------------------------------------------------------
| Reflection fields are the free-text questions under the scored grid on a peer
| evaluation form. Scope is course -> event -> group, every level optional.
|
| NOTE the two-segment paths for /options and /preview. A single-segment path
| under this prefix would still be fine here (the legacy wildcard is on
| admin/peer/events, not admin/peer/reflection-fields), but keeping the same
| shape as the events routes means one less thing to get wrong later.
|
| Gated on the menu's permission: `can:` has no super-admin bypass here, so a
| role (Super Admin included) must be granted peer_manage_reflection_fields.
*/
Route::middleware(['auth', 'can:peer_manage_reflection_fields'])->prefix('admin/peer/reflection-fields')->group(function () {
    Route::get('/', [PeerReflectionFieldController::class, 'index'])
        ->name('admin.peer.reflection-fields.index');
    Route::get('/options/scope', [PeerReflectionFieldController::class, 'options'])
        ->name('admin.peer.reflection-fields.options');
    Route::get('/preview/form', [PeerReflectionFieldController::class, 'preview'])
        ->name('admin.peer.reflection-fields.preview');
    Route::get('/export/{format}', [PeerReflectionFieldController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])
        ->name('admin.peer.reflection-fields.export');
    Route::post('/', [PeerReflectionFieldController::class, 'store'])
        ->name('admin.peer.reflection-fields.store');
    Route::put('/{id}', [PeerReflectionFieldController::class, 'update'])
        ->whereNumber('id')->name('admin.peer.reflection-fields.update');
    Route::delete('/{id}', [PeerReflectionFieldController::class, 'destroy'])
        ->whereNumber('id')->name('admin.peer.reflection-fields.destroy');
});


/*
|--------------------------------------------------------------------------
| Peer Evaluation -> Evaluation Reports
|--------------------------------------------------------------------------
| Reporting over peer_scores, plus sharing a report with its OT. Two-segment paths for /options,
| /export and /export-detail keep the same shape as the other peer routes.
| The {member} segment is a peer_group_members.id.
|
| Gated on the menu's permission: `can:` has no super-admin bypass here, so a
| role (Super Admin included) must be granted peer_evaluation_reports.
*/
Route::middleware(['auth', 'can:peer_evaluation_reports'])->prefix('admin/peer/reports')->group(function () {
    Route::get('/', [PeerEvaluationReportController::class, 'index'])
        ->name('admin.peer.reports.index');
    Route::get('/options/scope', [PeerEvaluationReportController::class, 'options'])
        ->name('admin.peer.reports.options');
    Route::get('/export/{format}', [PeerEvaluationReportController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])
        ->name('admin.peer.reports.export');
    Route::get('/{member}/export/{format}', [PeerEvaluationReportController::class, 'exportDetail'])
        ->whereNumber('member')
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])
        ->name('admin.peer.reports.export-detail');
    Route::get('/{member}', [PeerEvaluationReportController::class, 'show'])
        ->whereNumber('member')->name('admin.peer.reports.show');
    Route::post('/share', [PeerEvaluationReportController::class, 'shareAll'])
        ->name('admin.peer.reports.share-all');
    Route::post('/{member}/share', [PeerEvaluationReportController::class, 'share'])
        ->whereNumber('member')->name('admin.peer.reports.share');
});

// Peer Evaluation -> Not Submitted OTs, and the reminders sent from it.
Route::middleware(['auth', 'can:peer_not_submitted_ots'])->prefix('admin/peer/not-submitted')->group(function () {
    Route::get('/', [PeerNotSubmittedController::class, 'index'])->name('admin.peer.not-submitted.index');
    Route::get('/export/{format?}', [PeerNotSubmittedController::class, 'export'])
        ->where('format', 'csv|excel|pdf|print')->name('admin.peer.not-submitted.export');
    Route::post('/remind', [PeerNotSubmittedController::class, 'remind'])->name('admin.peer.not-submitted.remind');
});


/*
|--------------------------------------------------------------------------
| Peer Evaluation -> Manage Evaluation Columns
|--------------------------------------------------------------------------
| Three nested levels: events -> groups -> columns. The two nested levels are
| fetched on demand and return rendered HTML, so the markup stays in blades.
| Two-segment paths throughout, matching the other peer routes.
|
| Gated on the menu's permission: `can:` has no super-admin bypass here, so a
| role (Super Admin included) must be granted peer_evaluation_columns on /roles.
*/
Route::middleware(['auth', 'can:peer_evaluation_columns'])->prefix('admin/peer/columns')->group(function () {
    Route::get('/', [PeerEvaluationColumnController::class, 'index'])
        ->name('admin.peer.columns.index');
    Route::get('/options/scope', [PeerEvaluationColumnController::class, 'options'])
        ->name('admin.peer.columns.options');
    Route::get('/export/{format}', [PeerEvaluationColumnController::class, 'export'])
        ->whereIn('format', ['csv', 'excel', 'pdf', 'print'])
        ->name('admin.peer.columns.export');
    Route::get('/event/{event}/groups', [PeerEvaluationColumnController::class, 'groups'])
        ->whereNumber('event')->name('admin.peer.columns.groups');
    Route::get('/group/{group}/columns', [PeerEvaluationColumnController::class, 'columns'])
        ->whereNumber('group')->name('admin.peer.columns.columns');
    Route::put('/group/{group}/buffer', [PeerEvaluationColumnController::class, 'updateBufferMarks'])
        ->whereNumber('group')->name('admin.peer.columns.buffer');
    Route::post('/', [PeerEvaluationColumnController::class, 'store'])
        ->name('admin.peer.columns.store');
    Route::put('/{id}', [PeerEvaluationColumnController::class, 'update'])
        ->whereNumber('id')->name('admin.peer.columns.update');
    Route::delete('/{id}', [PeerEvaluationColumnController::class, 'destroy'])
        ->whereNumber('id')->name('admin.peer.columns.destroy');
});
