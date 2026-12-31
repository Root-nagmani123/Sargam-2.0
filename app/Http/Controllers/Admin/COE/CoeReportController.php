<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;

/**
 * COE → Reports (Figma "COE Reports", 2026-12-21): the Reports Home and one page per report.
 *
 * Live, on routes of their own: Director's Assessment Marks (DirectorAssessmentReportController)
 * and Re-examination Tabulation (ReexamTabulationReportController).
 * The Duty Pay pages designed here (Honorarium, Invigilation Duty Report, Duty Pay Settings) live in
 * their own section since 2026-12-30 (CoeDutyPayController); their copies here were removed.
 * The rest are design only for now: every page shows the Figma sample data (FC-101, Final Examination 2026),
 * written in its view; nothing is read from the database and PDF / Excel / Generate all do nothing.
 * shortcut: sample data in the views, replace each with its service when the report is wired.
 */
class CoeReportController extends Controller
{
    /** slug => [menu / page title, subtitle, signed by, card text, data source]. Order = the cards'. */
    public const REPORTS = [
        'subject-breakup' => ['Subject-wise Breakup of Marks', 'Correlates with Subject Max Marks master and the Examination Drive schedule', 'COE',
            'Max marks per subject with mid-term, final and concurrent components, schedule and mode of exam.', 'Subject Max Marks · Examination Drive'],
        'final-tabulation' => ['Final Marks Tabulation', 'Consolidated marks of all Officer Trainees in order of merit, signed by UDC, AAO and COE', 'UDC · AAO · COE',
            "All OTs: Total (A) /450, Director's Assessment (B) /172.50, Grand Total /622.50, ICT & Hindi.", 'Result Compilation · Merit & Ranking'],
        'final-marksheet' => ['Final Marksheet', 'Individual signed marksheet – correlates with Marksheet Generation and Verified Marksheet', 'COE',
            "Individual marksheet per OT with marksheet number and COE's digital signature.", 'Marksheet Generation · Verified Marksheet'],
        'director-assessment' => ["Director's Assessment Marks", "Component-wise Director's Assessment – correlates with Result Compilation › Evaluated Participants List", 'AAO (Trg.) · Course Coordinator · COE',
            "Component-wise DA: ICT, Journaling, Sports, ECA, Peer, Discipline, Director's overall (/172.50).", 'Result Compilation – Director Assessment'],
        'reexam-tabulation' => ['Re-examination Tabulation', 'Only OTs who appeared in re-examination; only re-exam subject marks are shown', 'UDC · AAO · COE',
            'OTs who appeared in re-exam; only re-exam subjects are shown with Pass / Fail.', 'Result Records & Marks Moderation'],
        'awards-medals' => ['Awards & Medals', "List of prize winners computed from locked results (Merit & Ranking, Director's Assessment)", 'COE',
            'Prize winners as per award criteria, incl. President of India Gold Medal (A + 3×B, out of 967.50).', 'Merit & Ranking'],
        'inter-se-seniority' => ['Inter se Seniority', 'Combined FC, Phase-I, District Training and Phase-II marks to fix inter se seniority within a service', 'COE',
            'FC, Phase-I, District Training and Phase-II marks combined to fix inter se seniority within a service.', 'FC + Phase-I + Phase-II results'],
    ];

    public function index()
    {
        return view('admin.coe.reports.index', ['reports' => self::REPORTS]);
    }

    public function show(string $report)
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        [$title, $subtitle] = self::REPORTS[$report];

        return view('admin.coe.reports.'.str_replace('-', '_', $report), compact('title', 'subtitle'));
    }
}
