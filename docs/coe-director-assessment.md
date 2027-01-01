# COE: Director Assessment (Evaluation & Marks, Training Section)

The Training Section (TI) records the **Director's overall assessment** of each OT and sends it
to COE. It then counts as part B of Merit & Ranking and appears on the marksheet.

- Screen: **Setup › COE › Examination Management › Evaluation & Marks**
  (`GET admin/coe/evaluation-marks`, menu 276)
- Permission: `coe_evaluation_marks`, checked on the route (`menu.permission`). Grant it to the
  TI role (`Training-Induction`) in Roles & Permissions.
- The TI also needs **`coe_faculty_examination_drive`** (menu "Examination Drive (Faculty)",
  where they set up a Director drive): without it the sidebar hides the page (the route itself is
  `auth` only). Grant it to `Training-Induction` in Roles & Permissions on every server.
- Figma: Sargam 2.0, page "Super Admin View", section **"Examination Drive for Training
  Section"** (node `2270:64416`). Frames: two "Evaluation & Marks" table versions and
  "Reviewer · OT profile" (`3089:25616`).
- Source requirement: the Record of Discussion (ROD) on the Evaluation & Marks flow (22 Nov 2026).

## Code

| Kind | Where |
|---|---|
| Controller | `app/Http/Controllers/Admin/COE/DirectorAssessmentController.php` (`index`, `review`, `save`) |
| Service | `app/Services/COE/DirectorAssessmentService.php` (all rules) |
| Shared rules | `ResultMarksService::isDirectorComponent()`, `examOver()`, `column()`, `entryDrives()` |
| Views | `resources/views/admin/coe/director_assessment/` (`index`, `review`, `styles`, `avatar`) |
| Routes | `routes/web.php`, the COE block: `evaluation-marks.index`, `.review`, `.save` |
| Tests | `tests/Feature/CoeDirectorAssessmentFlowTest.php` |

`EvaluationMarksController` remains only as the faculty-side mock (`faculty-evaluation-marks`,
sample data).

## The Director row (2026-12-03, replaces the name rule)

Tester: "component me director naming se kyu utha rhe ho, waise nhi uthana hai". A component is
**never** told apart by its name any more.

- A **Director Assessment drive** is still found by its exam type (Examination Type Master name
  contains "director", `ResultMarksService::isDirectorAssessment()`; kept by decision).
- **Every component the Training Section sets up on it is a faculty component**, whatever it is
  called ("Director Assisment", "Discussion", …): the faculty picked for it enters it on Result
  Entry, and it is **final on Approve** (no reviewer step; `col['reviewed']` is always false now).
  Mapped OTs only (roll number + the subject's UPC): `isDirectorPaper()` = any component of a
  Director drive.
- The **Director's own mark** goes on a row the system adds per subject once the drive is
  CC-approved (`DirectorAssessmentService::ensureRows()`, called on CC approve and by every results
  loader): `examination_drive_component_maps.source` = **`Training Section`**
  (`ExaminationDriveComponentMap::DIRECTOR_SOURCE`), max **100** (`DIRECTOR_MAX`), no faculty, no
  exam slot (opens with the drive's end date), weightage 0. It points at an inactive Component
  Master row "Director's Assessment (Training Section)" (`DIRECTOR_COMPONENT`), because
  `coe_evaluation_marks` needs a real component; that name is only used to find the row again.
  `isDirectorComponent()` = Director drive + that source.
- The row is **hidden by a global scope** (`HIDE_DIRECTOR`) from setup, CC, coordinates, exports
  and Subject Max Marks totals. Results ask for it:
  `ExaminationDrive::resultRelations()` (Result Entry, Evaluation & Marks, Compilation, Merit,
  marksheets), re-exam marksheets, the bells' redirects. Venue Allocation's raw queries skip it.
- Evaluation & Marks: one row per OT, the faculty components read-only, one **Director /100**
  input, Director remarks. Send to COE waits for all the OT's faculty marks.
- **Results count faculty marks + the Director's mark**: the Director row is a component of the
  drive like the others (Compilation, Moderation, Merit B = Grand Total, marksheet). Totals and rank
  only: the drive has no Pass / Fail (2027-01-01, see No Pass / Fail, no re-exam).
- Older data: marks saved under the 2026-12-01 flow (status 3 "faculty approved", or `review_marks`
  on a faculty component) are not converted by code; see the staging SQL in the commit / chat.

The sections below describe earlier rounds; where they speak of a "Director…" component, read
the Director row above.

## Setup (who does what)

1. **Masters, once:**
   - Examination Type Master: a type whose name contains **"Director"**, e.g. "Director
     Assessment".
   - Component Master: the faculty components (Discipline, Journaling, …) and one whose name
     contains **"Director"**, e.g. "Director's Overall".
2. **Admin**, Examination Drive: a drive with that exam type, **one per course** (2027-01-01, see
   below). There is **no Subject and Faculty Mapping** for it (2026-11-29): the form hides it, the server neither asks for nor keeps one.
   Once the drive is **Active** (created Active, or released from Draft), every Training Section
   user (holder of `coe_evaluation_marks`) gets a bell "Director Assessment Drive to Set Up"
   (type `exam_drive`, module `ExaminationDrive`, opens the setup page).
3. **Training Section setup** (Examination Drive → Complete Setup, the faculty setup page; the
   TI's list shows only Director Assessment drives):
   - pick the **Subject** (any active subject; a subject with components gets a tab),
   - add **several components**, each with its own faculty (and sub-coordinators) and the OTs
     they evaluate (roll numbers / Unique Participant Codes), as the faculty setup allows,
     the same OTs may be given to a different faculty on another component (one faculty per
     OT within a component; 2026-12-02),
   - **Director's Overall**: max marks and exam range, *Evaluation Through* = **Sargam 2.0**,
     so the Training Section enters it on Evaluation & Marks. With *Evaluation Through* =
     **Faculty** (2026-12-01) the component is the faculty's like any other: the faculty picked
     for it enters it on Result Entry (their OTs by assigned codes, else all), and Evaluation &
     Marks does not list it (`ResultMarksService::isDirectorComponent()` /
     `evaluatedByFaculty()`). Unset on older rows = Training Section.
   - the components' max marks count towards the subject's Subject Max Marks.
   Saving sends the drive to the Course Coordinator (`sendToCoordinator`, "set up by the
   Training Section"). A plain faculty cannot open it.
4. **Course Coordinator** approves the completed drive (as any drive). Reject tells the Training
   Section with the reason ("Director Assessment Drive Rejected"); they correct and save again.
   Approve tells them too, and locks their setup (`facultyLockMessage`, owner = Training
   Section on a Director drive). Admins are not locked. Faculty given a component enter its
   marks on Result Entry (their OTs only, by the codes assigned).
5. The course has roll numbers / Unique Participant Codes. They give the OT list.

### One per course (2027-01-01)

A course gets one Director Assessment drive. Create / Edit Examination Drive refuse a second one:
"This course already has a Director Assessment drive: “<name>” (<status>). A course can have only one."
(`ExaminationDriveController::assertOnlyDirectorDrive()`, inside the save with the course row locked, so
two saves at once cannot both pass).

- Every status counts, Draft to Closed, and every exam type named "Director…". Re-exam drives do not.
- Made by mistake: delete it, then create the new one. Once it is with the CC or approved it cannot be
  deleted or edited, as any drive.
- Another drive cannot be edited into a second one (exam type or course changed). The setup page never
  changes a drive's kind (`setupExamTypes()`).
- **Inside the drive** the Training Section may still set up several subjects. Each has its own Director
  row (out of 100), and all of them count in the total.
- **Courses that had several before keep them**, and each can still be edited. Their FC / Phase-I /
  Phase-II marksheets wait until the OT's assessment is final on every one of them, then add them all to
  the Grand Total (`MarksheetService::directorOf()`).

Tests: `CoeDirectorDriveSetupFlowTest::test_a_course_gets_only_one_director_drive`,
`test_a_deleted_director_drive_makes_room_for_a_new_one`.

## Flow

```
00 Faculty                  faculty components of the subject: marks entered + Approved on Result Entry
01 TI · Director assessment TI reviews each mapped OT (faculty marks read-only), enters Director's
                            marks + remarks, Send to COE (once that OT's faculty marks are all approved)
02 COE                      Result Compilation → Marks Moderation → Merit & Ranking (B) → Marksheet
```

**Faculty first, then the Reviewer, then moderation** (2026-12-01; this replaces the 2026-11-29
"no faculty marks needed"). The faculty components of the Director component's drive + subject
(every component the TI does not enter, `facultyMaps()`) are shown read-only on the list
("Faculty marks" column) and on the OT profile ("Faculty assessment" card): value when
approved, else Draft / Not entered / Exam not over, and who enters it. The TI may save a draft
at any time; **Send to COE / Approve refuses an OT until all its faculty marks are approved**
(`faculty_ready`; "Waiting for faculty marks", the error names the components). A subject with
no faculty component goes straight through. The "ready" bell still goes when the Director
column opens (the TI can draft meanwhile).

### Evaluation Through = Faculty: faculty → Reviewer → COE (2026-12-01)

A Director component set to **Faculty** (a faculty picked for it in setup) runs:

1. **Faculty**, Result Entry: enter and **Approve**. The mark goes to status **3
   `STATUS_FACULTY_APPROVED`** (`ResultMarksService` `col['reviewed']`): locked for the faculty
   (`isLocked()`, their Completed tab), **not final** (`isApproved()` false), so Compilation,
   Moderation and Merit wait. No "Marks Given" / COE bell yet.
2. **Training Section**, Evaluation & Marks (`row['reviewed']`): the OT is listed from the start
   (inputs disabled, "Waiting for faculty marks") and opens once the faculty approved. The TI
   gives **their own** Director marks and remarks, stored apart in `review_marks` /
   `review_remarks` (migration `2026_12_01_000001_add_review_marks_to_coe_evaluation_marks_table`):
   the faculty's `marks` / `remarks` are never changed and show in the faculty column / Faculty
   remarks. **Send to COE** (needs the TI's marks, or the faculty's AB, and the TI's remarks) →
   status 2 (final). `evaluated_by_faculty_pk` stays the faculty's; `approved_by` becomes the TI.
   **Results count the TI's marks** (`EvaluationMark::resultSource()` = `review_marks` ?? `marks`;
   used by Compilation, Moderation, Merit, re-exam). Without the migration a review save is
   refused with a message naming it (`ResultMarksService::reviewEnabled()`).
3. **COE**: Compilation, Moderation, Merit as usual; bells to COE and the OTs on Send.

Notify for Pending counts a status-3 mark as owed by the Training Section (TI reminder).
A Sargam 2.0 Director component still works as below (the TI enters it from scratch).

Another Director paper of the same subject is **not** one of a row's faculty components
(2026-12-03): it has rows of its own. A faculty-evaluated Director row shows (and waits for) the
plain faculty components plus its own paper. The list view groups the rows per OT (one row per
OT, a Director input per paper, one remarks box saved to each open paper), as in the Figma.

### When OTs show on Evaluation & Marks

A row appears for every OT × Director component when **all** of these hold:

- the drive is **Active** and **CC-approved** (`entryDrives()`)
- the drive's exam type contains "director", and so does the component's name
  (`isDirectorComponent()`)
- the component's exam is over (`examOver()`). That means its slot end
  (`proposed_end_at`, else `exam_end_at`) has passed, to the minute, or, with no slot, its end
  date (`exam_end_date`, `exam_date`, the drive's `end_date`) is today or earlier.

  An exam range ending "today 23:59" opens only after 23:59.
- the OT is **mapped** (2026-11-29): a roll number on the course **and** a Unique Participant
  Code for that subject (codes are per subject). An OT without the subject's code is not
  listed, and Save refuses marks for them. The row shows that subject's code.

### Table view (`index`)

- Filters: Course (**All Courses** by default: every Director assessment is listed), Examination
  (drive; named "Drive · Course" under All Courses), **Subject**, and Remove Filter. A wider
  filter clears the narrower ones. Tabs: **Pending** (not sent) and **Completed** (sent).
- Columns (Figma "Director assessment · Reviewer", 2026-12-01):
  - checkbox
  - Officer trainee (photo, name, `sno · code`)
  - Course / attendance (course · subject; Present, or Absent when a faculty mark is AB)
  - Examination (drive)
  - Source / faculty (the faculty components' Evaluation Through, e.g. Faculty / Sargam 2.0 /
    GYAAN, and who evaluates the OT)
  - **one column per faculty component** ("Journaling /50", read-only): the approved mark,
    "Not applicable" when absent, else Draft / Not entered / Exam not over, "—" when the
    component is not on that row's drive + subject
  - **Director /max** (input) and **Director remarks** (input; read-only on Completed)
  - Faculty remarks (the approved faculty marks' remarks)
  - Notices: "N Notices / M Memos", always shown (0 too), linking to the OT profile
  - Review status with **Review profile**
  The column-visibility key includes the component names (they change with the filter).
  Tester fixes (2026-12-02): the component columns and the Director header's max come from the
  rows **this tab shows** (another drive's component no longer appears; a name used with another
  max elsewhere keeps "/40"; with no common max each cell reads "10.00 / 40"). Absent shows as
  **Absent** in that component's own cell (Course / subject no longer carries one Absent for the
  row). The Director input's placeholder is always "0–max" (it read "AB" for an absent OT, which
  looked filled in); an absent OT on a reviewed paper gets "Absent (faculty): marks optional".
- Typing a Director mark or remarks and leaving the field saves a **draft**.
- **Approve** (header) sends the ticked rows to COE. Every ticked row needs marks; ticked rows
  without remarks get the one remark typed in the confirm dialog (rows with their own keep it).
- Download (Excel / PDF), Print, Columns and Search come from `CoeGrid`.

### OT profile (`review?key=&student=&course=&drive=&tab=`)

- **Band:** photo, name, code, course, subject · drive; a status chip (Pending TI review / Sent
  to COE); and the 2-step handoff bar (TI → COE).
- **← Previous / Next →** follow the table's order within the tab. The current OT stays in
  that list even after it is sent, so Next still works. After **Send to COE** a dialog offers
  **Next OT →**, or **Back to table** after the last one.
- **Notices & memos:**
  - notices from `student_notice_status` (`notice_memo = 1`)
  - memos from `student_memo_status` and active `discipline_memo_status`
- **Director's overall assessment:** marks (0..max) and remarks (required). Then **Save draft**
  or **Send to COE** (sticky bar). Leaving with unsaved typing asks first.

## No Pass / Fail, no re-exam (2027-01-01)

**A Director Assessment drive has marks, a total and a rank only**, whoever gave a low mark, the
faculty or the Director. Decided after a tester found an OT shown FAIL for a low Director's mark with
no re-exam to clear it. Replaces 2026-12-01, when the faculty components decided Pass / Fail and could
be sat again.

- **Result "-"** for every OT (`ResultMarksService::NO_RESULT`, set in `meritSheet()` when a drive has
  no Part A or qualifying column; null still means "not decided yet" and holds a marksheet back):
  Merit & Ranking and its exports (its Status filter offers no Pass / Fail on such a drive), the
  drive's own marksheet (general layout; without the "Qualifying marks is N%" note), Marksheet
  Generation, Verify, Verified Marksheet and My Marksheet.
- **No re-exam:** `ReexamService::refusal()` refuses the drive ("A Director Assessment drive has no
  re-exam."). The Re-exam button, the popup and the create request all ask it.
- **FC / Phase-I / Phase-II marksheets:** the course's Director's Assessment is added to the Grand
  Total only. Result and "*" are the subject drive's. An OT's marksheet still waits for their
  Director's Assessment, as the total needs it. COE Reports › Subject-wise Breakup of Marks does the
  same (`CoeReportData::breakup()`).
- **No Passing Marks** on the drive's setup page, the CC's Approve / View window, Coordinates &
  Components and their Download / Print (`driveViewModel()` `shows_passing`). A re-exam made before keeps
  its own.
- **Published marksheets** stay as they were (snapshot).
- **Re-exams made on a Director drive before** stay as they are and can be finished: setup, CC,
  Result Entry, re-exam result (own Pass / Fail on the faculty components), marksheet. No second one
  can be made. They hold no Director row: `ensureRows()` skips re-exam drives and
  `ExaminationDriveComponentMap::scopeWithDirectorRows()` (every results loader) leaves out one added
  earlier, with its marks; Evaluation & Marks lists main drives only. Merit's Re-exam filter and the
  Tabulation report put the re-exam marks in place of the re-sat components and keep the **main**
  Director's mark in the total.

Tests: `CoeDirectorAssessmentFlowTest::test_a_director_drive_has_no_pass_or_fail_and_no_reexam`,
`test_a_director_drives_old_reexam_stays_as_it_is`,
`CoeMarksheetTemplateFlowTest::test_the_director_assessment_neither_fails_nor_stars_a_marksheet`,
`CoeDirectorDriveSetupFlowTest::test_a_director_drive_shows_no_passing_marks`.

## Data mapping (no new table or column)

| What | Stored in |
|---|---|
| Director's marks | `coe_evaluation_marks.marks` on (drive, subject, Director component, student) |
| Director's remarks | `coe_evaluation_marks.remarks` (varchar 500; the Figma says 1000) |
| Draft / Sent to COE | `status` 1 Draft / 2 Approved; `approved_by`, `approved_at` = TI user |
| Who entered it | `created_by`, `modified_by` = TI user; `evaluated_by_faculty_pk` = null |
| Photo | `student_master.photo_path` → `storage/form-uploads/photo/…`; initials if missing |
| OT list | `ResultMarksService::participants()` (roll numbers / UPC of the course + batch) |

### Required on every server: `coe_evaluation_marks.remarks`

The Director's remarks need the `remarks` column. It first came from DBA DDL with no
migration, so a server where that DDL was never run (staging, 23 Nov 2026) failed with
`Unknown column 'remarks'`. The migration
`2026_11_23_000001_add_remarks_to_coe_evaluation_marks_table` now adds it. It is idempotent,
so it leaves an existing column alone, and its `down()` drops nothing. It runs the same as:

```sql
ALTER TABLE coe_evaluation_marks
  ADD COLUMN remarks varchar(500) NULL DEFAULT NULL AFTER is_absent;
```

Without it, the screens show "Saving is off on this server", and Save draft and Send to COE are
refused with that message instead of an SQL error. Faculty Result Entry also turns its Remarks
column on once the column exists (`ResultMarksService::remarksEnabled()`).

## Rules

- **Marks:** 0..max with up to 2 decimals. No `AB`. A blank value clears the mark.
- **Remarks:** at most 500 characters. Required to send.
- **Send to COE** needs, for each OT, the marks, the remarks, and every faculty mark of the OT on
  that drive + subject approved.

  It is **all or nothing**: one failing OT sends none and saves nothing.
- **Locked once sent.** Any later change is refused. There is no "unsend".
- Only Director components can be written through this screen. A faculty column is refused.
- Write path: the `save()` transaction with `lockForUpdate`; MySQL 1062 becomes "someone else
  saved".

## Effect on the rest of COE

- **Faculty Result Entry:** the Director component is never offered, even to COE staff or
  Super Admin.
- **Entry Ready bell (faculty):** skips the Director component.
- **Result Compilation → Notify for Pending:** faculty are reminded of their papers as before;
  a Director component's pending OTs (mapped, not sent) go to the **Training Section** (every
  holder of `coe_evaluation_marks`): one bell "Director Assessment Pending" listing paper, OT
  count and codes (type `coe_result_entry`; one paper: module `DirectorAssessmentPending`,
  reference = map id, opens that course / drive / subject; several: `DirectorAssessment`,
  reference = course). The reply names both ("2 faculty notified. 3 Training Section users
  notified…"). A Director paper whose exam is not over, or OTs without the subject's code,
  are given as reasons when nothing can be sent (`ResultMarksService::notifyTrainingSection()`,
  `DirectorAssessmentService::pendingOn()`).
- **Result Compilation:** it counts once sent. It is never "No faculty mapped", because
  `has_faculty` is true for it. A Director paper is owed only by **mapped** OTs, so its Pending
  / Evaluated counts and lists leave out OTs without the subject's code (`courseSheet()` `sits`).
  **Marks Given By** reads "Training Section (Director Assessment)"; the Participants List marks
  the column "by Training Section" and shows the **Director Remarks** beside it, for COE.
- **Marks Moderation:** the evaluator is named **"Training Section"**. With one evaluator, the
  moderated marks equal the raw marks.
- **Merit & Ranking:** part B. Merit is drive-wise (2026-11-27): the Director Assessment drive
  is ranked on its own (all its components, Director's Overall included). It is not added to
  a subject drive's Grand Total. An OT is ranked there only once **every** mark of that drive
  is approved (moderation is not waited for, 2026-11-30). No Pass / Fail there (2027-01-01).
- **Send to COE bells** (`notifySent()`, after commit, failures logged): every COE user
  (`ResultMarksService::coeUsers()`: Spatie role `COE` plus holders of `coe_result_compilation`,
  the sender included) gets "Director Assessment Sent to COE" (who, Subject — Component
  (Drive, Course): N OTs; type `coe_marks_given`, module `ResultCompilation`, opens Result
  Compilation), and each OT with a login gets "Marks Given": "Your Director assessment for …
  has been given by the Training Section" (no score; opens the dashboard), as a faculty
  Approve does.

## Bell: "Director Assessment Ready" (Training Section)

`DirectorAssessmentService::notifyReady()`: once a subject's Director column is open (drive
Active + CC-approved, exam over) with mapped OTs still to send, each holder of
`coe_evaluation_marks` (by role or directly) gets one bell per subject: type `coe_result_entry`,
module `DirectorAssessmentReady`, reference = the Director component map id; it opens Evaluation
& Marks on that course, drive and subject. No faculty marks are waited for. Sent when the CC
approves a drive whose Director exam is already over, and by the daily
`coe:notify-marks-entry-ready` (07:00). Never sent twice to the same user for the same subject.

## Open points

- Remarks max 500 (the column) vs 1000 in the Figma. 1000 needs DBA DDL.
- The Director component is recognised by name ("director"). A component named without it
  is treated as a faculty component.
- ROD point 5, one faculty or a faculty group per subject, is already covered by the drive's
  faculty and sub-coordinators. Nothing new was built for it.
