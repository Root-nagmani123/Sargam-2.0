<?php

/**
 * Notification Type to Route Mapping Configuration
 * 
 * This configuration maps notification types and module names to their respective routes.
 * When a notification is clicked, the system uses this mapping to redirect users to the
 * appropriate module view.
 * 
 * Structure:
 * - 'type' => The notification type (e.g., 'course', 'notice', 'memo', 'student')
 * - 'module_name' => The module name (e.g., 'Course', 'Notice', 'Memo', 'Student')
 * - 'route' => The route name or pattern
 * - 'params' => Array of parameter names to extract from notification (e.g., ['id' => 'reference_pk'])
 */

return [
    // Course/Programme Notifications
    'course_create' => [
        'course' => [
            'route' => 'programme.index',
            'params' => [],
        ],
        'Programme' => [
            'route' => 'programme.index',
            'params' => [],
        ],
    ],

    // Notice Notifications
    // Open the dashboard feed on its Notices tab (not the notice master list),
    // so the user lands on the same notice cards shown on the dashboard.
    'notice' => [
        'Notice' => [
            'route' => 'admin.dashboard.feed',
            'params' => ['tab' => 'notices'],
        ],
        'NoticeNotification' => [
            'route' => 'admin.dashboard.feed',
            'params' => ['tab' => 'notices'],
        ],
    ],

    // Memo Notifications
    'memo' => [
        'Memo' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'memo'],
        ],
        'MemoNotice' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'memo'],
        ],
        'MemoDiscipline' => [
            'route' => 'memo.discipline.memo.show',
            'params' => ['id' => 'reference_pk'],
        ],
    ],

    // Memo/Notice Notifications (used when type is 'memo_notice')
    'memo_notice' => [
        'Memo/Notice' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'memo'],
        ],
        'Memo' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'memo'],
        ],
        // Notice chat replies redirect to the notice conversation
        'Notice' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'notice'],
        ],
        'MemoNotice' => [
            'route' => 'memo.notice.management.conversation_student',
            'params' => ['id' => 'reference_pk', 'type' => 'memo'],
        ],
    ],

    // Student Notifications
    'student' => [
        'Student' => [
            'route' => 'member.show',
            'params' => ['id' => 'reference_pk'],
        ],
        'Member' => [
            'route' => 'member.show',
            'params' => ['id' => 'reference_pk'],
        ],
    ],

    // Attendance Notifications
    'attendance' => [
        'Attendance' => [
            'route' => 'attendance.index',
            'params' => [],
        ],
        'CourseAttendance' => [
            'route' => 'attendance.index',
            'params' => [],
        ],
    ],

    // Group Mapping Notifications
    'group' => [
        'GroupMapping' => [
            'route' => 'group.mapping.index',
            'params' => [],
        ],
        'Group' => [
            'route' => 'group.mapping.index',
            'params' => [],
        ],
    ],

    // Birthday Wish Notifications
    'birthday' => [
        'BirthdayWish' => [
            'route' => 'admin.dashboard',
            'params' => [],
        ],
    ],

    // Faculty Notifications
    'faculty' => [
        'Faculty' => [
            'route' => 'faculty.show',
            'params' => ['id' => 'reference_pk'],
        ],
    ],

    // MDO (Medical Duty Officer) Notifications
    'mdo' => [
        'MDO' => [
            'route' => 'mdo-escrot-exemption.index',
            'params' => [],
        ],
        'Duty' => [
            'route' => 'mdo-escrot-exemption.index',
            'params' => [],
        ],
    ],

    // Calendar/Event Notifications
    'calendar' => [
        'Calendar' => [
            'route' => 'calendar.index',
            'params' => [],
        ],
        'Event' => [
            'route' => 'calendar.index',
            'params' => ['event_id' => 'reference_pk'],
        ],
    ],

    // Mess Invoice & Payment Notifications (opens the correct invoice/receipt when clicked)
    'mess' => [
        'messinvoice' => [
            'route' => 'admin.mess.process-mess-bills-employee.print-receipt',
            'params' => ['id' => 'reference_pk'],
        ],
        'MessPayment' => [
            'route' => 'admin.mess.process-mess-bills-employee.print-receipt',
            'params' => ['id' => 'reference_pk'],
        ],
    ],

    // Mess Stock / Low Stock Notifications
    'mess_stock' => [
        'LowStock' => [
            'route' => 'admin.mess.reports.low-stock',
            'params' => [],
        ],
    ],

    // Estate: staff self-service request submitted (notify Super Admin / Admin / Estate)
    'estate_request' => [
        'Estate' => [
            'route' => 'admin.estate.request-for-estate',
            'params' => [],
        ],
        'EstateHac' => [
            'route' => 'admin.estate.put-in-hac',
            'params' => [],
        ],
    ],

    // Issue Report Notifications (raised issue -> notify Super Admin; resolved -> notify reporter).
    // Non-admin recipients are auto-redirected to their own list by IssueReportController@index.
    'issue_report' => [
        'IssueReport' => [
            'route'  => 'admin.issue-reports.index',
            'params' => [],
        ],
    ],

    // Leave Request Notifications (faculty approver clicks through to the leave)
    'leave' => [
        'StationedLeave' => [
            'route' => 'faculty.leave-approval.show',
            'params' => ['id' => 'reference_pk'],
        ],
    ],

    // COE Examination Drive: faculty mapped to a subject opens their Map Faculty setup page.
    'exam_drive' => [
        'ExaminationDrive' => [
            'route' => 'admin.coe.faculty-examination-drive.setup',
            'params' => ['id' => 'reference_pk'],
        ],
        // Course Coordinator: a drive sent for approval opens their CC list.
        'ExaminationDriveCc' => [
            'route' => 'admin.coe.cc-examination-drive.index',
            'params' => [],
        ],
        // Faculty: drive approved by the CC, question paper creation is open.
        'ExaminationDriveApproved' => [
            'route' => 'admin.coe.faculty-question-paper.index',
            'params' => [],
        ],
    ],

    // COE Result Compilation "Notify for Pending": the faculty's Result Entry sheet for that course.
    // VenueAllocationController::notifySeats(): a frozen seating plan tells each OT their
    // seat; the bell opens their My Exam Seat page.
    'coe_seat_allocation' => [
        'COE' => [
            'route' => 'admin.coe.my-exam-seat.index',
            'params' => [],
        ],
    ],

    // VenueAllocationController::notifyInvigilators(): a frozen seating plan tells each
    // invigilator of their duty; the bell opens their My Invigilation Duty page.
    'coe_invigilation' => [
        'Invigilation' => [
            'route' => 'admin.coe.my-invigilation.index',
            'params' => [],
        ],
        // VenueAllocationController::cancelDuty(): COE / Super Admin hear of a cancelled duty
        // and fill the role from Venue Allocation.
        'InvigilationCancelled' => [
            'route' => 'admin.coe.venue-allocation.index',
            'params' => [],
        ],
    ],

    'coe_result_entry' => [
        'FacultyResultEntry' => [
            'route' => 'admin.coe.faculty-result-entry.index',
            'params' => ['course' => 'reference_pk'],
        ],
        // ResultMarksService::notifyEntryReady(): reference_pk is the component map id;
        // NotificationService::getRedirectUrl() opens that course/subject/component.
        'FacultyResultEntryReady' => [
            'route' => 'admin.coe.faculty-result-entry.index',
            'params' => [],
        ],
        // ResultMarksService::notifyPending() about one component: reference_pk is the map id
        // (NotificationService::getRedirectUrl() opens that sheet).
        'FacultyResultEntryPending' => [
            'route' => 'admin.coe.faculty-result-entry.index',
            'params' => [],
        ],
        // DirectorAssessmentService::notifyReady(): reference_pk is the Director component map;
        // getRedirectUrl() opens Evaluation & Marks on its course / drive / subject.
        'DirectorAssessmentReady' => [
            'route' => 'admin.coe.evaluation-marks.index',
            'params' => [],
        ],
        // ResultMarksService::notifyTrainingSection() (Notify for Pending): one paper = map id
        // (getRedirectUrl() opens it); several papers = the course.
        'DirectorAssessmentPending' => [
            'route' => 'admin.coe.evaluation-marks.index',
            'params' => [],
        ],
        'DirectorAssessment' => [
            'route' => 'admin.coe.evaluation-marks.index',
            'params' => ['course' => 'reference_pk'],
        ],
    ],

    // ResultMarksService::notifyCoeMarksApproved(): a faculty approved marks; COE opens Result
    // Compilation. The OT's own "Marks Given" bell (module COE) has no page: dashboard.
    'coe_marks_given' => [
        'ResultCompilation' => [
            'route' => 'admin.coe.result-compilation.index',
            'params' => ['drive' => 'reference_pk'],
        ],
        // Since 2026-12-03: reference_pk is the component map; getRedirectUrl() opens Result
        // Compilation filtered on its course, drive, subject, component and the faculty who sent it.
        'ResultCompilationPaper' => [
            'route' => 'admin.coe.result-compilation.index',
            'params' => [],
        ],
    ],

    // MarksheetService::notifyNextSigner(): the UDC verified marksheets (bell to the AAO), or the
    // AAO did (bell to the COE); opens Marksheet Generation, or its Re-exam tab.
    'coe_marksheet' => [
        'MarksheetVerify' => [
            'route' => 'admin.coe.marksheet-generation.index',
            'params' => [],
        ],
        'MarksheetVerifyReexam' => [
            'route' => 'admin.coe.reexam-marksheet.index',
            'params' => [],
        ],
        // MarksheetService::notifyPublished(): the OT's marksheet was published; opens My Marksheet.
        'MyMarksheet' => [
            'route' => 'admin.coe.my-marksheet.index',
            'params' => [],
        ],
    ],

    // COE question papers (App\Services\COE\QuestionPaperNotifier): each receiver's own list.
    'coe_question_paper' => [
        'FacultyQuestionPaper' => [
            'route' => 'admin.coe.faculty-question-paper.index',
            'params' => [],
        ],
        'RajbhashaQuestionPaper' => [
            'route' => 'admin.coe.my-question-paper.index',
            'params' => [],
        ],
        'CoeQuestionPaper' => [
            'route' => 'admin.coe.question-paper.index',
            'params' => [],
        ],
        // Question Paper Approval (CC): a frozen paper waits on the Course Coordinator.
        'CcQuestionPaper' => [
            'route' => 'admin.coe.cc-question-paper.index',
            'params' => [],
        ],
    ],

    // Default fallback route
    'default' => [
        'route' => 'admin.dashboard',
        'params' => [],
    ],
];

