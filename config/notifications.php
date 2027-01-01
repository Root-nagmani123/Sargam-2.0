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
    // Account deletion: open the stage's queue filtered to the requests waiting on it.
    'account_deletion' => [
        'Review' => [
            'route' => 'admin.account-deletion-review.index',
            'params' => ['status' => 'pending'],
        ],
        'Approval' => [
            'route' => 'admin.account-deletion-requests.index',
            'params' => ['status' => 'verified'],
        ],
    ],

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
    // so the user lands on the same notice cards shown on the dashboard. `notice`
    // makes the feed open the page holding that notice and expand its card.
    'notice' => [
        'Notice' => [
            'route' => 'admin.dashboard.feed',
            'params' => ['tab' => 'notices', 'notice' => 'reference_pk'],
        ],
        'NoticeNotification' => [
            'route' => 'admin.dashboard.feed',
            'params' => ['tab' => 'notices', 'notice' => 'reference_pk'],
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

    // Club/ Society Election: OT nomination requests open the OT's Nominations screen
    'club_society' => [
        'ElectionNomination' => [
            'route'  => 'club.society.nominations.index',
            'params' => [],
        ],
        // Society Activities (Feature F): the OT's answer opens the activity; a new request opens the creator's Join Requests
        'SocietyActivity' => [
            'route'  => 'club.society.activities.show',
            'params' => ['activity' => 'reference_pk'],
        ],
        // A new activity published opens it; the daily digest of several opens Explore Activities
        'SocietyActivityNew' => [
            'route'  => 'club.society.activities.show',
            'params' => ['activity' => 'reference_pk'],
        ],
        'SocietyActivities' => [
            'route'  => 'club.society.activities.index',
            'params' => [],
        ],
        'SocietyActivityRequests' => [
            'route'  => 'club.society.my_activities.requests',
            'params' => ['activity' => 'reference_pk'],
        ],
        // House meeting schedule published or cancelled: the OT's Nominations, the DN/ADN's House Nominations (reference_pk = course)
        'ElectionSchedule' => [
            'route'  => 'club.society.nominations.index',
            'params' => [],
        ],
        'ElectionScheduleStaff' => [
            'route'  => 'master.house.nominations.index',
            'params' => ['course' => 'reference_pk'],
        ],
    ],

    // Peer Evaluation Notifications — "you can fill your peer evaluation".
    // group_id is not a segment of the peer.index URI, so route() appends it as
    // a query string: /peer-evaluation?group_id=<reference_pk>. That lands the
    // OT on the very group the notification was raised for, rather than on
    // whichever group the page would otherwise default to.
    'peer_evaluation' => [
        'PeerEvaluation' => [
            'route' => 'peer.index',
            'params' => ['group_id' => 'reference_pk'],
        ],
    ],

    // "You have been added to this evaluation" and "it has been closed" land on
    // the same page as the open notice. Both are about a form the OT cannot fill
    // yet (or any more), and peer.index says which of the two it is, in the
    // group's own words - see PeerEvaluationForm::closedReason.
    'peer_evaluation_assigned' => [
        'PeerEvaluation' => [
            'route' => 'peer.index',
            'params' => ['group_id' => 'reference_pk'],
        ],
    ],

    'peer_evaluation_closed' => [
        'PeerEvaluation' => [
            'route' => 'peer.index',
            'params' => ['group_id' => 'reference_pk'],
        ],
    ],

    'peer_evaluation_reminder' => [
        'PeerEvaluation' => [
            'route' => 'peer.index',
            'params' => ['group_id' => 'reference_pk'],
        ],
    ],

    'peer_evaluation_shared' => [
        'PeerEvaluation' => [
            'route' => 'peer.user_report',
            'params' => ['groupId' => 'reference_pk'],
        ],
    ],

    // Default fallback route
    'default' => [
        'route' => 'admin.dashboard',
        'params' => [],
    ],
];

