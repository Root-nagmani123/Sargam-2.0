# Sargam 2.0: COE (Controller of Examinations) module

LBSNAA training-management app. This file documents the **COE module**: how
examinations run, from setting up a drive to publishing marksheets. Use class and
method names to find code; line numbers drift.

## New functionality (latest first)

Each COE change gets a line here; the details live in its section below.

- **2027-01-01: One Director Assessment drive per course; no Passing Marks on its pages.** Asked by the user ("1 course ke
  liye ek hi director assessment"). Create / Edit Examination Drive refuse (422, naming the drive there is) a second one on a
  course, whatever the first one's status (Draft … Closed); a wrong one not yet with the CC is deleted first. Two saves at once
  cannot both pass (course row locked): `ExaminationDriveController::assertOnlyDirectorDrive()`. Re-exam drives are not
  counted. Inside the drive several subjects stay allowed, each with its own Director row (decided). Courses that already had
  several keep them ("Rehne do"; each can still be edited): their FC / Phase marksheets wait for every one of them and add
  them all (`MarksheetService::directorOf()`). Passing Marks are gone from a Director drive's setup page, CC Approve / View
  window, Coordinates & Components and their Download / Print (`driveViewModel()` `shows_passing`); other drives, and a
  Director re-exam made before, show them as before. No migration. Tests: `CoeDirectorDriveSetupFlowTest::test_a_course_gets_only_one_director_drive`,
  `test_a_deleted_director_drive_makes_room_for_a_new_one`, `test_a_director_drive_shows_no_passing_marks`.

- **2027-01-01: A Director Assessment drive has no Pass / Fail and no re-exam.** Tester: an OT with Presentation
  53 / 100 and Director's Assessment 34 / 100 was FAIL on Merit & Ranking, yet not on the re-exam list. Decided: such a
  drive has marks, a total and a rank only, its faculty components included (replaces the re-exam rule of 2026-12-01).
  Every OT's result there is "-" (`ResultMarksService::NO_RESULT`; null still means "not decided yet"): Merit (no Pass /
  Fail in its Status filter), the drive's own marksheet (also without the "Qualifying marks" note), My Marksheet, exports.
  **No Re-exam button** on the drive, and the server refuses one (`ReexamService::refusal()`). On FC / Phase-I / Phase-II
  marksheets the Director's Assessment adds to the Grand Total only: Result and "*" are the subject drive's; so is Pass /
  Fail on COE Reports' Subject-wise Breakup (`CoeReportData::breakup()`, which asked for both until now). Director
  re-exams made before stay as they are ("Rehne do"), with their own Pass / Fail; they hold no Director row
  (`ExaminationDriveComponentMap::withDirectorRows()`, `ensureRows()`), and Merit's Re-exam filter, which kept the main
  Director total and always said PASS, now agrees with the re-exam result, its marksheet and the Tabulation report.
  Published marksheets stay as they were. No migration. Details: `docs/coe-director-assessment.md` → No Pass / Fail, no
  re-exam. Tests: `CoeDirectorAssessmentFlowTest::test_a_director_drive_has_no_pass_or_fail_and_no_reexam`,
  `test_a_director_drives_old_reexam_stays_as_it_is`,
  `CoeMarksheetTemplateFlowTest::test_the_director_assessment_neither_fails_nor_stars_a_marksheet`.

- **2027-01-01: Freeze keeps the filters applied.** Tester: "After freezing applied filter got reset". Filters, search,
  sort and page live in the browser, and Freeze reloads the page. `CoeGrid.reload()` (`coe-grid.js`) notes them in
  `sessionStorage` (this tab, used once, 60 s) and the page's next `CoeGrid.init()` puts them back; an ordinary visit or
  refresh opens clean as before. A filter stays applied even when the action took its last row away. Used after an action
  on a row: Unique Participant Code (Freeze / Delete Selected), Venue Allocation (Freeze, Unfreeze, Delete, invigilators),
  My Question Paper (Faculty) and COE's Question Paper (Unfreeze); Roll Numbers and one OT's codes never reloaded. A filter
  the page handles itself is named in `keep`. Generate, Import and Map Seating Plan still reload plainly (the new rows may
  be outside the filter). Also Venue Allocation's **Course Name** filter matched nothing (the cell reads
  "FC-101 2026 (2026)"): it now reads `data-va-course`. View / JS only. Checked in headless Chrome.
- **2027-01-01: Duty Pay rates: every change is in the history; an Active rate is no longer hidden by a deactivated
  one.** Tester. A changed rate / pay basis with the **same effective date** now archives the old rate (it was
  overwritten, so the history showed nothing); only changed remarks stay in place. Rate revision history also lists
  deactivations ("700 → Deactivated", the day, who), newest first. `DutyPayService::rateOn()`: a deactivated rate with a
  later effective date made a rate saved after it read "No rate"; now a rate saved after the deactivation applies.
  A deactivated rate has **Activate** (tabs are **Active / Deactivated**; a replaced rate shows only in Rate revision history; `rates.activate`, `DutyPayService::activate()`), only while its
  role has no Active rate: the same rate is saved anew from its own effective date, the deactivated row stays as history.
  Changes overwritten before this cannot be shown (only in `laravel.log`, "COE duty rate saved"). No migration. Tests:
  `CoeDutyPayPagesTest::test_a_new_rate_archives_the_old_one_and_shows_in_the_history`,
  `test_a_rate_saved_after_a_deactivation_applies_from_its_own_earlier_date`,
  `test_a_deactivated_rate_can_be_activated_again_while_the_role_has_no_active_rate`.

- **2027-01-01: A re-exam starts with no component approved by the CC.** Tester: on a re-exam the CC saw
  "1 of 1 components approved" and no date inputs. Create Re-exam copied the main drive's `cc_approved_at` /
  `cc_approved_by` (since 2026-12-18); `ReexamService::create()` now clears them with the dates, so the CC gives
  the re-exam's date and time and approves it. No migration. Re-exams created before keep the copied approval until
  the CC rejects them (or it is cleared in the DB: `cc_approved_at` earlier than `coe_reexams.created_at`). Tests:
  `CoeReexamFlowTest::test_a_reexam_starts_unapproved_so_the_cc_gives_its_date`.

- **2026-12-30: Duty Pay: its own sidebar section, live from the COE module.** Figma "COE Duty Pay": Setup ›
  COE › **Duty Pay** (after Reports): Duty Pay Settings, Invigilation Duty Report, Honorarium Report
  (`admin/coe/duty-pay/…`, `CoeDutyPayController`, `DutyPayService`, views `admin/coe/duty_pay/`, permission
  **`coe_duty_pay`**, no role granted; **migrations `2026_12_30_000002_add_coe_duty_pay_menus`,
  `2026_12_30_000003_create_coe_duty_pay_tables`**). Decided with the user:
  - **Rates** (`coe_duty_rates`): the per-session roles **are Venue Allocation's** (`DutyPayService::roles()` /
    `invigilationRoles()` read `INVIGILATOR_ROLES`: same key, label, order; today Chief Invigilator / Assistant Invigilator / MTS),
    so a role added there shows in the rate dropdown, filters and reports with no Duty Pay change. Plus **one** extra
    role, **Evaluation (answer sheets)** (per script, every subject; Hindi evaluation dropped 2026-12-31), on while
    `DutyPayService::WITH_EVALUATION = true` (false = Venue Allocation's roles only; saved rates kept). One Active per role; a new rate (effective after the current one) archives the old, which
    keeps pricing duties dated before it; same effective date = a correction, the old rate archived (2027-01-01). Deactivate: no rate from that day
    (duties price 0, flagged); earlier duties keep it. **Applicable to is read-only**, read from Venue Allocation's `INVIGILATOR_ROLES` (now public; Chief = its employee groups, Assistant / MTS = its designations; evaluation = the evaluating faculty; `DutyPayService::applicableTo()`), not picked per rate (`designation_pks` left unused) and no filter.
  - **Payment rules** (`coe_duty_pay_rules`, saved on change): only "Pay only completed sessions" changes an
    amount (else a "Per session (all notified)" rate pays upcoming sessions too); the others are stored only.
  - **Session** = a person in a role in a room of a **frozen** seating plan (`coe_seat_plan_venue_invigilator_members`);
    notified on = freeze date, priced at the rate in force then; **completed once the exam date has passed**
    (no invigilator attendance exists; Cancel Duty already removes the person). Report: month (exam date) /
    course / examination / role, grouped per person + role + course + examination; Upcoming / In progress / Completed.
  - **Payment status** (Figma "Invigilation Duty Report › Payment status", `coe_duty_payments.status` 1 Paid / 2 Pending /
    3 Unpaid, no row = **Not updated**; **migration `2026_12_31_000001_add_status_to_coe_duty_payments_table`**, also
    `coe_duty_payment_logs`, one row per change): every person with an amount payable in the month (all courses; Course /
    Examination / Duty role pick whose rows show) + a **Payment status** filter, KPI cards Total / Paid / Pending / Unpaid,
    "N selected · Rs. X" bar with **Mark Paid** (payment date, mode `PAYMENT_MODES`, batch reference), **Mark Pending**
    (bill / file no. sent to Accounts), **Mark Unpaid** (reason `UNPAID_REASONS` or typed), each with a confirmation
    tick; a row's status chip / Update opens the same for one person. Any status may change to any other
    (`setPaymentStatus()`, `POST duty-pay/invigilation-duty/payment-status`); Paid keeps the amount payable then (a
    later change shows "now due"). Saves refresh the page in place (`dpDone` → `dpLoad`).
  - **Honorarium** (course, examination, duty type): invigilation sessions at the **role-wise** rate + answer
    scripts = approved (status 2 / 3), not-absent marks with `evaluated_by_faculty_pk` at the one Evaluation
    rate in force on the approved date. Category Faculty when a faculty_master row links the person.
  - Signatories from Signature Master (UDC / AAO / COE): name + the row's signature image (data URI,
    `DutyPayService::signers()` [name, role, image]; no row / file = a blank line to sign; the shared
    `signatures` partial takes the image as a 4th item and skips "Digitally signed" when no date). The PDF
    draws the image only when GD is loaded. PDF / Excel = Sargam master export with a closing (Grand) Total row (a `_total` row, not counted in Total Records); the PDF adds amount in words + the signatories (`renderMasterExport(..., $footer)`), Excel does not
    (`duty-pay/{page}/export/{format}`), Print = the sheet. Filters (Select2, caption + value as Figma) apply on change **without a page refresh** (`dpLoad()` fetches the page and swaps `#dpPage`, address kept in step; page scripts are delegated, `dp:loaded`); started on jQuery ready, after `custom.js`'s `$(".select2").select2()`, which otherwise wraps them in a second empty box. The design copies under Reports (Honorarium, Invigilation Duty Report, Duty Pay Settings) are **removed** (2026-12-31: `CoeReportController::REPORTS`, their views, and the menu rows by **migration `2026_12_31_000002_remove_duty_pay_pages_from_coe_reports_menus`**; `2026_12_21_000003` no longer makes them).
  Tests: `CoeDutyPayPagesTest`. Dev demo data: `php8.2 artisan db:seed --class=CoeDutyPayDummySeeder` (drive "DEMO Duty Pay – Mid-Term Exam", course 41; `->clean()` removes it).

- **2026-12-30: COE Reports: Subject-wise Breakup of Marks and Final Marks Tabulation read live data.** Asked by
  the user, on the new Figma frames (4331:43941, 4331:44249); the other reports are still design only
  (`CoeReportController::LIVE`). Data: `COE\CoeReportData` over Result Compilation (`courseSheets()`) and
  `merit()`; Active and Closed main drives, re-exam marks never applied (no "Re-exam marks applied" chip).
  Both list every OT; a mark not approved shows "—" and those OTs come last. **Breakup** (its exam schedule
  table is gone): subject totals, Total (A), Director Assessment (B) = the course's Director's Assessment drives
  summed as the marksheet does, Grand Total, ICT / Hindi ("NA" when the drive holds no such paper), Pass /
  Fail. Its **order is on A + B**, so it can differ from Merit & Ranking, which ranks each drive on its own
  marks; OTs not fully approved come last. The first column is "#", a running number, not the rank (user). OT Code on both is `student_master.generated_OT_code`, not the UPC. **Tabulation**: one column per component, Merit's order, Service
  filter. Filters reload the page (`?course=&drive=&service=`). PDF (mPDF, A3 above 12 components) and Excel:
  `GET reports/{report}/export/{pdf|excel}` (`reports.export`, permission `coe_reports`, logged "COE report
  download"). The sidebar names it "Final Marks Tabulation (Component Wise)" (**migration
  `2026_12_30_000002_rename_coe_final_marks_tabulation_menu`**, run on dev by `--path`; the page title stays).
  Tests: `CoeReportsPagesTest`.

- **2026-12-30: Result Entry (Faculty): OMR marks come by a button, Fetch OMR Marks.** Asked by the user:
  not on opening the page (replaces the pre-fill of 2026-11-23). The button is in the header, on Pending
  only and only when a component on the sheet has Evaluation Through = OMR (`hasOmr`). A click reads the
  verified sheets as they are now (`GET faculty-result-entry/omr-marks`, `faculty-result-entry.omr-marks`,
  `FacultyResultEntryController::omrMarks()`, `OmrMarks::scores()`, read-only), fills the Marks boxes of the
  rows the filters show (every page) and **saves them as a draft at once** (the same `save`, only those cells,
  remarks kept), so they stay after a reload. Clicking again brings newly verified sheets and changed scores.
  `coe_evaluation_marks.from_omr` records that a mark came from the sheet (**migration
  `2026_12_30_000001_add_from_omr_to_coe_evaluation_marks_table`**, run on dev by `--path`; set only in
  `ResultMarksService::save()`, scores re-read by the server; any other changed mark = typed): such a mark is
  updated, or removed when its OT has no verified sheet any more (the sheet's roll number was corrected to
  another OT), **without asking**, and named in the message. A typed mark (or one fetched before the column) is
  replaced / removed only on "Replace" / "Remove". Absent / Not marked OTs, scores above the max and
  approved marks are left; a message counts each. Tests:
  `CoeOmrMarksFlowTest::test_omr_marks_come_on_fetch_not_when_the_page_opens`,
  `test_fetched_marks_stay_after_a_reload_and_a_changed_score_can_be_fetched_again`,
  `test_a_mark_moves_when_the_sheets_roll_number_is_corrected`,
  `test_a_saved_mark_remembers_whether_it_came_from_the_omr_sheet`.

- **2026-12-30: Re-exam sheet: who qualified and when, and the qualifying marks note.** COE team; decided: the
  re-exam flow stays as it is (own sheet, Pass / Fail only, main marksheet unchanged). Each subject passed in the
  re-exam reads "Pass *" with "* <Subject> Qualified in Re-examination held on 24.07.2026" below (the subject's
  approved slot, else exam date; row / snapshot `held_on`, `ReexamMarksheetService::heldOn()`), and "Note: Qualifying
  marks is N% in each subject." replaces the Remarks line. Sheets published before get only the note. Tests:
  `CoeReexamResultFlowTest::test_the_sheet_names_the_subject_qualified_and_the_reexam_date`.

- **2026-12-30: General marksheet: a note instead of the Remarks line.** COE team. The general (dummy) layout
  prints "Note: Qualifying marks is 50% in each subject." (the OT's service percentage, 25 for Bhutan services)
  where the blank "Remarks: ____" was (replaces 2026-11-19); View, Print and PDF, published ones too (it is in
  the template). FC / Phase-I keep "Note: Pass marks 50% in each subject."; Phase-II unchanged.
  View only.

- **2026-12-30: Marksheet: "*" beside the marks not qualified, note "* Did not qualify".** Tester. A subject
  gets the "*" as soon as **one of its components** is below the passing marks (the rule that makes the result
  Fail), even when its total is above; also Hindi / ICT (_and the Director's Assessment until 2027-01-01_). General (dummy) layout: beside
  the component. The starred marks are red (`.ms-fail`, in `show` and `pdf`). Phase-II: beside the part (its FC / Phase-I parts only from marksheets published since). The
  note prints below the table only when a "*" does. Merit rows carry `failed` (column keys), marksheet rows /
  snapshots `failed` (`MarksheetService::failedParts()`); View, Print and PDF. Marksheets published before stay
  as they were; re-exam marksheet unchanged. Known: the general and Phase-II layouts do not print Hindi / ICT, so
  a Fail only there shows no "*". No migration. Tests:
  `CoeMarksheetTemplateFlowTest::test_a_failed_subject_is_starred_with_the_did_not_qualify_note`.

- **2026-12-30: COE Reports: Re-examination Tabulation is live.** Course / Examination (re-exam drive) filters, PDF,
  Excel, Print (`ReexamTabulationReport`, `ReexamTabulationReportController`). One row per OT whose re-exam result is
  in; re-sat subjects show the re-exam's approved marks, main marks and Revised Total as Merit & Ranking's Re-exam
  filter (moderated where saved). Signatures of both live reports: `ReportSignatures`. No migration. Rules:
  `docs/coe-reports.md`. Tests: `CoeReexamResultFlowTest::test_the_tabulation_report_*`.

- **2026-12-30: COE Reports: Director's Assessment Marks is live.** Was Figma sample data. Course / Examination /
  Service filters, PDF, Excel, Print (`DirectorAssessmentReport`, `DirectorAssessmentReportController`). Marks =
  Result Compilation's approved ones (not moderated, decided), only OTs with every mark approved; OT Code =
  `generated_OT_code`, never the UPC; the three signatures come from Signature Master. No migration. Styles of the
  live reports only: `coe-reports-live.css`. Mapping and rules: `docs/coe-reports.md`. Tests: `CoeDirectorAssessmentReportTest`.

- **2026-12-29: Marksheets: View & Verify Selected opens any number of marksheets.** Tester (server): ticking a
  whole course gave Apache's "Request-URI Too Long", as every ticked OT was in the address (about 500 OTs fit in
  8190 characters). The ticked OTs are now posted as one comma-separated field `codes`
  (`POST marksheet-generation/verify`, `marksheet-generation.verify-selected`, `MarksheetController::verifySelected()`;
  opening signs nothing). Verify Document's Download / Print send `codes` too (one field per OT was cut off at
  PHP's `max_input_vars`, 1000; `ots[]` still accepted). The GET page stays for a single marksheet (`?first=`). Signing
  rules unchanged. Tests: `CoeMarksheetFlowTest::test_a_whole_course_is_opened_in_verify_document_by_post`.

- **2026-12-28: Examination Drive: a Topic per component.** Free text next to Components on the faculty
  setup page and the admin's Map Faculty (optional, max 255; not sent = kept, blank = cleared), stored in
  `examination_drive_component_maps.topic` (**migration
  `2026_12_28_000001_add_topic_to_examination_drive_component_maps_table`**). Shown on Coordinates &
  Components (and the re-exam's Main Exam table), the CC's Approve / View window and every Download / Print
  of those pages. A re-exam copies the main drive's topic, locked. Venue Allocation shows it too, read-only (list
  column, Map Seating Plan, Add / Edit Invigilators, View / Edit / Print / Download). Also on every
  COE screen that lists a component: My Invigilation Duty, My Exam Seat (the OT sees it once frozen), the three
  question paper lists + editor card, Attendance Records, Result Entry (+ Excel template; import ignores it),
  Moderation, Compilation (`topicLines()`), Participants List and Merit (under the component's header), Evaluation &
  Marks, OMR exams. Not on: marksheets (client's printed formats), subject-only screens (UPC, Mapping, Subject Max
  Marks), bells, Question Paper Logs. Column-visibility keys bumped. Tests: `CoeDirectorDriveSetupFlowTest::test_a_component_takes_a_topic_and_every_setup_view_shows_it`.

- **2026-12-28: Seating plans draw the podium and entrance where the room's Excel puts them.** Tester
  (Ambedkar Hall: SPEAKER is on top, was always drawn at the bottom). `SeatLayout::readExcel()` `marks`,
  stored in `layout_grid` (`entrance` / `podium` = top | bottom); older uploads read theirs from the saved
  Excel (`marksOf()`), no re-upload. View / Edit / Print / My Exam Seat / Laptop & Scriber Seats. Row letters
  unchanged (bottom = A). Details: `docs/coe-room-seat-layout.md`. Tests: `CoeRoomSeatLayoutTest`.

- **2026-12-28: Map Seating Plan: the dialog no longer gets stuck unscrollable.** Select2 locks its
  scrolling parents while a list is open and on close unlocks only those that still overflow (sub-pixel
  compare, so it depended on browser zoom); picking a drive could leave the lock on. The dialog (and
  Add / Edit Invigilators) now drops every `scroll.select2` lock on `select2:close`. View only. Checked
  in headless Chrome.

- **2026-12-26: Scriber's Master: Scriber Name comes from `employee_master`.** Add / Edit Scriber's name
  is a searchable dropdown of the Active employees ("Name (Designation)", posted as `employee_pk`);
  picking one fills Phone Number (`mobile`, only if 10 digits) and Email ID (`email`, else
  `officalemail`), both still editable and asked for when the record has none. The name is copied,
  no employee link is stored (no new column). An edit whose name matches no single Active employee keeps its saved
  name (`KEEP_NAME`). Tests: `CoeScriberMasterFlowTest`.

- **2026-12-24: Room Master: a room's own seating layout (Excel).** Tester point
  "seating plan as per the layout of each hall". Add / Edit Room upload an Excel only (decided: no image; a
  desk = D or its label, L / S = laptop / scriber desk, desks = Total Capacity; template = Vivekanand Hall
  as on the hall plan; labels row + number across the row from the right, e.g. F29); kept on `coe_venue_seat_layouts` (`layout_grid`, `layout_file`;
  `layout_image` unused; **migration `2026_12_24_000001_add_layout_columns_to_coe_venue_seat_layouts_table`**).
  Seat maps (View / Edit / Print / My Exam Seat, Laptop & Scriber Seats) and seat labels follow it
  (`SeatLayout`, `seatLabel($n, $venueId, $planPk)`): only plans the room joins after the upload; plans
  made before keep their hall (`SeatLayout::forPlan()`).
  Details: `docs/coe-room-seat-layout.md`. Tests: `CoeRoomSeatLayoutTest`.

- **2026-12-24: A question paper is read from the disk once.** Optimization report #8.
  `QuestionPaperStorage::contents()` calls only `get()` (no `exists()` first): the `local` disk has
  no `throw` option, so a missing file still gives null. Same for every caller (viewer, editors,
  Rajbhasha's Translate, the evaluator's Answer Key); paper HTML is still cleaned on every read and
  never cached. No screen change.

- **2026-12-24: Faculty setup: Examination Type and Term columns before Exam Mode.** Tester. The
  component table of Map Faculty to Examination Drive (`facultySetup`) has an **Examination Type** and a
  **Term** dropdown on every row, before Exam Mode: they are the **drive's own** (as the Examination Drive
  list shows them), the same on every row (changing one row changes them all; a new row takes them).
  Offered: active rows + the drive's own (`setupExamTypes()` / `setupTerms()`), "Select" = none. A
  Director drive is offered only Director types and has no "Select" (required), any other drive no
  Director type, so the page never changes a drive's kind. Save sends `drive_exam_type` / `drive_term`
  (`saveComponents`, `sometimes`), written to `examination_drives.examination_type_master_pk` /
  `term_master_pk` when changed; the admin Map Faculty page sends none, a re-exam has the columns
  disabled (kept). No migration. "Select" for Term (no term) needs
  `2026_12_23_000001_make_term_optional_on_examination_drives` to have run (dev: not yet).

- **2026-12-24: Medal & Prize Management: Award Master (Settings) design page.** **No Figma frame**: built in
  the style of the other Medal & Prize screens from what they say about it (FC 18 · Phase-I 6 · Phase-II 8
  awards; nominated by COE result-based / Training Induction / CRS). `medal-prize/award-master`
  (`coe_medal_prize`, `MedalPrizeController::awardMaster`, view `award_master`): KPIs, tabs by course type,
  awards table (criteria, nominated by, winner type, positions), Add / Edit Award dialog (Edit fills it from
  the row; "Computed from" only for COE result-based). Design only: FC rows are the awards of the drive frames,
  Phase-I / II rows are samples matching their counts; Save / Deactivate say "Coming soon". Create Award
  Drive's "Manage in Award Master" now opens it. **Migration `2026_12_24_000001_add_coe_award_master_menu`**
  (menu row under the container; run on dev by `--path`). Tests: `CoeMedalPrizePagesTest::test_award_master_lists_each_course_types_awards_as_the_drives_count_them`.

- **2026-12-23: A component's Exam Type takes up to 100 characters.** Tester (staging): saving a
  component with the new master type "Written and Viva Voce" (21 characters) gave SQLSTATE 1406 "Data
  too long for column 'exam_type'": `examination_drive_component_maps.exam_type` was varchar(20) (from
  2026-10-15), the Component Exam Type Master takes 100. **Migration
  `2026_12_23_000002_widen_exam_type_on_examination_drive_component_maps`** (varchar(100), nullable
  kept; rollback refused while a name is longer than 20; run on dev / staging by `--path`). No code change.

- **2026-12-23: Venue Allocation invigilators: three roles, each listing its own employees.** Client
  (query supplied). Add / Edit Invigilators has **Chief Invigilator**, **Assistant Invigilator** and
  **MTS** only (the "Invigilator" role is gone; rows saved with it are no longer read, shown or counted).
  Every role holds an `employee_master` row (`employee_pk`), active only (plus whoever a room already
  holds): Chief = `emp_group_pk` 1 Group A-Gazetted / 1004441159 Group B-Gazetted (2026-12-24, decided
  with Ali sir; was 1 / 2, Group B(NG) dropped), Assistant = `designation_master_pk` LDC 1463984278 / UDC
  1830666402 / Assistant 1581299329, MTS = 1053070059 (`INVIGILATOR_ROLES` `groups` / `designations`,
  `roleOptions()`; the dialog JSON sends `people` per role, `busy` = day => [employee pks]). Chief /
  Assistant rows saved before as a faculty (`faculty_pk`) read as that faculty's `employee_master_pk`
  (`invigilatorsOf()`, `whereEmployee()`); a faculty with none drops out. One role per person per room
  and one room a day now span all three roles. Login = the employee pk (My Invigilation Duty, Cancel
  Duty, bells). Tests: `CoeVenueAllocationFlowTest` (invigilator tests use employees).

- **2026-12-22: Venue Allocation seats only the OTs given to the paper's faculty.** Tester: Map Seating
  Plan's Select Roll Number offered the whole course (559) though drive setup gave the faculty a few OTs.
  Each paper now seats the OTs its Faculty / Sub-coordinators were given at drive setup (roll numbers or
  the subject's UPC; `ResultMarksService::paperStudents()`, null = every OT: no evaluator, or one with no
  codes, as on Result Entry / Attendance Records). `drive()` sends them as the component's `only` (the
  dialog already narrowed re-exams with it); OT Count / Laptop Required / the picker = the OTs any paper
  of the drive seats. `checkManualRooms` and `allocationInput` (system seating, "every OT needs a seat")
  use the same set (`seatedOnly()`: re-exam OTs, else the paper's). Plans mapped before are unchanged.
  Tests: `CoeVenueAllocationPaperOtsTest`.

- **2026-12-23: Medal & Prize Management (design pages).** Figma "Award Drives, Review & Prize Winners List
  (COE)" and "Section Nominations – Training Induction & CRS". **Design only, as COE Reports**: Figma sample
  data in the views, nothing read or saved; buttons that would save / send / download show "Coming soon"
  (`data-rep-soon`), buttons that open another designed screen open it (Publish & Notify → the "published"
  dialog; CRS Send to COE → the locked "sent" state, in the browser only). `MedalPrizeController`, views
  `admin/coe/medal_prize/` (own `layout`, reuses the `rep-*` cards / chips / tables / A4 sheet of
  `coe-reports.css`, plus `public/css/coe-medal-prize.css`). COE (`coe_medal_prize`): **Award Drives**
  (`medal-prize/award-drives`, + Create Award Drive), the drive's **COE review** (`…/award-drives/review`,
  tabs by nominator, Return Nomination), **Prize Winners List** (`medal-prize/prize-winners`). Sections
  (`coe_section_nominations`, or `coe_medal_prize`): **Section Nominations** and **Published Lists**
  (`medal-prize/nominations`, `…/published-lists`, `?section=ti|crs`; a Training Induction / CRS tab stands in
  for Figma's prototype-only "Switch profile"). Award Master (Settings): see 2026-12-24.
  **Migration `2026_12_23_000002_add_coe_medal_prize_menus`** (container + 4 menus, both permissions, no role
  granted; run on dev by `--path`). Tests: `CoeMedalPrizePagesTest`.

- **2026-12-23: Component Exam Type Master; Exam Type no longer depends on Exam Mode.** Tester: on the
  faculty setup, Exam Mode Online offered only "Online Objective / Online Descriptive". Now Exam Mode
  (Online / Offline / Offline & Online) and Exam Type are independent; Exam Type lists the active rows
  of the new **Component Exam Type Master** (COE › Master Data, after Examination Type Master;
  `admin/coe/component-exam-type`, `ComponentExamTypeController`, DataTable `ComponentExamTypeMasterDataTable`,
  shared master page; model `App\Models\COE\ComponentExamType`, table `coe_component_exam_type_master`):
  **MCQs, Descriptive, Presentation, Group work/exercise, MCQs and Descriptive**. Not the drive's
  Examination Type Master. The component still stores the type's **name** in
  `examination_drive_component_maps.exam_type`; a rename is carried to those rows; deactivated = no
  longer offered (a component that has it keeps it, `componentExamTypes()`); delete only inactive and
  unused. Rules decided: **answer key = MCQs only** (`AnswerKey::isObjective()` →
  `ComponentExamType::takesAnswerKey()`; "MCQs and Descriptive" takes none); **Venue Allocation:
  Offline + MCQs takes no invigilators, Online + MCQs no Assistant Invigilator**
  (`takesNoInvigilators()` / `rolesNotTaken()`; "Offline & Online" + MCQs takes all roles). MCQs can't
  be renamed or deleted. The mode/type match check on save (`examTypesFor()`) and
  `COMPONENT_EXAM_TYPES` are gone. **Migration `2026_12_23_000001_create_coe_component_exam_type_master_table`**
  (run on dev by `--path`): table + 5 types, old values converted (Online / Offline Objective → MCQs,
  Online / Offline Descriptive → Descriptive), menu + permission `coe_component_exam_type_master` (no
  role; route `auth` only, as the other masters). Tests: `CoeComponentExamTypeFlowTest`.

- **2026-12-23: Create / Edit Examination Drive: Term is optional, like Examination Type.** Tester.
  No `*` on Term, no "Select a term." check; `store` / `update` validate `term` `nullable` (an active
  term, or the drive's own, when given) and save NULL when empty. Examination Type was already
  optional (2026-11-19). **Migration `2026_12_23_000001_make_term_optional_on_examination_drives`**
  (drops NOT NULL on `examination_drives.term_master_pk`, FK kept; run on dev by `--path`). Screens
  show "-" for a drive with no term. Tests:
  `CoeDirectorDriveSetupFlowTest::test_examination_type_and_term_are_optional`.

- **2026-12-22: Question paper lists: row actions in a fixed grid.** Tester: on My Question Paper
  (faculty) the Action cell laid up to 7 buttons in one strip (Pending Verification), each row
  centred differently, stretching the table. Now a grid of 78px columns, left-aligned and the same
  width on every row, so a button keeps its place down the table and many actions wrap: **faculty
  4 wide** (7 actions take two lines), **Rajbhasha's My Question Paper and COE's Question Paper 3
  wide** (at most 3 actions there; on COE's list Unfreeze shows only when published, so the Print
  buttons sit one column further left on other rows). One rule in `coe-admin.css` on `#qpfTable` /
  `#qpTable` / `#qplTable` (`--coe-act-cols`). Buttons and their rules unchanged. View only.

- **2026-12-22: Faculty setup's Tentative Exam Range picker colours days that already have an exam.**
  Tester (drive 116). In the start / end date pickers, a day holding another exam of the course is
  light orange (`.fedc-exam-day`), and its tooltip lists them ("Exam already set: Law — Written
  (Marksheet test) 10:00–13:00"). The exams counted are those Save's clash check compares with
  (`slotClashError()`): components of the course's drives that are not Closed, other drives and
  other subjects (the subject open on the page is left out, its rows being edited), by the CC slot,
  else the tentative one (`slotStart()` / `slotEnd()`); a row with no times is not shown. At most
  62 days per slot are coloured. View data `examDays` (Y-m-d => labels) from
  `ExaminationDriveController::courseExamDays()`; flatpickr `onDayCreate`. Display only: Save's
  rules unchanged. No test (dev DB has no timed component).

- **2026-12-22: FC / Phase-I marksheet: Hindi and ICT rows only when the drive holds them.** Tester:
  a drive with no Hindi / ICT paper still printed "Hindi (Qualifying) 50 NA" and "ICT 50 NA". Now
  `marksheet/templates/_summary.blade.php` prints a qualifying row (Hindi, ICT / Computer Module) only
  when the marksheet's `summary.qualifying[paper].max` is set (the drive holds that paper), with that
  max; "NA" still shows for an OT with no mark on a held paper. The template's fixed max (50 / 75) is
  no longer printed (replaces 2026-12-08 "max printed from the template, when not held"). View only;
  the PDF download and published snapshots follow (same view). Tests:
  `CoeMarksheetTemplateFlowTest::test_a_qualifying_paper_prints_only_when_the_drive_holds_it`.

- **2026-12-22: Signature Master "DEPUTY DIRECTOR" counts as COE.** Tester (staging): PREMKUMAR VR's
  row there is saved as DEPUTY DIRECTOR (his HR designation; dev: COE-Incharge), so nobody was COE: the
  faculty's "Who can see your answer Key" tick read "COE-Incharge — Not assigned in Signature Master"
  (disabled), and he could not sign marksheets as COE. Alias `'DEPUTY DIRECTOR' => 'COE'` in
  `MarksheetService::SIGNATORY_ALIASES`: every Active Deputy Director row in Signature Master is a COE
  signer and a COE-Incharge tick. Code only, no data change.

- **2026-12-22: Question Paper Approval (CC): a simple Approve message.** Tester. The confirm reads
  "Approve question paper?", the paper (code · Subject — Component) and "Paper and answer key will be
  visible to:" with one viewer per line (`AnswerKeyAccess::labels()`, row `data-coe-viewers`; COE tick =
  "COE-Incharge — PREMKUMAR VR", his Signature Master designation). Success: "Question paper approved."
  Text only (`cc_question_paper/index.blade.php`, `CcQuestionPaperController::approve`).

- **2026-12-22: New menu Question Paper / Answer Key View, by person, not role.** Tester: two users
  with the role UDC both saw COE's Question Paper list, though only one is the UDC of Signature
  Master. Decided: a new page under Question Paper Management (after Question Paper Approval (CC)),
  `admin/coe/question-paper-key-view` (`KeyViewQuestionPaperController`, `KeyViewPaperService`, view
  `key_view_question_paper/index`): the papers the faculty ticked **this person** for in "Who can see
  your answer Key", **frozen and approved by the CC** only; **View Original / Translated Paper** opens
  the View Question Paper page straight away (set cards, Question Paper | Answer Key), logged "Answer
  Key View". Who: COE-Incharge / UDC / AAO = the Active Signature Master people
  (`AnswerKeyAccess::ticksOf()`), **Rajbhasha** = who holds `coe_my_question_paper_rajbhasha` (also on
  the tester's ask), Super Admin (every such paper). Opened by person: the route has no
  `menu.permission`, the controller checks `AnswerKeyAccess::opensKeyView()` (403 otherwise), and the
  menu's permission `coe_question_paper_key_view` is **given to no role**: the sidebar adds it per
  person (`AnswerKeyAccess::menuPermissionsOf()`, merged in `MenuService::buildMenus()` and both
  `SidebarController` builders). Rajbhasha opens the original here **without the OTP** (the paper is
  frozen, CC-approved and they were ticked). Papers saved before the choice and descriptive papers
  are not listed. COE's Question Paper list is unchanged (still by role). **Migration
  `2026_12_22_000001_add_coe_question_paper_key_view_menu`** (menu row + permission; not run on dev
  yet). Tests: `FacultyQuestionPaperUploadTest::test_question_paper_answer_key_view_lists_a_persons_ticked_papers_not_by_role`.

- **2026-12-22: OMR marks reach Result Entry as the sheet's Score.** Tester (drive 113, exam 42,
  +4 / −1, max 10): 3 right and 7 wrong showed Score 5.00 on the OMR results page but 1.25 on
  Result Entry (12.5% × the exam's max 10). Decided: Result Entry pre-fills **`sheets.score`**, the
  OMR page's Score column, not scaled to the exam's or the component's max marks (replaces 2026-12-17
  (2) "Marks /max"). Negative → 0, above the component's max → not filled, a saved mark wins (all
  unchanged). A mark already saved or approved keeps its value. `OmrMarks::scores()`. Test:
  `CoeOmrMarksFlowTest::test_the_mark_is_the_omr_sheets_score` (that class's tests that build a
  Result Entry sheet need `coe_exam_attendance`, i.e. migration `2026_12_19_000001`).

- **2026-12-21: Enter adds the next question on the faculty's question paper editor.** Tester: adding a
  question was not smooth (removing was). In a question's text cell (Add Question Paper / Edit Original
  Paper / Edit & Self-Translate, `$setsEditor` = `ADD_QUESTIONS`), Enter still gives a new line; **Enter
  again on that empty line** (anywhere in the question, e.g. above the Hindi placeholder line) drops the
  empty line and adds a question below, as + Question does (renumbering, later sections going on from
  it, section heading, answers moving; decided: "Enter on an empty line", like a list in Word). The new
  question (also from + Question) opens with "Type question N here." selected, so typing replaces it.
  Template HTML white space (indentation, line ends) is not a line (`linesOf()`; it made the first
  Enter add the question). Shift+Enter, Ctrl+Enter, an Enter on a line with text, the number / marks
  cells, Set B … previews and the Answer Key tab keep the plain Enter. **Rajbhasha does not add questions** (decided:
  the translation keeps the original's questions; Translate / Edit Translated Paper unchanged).
  `question_paper_editor.blade.php` `enterAddsQuestion()` (Summernote `onKeydown`), `linesOf()`,
  `dropEmptyLine()`, `trimEmptyEnd()`; `editQuestion(add, target)`. Browser only, no server change.

- **2026-12-21: "Who can see your answer Key": the COE Section ticks are the people in Signature Master.**
  Tester: the ticks named roles and every holder of the role saw the paper. Now the three ticks read
  **COE-Incharge — PREMKUMAR VR**, **UDC (COE Section) — GAURAV DUTT PANT**, **AAO (COE Section) —
  ARVIND GOYAL** (dev): the Active Signature Master rows of that designation (`MarksheetService::signatoryOf()`,
  aliases count), and only those people (login `user_id` = `employee_master_pk`) open a ticked paper
  on COE's Question Paper list; **Spatie roles COE / UDC / AAO no longer count** there. Decided: (1)
  "LDC (COE Section)" became **COE-Incharge** (same key `coe`, no data change); (2) the tick follows
  Signature Master **now** (a new UDC sees what was ticked before, the old one no longer); (3) several
  Active rows: all of them, names joined; none: the tick reads "… — Not assigned in Signature Master"
  and is disabled (a saved tick stays). Names show on Add Question Paper / Edit pages, Update Access,
  the CC page, the CC bells and the logs (`AnswerKeyAccess::labelOf()` / `options()` / `people()`,
  read once per request, `forget()`). Evaluating Faculty / Rajbhasha and papers saved before the choice
  (NULL: everyone on COE's list) unchanged. The people still need `coe_question_paper` to open COE's
  list (dev: `arvind.goyal`, `premkumar.vr` do not hold it). Locked note now "Not selected by the
  faculty for you". No migration. Tests:
  `FacultyQuestionPaperUploadTest::test_the_answer_key_is_seen_only_by_whom_the_faculty_ticks`.

- **2026-12-18: CC approves component by component; Exam Drive Date Confirmation redesigned.** Figma
  "Exam Drive Date Confirmation" (Examination Drive (CC) → Approve). Header: Drive Name, Course, Service,
  Examination Type, Term, Academic Session, Drive Dates, Status (the Passing Marks rule card is gone; each
  component's Passing Marks with Bhutan's stays in the table). Components: a tick per row + Select all,
  **Proposed Exam Date & Time** = Date + Start time + End time (one day; a slot saved over several days
  opens on its start day), buttons **Cancel / Save Draft / Save Draft and Approve selected**. Decided:
  **per component**: `PUT cc-examination-drive/{id}/draft` (`ccDraft`) saves the slots entered
  (`proposed_start_at` / `_end_at`; a half-filled one refused), approves nothing; `…/approve`
  (`ccApprove`, `approve[]` = component row ids; without it every component, as before) saves the slots
  and approves the ticked ones (each needs a slot, entered or saved as draft), which are then **locked**
  (slot shown as text, ✓ badge, ignored if sent again). The drive becomes Approved (dates from all slots,
  faculty bells, entry-ready bells) **only once every component is**; until then it stays Pending at CC
  ("(2 of 3 components approved)" in the details' Status). Same checks on every slot (course / re-exam
  dates, clashes with the course's other drives and among the drive's own slots, approved ones included).
  Reject clears every component's approval. New columns `examination_drive_component_maps.cc_approved_at` /
  `cc_approved_by` (**migration `2026_12_18_000002_add_cc_approved_at_to_examination_drive_component_maps_table`**,
  run on dev by `--path`; components of drives already approved are marked approved). A draft slot is
  stored where the approved one is, so screens that read the CC slot (re-exam day check, clashes) see it.
  Not changed: a faculty re-save while pending keeps the approvals. **A component's question paper opens
  once that component is approved** (`QuestionPaperService::toRow()`: drive approved **or** the component's
  `cc_approved_at`), and its subject faculty get **"Examination Drive Component Approved"** ("Re-Examination
  Component Approved"; module `ExaminationDriveApproved`, opens My Question Paper; "The Course Coordinator has
  approved Law — Oral Presentation (exam …) of <drive>. You can now create the question paper for this
  component.", `notifyComponentsApproved()`; not on a Director drive). The last approval still sends the
  drive's "Examination Drive Approved" bell. Tests:
  `CoeReexamFlowTest::test_the_cc_saves_a_draft_and_approves_component_by_component`.

- **2026-12-18: OMR Edit exam: "Mark key on OMR sheet" (header) only with Answer key type = System.**
  Tester: it showed with Manual upload picked. The header button (`#markKeyBtn`) is hidden unless the
  **System** radio is picked (server: `old('key_source')`, then the radios' `show()`), so after a failed
  key sheet upload the user picks System to click the key on the sheet. The exam page's **OMR sheet**
  button (design / print) is unchanged. View only. Test: `CoeOmrEvaluationFlowTest::test_the_omr_pages_render_inside_sargam`.

- **2026-12-18: Examination Drive: Academic Session must be a 4-digit year; no SQL in the error popup.**
  Tester (staging): "ewdsad" gave a raw SQLSTATE 1366 popup (the column is MySQL YEAR, the rule was
  `string|max:10`). Create / Edit now validate `bail|required|digits:4|integer|between:1901,2155`
  ("Academic Session must be a year of 4 digits, e.g. 2026."; `SESSION_MESSAGES`); the field takes
  digits only (max 4). The drive page's error popups (create / update, delete, re-exam) show the
  server's message only for a 4xx answer, else a general "Could not … Please check the details and try
  again." (`edcError()`), so a server error's text (SQL) never shows there. Note: the staging server shows
  SQL in errors because it runs with `APP_DEBUG=true`. Tests:
  `CoeDirectorDriveSetupFlowTest::test_academic_session_must_be_a_year_and_never_reaches_the_database_as_text`.

- **2026-12-18: OMR New / Edit exam offers only CC-approved examination drives.** Tester: the
  Examination drive list showed pending and not-sent drives too. `DriveCourseLink::all()` now gives
  `approved` (`cc_status` = approved) per drive; `ExamController::masterData()` keeps only the component
  rows of approved drives (the edited exam keeps its own link, `$keepMap`), so Drive / Subject / Component
  list only those. Saving a component of a drive not approved is refused ("This examination drive is not
  approved by the Course Coordinator yet. Only approved drives can be linked.", `approvedDrive()`); an
  exam linked before keeps its link. Closed drives that are approved still show. Tests:
  `CoeOmrEvaluationFlowTest::test_new_exam_offers_only_cc_approved_drives_and_refuses_another`.

- **2026-12-18: OMR: a scan must be the current print of the exam's own sheet design (version mark).**
  Tester: after the design (logo, heading, text …) is changed and saved, scans of sheets printed
  before must be refused at upload. Layout fit cannot see a text / logo change, so every print of a
  custom design (`SheetDesignController::printCustom`) now carries a **sheet version mark**: 16 small
  squares on the top marker line between the corner marks (start + 14 bits + stop, `SheetDesign::VERSION_*`,
  `<g data-omr-version>`), version = `SheetDesign::version($design, $logo)` (crc32 of the design merged
  with defaults, keys sorted at every level since the JSON column reorders nested keys, + the logo's md5
  when the logo box is on; **the exam date is not in it**, so a design adopted from another exam keeps
  its version). `OmrEngine::process()` returns `version` (`readVersion()`: present / value / fills;
  null for the legacy geometry). `Exam::sheetVersionProblem()`: no mark → "Not the current print of this
  exam’s OMR sheet: it has no sheet version mark …", other version → "… printed from an older version of
  the design (…; sheet version X, current Y) …". Refused at upload (`UploadController::chunk`, sync image
  scans: deleted, 422, logged "not the current print of the sheet"), else `ProcessOmrSheet` fails the
  sheet with the same text. **Sheets printed before this change have no mark and are refused: print
  them again** (switch off with env `OMR_SHEET_VERSION_CHECK=false`, `omr.sheet_version_check`). The
  standard LBSNAA sheet (no custom design) is not checked; a key sheet upload (`saveKey`) is not checked;
  a new logo changes every custom exam's version. Test fixtures `tests/fixtures/omr/custom_sheet_{marked,unmarked}.jpg`
  (new-sheet defaults, no logo, 150 dpi). Tests:
  `CoeOmrEvaluationFlowTest::test_a_scan_of_an_older_print_of_the_custom_design_is_refused_at_upload`.

- **2026-12-18: OMR key sheet printed from another sheet design is named, and the exam can take it.**
  Tester (exam 234, standard sheet): a key sheet printed from exam 21's 10-question design read
  "no answer was found" (fit 0.016). `ExamController::saveKey` now checks a key scan whose fit is below
  `Exam::MIN_FIT` with `Exam::otherExamLayout()` (as answer sheets, 2026-12-17) and says "it was printed
  from the sheet design of the exam “X” (exam #N)" / "it is the standard LBSNAA sheet …"
  (`keyLayoutProblem()`); the key is not changed. The edit page then shows **Use the sheet design of “X”
  for this exam** / **Use the standard LBSNAA sheet** (flash `key_other_layout`), which posts
  `adopt-design` with `back=edit` and returns to the edit page to upload the key again. Tests:
  `CoeOmrEvaluationFlowTest::test_a_key_sheet_printed_from_another_design_names_it_and_the_exam_can_take_that_design`.

- **2026-12-21: Question Paper Approval (CC): the ticked users see the paper and key only after Freeze +
  CC approval.** Tester. An objective paper whose faculty made the "Who can see your answer Key" choice
  (`QuestionPaper::isGated()`: key + `answer_key_viewers` not NULL) is now shown to the ticked users
  (paper **and** key) only once it is **frozen and approved by the course's Course Coordinator**
  (`ccApproved()`). Decided: (1) Freeze with someone ticked (`needsCc()`) sends it to the CC
  automatically (`cc_status` pending, bell "Question Paper for CC Approval", module `CcQuestionPaper`);
  (2) **new page Question Paper Approval (CC)** (`admin/coe/cc-question-paper`, `coe_cc_question_paper`,
  menu + Faculty-role grant by **migration `2026_12_21_000002_add_coe_cc_question_paper_menu`**;
  `CcQuestionPaperController`, `CcPaperService`): only the papers of the courses the user is CC of
  (`CourseCoordinatorService::coursePksFor`; Super Admin sees all, read-only), View Original /
  Translated (the View Question Paper page, key included), **Approve** / **Reject** (remarks required,
  max 500), each once (pending only), logged (role "Course Coordinator", "Approved by CC" / "Rejected
  by CC"), bell to the faculty; (3) rejected = the ticked users never see it; COE's **Unfreeze**
  clears it and the next Freeze asks the CC again; (4) **COE list: a role not ticked never opens a gated
  paper** (no See Attachment / Print, `locked` note, 403 on the page / JSON;
  `AnswerKeyAccess::paperOnCoeList()`), a ticked one after approval; (5) **Rajbhasha** still sees the
  paper to translate, the key only if ticked and approved; (6) **Evaluating Faculty** (ticked) get the
  paper and key after approval: the Answer Key page now has Question Paper | Answer Key, opening on the
  key (`startOnKey`). The paper's own faculty and Super Admin always see both. Descriptive papers and
  papers saved before the choice: unchanged. Columns `question_papers.cc_status` / `cc_remarks` /
  `cc_decided_by` / `cc_decided_at` (**migration `2026_12_21_000001_add_cc_approval_to_question_papers_table`**,
  run on dev by `--path`). The lists show "CC approval pending" / "Approved by CC" / "Rejected by CC: …"
  (`ccNote()`: faculty Comments, COE under the status). A paper frozen before this with ticks reads as
  pending. **Update Access** (same day, tester): on My Question Paper (faculty) a Published paper with
  an answer key has an **Update Access** button: a popup with the five ticks (current ones ticked, at
  least one) and **Send to CC** (`POST faculty-question-paper/{paper}/access`,
  `FacultyQuestionPaperController::updateAccess`, `QuestionPaperService::updateAccess()`): the ticks are
  saved, `cc_status` goes back to pending, so **nobody ticked sees the paper or key until the CC
  approves again** (decided), bell "Question Paper Access Updated" to the CC, logged "Access Updated"
  (the ticks). Allowed whatever the CC's state (pending / approved / rejected); not on a paper that is
  not published. Known: a gated paper with **nobody ticked** is never opened on COE's list (not even Print)
  and goes to no CC. Tests:
  `FacultyQuestionPaperUploadTest::test_a_frozen_paper_goes_to_the_cc_and_the_ticked_users_see_it_only_once_approved`,
  `test_the_answer_key_is_seen_only_by_whom_the_faculty_ticks`.

- **2026-12-21: View Question Paper is a page, set by set, with Question Paper | Answer Key.** Design
  "View Question Paper". Every View Original / Translated Paper (and See Attachment) on the faculty's,
  Rajbhasha's and COE's Question Paper lists, and the evaluating faculty's **Answer Key** on
  Evaluation & Marks Entry, open a page (was the `paper_viewer_modal` popup / the key dialog):
  breadcrumb + back, the Course / Examination (Subject — Component) / Term / Total Marks card, one
  card per set ("Ready", "N questions • M marks", Master Paper / Unique question order / Own
  questions / Selected preview; none for a single paper), **Question Paper | Answer Key** (only
  when a key comes to that viewer), then the selected set alone. Decided: **same functionality, only
  the UI** — who sees the paper / key, Rajbhasha's OTP pass (used up by the page's request: a reload
  asks a new OTP), logging, watermark, cover, no print / copy, COE's Print (all sets + key) unchanged.
  The evaluator's page shows the cards and the key only, in a new tab (unsaved marks stay). Routes
  `GET faculty-question-paper/{paper}/view/{which}`, `my-question-paper/{paper}/view/{which}`,
  `question-paper/{paper}/view/{which}` (which = original|translated), `faculty-result-entry/
answer-key/{map}/view`; each checks as its JSON does and renders only the shell
  (`ShowsPaperInViewer::paperPage()`, view `admin/coe/paper_view/show`); the paper comes from the
  existing JSON, which now adds `sets` / `sets_mode` (`QuestionPaperStorage::viewSets()`: letter,
  questions, marks, html, key per set; `AnswerKey::renderSet()`; `PaperSets::stats()` = JS
  `stats()`, keep in step); `content` unchanged. JS `CoePaperViewer.page()`. The popup is removed
  (`partials/paper_viewer_modal`, `CoePaperViewer.open()` and its modal-only CSS deleted). Tests:
  `FacultyQuestionPaperUploadTest::test_view_question_paper_is_a_page_showing_the_paper_and_its_key_set_by_set`.

- **2026-12-18: Rajbhasha's Translate Question Paper offers no OMR Answer Sheet template.** Tester.
  Standard / Multi-Section / Case Study only (`MyQuestionPaperController::templates()` =
  `FacultyQuestionPaperController::TEMPLATES` without `omr`; a draft saved with `omr` reopens with no
  template ticked). The faculty's pages keep all four. Screen only.

- **2026-12-18: The faculty chooses who can see the answer key.** Figma "Question Paper" (2796:25835):
  under the set cards of an objective paper (Add Question Paper / Edit Original Paper / Edit &
  Self-Translate) a row **Who can see your answer Key**: LDC (COE Section), UDC (COE Section), AAO
  (COE Section), Evaluating Faculty, Rajbhasha; **nothing ticked to start with** (decided: only whom the
  faculty ticks sees it). The row stands where the Shuffle / Keep linked options were: those two are
  **no longer on the screen** for faculty or Rajbhasha, in either mode (tester, screen only: they stay
  in the page hidden, `d-none`, with their saved values, on by default, so Sets B … are made as before).
  Real control (decided):
  LDC = Spatie role **COE**, UDC / AAO = their roles (decided "LDC is COE"; **since 2026-12-21 COE-Incharge /
  UDC / AAO = the people in Signature Master**, roles no longer count); on COE's Question Paper
  list (View Original / Translated, print) the key shows after the paper only to a ticked role;
  **Rajbhasha** sees it (read-only on Translate, after View Original / Translated) only when ticked
  (replaces 2026-12-17's "never" for those papers); **Evaluating Faculty** get an **Answer Key**
  button on Evaluation & Marks Entry (Faculty) for each component they evaluate whose paper has a key
  (`GET faculty-result-entry/answer-key/{map}`, `FacultyResultEntryController::answerKey`, read-only
  modal, logged "Answer key · Result Entry"). The paper's own faculty and Super Admin always see it.
  The paper flow is unchanged (decided). Stored in `question_papers.answer_key_viewers` (**migration
  `2026_12_17_000001_add_answer_key_viewers_to_question_papers_table`**, run on dev by `--path`, JSON
  list of `coe` / `udc` / `aao` / `evaluator` / `rajbhasha`; posted as `key_viewers`, also kept in a
  draft). A paper saved before (NULL) keeps the old rule: everyone on COE's list, not Rajbhasha, not
  evaluators; its editor opens with LDC / UDC / AAO ticked. Code: `App\Support\COE\AnswerKeyAccess`.
  Tests: `FacultyQuestionPaperUploadTest::test_the_answer_key_is_seen_only_by_whom_the_faculty_ticks`.
  Dev DB note: `model_has_permissions` has its primary key on `permission_id` only, so one permission
  can be held directly by one user only; tests give permissions through a role.

- **2026-12-18: Attendance Records: COE marks exam attendance; Result Entry reads it from there.**
  Replaces the 2026-12-17 link to the timetable attendance module (decided: that module no longer
  feeds Result Entry). New screen **COE → Examination Management → Attendance Records**
  (`GET/POST admin/coe/attendance-records`, `AttendanceRecordController`, `menu.permission:coe_attendance_records`;
  menu row and the role grant are made in the UI). One row per OT × paper (Roll Number, OT Name - OT
  Code, Course, Subject / Component + drive, Exam Date, Present / Absent radios, Remarks), Active /
  Archived tabs by course (`CourseMaster::activeRunning`), filters Course / Subject / Component
  (reload) and Attendance (on screen), Download CSV / Excel / PDF, Print, Reset the data, "Mark the
  rest Present" (ticks unmarked rows shown, not saved), **Save Attendance Details** (JSON, only
  changed rows, all or nothing). Papers: every component of an Active + CC-approved drive (re-exams:
  their OTs) **from the exam's day** (slot start, else `exam_date`, else drive start;
  `ResultMarksService::attendanceColumns()` / `examStarted()`), not the Director row. An OT whose
  marks the faculty approved is **locked** (decided; re-checked under lock on save). Stored in the new
  `coe_exam_attendance` (drive + subject + component + OT, `status` 1 Present / 2 Absent, `remarks`;
  no row = not marked; **migration `2026_12_19_000001_create_coe_exam_attendance_table`**), model
  `COE\AttendanceRecord`, rules in `ExamAttendance` (`forColumns`, `sheet`, `save`). Result Entry
  is unchanged otherwise (Absent = AB / "Not applicable", Not marked = draft on Approve) and gained an
  **Attendance** filter (on screen). `coe-grid.js` exports a radio cell as the picked one's
  `data-label`. Tests: `CoeResultManagementFlowTest::test_coe_marks_attendance_on_attendance_records`,
  `test_attendance_comes_from_attendance_records_and_unmarked_ots_stay_drafts`
  (`tests/Feature/Concerns/MarksExamAttendance` now writes `coe_exam_attendance`).

- **2026-12-18: Venue Allocation: several Chief / Invigilator / Assistant per room.** Add / Edit
  Invigilators' Chief Invigilator, Invigilator and Assistant Invigilator cells are dropdowns with a
  checkbox per name (Select2 multiple, list stays open, names as chips); no limit (decided). MTS stays
  one per room (`INVIGILATOR_ROLES` `max`). Stored one row per person in the new
  `coe_seat_plan_venue_invigilator_members` (room, `role`, `faculty_pk` | `employee_pk`; **migration
  `2026_12_18_000001_create_coe_seat_plan_venue_invigilator_members_table`**, which copies the old
  rows); `coe_seat_plan_venue_invigilators` is left in place, no longer read or written. Read through
  `VenueAllocationController::invigilatorsOf()` (room => role => [pks]). Request: a role as a pk or a
  list of pks. Rules unchanged otherwise: one role per person in a room, one room a day, Offline
  Objective none, Online Objective no Assistant. The header picker ticks a person into every room of
  the subject where free (unticking takes them off again). **Frozen plan:** nobody assigned can be
  taken off (no × on their chip), people can be added to any role (MTS only when empty), so Edit
  Invigilators is offered on every frozen row (was: only with an empty role, which no longer means
  "someone cancelled"); each added person gets "Invigilation duty assigned". Cancel Duty removes only
  that person. View / Print list one line per person (Print: a signature row each). Tests:
  `CoeVenueAllocationFlowTest::test_a_room_takes_several_chief_invigilators_and_assistants_but_one_mts`,
  `test_a_frozen_plan_keeps_its_invigilators_and_takes_more`.

- **2026-12-17: Result Entry: attendance comes from the attendance module.** _(Replaced 2026-12-18: COE marks it on Attendance Records; the timetable is no longer read.)_ Faculty Result Entry
  no longer takes Present / Absent from the faculty. `ExamAttendance::forColumns()` reads the OT's
  attendance on a **timetable session of the drive's course + the component's subject on the exam
  day** (CC slot, else Tentative Exam Range, else `exam_date`..`exam_end_date`; a session overlapping
  the exam time first, then the newest) from `course_student_attendance`: `'3'` = Absent, `'1','2','4'
..'7'` = Present, `'0'` / no row = **Not marked** (decided). The Attendance column is read-only
  (Present / Absent / Not marked; tooltip says whether the timetable has no session at all). Absent
  there → the mark is AB (input disabled; typed marks ignored; any save gives AB to every open cell of
  an absent OT); 'AB' for anyone else → 422; a draft AB saved before is cleared. **Approve locks only
  OTs whose attendance is marked**; a Not marked OT keeps its marks as a **draft** (`save()['held']`,
  told in the reply and the confirm) until the attendance staff mark it in the attendance module
  (COE does not; decided), then the faculty approves it. Import ignores the file's Attendance column
  (template shows it, grey). No exam has a timetable session on dev yet, so every row reads Not marked
  there. Tests: `CoeResultManagementFlowTest::test_attendance_comes_from_the_attendance_module_and_unmarked_ots_stay_drafts`;
  tests that enter marks mark attendance first (`tests/Feature/Concerns/MarksExamAttendance`,
  `attendFor()` / `postMarks()`).

- **2026-12-17: Faculty saves the question paper as a draft before uploading.** Tester: writing every
  set and its answer key in one go is too much. Add Question Paper / Edit Original Paper / Edit &
  Self-Translate (`$setsEditor` pages only) have **Save as Draft** beside Upload Paper, and Cancel's
  "Discard?" popup offers **Save as Draft & Leave**. The draft keeps everything as it stands, half done
  or not: every set (different questions: each set's paper), mode / count / options / orders, the
  answers marked so far (null = not yet), the ticked template and which sets are still the template
  untouched (`pristine`: per set `'template'` / `'copy'` while still as loaded, else null, so they reopen
  as Pending). None of Upload Paper's checks (only "not all
  blank"); no version, no status change, no bell; logged as **Draft Saved** (`QuestionPaperLogger::DRAFT_SAVED`).
  Reopening the page opens on the draft with "Opened on your draft saved on …"; Upload Paper deletes it.
  Stored server-side, no table / migration (decided: not the browser, the paper is confidential):
  `local` disk `coe/question-paper-drafts/{owner}/{paper}-{add|self|translate}.json`, HTML cleaned on
  write and read; a draft is tied to the paper as it was (`QuestionPaperDrafts::basis()`: its version) and
  dropped when the page opens on a changed paper. Routes `POST faculty-question-paper/{paper}/draft` and
  `…/self-edit/draft` (`throttle:30,1`), allowed only where the page itself is (row editable /
  `selfEditable()`). **Rajbhasha's Translate Question Paper has it too** (tester: "same on the Rajbhasha
  side"): the translation so far, Set A or set by set (the sets stay the paper's; sets still the
  faculty's untouched copy reopen as not translated), per translator (owner `rajbhasha-<user id>`,
  paper = `question_papers.id`), tied to the version **and** the translation file (dropped once the
  translation is replaced, e.g. the faculty's Edit Translated Paper), refused once sent; Upload Paper
  deletes it; `POST my-question-paper/{paper}/translation/draft`, `MyQuestionPaperController::saveDraft()`.
  The faculty's Edit Translated Paper has no draft. Code: `App\Services\COE\QuestionPaperDrafts`,
  `FacultyQuestionPaperController::storeDraft()` / `withDraft()`, editor `draftPayload()` / `saveDraft()`.
  Tests: `FacultyQuestionPaperUploadTest::test_a_half_done_paper_is_saved_as_a_draft_and_opens_again_until_it_is_uploaded`,
  `test_a_draft_made_on_an_older_version_of_the_paper_is_dropped`,
  `RajbhashaQuestionPaperTest::test_a_half_done_translation_is_saved_as_a_draft_set_by_set_until_it_is_uploaded`.
  Same day, tester: a new set (Different questions; a set added, or the mode switched) opened as an
  empty page when no template was ticked (Edit Original Paper, Edit & Self-Translate, a reopened draft).
  It now starts from the ticked template, else the first one (Standard) (`newSet()`); unticking the
  template on purpose still gives a blank page.

- **2026-12-17: Faculty adds / removes questions; the answer key follows.** Tester: a template has 10
  questions, the faculty wants 15, and the answer key must show 15. Add Question Paper / Edit Original
  Paper / Edit & Self-Translate (the faculty's own paper, `$setsEditor`; never Rajbhasha's Translate or
  Edit Translated Paper, which must keep every question) have **+ Question / − Question** in the
  editor toolbar (decided: toolbar, not per-row buttons). + adds a numbered row below the question
  the cursor is in, shaped like it (number cell, "Type question N here." / Hindi placeholder, the
  (a)–(d) line when that question has options, its marks cell); − removes that question with its
  subparts after a confirm, refused for a section's only question. Then every question is numbered
  again in order (a table whose first question was 1 restarts at 1, others continue) and the section
  heading's "(10 × 2 = 20 Marks)" / "(… अंक)" follows the count (decided; the header's Maximum Marks is
  left to the faculty). Each answer moves to its question's new number (answers are kept by table +
  number), also on Undo / Redo (`K.ops` in the editor); a new question is unmarked, so its set card
  reads Pending. Same questions: Sets B … orders are drawn again (counts changed). Browser only:
  the server reads the paper as uploaded (no PHP twin, no migration). Code: `coe-paper-sets.js`
  `addQuestion()` / `removeQuestion()` (`numberOf` exported), `question_paper_editor.blade.php`
  `editQuestion()` / `followUndo()`, CSS `.coe-qp-qbtn`.

- **2026-12-17: OMR marks reach Result Entry: roll numbers without separators, marks as the OMR exam shows.**
  Testing drive 533: (1) Sargam roll numbers carry "-" ("MC--001") but a sheet bubbles only letters
  and digits (roll prefixes are A–Z / 0–9, `SheetDesign`), so it reads "MC001" and **no sheet ever
  matched** an OT. `OmrMarks` now matches on `OmrMarks::rollKey()` (letters and digits, upper case)
  on both sides; two OTs equal after that get no OMR mark. (2) _(Replaced 2026-12-22: Result Entry takes the sheet's Score again.)_ Result Entry took the raw `score`
  (questions right × marks), while the OMR exam shows and passes on **Marks /max** (`Exam::scaledMarks()`,
  percentage × the exam's max marks): 4 of 10 right on a 90-mark paper pre-filled 4, the OMR page said 36. Now the same as the OMR page (raw score only when the exam has no max marks). Tests:
  `CoeOmrMarksFlowTest::test_a_sheet_matches_the_roll_number_without_its_separators`,
  `test_the_mark_is_the_omr_exams_marks_out_of_its_max`. (3) New / Edit Exam: **Answer key type** (`key_source`):
  **Manual upload** (scanned key sheet), **Input** (typed main / series keys), **CSV** or **System**
  (click the answers on the OMR sheet; on create the designer opens after Create); list `$keySources`
  in `exams/form.blade.php` (comment a line out to hide a type). Only the
  picked section is shown and sent (disabled fieldsets), and only it changes the key
  (`ExamController::saveKey`): the rest of the key is kept, fitted to the question count (it used to be
  rebuilt from the typed boxes, so a save without them would wipe it). A request without `key_source`
  reads every way, as before. Test:
  `CoeOmrEvaluationFlowTest::test_only_the_picked_answer_key_type_changes_the_key`. (4) Key sheet
  upload messages (tester: 0 answers read showed as a green "Key sheet read" listing all 150 questions,
  and the empty key replaced the old one): **nothing read = an error** (red `err`, "The answer key sheet
  could not be read: no answer was found … The key was not changed."), the key and the earlier key
  sheet kept; success reads "Answer key uploaded: N of M answers read into the main key." and names at
  most 10 questions ("… and N more"). The key sheet is stored under a new name, so the old one is
  deleted only after the new one reads. Test:
  `CoeOmrEvaluationFlowTest::test_an_unreadable_key_sheet_is_an_error_and_keeps_the_key`. (5) **A scan
  printed from another exam's sheet** (tester: "does not match the layout … score 0.016"; the sheet's
  header named another exam): when no layout of the exam fits (`Exam::MIN_FIT` 0.22), `ProcessOmrSheet`
  tries the other exams' current designs and the standard sheet (`Exam::otherExamLayout()`: the exam it
  matched last first (cache `omr:other-layout:<exam>`, a day), then the same course, then the newest; at
  most 15 layouts within 20 s, ~1.5 s each; stops at fit ≥ 0.5) and names it in the error ("… lines up
  with the OMR sheet of the exam “X” (exam #N) …"; `Sheet::printedForOtherLayout()` reads it back). The
  failed sheet's page then offers **Use the sheet design of “X” for this exam** / **Use the standard LBSNAA
  sheet** and **Open “X”**: `POST omr/exams/{exam}/adopt-design` (`ExamController::adoptDesign`, `from` =
  exam id or `standard`): copies that design (the replaced one kept as an earlier layout; not when
  switching to standard), sets the question count to it, fits the key, reads the failed sheets again,
  logged. Test:
  `CoeOmrEvaluationFlowTest::test_a_scan_of_another_layout_is_refused_at_upload_and_a_failed_sheet_can_take_its_design`.
  (6) **Checked at upload** (tester: the error came only after processing; decided: refuse the file):
  `UploadController::chunk`, an image scan read during the upload (`omr.queue_connection` sync, the
  default) that fails the layout check is **deleted, not kept**, and answers 422 with the reason, shown in
  red on that file's row ("Not this exam’s OMR sheet: it was printed from the exam “X”. Upload it to that
  exam, or change this exam’s OMR sheet design …"; standard sheet / no match variants); logged. PDFs (split
  into pages) and a non-sync queue are not checked at upload (they fail as before). A refused row's
  message spans the row (`omr.css` → `omr-scoped.css`, regenerated with `omr/tools/scope-css.php`). The
  sheet-page button of (5) still serves sheets that fail later (Retry failed after a design change).
  (7) **No Marks /max or Pass / Fail on the OMR exam results page for now** (client: the marks go to
  the faculty's Result Entry, Pass / Fail comes later from Merit & Ranking): the page's Marks /max and
  Result columns, the header's "pass …" and the CSV export's Marks (component scale) / Max marks
  (component) / Passing marks / Result columns are hidden behind `omr.show_marks_and_result`
  (env `OMR_SHOW_MARKS_RESULT`, default off; code kept). Result Entry still gets the marks. Test:
  `CoeOmrEvaluationFlowTest::test_the_results_page_and_export_leave_out_marks_and_result_unless_switched_on`.

- **2026-12-17: Rajbhasha translates in the set cards; the answer key is never shown to Rajbhasha.**
  Tester: Rajbhasha's Translate page showed one paper, not the sets the faculty sees. (1) Rajbhasha's
  **Translate** and the faculty's **Edit Translated Paper** show the faculty's set cards, **locked**
  (count, mode and the two options disabled; hint "Set by the faculty: the sets cannot be changed
  here."; view data `translationSets` = `QuestionPaperService::editorSetsFor()`, blade `$setsLocked`,
  JS `SETS_LOCKED`). Same questions: Set A (master) is translated, Sets B … are read-only previews in
  their order with the Question order panel (decided: "Cards, translate A only"); only `paper_html`
  is sent. Different questions: each set card opens that set to translate; Upload sends `paper_html`
  (Set A) + `set_html[]` (Sets B …), a blank set is refused ("Translate Set C before uploading the
  paper."), the sets are stored together again (`RajbhashaPaperService::replaceTranslation(..., $setHtml)`,
  `UploadTranslationRequest::setHtml()`). The note reads "Set B is made from it" for 2 sets (was
  "Sets B–B"). (2) **Rajbhasha never sees the answer key** (decided): no Answer Key button on
  Translate, none after the paper in View Original / View Translated / See Attachment
  (`MyQuestionPaperController` passes no key); faculty and COE unchanged. The check that a
  translation keeps every numbered question stays, and its message no longer names the answer key
  ("The translation must keep every numbered question of the paper (Set A has 3, the translation
  2)."). Not changed (decided): on the same-questions mode, writing in Set A changes Sets B … and
  their key (they are Set A reordered). Tests:
  `FacultyQuestionPaperUploadTest::test_a_translation_of_different_question_sets_is_saved_set_by_set`,
  `test_an_objective_paper_is_uploaded_with_its_answer_key_and_every_view_but_rajbhashas_shows_it`.

- **2026-12-16: Objective papers are uploaded with their answer key.** Figma "Add Question Paper" →
  Answer Key. A component whose Exam Type is **Online Objective or Offline Objective**
  (`AnswerKey::isObjective()`, row `objective`) lists "Create Original Paper & Answer Key", and Add
  Question Paper / Edit & Self-Translate get **Question Paper | Answer Key** buttons under the set
  cards: a bubble sheet (A–D) per set, one row per numbered question of the template's question
  tables, click the right option. **Required** for an objective paper (decided): upload refuses a
  question without its answer ("Mark the answer of Question 3 in Set A in the answer key.") and a
  paper with no question table; a set card reads Pending until its key is done. Descriptive papers:
  no key (one posted is dropped). Stored in `question_papers.answer_key` (**migration
  `2026_12_16_000002_add_answer_key_to_question_papers_table`**, run on dev by `--path`, JSON:
  set letter => options in question order). Same questions: Set A's answers only; Sets B … follow
  their own order (`PaperSets::setPapers()` master indexes; JS `build().map[].index`). Different
  questions: one list per set. An answer is kept by table + number in the editor, so it stays while
  the text changes. **Same flow as the paper** (decided): every viewer (faculty, COE; original and
  translation; print; **not Rajbhasha** since 2026-12-17) shows the key after the paper as "Answer Key / उत्तर
  कुंजी" (`QuestionPaperStorage::forViewer(…, $answerKey)` → `AnswerKey::render()`, texts escaped);
  the translation shows the translated questions with the faculty's answers. The faculty's Edit
  Translated Paper shows the key read-only (Answer Key button; Rajbhasha's Translate not since
  2026-12-17) and **a
  translation that drops or adds a numbered question is refused** (`checkTranslation()` in
  `replaceTranslation()`); Freeze is refused too while the translation no longer fits (e.g. after
  Edit & Self-Translate changed the questions). Logs add " · with answer key". OMR module untouched
  (decided: separate). Code: `App\Support\COE\AnswerKey`, `PaperSets::setPapers()` /
  `questions()` = `coe-paper-sets.js` `questions()` / `keySheet()` / `split()` (keep in step),
  `UploadQuestionPaperRequest::answerKeyInput()`. Tests:
  `FacultyQuestionPaperUploadTest::test_an_objective_paper_is_uploaded_with_its_answer_key_and_every_view_but_rajbhashas_shows_it`,
  `test_different_question_sets_each_have_their_own_answer_key`, `test_a_descriptive_paper_takes_no_answer_key`.

- **2026-12-16: Question paper sets (A, B, C …) on Add Question Paper, saved.** Figma "Add Question
  Paper": Template beside **1. Configure your sets**, set cards (Ready / Pending) above the editor,
  Cancel / Upload Paper. **Every paper has sets** (2–8, 4 to start, same questions): only what Figma
  draws (decided; a "Multiple sets" on / off switch, a Regenerate order button, a preview note and a
  warning line were built and removed the same day). A paper saved before keeps `paper_sets` NULL (a
  single paper) until it is uploaded again, then it gets sets. Two modes. **Same questions, different order**: only Set A (the
  master) is stored; `question_papers.paper_sets` (**migration
  `2026_12_16_000001_add_paper_sets_to_question_papers_table`**, run on dev by `--path`, JSON) keeps
  mode, count, shuffle, keep*linked and each set's order; Sets B … are previews (read-only) with a
  **Question order** panel (Set X question ↔ master; orders are drawn when the page opens, kept on
  reopen; Figma's foot line "Regenerating changes the order …" is kept, with no button). A paper with
  no question table uploads with every set in the master order. Questions move only inside their question table (`table.coe-paper-questions` = a
  template section), renumbered; a row without a number (subpart) stays with its question when "Keep
  linked" is ticked. **Different questions in each set**: each set is written on its own in the editor
  (Pending until written; upload needs all), stored together in one paper, one `div.coe-paper-set` with
  a "Set A / सेट A" band per set. Every viewer (faculty, Rajbhasha, COE; original and translation)
  shows all sets (`QuestionPaperStorage::forViewer($path, $name, $sets)` → `PaperSets::expand()`), so
  **Rajbhasha translates Set A only** in the same-questions mode and the translation goes into every
  set; in the other mode they translate the whole paper. Rajbhasha's Translate and the faculty's Edit
  Translated Paper edit the stored paper as it is, with a note (`PaperSets::translationNote()`) and,
  since 2026-12-17, the locked set cards. One
  OTP freeze publishes all sets; versions, bells unchanged; logs add "· 4 sets, same questions".
  Edit Original Paper / Edit & Self-Translate reopen with the saved sets. The separate design-only
  Create multiple sets page (`sets.blade.php`, `sampleSets()`) is gone; its route redirects to Add
  Question Paper. OMR template and watermark unchanged (the reverted 2026-11-12 attempt, `45bda61ee`,
  also changed those). Not done: Figma's **Assign Paper** and **Browse Templates** buttons (no action
  designed). The two option checkboxes stay clickable in the different-questions mode but shape the
  same-questions sets only; chip A always reads "A (Master Paper)". Which OT gets which set is not
  decided.
  Code: `App\Support\COE\PaperSets` (server) = `public/js/coe-paper-sets.js` (browser), keep in step;
  `QuestionPaperService::paperWithSets()` / `editorSetsFor()`, `UploadQuestionPaperRequest` (`sets`
  JSON, `set_html[]` = Sets B …). Tests: `FacultyQuestionPaperUploadTest::test_sets_are_made_on_add_question_paper*_`,
`test*same_question_sets_store_the_master*_`, `test_an_order_that_does_not_fit_the_master_is_refused`,
`test_different_question_sets_are_stored_together_and_open_set_by_set`.

- **2026-12-16: OMR: series read on more sheets, exam list search.** Ported from Prerna's standalone
  OMR app (her 10 files, 16 Dec), additive only: nothing existing removed or hidden. (1) **Series
  bubbles printed in another count** (2–6) are still found: `Exam::omrTemplates()` adds
  `series_variants` per layout; `OmrEngine::printedSeries()` / `ringScore()` take the largest variant
  whose every bubble outline is on the scan, else the template's own. Dev: exams 143 / 145 (design
  A–D, sheets printed A–E) read series "" before, "A" now; answers unchanged; scores unchanged (only
  a main key). (2) **Faint series bubble** taken when ≥ 0.28 dark and ≥ 0.15 darker than the next
  (`series_note` = `faint`); engine also returns `series_fills` (% per label). (3)
  `ProcessOmrSheet`, upload without a series only: review notes "no series bubbles", "series could
  not be read (darkness …)" (only when there is no main key), "series marked lightly". (4) **Exams
  list**: search (name, course, subject, component, drive id, course master name), course filter
  (courses exams are linked to, ended included; Select2 from `select2-assets`, no CDN), key filter
  (`answer_key` null = no key, as the Key column); still 20 per page, all columns kept.
  (5) `designer-custom`: `$d` = `SheetDesign::defaults()` + saved design, so an older design opens.
  **Not taken** from her files: `casts()` / `Foundation\Queue\Queueable` (Laravel 11, Sargam is 9),
  `_key_scans` in `sheet_design` (would make a standard-sheet exam "custom"), her multi-series key
  scan (wrong template, no error handling), the form rewrite (removed key entry, Select2,
  drive → course), hidden Candidate list / standard-sheet buttons, upload series dropdown removal.
  Files: `omr/Services/OmrEngine.php`, `omr/Models/Exam.php`, `omr/Jobs/ProcessOmrSheet.php`,
  `ExamController::index()`, `omr/resources/views/exams/index.blade.php`, `designer-custom.blade.php`.

- **2026-12-15: OMR New / Edit exam: the Examination drive list shows the drive name.** Tester:
  it read "Drive 55 · 4 components · …". Now only `examination_drives.drive_name` (already read by
  `DriveCourseLink::all()`, view data `$drives`; no component count or dates, decided); a drive
  without a name still reads "Drive <id>". The "Linked to …" line under the pickers names the drive
  too (`master_json.drives`). Tester, round 2: Drive / Subject / Component / Course are now the standard
  searchable Select2 dropdowns (placeholders "Select Drive" / "Select Subject" / "Select Component" /
  "Select Course", × to clear; the native list opened over the page header). Started by the page's
  own jQuery ready handler, **not** `data-searchable`: that hook runs before `custom.js`, whose
  `$(".select2").select2()` wraps the Select2 box in a second, empty one ("No results found");
  `CoeGrid` filters avoid it the same way;
  "— Any / not linked —" is gone (leaving Drive empty still saves an exam not linked to a drive). The
  page's change handlers are jQuery-bound (Select2 fires a jQuery change). Round 3: picking a drive
  **fills its course** (`examination_drives.course_master_pk`, `master_json.driveCourses`): the Course
  list narrows to it and the Course text follows. Round 4: the Course list holds **active courses
  only**, as Course Master's Active tab (`CourseMaster::activeRunning()`: `active_inactive` 1 and
  `end_date` ≥ today; it was `active_inactive` 1 alone, 147 vs 4 on dev), plus the edited exam's own
  course; a drive whose course has ended still fills it in (`extraCourses`, offered only then). On save a linked exam always takes the drive's
  course (`applyMaster()`; it did only when Course was empty). OMR master names decode twice-encoded
  entities (`MasterModel::clean()`, "UT &amp;amp; NE States"). The OMR exam list and
  results header still show "Drive <id>". Files: `omr/resources/views/exams/form.blade.php`,
  `ExamController::masterData()` / `applyMaster()`, `MasterModel::clean()`.

- **2026-12-09: Faculty question paper list reads only what it shows.** Optimization report #7.
  `QuestionPaperService::facultyEntries()` (every faculty question-paper request) loads the drive,
  its course and term and the subject with only the columns `toRow()` reads (drive keeps
  `course_master_pk` / `term_master_pk`, else course and term load as null). Same rows and pages
  (157-request old / new comparison on dev). The "frozen drives only" TODO is left (it would change
  what the faculty sees). Tests:
  `FacultyQuestionPaperUploadTest::test_a_row_names_its_drive_course_term_batch_and_subject`.

- **2026-12-09: COE Question Paper list reads only what it shows.** Optimization report #6, option A
  (decided: no hiding of Closed drives, no server-side grid for now). `AdminPaperService::papers()`
  loads the maps' drive / faculty / subject with only the columns a row uses (`DRIVE_COLUMNS`,
  `pk,full_name`, `pk,subject_name`; translator `pk,first_name,last_name`), and a paper's own drive
  and component only for the orphan rows (component / subject left the drive, or none), the only
  rows that read them. Same rows (checked against the old list on dev); every drive is still
  listed. Tests: `AdminQuestionPaperTest::test_a_paper_without_a_component_is_still_listed`.

- **2026-12-09: Question Paper Logs is server-side.** Optimization report #5. The page loaded the
  whole append-only `question_paper_logs` (with paper / drive / faculty / component) and rendered
  every row. Now the page holds only the filters and the DataTable asks
  `question-paper-logs.index` (ajax / JSON) for one page (≤ 200 rows): Drive Name / Batch /
  Faculty / Status, search (every word in date as shown, user, role, module, paper code, detail,
  action or IP; **Location is not searched**, it comes from the IP) and sort run in SQL
  (`QuestionPaperLogger::query()`, `filterOptions()` from the logged papers, `shape()` for the rows;
  `entries()` is gone). Download (CSV / Excel / PDF) and **Print** are now the server's
  (`POST question-paper-logs/export/{format}`, `QuestionPaperLogController::export`, Sargam master
  format, every row the filters leave, visible columns). `CoeGrid` gained `serverFilters` and
  `serverExport.query` / `.print` (opt-in; other grids unchanged). Same rows, columns, filters and
  badges (checked against the old page on dev: 118 / 41 rows, every filter value).
  `QuestionPaperLogTest` no longer skips (it picked an outsider who held the permission; its
  unfreeze now sends remarks). Tests:
  `QuestionPaperLogTest::test_logs_come_a_page_at_a_time_filtered_searched_and_sorted_on_the_server`.

- **2026-12-09: Send to Rajbhasha remarks: at most 100 characters, and always logged.** Optimization
  report #4. The log row was lost for long remarks: the remarks were cut to 100 and then "V1 · " put in
  front, over `question_paper_logs.detail` (100) in strict mode, and `QuestionPaperLogger::record()`
  only warns. Decided: remarks are **max 100** (`FacultyQuestionPaperController::SEND_BACK_REMARKS_MAX`,
  was 500); more → 422 "Remarks can be at most 100 characters." and the popup says it before sending
  (label "max 100 characters", `inputValidator`). The log detail is now cut as a whole (as unfreeze),
  so a full 100 still logs ("V1 · …" ending in "…"); the remarks stay whole on the paper. Tests:
  `FacultyQuestionPaperUploadTest::test_send_to_rajbhasha_remarks_are_at_most_100_characters_and_always_logged`.

- **2026-12-09: View Marksheet: Download gives the PDF; Print is its own button.** Download used to
  be `window.print()`. On View Marksheet (Marksheet Generation / Verified Marksheet) **Download**
  now downloads `Marksheet_<RollNo>.pdf` (`GET marksheet-generation/view/{sheet}/{ot}/pdf`,
  `marksheet.download`, same permissions as the view, `MarksheetController::download`) and
  **Print** prints the sheet as before. PDF only (decided; no Excel). `MarksheetDocument::pdf()`:
  mPDF (Hindi headings) renders the **same template** (fc / phase1 / phase2 / dummy) through
  `marksheet/pdf` (float CSS for the screen's flex / grid rows; images as local paths via
  `$logoSrc` / `$sigSrc`, which the templates now take; logo as a 12% watermark); audit-logged
  (`Marksheet download`). Only on View Marksheet (decided): View Re-exam Marksheet and My Marksheet
  keep their print-only Download (`show.blade.php` shows the new buttons only with `$pdfUrl`).
  Tests: `CoeMarksheetTemplateFlowTest::test_view_marksheet_downloads_the_marksheet_as_a_pdf`.

- **2026-12-09: Faculty question paper: the paper is looked up once per action.** Optimization report
  #1 / #2. Each faculty action built the faculty's whole paper list 2–4 times (findForFaculty, then
  ownPaper again, then a second QuestionPaper query). Now `QuestionPaperService::lookup($faculty, $id)`
  gives the row **and** its paper from one build (`facultyEntries()`; `papersForFaculty()` = its
  rows, unchanged), and `ownPaper` / `paperFor` / `selfEditable` / `editorHtmlFor` /
  `translationHtmlFor` take it as `$found`; `addNextVersion()` takes the `QuestionPaper`. The
  controller's create / selfEdit / editTranslation / hidden pass it on. Rules unchanged (who owns a
  paper is still "the row is in the faculty's list"); no screen change. Dev: Edit & Self-Translate
  27 → 9 queries, Paper Hidden beacon 18 → 9.

- **2026-12-08: Marksheet templates: FC, Phase-I, Phase-II and dummy, picked by course name.** The
  printed marksheet follows the LBSNAA formats the client sent (FC 2025, Phase-I 2024, Final Ph.-II).
  `MarksheetService::templateFor()`: full name (else short name) with "Phase-I" → `phase1`,
  "Phase-II" → `phase2`, "Foundation Course" / "FC-100" → `fc`, anything else (Phase-III/IV/V,
  in-service, …) → `dummy` = the old subject / component layout (Remarks line kept until 2026-12-30, now a note). Views
  `marksheet/templates/{fc,phase1,phase2,dummy}` + shared `_header`, `_summary`, `_signatures`;
  `show.blade.php` includes `templateView($m)`. **FC / Phase-I:** one row per subject → TOTAL →
  Director's Assessment → GRAND TOTAL → Hindi / ICT (Computer Module on Phase-I) below, not totalled,
  "NA" with no mark (_since 2026-12-22 only when the drive holds the paper; no row otherwise_); FC prints Service,
  Phase-I Cadre (`student_master.cadre_master_pk`); course dates in the header; "Pass marks N% in
  each subject" (the OT's service percentage); signatures "[Name]" + designation in words, COE with
  the publish date (`published_on`). **On FC / Phase-I / Phase-II the course's Director Assessment
  drive is folded into its subject drive's marksheet** (`directorOf()`, both tabs): Grand Total adds
  it, Result = Pass only if both are (_since 2027-01-01 Result is the subject drive's_); the Director drive then gets no marksheet of its own (unless
  the course has no subject drive); an OT's marksheet **waits** until their Director's Assessment
  is final, and all wait while an Active Director drive is not held yet. Dummy courses stay
  drive-wise as before. **Phase-II** (cumulative): FC and Phase-I rows come from the OT's latest
  **published** FC / Phase-I marksheet (snapshot `summary`; older ones give nothing), Phase-II =
  this drive (District Training = subject total, Academy Assessment = Director); U.P.S.C. marks are
  not held in Sargam, so blank cells (handwritten) and no Grand Total until every part is there; no
  scaling (the sample's FC 450 → 150 is not applied). Row / snapshot keys added: `template`,
  `summary`, `cadre`, `course_from` / `course_to`, `pass_percent`, `earlier`. A marksheet published
  before keeps the dummy layout (no `template` in its snapshot). Signature Master designation
  **"ASSISTANT"** now signs as Compared By (`SIGNATORY_ALIASES`). Re-exam marksheet unchanged (the
  FC sample's "\* qualified in re-examination" footnote is not done). Tests:
  `CoeMarksheetTemplateFlowTest`.

- **2026-12-07: Re-exam dates may not include a day with another exam of the course.** Tester: a
  re-exam must not be set on a date that already has an exam. Create Re-exam and Edit Re-exam refuse
  (422) a start–end range holding any day on which the same course already has an exam: "An exam is
  already set on <day> (Subject — Component on <drive>). The re-exam dates cannot include a day on
  which this course already has an exam." An exam = a component of a drive of the course that is not
  Closed (main drive, other drives, other re-exams; the edited re-exam's own left out), on the days of
  its CC slot, else its tentative slot, else `exam_date`..`exam_end_date`; a component with no date is
  not counted. Other courses are not checked (decided). `ReexamService::examOnDays()`, called from
  `dateError($main, $start, $end, $self)`. The popup shows the server's message. The faculty setup's
  time-clash rule (`slotClashError`) is unchanged. Tests:
  `CoeReexamFlowTest::test_reexam_dates_cannot_include_a_day_with_another_exam_of_the_course`.

- **2026-12-07: Marksheet Generation: no OTs ticked on coming back.** Tester (UDC): after View /
  View & Verify and Back, some OTs were already ticked. The browser restored the old checkbox
  state (form restore / back-forward cache), and once the list changed the ticks landed on other
  OTs. The row and Select-all checkboxes are `autocomplete="off"`, and every visit (load and a
  `pageshow` from the back-forward cache) starts with nothing ticked (`clearTicks()`). Same on the
  Re-exam marksheet list (`reexam_index`). View only.

- **2026-12-07: Question papers are component-wise.** Was one paper per drive + subject; now one per
  drive + subject + **component** (`question_papers.examination_drive_component_map_id`, **migration
  `2026_12_07_000001_make_question_papers_per_component`**: unique on it, `qp_drive_subject_unique`
  dropped for a plain index). Every component gets a paper (decided), written by the **subject's
  faculty** (mapping unchanged; decided). Existing papers were kept and attached to their subject's
  first component (lowest id, not the Director system row); one whose subject had no component keeps
  NULL and still shows on COE's list. Faculty list id = the component row's id (was the faculty map
  id); a mapped subject with no component shows one row without actions (id `s<map id>`). New code
  `QP-{drive}-{subject:03}-{component_master_pk:02}` (old papers keep theirs). Faculty / Rajbhasha /
  COE lists have a **Component** column (column-visibility keys `v2`), Max Marks and Exam Date come
  from the component (CC slot, else Tentative Exam Range), the editor shows "Subject — Component", and
  bells / Logs name "Subject — Component" (`QuestionPaper::displayName()`). `paper_name` stays the
  subject. Tests: `FacultyQuestionPaperUploadTest::test_each_component_of_a_subject_gets_its_own_paper`,
  `test_a_subject_without_a_component_shows_one_row_with_no_actions`,
  `AdminQuestionPaperTest::test_a_paper_without_a_component_is_still_listed`.

- **2026-12-04: Result Entry (Faculty): every Component filter option names its drive.** Tester:
  "Writen · Bug verification 0312" showed the drive but "Office Procedure" didn't; the drive was
  added only to a component held twice on the subject (`groupBySubject()` `label`). The filter
  (`ResultMarksService::entrySheet()` `components`) now always reads "Component · Drive" (with
  "Subject — " in front when no subject is picked). The table's component cell and other screens
  keep the old label. Tests:
  `CoeResultManagementFlowTest::test_sheet_lists_one_row_per_ot_and_component_split_into_pending_and_completed`.

- **2026-12-04: COE grid filter lists show each option on one line.** Tester: Marksheet
  Generation's Course filter wrapped a course name over six lines (the open list was as narrow as
  the box). `CoeGrid` filters (`filters` and `rowFilters`, every COE grid) now go through
  `filterSelect()`: Select2 `dropdownAutoWidth` (list as wide as its longest option, at least the
  box), class `.coe-filter-dd` (`coe-admin.css`: no wrapping, at most the window's width, a longer
  name ends in "…") and the list slides left when it would pass the window's right edge. Client
  only.

- **2026-12-04: Verify Document: Download gives the records (CSV / Excel / PDF), Print is branded.**
  Tester: Download and Print both opened the browser's print dialog. Download is now the shared
  `partials/download_menu` (prefix `mv`) and Print a server print (new tab, prints itself), both in
  the Sargam master format (`ExportsMasterGrid::renderMasterExport`: LBSNAA header, drive filter
  line, total, audit log): `POST marksheet-generation/verify/export/{csv|excel|pdf|print}`
  (`marksheet-generation.verify-export`, `MarksheetController::exportVerify`, `sheet` + `ots[]` =
  the marksheets on the page). Rows as the page (`verifyRows()`: only those the user may still
  sign); columns S. No., Marksheet Number, Participant Name, Roll Number, Course, Examination
  Drive, Result, Issue Date. Tests:
  `CoeMarksheetFlowTest::test_verify_document_downloads_and_prints_its_marksheets`.

- **2026-12-04: Re-exam dates sit inside the course and start after the main drive ends.**
  Tester. Create Re-exam and Edit Re-exam refuse (422) a start before the course start, an end
  after the course end ("must be within the course dates (…)") and a start on or before the main
  drive's `end_date` ("must start after the main examination drive ends (…)"); a missing course
  date is not checked, as on a main drive. `ReexamService::dateWindow()` / `dateError()` (also
  `courseDates()`, moved from the controller), checked in `create()` and `update()`. The popup
  (`ReexamController::show` → `main_end`, `reexam_min`, `reexam_max`) bounds both pickers (min /
  max) and **pre-fills Re-exam start with the day after the main drive ends** (was the course
  start; end still the course end), and checks the same before posting. Edit Re-exam gets the
  server's message only. Test fixtures open their course dates wide (rolled back). Tests:
  `CoeReexamFlowTest::test_reexam_dates_sit_inside_the_course_after_the_main_drive`.

- **2026-12-11: Evaluation & Marks (Director Assessment) sheet is cached in Redis** (page
  `evaluation_marks`, `Concerns\CachesIndexPage`). `DirectorAssessmentController::index()` caches
  `DirectorAssessmentService::sheet()` per course + drive + subject filter (both tabs share it; key
  also has today's date and `url('/')`, since rows carry photo URLs). A column opens when its exam
  slot ends, to the minute: `columns()` now records the next such minute in `$nextOpening`, the
  cached sheet keeps it (`_opens_at`) and is rebuilt once that minute has passed. Epoch bumped by
  every write here and of Faculty Result Entry, Examination Drive, Re-exam, Roll Numbers and Unique
  Participant Code; fingerprint `INDEX_SOURCES` (marks, drives, component / faculty maps, masters,
  students, roll numbers, UPC, notices / memos, `coe_reexams`, `coe_reexam_candidates`). Not cached:
  review (OT profile), save. Note: a cache hit skips `entryDrives()` → `ensureRows()`, which only
  adds Director rows after CC approval, and CC approval bumps the cache. Tests:
  `CoeDirectorAssessmentFlowTest::test_the_cached_sheet_follows_every_change`.

- **2026-12-11: Venue Allocation list is cached in Redis** (page `venue_allocation`, same
  `Concerns\CachesIndexPage`; `indexData()`: rows, filter options, Map Seating Plan drives, buildings,
  room tree; key has scope + today's date). `canUnfreeze` is per user and never cached. Its epoch is
  bumped by every write of Venue Allocation (incl. Cancel Duty) **and** of Examination Drive, Re-exam,
  Roll Numbers, Laptop & Scriber Seats, COE Building / Floor / Room (each now has a constructor
  calling `bumpIndexCacheOnWrite(['venue_allocation'])`). Fingerprint: the seat-plan tables, layouts,
  course, venue (`venue_id`), Room Master / building / floor, exam building / floor, drives and
  component maps (`id`), roll allocations, `coe_reexams`. Trait tables may now give
  `[key column, modified column]`. A raw DB edit (no screen, no modified date) shows within the TTL
  (`CoeReexamSeatingFlowTest` bumps by hand after one). Not cached: components, drive, invigilators,
  edit / view / print / export, My Invigilation Duty, My Exam Seat. Tests:
  `CoeVenueAllocationFlowTest::test_the_cached_list_follows_every_change` (skips while the fixture's
  first component map has no unnumbered batch, as every test of that class does on today's dev DB).

- **2026-12-11: OT Laptop Status list is cached in Redis too; both pages share
  `Concerns\CachesIndexPage`.** `cachedIndexData($page, $keyParts, $tables, $build)` caches what
  index() renders (key `coe:<page>:index:v1:*`, TTL `COE_<PAGE>_CACHE_SECONDS` default 300, off with
  `COE_<PAGE>_CACHE_ENABLED=false`; store from `RedisBackedCache`, Redis down = database). The key
  holds the page's epoch (`coe:<page>:list_epoch`, bumped after every non-GET request by
  `bumpIndexCacheOnWrite()` in the constructor) and a source fingerprint (COUNT / MAX(pk) /
  MAX(modified_date) per table), so changes from other screens show on the next load; an edit that
  moves none of those shows within the TTL. OT Laptop Status (`indexData()`: rows, filters, Add Single
  Record courses; key also has scope + today's date; the scriber list is not cached) is bumped by its
  own writes and by Roll Numbers'; the OT's Laptop Declaration and Scriber's Master show through the
  fingerprint. Not cached: participants, scribers, templates, every write. Tests:
  `CoeLaptopDeclarationFlowTest::test_the_cached_list_follows_every_change`.

- **2026-12-10: Roll Numbers list is cached in Redis.** `RollNumberController::index()` caches
  `indexData()` (rows, filter options, Generate pickers) per scope (page `roll_number`, see
  2026-12-11 for the mechanism; fingerprint: student_master, student_master_course\_\_map,
  course_master, service_master, cadre_master, coe_roll_numbers, allocations). Generate, Import and
  every other write read and write the database directly. Tests:
  `CoeRollNumberFlowTest::test_the_cached_list_follows_every_change`.

- **2026-12-07: Invigilators can cancel their duty; COE fills the empty role on a frozen plan.**
  My Invigilation Duty has **Cancel Duty** (faculty in any of the three roles, MTS; the Assistant
  Invigilator is the clerk, no separate role, decided) until the day before the exam (exam date =
  `COALESCE(dcm.exam_date, sp.exam_date)`; none set = allowed). A reason is required (max 500):
  `POST my-invigilation-duty/{room}/cancel` (`cancelDuty`, `throttle:10,1`) empties the user's
  role(s) in that room, the plan stays frozen, and COE + Super Admin get a `coe_invigilation` bell
  (module `InvigilationCancelled`, opens Venue Allocation) naming who, role, paper, date, room and
  the reason. The reason is kept only in the bell and `laravel.log` (no column). On a frozen plan,
  Edit Invigilators now opens for a room with an empty role (`hasEmptyRole()`): who is assigned
  stays locked (`storeInvigilators` 422 on a change), an empty role can be filled, and the new
  person gets "Invigilation duty assigned" (`notifyFilled()`). Replaces 2026-11-20 "Freezing a
  seating plan locks its invigilators". Tests:
  `CoeVenueAllocationFlowTest::test_an_invigilator_cancels_their_duty_with_a_reason_before_the_exam`,
  `test_a_frozen_plan_keeps_its_invigilators_and_fills_only_an_empty_role`.

- **2026-12-07: Venue Allocation: COE can Unfreeze a seating plan.** A frozen row shows
  **Unfreeze** to COE / Super Admin only (`VenueAllocationController::canUnfreeze()`, the route
  answers 403 to anyone else): `POST venue-allocation/{id}/unfreeze` puts the whole plan back to
  Allocated (`published_at` / `published_by` cleared), so Edit Seating, Change Room, Delete and
  Add / Edit Invigilators open again, and Freeze works again (bells again). No remarks (decided).
  Each seated OT gets "Examination seat reopened" (`coe_seat_allocation`) and each invigilator
  "Seating plan reopened" (`coe_invigilation`); the plan leaves My Exam Seat / My Invigilation Duty
  until frozen again. Logged in `laravel.log`. Tests:
  `CoeVenueAllocationFlowTest::test_coe_unfreezes_a_frozen_plan_and_its_ots_are_told`.

- **2026-12-07: Venue Allocation has no re-exam flow.** Decided: the venue stays the same
  throughout the course, so a re-exam is not seated again. Map Seating Plan no longer offers a
  re-exam drive ("(Re-open)" gone; `mappableDrives()` and `resolveValidated()` leave re-exams out,
  so `drive/{id}` and Map answer 422), and a plan made for a re-exam earlier is not listed
  (`allocationRows()`; dev: plan 721, not frozen, stays in the DB). The "(Re-exam)" subject tag / filter
  is gone. The re-exam OT narrowing (`ReexamService::seatingStudents`, `only`) is left in place,
  unreachable. Replaces 2026-11-29 "Venue Allocation marks re-exams". Tests:
  `CoeReexamSeatingFlowTest`.

- **2026-12-07: Select Unique Codes shows what Generate Unique Code chose for the faculty.**
  Tester: the faculty setup's Assign Faculty (Multi Faculty → Select codes) listed bare codes. Each
  code now carries the fields ticked under "What information would show to the Faculty?" for its
  course + batch + subject (OT Code / Roll Number / OT Name / User Name, under the code as "OT Code: E44 Roll
  Number: FC-786"); a code whose subject ticked nothing shows alone.
  `ExaminationDriveController::uniqueCodeDetails()` (same batch as `courseUniqueCodes()`, the page's
  subject wins a shared code) via `ResultMarksService::withFacultyDisplay()` (now public); view
  `UNIQUE_DETAILS`. Tests:
  `CoeParticipantCodeFlowTest::test_select_unique_codes_shows_what_generate_chose_for_the_faculty`.

- **2026-12-07: Examination Drive (CC): View on an approved drive.** Tester: the Action column
  showed "-" once a drive was approved, so the CC could no longer see what they approved. Every
  drive not pending at CC (approved, rejected, not yet sent) now has **View**: the Approve window's
  details (`ccDetails`, unchanged, already any status) read-only, titled "Examination Drive
  Details", slots shown as text ("Exam Date & Time"), no Approve button. Pending drives keep
  Approve / Reject. `ExaminationDriveCcDataTable::actionsCell`, `cc_index` `setMode()`. Tests:
  `CoeReexamFlowTest::test_the_cc_can_view_an_approved_drive`.

- **2026-12-04: Merit & Ranking Re-exam filter has "Both · Re-exam N".** Tester: the Fail /
  Re-exam view should show the passed OTs and the re-exam OTs' updated results together. Each
  re-exam now has a second option (`reexam=both-<re-exam drive id>`): every OT of the main drive;
  an OT not on the re-exam keeps their main merit row (`reexam` null, shown plain), a re-exam OT
  shows as on "Re-exam N" (re-exam mark, "Main …" under it). Rank stays the main rank; Status
  filters the combined list. "Re-exam N" alone is unchanged (only its OTs).
  `ResultMarksService::reexamMerit($scope, $id, $both)`, `MeritRankingController` (`reexamBoth`).
  Tests: `CoeReexamResultFlowTest::test_merit_reexam_both_lists_every_ot_combined`.

- **2026-12-04: Marksheets are signed only by the person assigned in Signature Master, with their
  own signature.** Tester: a UDC could verify with another UDC's signature; "jo yha assign hai ushi
  ke pass jae approve ke liye". `coe_signature_master.employee_master_pk` (**migration
  `2026_12_04_000001_add_employee_master_pk_to_coe_signature_master_table`**, run on dev; existing
  rows filled from name + designation where exactly one employee matches) is set on save
  (`SignatureMasterController::store`, refused when two employees of the designation share the
  name). `MarksheetService::signatureOfUser()`: the login's own Active row (user*id =
  employee_master_pk, not an OT); `signerRole()` = its designation. **Roles UDC / AAO / COE no
  longer decide signing, and Super Admin signs only when assigned** (decided). Several Active UDCs
  are allowed, each signs with their own row (`signed[UDC].signature` = that row). Verify shows only
  for an assigned person (`can_verify` false otherwise; the server answers 403 `NOT_ASSIGNED`);
  the ready bell goes only to the assigned next signers. Main and re-exam. Assigned people need
  `coe_marksheet_generation` (via a role) to open the page. Tests:
  `CoeMarksheetSigningFlowTest::test_only_the_person_assigned_in_signature_master*\*`,
`test_the_ready_bell_goes_only_to_the_assigned_next_signer`, `test_super_admin_signs_only_when_assigned`(signers from`tests/Feature/Concerns/SignsCoeMarksheets`).

- **2026-12-04: My Question Paper (Faculty): branded Print; Download offers CSV / Excel / PDF.**
  Tester: Print opened a bare "My Question Paper" table (about:blank), and Download gave Excel only.
  The faculty page now includes `partials/print_brand` like the other COE grids (LBSNAA header,
  title, generated date, filters, Total Records, footer) and the shared `partials/download_menu`.
  CSV / Excel / PDF come from the server in the Sargam master format, as Marksheet Generation
  (`POST faculty-question-paper/export/{format}`, `FacultyQuestionPaperController::export`,
  `ExportsMasterGrid::renderMasterExport`: LBSNAA header, filters, total, page numbers, audit log;
  CoeGrid `serverExport`, rows by `data-key` = list id, only the faculty's own papers, visible
  columns only). Paper cells read "Available" / "-". All take the ticked rows when any are ticked,
  else what the filters show; Action / checkbox columns left out. The Rajbhasha My Question Paper page has had it since `122ef25e2` (on `main_question`,
  not yet on `main`).

- **2026-12-03: Unfreeze remarks show on the lists.** Tester marked "mandatory remarks on
  Unfreeze" partially fixed: the box was already required (popup + server, 2026-11-19) but the
  reason was only in the bell and the logs. `QuestionPaper::reopenRemarks()` (the
  `unfreeze_remarks` while `unfrozen_at` is set and the paper is Pending Verification) now shows as
  **"Reopened by COE: …"** in the faculty's Comments column and **"Reopen remarks: …"** under the
  status on COE's Question Paper list. Freeze, Send to Rajbhasha and Edit Original Paper clear
  `unfrozen_at`, so it goes once the faculty acts; Edit Translated Paper / Edit & Self-Translate
  keep it. Tests: `FacultyQuestionPaperUploadTest::test_the_unfreeze_remarks_show_on_both_lists_until_the_faculty_acts`.

- **2026-12-04: Moderation is not mandatory, everywhere.** Merit & Ranking already ranked on
  approved marks (`isFinal()` = approved, 2026-11-30); the leftovers that still said otherwise are
  gone: "Why not ranked" no longer has a "not moderated" reason, the merit empty state and the
  re-exam refusals ("not all approved and moderated", "not approved (and moderated)") say only
  "approved", `ReexamService::markIsFinal` docs. A moderated mark, once saved, still replaces the
  approved one. Tests updated to the rule: `CoeMeritMultiSubjectFlowTest::test_every_ot_is_ranked_once_all_subjects_and_components_are_approved_without_moderation`,
  `CoeReexamFlowTest::test_no_reexam_until_merit_shows_pass_or_fail` (a draft mark blocks, not a
  missing moderation).

- **2026-12-04: COE toolbar filter lists show each option on one line.** Tester (Result
  Compilation Component filter): options wrapped over two or three lines in the 150px box's list.
  Every Select2 filter in a `.coe-toolbar` now opens a list as wide as its longest option (at least
  the box, at most 420px), one line per option, "…" past that with the full text on hover
  (`coe-grid.js` `select2:open` → `.coe-filter-dropdown`, `coe-admin.css`). The box itself is
  unchanged. View only.

- **2026-12-04: The TI's "Director Assessment Ready" bell waits for the faculty marks.** Tester
  (Director assessment · Reviewer): the TI "should receive notification once faculty provide marks
  and ready for evaluation". The bell went at CC approval / the daily run, before any faculty mark,
  once per subject. Now `DirectorAssessmentService::notifyReady()` counts only OTs not sent whose
  faculty marks are **all approved** (`faculty_ready`), and a faculty **Approve** on a Director drive's
  paper calls it with the OTs it locked (`ResultMarksService::notifyDirectorReady()`): a bell every
  time an Approve makes OTs ready ("The faculty marks are in: … N OTs to assess", opens Evaluation &
  Marks on that subject). The daily run / CC approval still send at most one per subject and user.
  Tests: `CoeDirectorAssessmentFlowTest::test_the_training_section_is_told_once_the_faculty_marks_are_in`,
  `test_each_faculty_approve_that_completes_ots_tells_the_training_section`.

- **2026-12-04: Merit & Ranking shows each component's marks.** Tester: "component marks is not
  appearing at merit and ranking" (Director drive: only the Director Assessment total). With one
  drive listed (the usual view: a course opens on its first drive) every subject's components come
  before its total, and a Director drive's components (the faculty's, then the Director row) before
  Director Assessment, header "name / max", cell = the OT's mark (absent 0). Course All (several
  drives) and the Re-exam filter keep totals only. `merit()['components']` (`a` per subject key,
  `b`), from the row's existing `marks`; column-visibility key `v7:…:<count>`. Tests:
  `CoeDirectorAssessmentFlowTest::test_director_named_components_are_the_facultys_and_the_ti_gives_one_mark_out_of_100`.

- **2026-12-04: Evaluation & Marks Entry shows what Generate Unique Code chose for the faculty.**
  "What information would show to the Faculty?" (OT Code / Roll Number / OT Name / User name, saved
  per course + batch + subject in `coe_participant_code_display`, **migration
  `2026_12_03_000001_create_coe_participant_code_display_table`**) now adds those columns after OT
  Unique Code on Result Entry (Faculty). Per row: the setting of its course + subject on the batch
  the OT's code for that subject was generated in (`coe_participant_codes.batch`); an OT without a
  code for the subject, or a subject not set, shows "—". Columns = the fields any row shows
  (`ResultMarksService::withFacultyDisplay()`, `FACULTY_DISPLAY`, view data `displayColumns`);
  roll number = the OT's on that course, user name = `user_credentials.user_name` (category S).
  Column-visibility key `v3:<fields>`. Tests:
  `CoeResultManagementFlowTest::test_the_sheet_shows_what_generate_unique_code_chose_for_the_faculty`.

- **2026-12-04: Laptop Availability Form: Batch is not marked required.** Tester: the read-only
  Batch field (the OT's `student_master.batch`, never sent or validated) carried the red `*`.
  Removed. View only.

- **2026-12-03: A scriber on Yes, PwBD profile or not (OT Laptop Status and the OT's own form).** Tester
  (staging): Primary / Secondary stayed greyed for Hirdaya Kumar Chaturvedi (FC "Vikshit Bharat"):
  the scriber list was fine, but the dialog opened them only for an OT whose `student_master.ph`
  names a PwBD category. Now in the admin dialog **OT with Disabilities = Yes + Scriber Required = Yes**
  opens them for any OT (`needsScriber()` without `pwbd`; `store` no longer calls
  `assertScriberAllowed`, `assignScribers` no PwBD check; list / participants show the stored answer).
  Venue Allocation counts / seats a scriber on `scriber_required` alone. The OT's own Laptop
  Declaration offers Scriber Yes to every OT too (`assertScriberAllowed` / `withoutPwbd` removed;
  `isPwbd()` is no longer used for scribers). Tests:
  `CoeLaptopDeclarationFlowTest::test_admin_gives_a_scriber_to_an_ot_without_a_pwbd_category_when_the_form_says_yes`,
  `test_an_ot_without_a_pwbd_category_can_request_a_scriber`.

- **2026-12-03: Roll Numbers: Service Batch is optional.** Tester (staging): course "In Service
  Training Programme on Building Infrastructure for Vikshit Bharat" has 35 OTs (Course Group Mapping)
  but Generate's Number of OTs showed one batch's share (its OTs sit in 15 service batches). Generate /
  Add Single Record now offer **All Service Batches** (blank, the default): Number of OTs = the whole
  course, Generate numbers every OT of the course in one sequence and files each number under the
  OT's own batch allocation (allocations stay per course + batch; every touched batch must be
  regenerable); Add Single Record lists the whole course and takes the OT's own batch. Picking a batch
  works as before. Tests:
  `CoeRollNumberFlowTest::test_without_a_service_batch_generate_numbers_every_ot_of_the_course`.

- **2026-12-03: OT Laptop Status: a new scriber shows in the dialog without a reload.** Tester
  (staging): a scriber made in Scriber's Master was not offered as Primary / Secondary. The list was
  read once with the page (`$scribers`), and the dialog's "Scriber's Master" link opens another tab.
  The dialog now re-reads it (`GET ot-laptop-status/scribers`, `scribers()`) each time it opens and
  when the tab is returned to while it is open; picks are kept. Still offered: **Active** scribers
  of that **role** only (Primary list = role Primary). Tests:
  `CoeLaptopDeclarationFlowTest::test_the_dialog_refreshes_its_scriber_list`.

- **2026-12-03: Director drive: components are never told by name; the TI's Director mark is
  its own row (/100).** Tester: "component me director naming se kyu utha rhe ho". On a Director
  Assessment drive (still found by exam type) every component, whatever its name, is the faculty's
  (Result Entry, final on Approve; the 2026-12-01 reviewer step and `reviewed` are retired). The
  system adds one **Director row** per subject once CC-approved (`DirectorAssessmentService::ensureRows`):
  `source` = `Training Section` (`ExaminationDriveComponentMap::DIRECTOR_SOURCE`), max 100, inactive
  Component Master row "Director's Assessment (Training Section)". `isDirectorComponent()` = Director
  drive + that source; `isDirectorPaper()` = any component of a Director drive (mapped OTs only).
  A global scope (`HIDE_DIRECTOR`) hides the row from setup / CC / coordinates / re-exam copy;
  results load it via `ExaminationDrive::resultRelations()`; Venue Allocation skips it. Results =
  faculty marks + Director. Old status-3 / `review_marks` data is not converted. Details:
  `docs/coe-director-assessment.md` → "The Director row". Tests:
  `CoeDirectorAssessmentFlowTest::test_director_named_components_are_the_facultys_and_the_ti_gives_one_mark_out_of_100`.

- **2026-12-03: Evaluation & Marks: one row per OT, a Director column per paper.** Tester: a drive
  with "Director Assisment" /75 and "Director Assessment - discussion" /15 (both Evaluation Through =
  Faculty) listed each OT twice, and a first fix (paper name in the Examination cell) broke the
  Figma layout. The service still gives one row per OT × paper (save, Send to COE, OT profile
  unchanged); the **view groups them** by drive + subject + OT: faculty columns for all the OT's
  papers, one **Director** input per paper ("Director · <paper> /max" when several), one Director
  remarks box saved to each open paper, status "N of M sent to COE" when partly sent. Pending
  lists an OT while any paper is unsent, Completed while any is sent. Approve sends each ready
  paper and names the rest per paper. Each paper waits only for the plain faculty components and
  its own faculty (`DirectorAssessmentService::facultyMaps($drive, $subject, $own)`; it waited for
  the other paper's faculty too). Column-visibility key `v6`. Tests:
  `CoeDirectorAssessmentFlowTest::test_two_director_papers_each_show_only_their_own_faculty_marks`.

- **2026-12-03: OT Laptop Status: Add Single Record lists every course of its tab.** Tester: not
  every active course appeared. The dialog listed only courses with roll numbers generated. Now
  `singleCourseOptions()` lists `CourseMaster::activeRunning()` on Active and `archived()` on
  Archived (as Roll Numbers / UPC / Examination Drive), courses with roll numbers first; one without
  reads "(roll numbers not generated)" and picking it says to generate them (an answer still needs a
  roll number). Tester also saw FC-98 2023 under Active on the server: the split rule is unchanged
  (active = `active_inactive` 1 and `end_date` ≥ today, since 2026-11-16), so that is the server's
  course row; on dev it is archived. Tests:
  `CoeLaptopDeclarationFlowTest::test_add_single_record_lists_every_course_of_its_tab`.

- **2026-12-03: Notify for Pending tells the Training Section about a Director drive's faculty
  papers.** Tester: the TI got no bell. On a Director component evaluated through Faculty (or any
  paper of a Director Assessment drive) not yet approved by the faculty, only the faculty were
  reminded (dev: re-exam 4509, `ti_notified` 0). Those OTs now also go into the Training Section's
  "Director Assessment Pending" bell as "the faculty's marks are still pending for …" (codes per
  paper), next to what the TI itself owes (`notifyPending()` `$tiWaiting`,
  `notifyTrainingSection(..., $waiting)`). Faculty bells unchanged. Tests:
  `CoeDirectorAssessmentFlowTest::test_notify_for_pending_tells_the_training_section_what_waits_for_faculty`.

- **2026-12-03: Evaluation & Marks: Approve after Select all sends the ready OTs.** Tester: from
  All Courses, ticking all and pressing Approve sent nothing. Select all ticks every OT the filters
  leave, on every page, and one ticked OT still "Waiting for faculty marks" (or with no Director
  marks) stopped the whole Approve. Now the ticked OTs that are ready are sent; the others are left
  out and named in the confirm dialog (waiting for faculty, with the components; no marks, cells
  highlighted); with none ready it says so. Invalid marks still stop it. View only (the server's
  Send to COE stays all-or-nothing on what it receives).

- **2026-12-03: Result Compilation shows the Director's remarks for every Director paper.** Tester:
  COE had no way to see the remarks given to an OT. The Participants List's Director Remarks column
  appeared only for a Training-Section-entered component; a Director component evaluated through
  Faculty and reviewed by the TI (2026-12-01) showed none, and re-exam lists carried no remarks.
  Now `ResultMarksService::showsDirectorRemarks($col)` (director or reviewed) decides the column, and
  `EvaluationMark::resultRemarks()` gives the TI's `review_remarks`, else `remarks`; the header reads
  "by Faculty, reviewed by Training Section". A Compilation row with a Director paper and evaluated
  OTs has a **View Director remarks** link (row `director_remarks`) to the Evaluated list. Tests:
  `CoeDirectorAssessmentFlowTest::test_a_faculty_evaluated_director_component_goes_faculty_then_reviewer_then_coe`.

- **2026-12-03: COE's Result Compilation bell lands on its paper.** Tester: clicking "Marks Approved
  by Faculty" / "Director Assessment Sent to COE" should open Result Compilation filtered on faculty,
  subject and component. The bell is now module `ResultCompilationPaper`
  (`ResultMarksService::COE_APPROVED_PAPER_MODULE`, reference = the first paper's component map id;
  older `ResultCompilation` bells keep reference = drive and open `?drive=`).
  `NotificationService::getRedirectUrl()` opens `?course=&drive=&subject=&component=&faculty=`
  (faculty = the sender's `faculty_master.full_name`, or "Training Section (Director Assessment)");
  `ResultCompilationController::preset()` turns it into the filters' names (a value no row has is
  dropped). Result Compilation has a new **Faculty** filter (names in Marks Given By); the drive
  from the bell narrows silently until Remove Filter. Tests:
  `CoeResultManagementFlowTest::test_approving_marks_notifies_coe`,
  `CoeDirectorAssessmentFlowTest::test_send_to_coe_tells_coe_and_the_ots`.

- **2026-12-02: Tester fixes after merge (Director reviewer, Compilation, Merit, setup).**
  (1) Evaluation & Marks: faculty component columns and the Director max come from the rows the
  tab shows (another drive's component no longer appears; "/40" kept), Absent shows in that
  component's cell, the Director input never shows "AB" as placeholder. (2) Result Compilation:
  **Subject** and **Component** filters (rows carry `components`). (3) Merit & Ranking: no
  **Total (A)** column when the drive has no Part A subject (Director drive; "Grand Total").
  (4) Director drive setup: the subject picker is its own panel ("Subject to set up").
  (5) Marksheet Generation / Verified Marksheet: Course filter lists **full course names** and
  matches the row's course (`data-course`; it matched the cell text, which also names the drive,
  so it never matched), plus an **Examination Drive** filter (`data-drive`).
  Views only, plus `compilation()` `components`.

- **2026-12-02: A re-exam drive's CC bells say "Re-Examination".** Tester: the CC got "Examination
  Drive for Approval" for a re-exam. Now a re-exam drive (`ReexamService::isReexamDrive`) sends
  **Re-Examination for Approval** (CC, `sendToCoordinator`) and **Re-Examination Approved** (faculty,
  `notifyFacultyApproved`, "You can now create the question paper for …"). Message, recipients and
  the page opened unchanged; normal drives unchanged. Tester also said the faculty got no paper bell on
  approval: it is sent (checked on dev), but only to the **subject's faculty** (`examination_drive_faculty_maps`,
  copied from the main drive; they write the paper) **with a linked login**; a component evaluator
  picked on the re-exam setup gets none. The approve message says "N faculty notified / M could not be
  notified (no login linked)". Tests:
  `CoeReexamFlowTest::test_a_reexams_cc_and_approval_bells_say_re_examination`.

- **2026-12-02: Director drive: the same OTs may go to another faculty on another component.**
  On a Director Assessment drive "one code, one faculty" is per **component** (was per subject):
  the Select Roll Number / Unique Codes picker no longer shows another component's faculty's OTs
  as taken, and `saveComponents` / `addComponent` check each component on its own
  (`sharedCodesCheck()`). Within one component still one faculty per OT. Normal drives unchanged.
  Tests: `CoeDirectorDriveSetupFlowTest::test_a_director_drive_gives_the_same_ots_to_another_faculty_on_another_component`.

- **2026-12-03: every drive: the same OTs may go to another faculty on another component.**
  The 2026-12-02 Director rule now applies to all drives (e.g. an Aptitude Test drive whose
  second component has a different faculty could not be given the subject's OTs). The picker
  marks as taken only the same component's other faculty; `saveComponents` and `assignFaculty`
  check each component on its own (`sharedCodesCheck()`). Within one component still one faculty
  per OT. Replaces the 2026-11-11 "one OT code per faculty per subject" rule.

- **2026-12-03: Unique Participant Code: what the faculty is shown.** Generate Unique Code has
  "What information would show to the Faculty?" (Unique Code always; OT Code, Roll Number, OT
  Name, User name optional). Saved per course + batch + subject on `coe_participant_code_display`
  (migration `2026_12_03_000001_create_coe_participant_code_display_table`) by every Generate,
  also when every OT already has a code (that run now answers OK with `written: 0` instead of
  422), and pre-ticked in the modal for a saved course + batch + subject. Only stored so far: no
  faculty screen reads it yet. Tests: `CoeParticipantCodeFlowTest::test_generate_saves_what_the_faculty_is_shown`.

- **2026-12-02: Faculty setup keeps an unsaved Tentative Exam Range across subject tabs.** Tester:
  switching subject removed the range picked on the other tab. The tabs are links (a page load) and
  a range is stored only on Save, so it was lost. The page now keeps it per drive + subject +
  component in `sessionStorage` (`fedcRange:{drive}:{subject}`, this browser tab only), restores it
  on return with a "click Save" toast, and clears it after that subject's Save. Any drive, view only.
  Each subject is still saved on its own. Not a bug: a re-exam slot that overlaps its main drive's
  exam of the same course is refused (`slotClashError`, OTs can't sit two exams at once).

- **2026-12-01: Re-exam setup: faculty and their OTs can be picked.** Tester: on a re-exam drive's
  faculty setup the Faculty button was locked ("Kept from the main drive"). It now opens Assign
  Faculty & Sub coordinates as on any drive (pick faculty → their OTs → tick); Select Roll Number /
  Unique Codes list only the subject's re-exam OTs (`ReexamService::candidateCodes()`, narrowed in
  `facultySetup`). `ReexamService::setupRows()` takes `faculty`, `sub_faculty`, `codes`,
  `unique_codes` from the request (kept as copied when not sent) and refuses a newly picked OT not
  on the re-exam for that subject (422); one copied from the main drive outside it is dropped.
  The dialog's Assign saves at once through `assignFaculty`, which used to refuse every re-exam
  ("A re-exam keeps the faculty of its main drive"); it now takes the same re-exam OTs only, with
  the same refusal. Component, max marks, Evaluation Through, exam mode / type stay locked. Tests:
  `CoeReexamFlowTest::test_faculty_and_their_ots_are_picked_on_a_reexam_from_its_ots_only`,
  `test_assign_faculty_on_a_reexam_takes_only_its_ots`.

- **2026-12-01: Create Re-exam pre-fills Re-exam start / end with the course dates.** Tester: the
  popup opened with both dates empty. `ReexamController::show` now also returns `course_start` /
  `course_end` (the main drive's `course_master.start_year` / `end_date`, Y-m-d, null when missing);
  the popup fills them, still editable. Nothing else changes: the CC's re-exam slots must still sit
  inside the dates saved. Tests:
  `CoeReexamFlowTest::test_the_popup_gets_the_course_dates_to_pre_fill`.

- **2026-12-01: Faculty-evaluated Director component: faculty → Reviewer (TI) → COE.** A
  Director component with Evaluation Through = Faculty: the faculty's Approve sets status **3**
  (`EvaluationMark::STATUS_FACULTY_APPROVED`, `isLocked()` true, `isApproved()` false), the TI
  gives **their own** marks + remarks on Evaluation & Marks, kept apart from the faculty's in
  `review_marks` / `review_remarks` (**migration `2026_12_01_000001_add_review_marks_to_coe_evaluation_marks_table`**),
  and Send to COE makes it 2. COE screens wait for 2 and count the TI's marks
  (`EvaluationMark::resultSource()` = review_marks ?? marks). Sargam 2.0 Director components unchanged. Faculty-side checks now use
  `isLocked()`. Details: `docs/coe-director-assessment.md`. Tests:
  `CoeDirectorAssessmentFlowTest::test_a_faculty_evaluated_director_component_goes_faculty_then_reviewer_then_coe`.

- **2026-12-01: Director Assessment: faculty marks first, then the Reviewer, then moderation.**
  Replaces 2026-11-29's "no faculty marks needed". Evaluation & Marks shows each OT's faculty
  marks on the drive + subject read-only (list column "Faculty marks", OT profile card "Faculty
  assessment"); the TI can draft any time, but Send to COE / Approve refuses an OT until all its
  faculty marks are approved (`DirectorAssessmentService` `faculty`, `faculty_ready`,
  `facultyWaiting()`). Column-visibility key `v4`. Details: `docs/coe-director-assessment.md`.
  Tests: `CoeDirectorAssessmentFlowTest`.

- **2026-12-01: A Director component evaluated through Faculty is entered by that faculty.**
  Tester: the TI gave "Director Assisment" to a faculty (Evaluation Through = Faculty) and, after
  CC approval, the faculty's Result Entry didn't offer it: every "Director…" component on a
  Director drive was the TI's. Now `isDirectorComponent()` (the one switch for Result Entry,
  Evaluation & Marks, Compilation's "by", pending reminders) is true only when Evaluation Through
  is Sargam / Sargam 2.0 / unset; Faculty makes it a normal faculty component, **still for mapped
  OTs only** (roll number + the subject's UPC; tester: "Roll no and OT code should be mapped"):
  `isDirectorPaper()` (any Director paper) limits Result Entry, its bells and Compilation's
  `sits` (`mapped_only` column flag) as `DirectorAssessmentService::mapped()` does. Tests:
  `CoeDirectorAssessmentFlowTest::test_a_director_component_evaluated_through_faculty_is_the_facultys`.

- **2026-11-30: A Director drive not yet set up reads "Pending at Training Section".** Tester: the
  CC list showed "Pending at Faculty" and no Approve on a Director drive with 0 components. That is
  the correct state, since the TI had not saved a setup, but the label was wrong. `ExaminationDrive::progress()`
  now names the Training Section; the status filter option is "Pending at Faculty / Training Section".
  It turns "Pending at CC" (Approve / Reject) once the TI saves a component. Tests:
  `CoeDirectorDriveSetupFlowTest`.

- **2026-11-29: Director Assessment drive: no mapping; the Training Section sets it up.**
  Tester: (1) a drive whose exam type contains "director" has **no Subject and Faculty
  Mapping** (form hides it; `store` / `update` neither require nor keep one). (2) Created Active
  / released from Draft → bell to the Training Section (`coe_evaluation_marks` holders), "Director
  Assessment Drive to Set Up". (3) The TI opens the faculty setup page (their list shows only
  Director drives), picks any active subject, adds several components each with its faculty and
  OTs; saving sends it to the CC. CC reject / approve tell the TI; approval locks the TI
  (`isSetupOwner()`). A Director drive's subjects come from its component rows
  (`accessibleSubjects($drive, $adding)`). Details: `docs/coe-director-assessment.md`. Tests:
  `CoeDirectorDriveSetupFlowTest`.

- **2026-11-29: Marks Moderation 403, round 2.** `@menu` now matches the menu row's route
  loosely (leading / trailing slash, query string, full URL, sub-folder prefix, case), since
  the row is typed in the UI; a refusal is logged (`menu.permission refused`: path, user,
  permissions needed, roles) so a server's 403 can be diagnosed from `laravel.log`. Tests:
  `CoeMarksModerationAccessTest`. Director assessment moderation: unchanged (one evaluator,
  so the SOP formula keeps every mark as it is); awaiting the client's decision.

- **2026-11-29: Result Compilation and the Director Assessment.** Tester: (1) Pending counted
  every OT of the course, but a Director paper is assessed only for mapped OTs (roll number +
  the subject's UPC), so an OT without a code stayed "pending" forever. `courseSheet()` rows now
  carry `sits` (subjects the OT is assessed on; a Director component is owed only by mapped
  OTs) and Compilation counts only those; the participants lists follow. (2) New **Marks Given
  By** column: the subject's faculty, or "Training Section (Director Assessment)" (`givenBy()`);
  participant columns say "by Faculty" / "by Training Section". (3) COE bells (faculty Approve,
  Director Send to COE) go to the role `COE` **and** every holder of `coe_result_compilation`
  (`ResultMarksService::coeUsers()`; was the role only, and Send to COE skipped a sender who is
  COE). (4) Participants List shows a **Director Remarks** column beside each Director mark, and
  the OT's code for the picked subject. Tests: `CoeDirectorAssessmentFlowTest::test_compilation_*`.

- **2026-11-29: Director Assessment needs no faculty marks; TI bells.** Tester, round 2:
  (1) **Send to COE** now tells every COE user ("Director Assessment Sent to COE", opens Result
  Compilation) and each OT with a login ("Marks Given"), as faculty Approve does
  (`DirectorAssessmentService::notifySent()`). (2) Redesign: no faculty marks anywhere on
  Evaluation & Marks (list: OT, Course / subject, Examination, Director marks, Director remarks,
  Notices, Review status; OT profile: no Faculty assessment card; 2-step TI → COE), and Send to
  COE needs only marks + remarks (the "every faculty mark received" rule is gone). The ready
  bell no longer waits for faculty either: it goes when the column opens (CC approve / daily).
  (3) Result Compilation **Notify for Pending** also reminds the Training Section of pending
  Director assessments (`notifyTrainingSection()`, module `DirectorAssessmentPending` /
  `DirectorAssessment`). Tests: `CoeDirectorAssessmentFlowTest`.

- **2026-11-29: Director Assessment (Evaluation & Marks) tester fixes.** (1) "Director
  Assessment Ready" bell per subject to the Training Section (holders of `coe_evaluation_marks`;
  `notifyReady()`, once per subject per user; opens that course / drive / subject). (2) **Subject**
  filter. (3) Only **mapped** OTs (roll number + that subject's UPC) are listed or accept marks;
  the row shows the subject's code. (4) **Director remarks** column on the list (draft on leave);
  Approve asks one remark for the ticked OTs without one. (5) Notices shows "N Notices / M
  Memos", 0 included. (6) Opens on **All Courses**. Details: `docs/coe-director-assessment.md`.

- **2026-11-29: Marks Moderation: no per-row Moderate Marks.** Tester: the Action column (one
  OT's Moderate Marks) is removed. Moderation is only the header's **Moderate Marks**: the ticked
  rows, else every Not Moderated row the filters show (unchanged). Column-visibility key now `v3`.
  View only.

- **2026-11-29: Marks Moderation 403 for COE.** Tester: COE saw "Result Records and Marks
  Moderation" in the sidebar and got 403. The sidebar shows a menu to whoever holds its row's
  `permission_name`; the route demanded `coe_marks_moderation` only, and a menu row made in the UI
  can name another. The route now also accepts its menu row's permission: `menu.permission` takes
  the token `@menu` (`EnsureMenuPermission::MENU_TOKEN`, rows by `menus.route` = the path, active,
  not deleted). Used on Marks Moderation only. Tests: `CoeMarksModerationAccessTest`.

- **2026-11-29: Notify for Pending tells each faculty their own pending OTs.** Was one
  "Marks are pending for <subjects>" bell to every responsible faculty. Now one per faculty
  (subject faculty + the component's evaluators by assigned codes): "COE reminds you: marks are
  pending for N OTs on <course>. Subject — Component (Drive): n OTs (UC-01, UC-02, … +k more); …".
  One paper: module `FacultyResultEntryPending`, reference = component map id, the bell opens that
  sheet; several: `FacultyResultEntry`, the course. Tests:
  `CoeResultManagementFlowTest::test_notify_for_pending_tells_each_faculty_their_pending_ots`.

- **2026-11-29: Result Compilation tester fixes.** (1) COE users (Spatie role `COE`, not the
  approver) get a "Marks Approved by Faculty" bell when a faculty approves marks: who, Subject —
  Component (Drive, Course): N OTs (`coe_marks_given`, module `ResultCompilation`, opens Result
  Compilation; `notifyCoeMarksApproved()`). (2) Notify for Pending said "Nothing is pending"
  while the Participants List showed pending OTs: the list counts every Active drive and every
  paper, Notify only papers already held on a CC-approved drive. Now the 422 names why per
  drive / paper: waiting for (or rejected by) the CC, exam not over yet (with its date), Director
  Assessment (Training Section). `notifyPending()['reasons']`. Tests:
  `CoeResultManagementFlowTest::test_notify_for_pending_says_why_nothing_can_be_sent`,
  `test_approving_marks_notifies_coe`. Known: 11 older tests of that class fail because the
  fixture's `$this->ots` lists an OT once per subject code (UPC per subject, 2026-11-24).

- **2026-11-29: OTs are told when their marks are given.** Tester: the OT should be notified
  once the faculty gives marks. On **Approve** (not a draft, which can still change), each OT
  whose present mark it locks gets a `coe_marks_given` bell: "Your marks for Subject —
  Component (Drive) have been given by the faculty." No score (marks are moderated later).
  Absent papers and OTs without a login get none; sent after commit, failures logged
  (`ResultMarksService::notifyMarksGiven()`). No OT marks page: the bell opens the dashboard.
  Tests: `CoeResultManagementFlowTest::test_approving_marks_notifies_each_ot_with_a_login`.

- **2026-11-29: Result Entry (Faculty): Save as Draft no longer reloads.** Tester: saving
  refreshed the page and reset the filters. Drafts stay on Pending (still editable), so the
  sheet stays as it is (filters, search, page) and the saved values become the new "initial"
  (Reset goes back to them). Approve still opens **Completed** with Course / Subject / Component
  kept (`reloadSheet('completed')`, since 2026-11-19). View only.

- **2026-11-29: Generate Roll Number shows Number of OTs** (tester: as UPC Generate does).
  Read-only, filled when course + batch are picked (`courseBatchCounts` from
  `CourseParticipants::cohorts()`, the same OTs the run numbers; 0 for a course without OTs).
  Tests: `CoeRollNumberFlowTest::test_generate_shows_how_many_ots_it_will_number`.

- **2026-11-29: Roll Numbers / UPC: "Batch" is labelled "Service Batch".** Tester asked why an
  in-service course (Course Year 2026) offers 2023 / 2021 / 2016…: they are the OTs' service
  batches (`student_master.batch`), kept by decision (an in-service course has several, each
  numbered separately). Generate / Add Single Record (Roll Numbers) and UPC Generate now say
  "Service Batch" with a hint. Views only.

- **2026-11-29: Venue Allocation marks re-exams (design).** _(Removed 2026-12-07: re-exams are not seated.)_ Map Seating Plan's Drive Name list
  reads "Law (Re-open)" for a re-exam drive (tag in blue, select2 template; `mappableDrives()`
  `reexam`). The list's Subject cell reads "Law (Re-exam)" for a re-exam plan, the tag a link to
  the re-exam drive's Coordinates & Components (`allocationRows()` `reexam_drive_id`); the Subject
  filter offers "Law (Re-exam)" separately. Tests:
  `CoeReexamSeatingFlowTest::test_a_reexam_drive_reads_re_open_and_its_plans_link_re_exam`.

- **2026-11-27: Merit & Ranking and marksheets are drive-wise.** Each examination drive is
  ranked on its own marks (other drives of the course no longer hold it back); a course opens
  on its first drive. Marksheets: one per OT per drive (`coe_marksheets.examination_drive_id`,
  migration `2026_11_27_000001_make_coe_marksheets_per_drive`; unpublished course-wise rows
  deleted, published kept as legacy). Re-exam follows its main drive's merit. Merit also lists
  "Why not ranked". Details: Results → Merit & Ranking; Marksheets. Tests:
  `CoeMeritMultiSubjectFlowTest`.

- **2026-11-26: Merit opens on the first course; Director Assessment only when held.** Merit &
  Ranking with no `course` in the address (menu, Remove Filter) shows the first course, so its
  columns are that course's subjects; "All" in the dropdown (`course=` empty) still lists every
  course side by side (`merit(..., $firstCourseByDefault)`). The Director Assessment column, its
  "/ 172.50" and Part B in Grand Total's max appear only when a listed drive is a Director
  Assessment drive (`hasDirector`; was always shown, so Grand Total read "/ 262.50" for a 90-mark
  course).

- **2026-11-26: Moderation and Result Entry show the OT's code for that subject.** Unique
  Participant Codes are per subject, but `ResultMarksService::loadParticipants()` kept one per
  OT, so every subject showed the same code (tester: "wrong unique code" on Moderation). Each
  participant now carries `uniques` [subject pk => code]; `codeFor($p, $subjectPk)` (else the
  roll number) is shown on Marks Moderation and Result Entry, and `evaluatorNames()` matches a
  sub-coordinator's assigned codes against that subject's code only (it compared another
  subject's, so a faculty could see the wrong OTs).

- **2026-11-26: Examination Drive on Moderation and Merit; Merit columns follow the drives.**
  Result Records and Marks Moderation: Examination Drive filter and column (the component no
  longer carries " · drive"). Merit & Ranking: Examination Drive column (the drives a row's marks
  come from); the Drive filter now shows that drive only (`merit($scope, $course, $driveId)`, it
  used to narrow only the Re-exam list); subject columns, ICT / Hindi and Total (A)'s max are
  the subjects the listed drives hold (the fixed `MERIT_SUBJECTS` columns showed "-" and counted
  in Total (A), e.g. "/ 550"; they still set the order). Director Assessment column unchanged.
  Tests: `CoeResultManagementFlowTest::test_merit_ranks_fully_evaluated_ots_with_shared_ranks_and_service_pass_marks`.

- **2026-11-26: Result Entry opens on All Courses; Result Compilation is per drive.**
  Evaluation & Marks Entry (Faculty) no longer pre-selects the first course: "All Courses" (no
  `course`; `entrySheet()` with null = every course; Save works there too) and a **Remove Filter**
  link. Result Compilation: one row per **examination drive × subject** (drive name under the
  course; `?drive=` on Evaluated / Pending lists and Notify), so Maximum and Pending are that
  drive's components only (they summed every drive of the course: "Maximum 270"); every subject
  is listed before any mark is approved ("Exam not held yet" when no component is over).
  Course / subject / component / drive names decoded in `ResultMarksService::column()`.
  Faculty scope on Result Entry is unchanged (see Results). Tests:
  `CoeResultManagementFlowTest::test_compilation_counts_average_and_participant_lists`.

- **2026-11-25: Freeze needs an invigilator in every room.** Venue Allocation's Freeze is
  disabled (tooltip lists the rooms) and `freeze` refuses (422) while any room of the plan has no
  invigilator at all; an Offline Objective paper is exempt (`roomsWithoutInvigilators()`,
  `freeze_blocked` per list row). Tests:
  `CoeVenueAllocationFlowTest::test_freeze_needs_an_invigilator_in_every_room`.

- **2026-11-25: Venue Allocation tester fixes, round 2.** (1) Sidebar entries **My Invigilation
  Duty** (`coe_my_invigilation_duty`: Faculty, Internal Faculty, Guest Faculty) and **My Exam
  Seat** (`coe_my_exam_seat`: Officer Trainee, Student-OT), next to Venue Allocation, by migration
  `2026_11_25_000001_add_coe_my_duty_and_exam_seat_menus` (the freeze bells already went out; the
  pages had no menu). MTS invigilators still reach their page only by the bell. (2) Edit Seating
  Plan: Change Room is always clickable; with nothing ticked it says to tick OTs first.
  (3) Add / Edit Invigilators has an **Exam Time** column (`COALESCE(proposed_start_at,
exam_start_at)` – end, `examTimeLabel()`), and marks a person already in another room on that
  date (saved before the one-room-a-day rule, or busy in another drive) when it opens.
  (4) View / Print / export: the seat list's "Remarks" column is "Seat Type" (it only shows
  Laptop / Scriber / Moved; nothing to enter). (5) Course / subject / component / drive names
  decoded with `CourseParticipants::plainName()` on the list, dialogs, View / Edit / Print
  (`&#039;` and twice-encoded names showed as entities).

- **2026-11-25: Venue Allocation tester fixes.** (1) Map Seating Plan follows the design:
  Laptop Required stays a read-only count from OT Laptop Status (a per-OT Edit picker was tried
  and removed: change answers on OT Laptop Status); each component row shows **Exam Date &
  Time** ("01/11/2026 03:00 – 04:00 PM", CC slot else Tentative Exam Range times); the drive
  list decodes HTML-encoded names. (2) Map Seating Plan /
  Add Invigilators footers (Cancel / Map) stay on screen at 100% zoom: the `<form>` between
  `.modal-content` and the body broke Bootstrap's scrollable dialog. (3) "Mapped" toast was raw
  `<ul>` HTML (the global `sargam-success-toast.js` shows `html` as text): now plain text,
  title "Seating mapped". (4) Scriber Seating Available falls back to Room Master
  `scriber_count` when the room has no desk map (was always 0), as laptops already did
  (`ExamRooms` `room_scribers`, `roomScribers()`). Tests:
  `CoeVenueAllocationFlowTest::test_drive_shows_the_component_exam_date_not_the_range`.

- **2026-11-25: Add / Edit Invigilators follows the component's Exam Type.** Online Descriptive:
  all four roles. Online Objective: no Assistant Invigilator (picker disabled, header picker
  too when no room of the subject takes it; one saved earlier shows empty and is cleared on
  save; the server refuses it). Offline Objective still takes no invigilators.
  `VenueAllocationController::ROLES_NOT_TAKEN`, `locked` per room in the `invigilators` JSON.
  Tests: `CoeVenueAllocationFlowTest::test_an_online_objective_paper_takes_no_assistant_invigilator`.

- **2026-11-24: Roll Numbers Freeze Selected freezes only the selected rows** (it froze the whole
  course + batch). Regenerate stays blocked once any number is frozen. Tests:
  `CoeRollNumberFlowTest::test_freezing_freezes_only_the_selected_roll_numbers`.

- **2026-11-24: Roll number per course; Unique Participant Code per subject.** (1) One roll
  number per OT per **course** (`coe_roll_numbers` unique allocation + student, migration
  `2026_11_24_000002_make_coe_roll_numbers_per_course`; the value stays unique academy-wide):
  the same for every subject of the course, a different one on another course. Generate no
  longer refuses OTs numbered on another course. Generate / Add Single Record offer exactly the
  UPC / Examination Drive active courses (`CourseMaster::activeRunning`, OTs or not; a course
  without OTs offers its course year as batch).
  (2) Codes are per OT per **subject** (`coe_participant_codes.subject_master_pk`,
  migration `2026_11_24_000001_make_coe_participant_codes_per_subject`, which **deleted every
  existing code and cleared `faculty_unique_codes`**). Generate: Course (the same active courses
  as Examination Drive creation, `CourseMaster::activeRunning`) → Batch (as on Roll Numbers) +
  Subject (every active subject, not tied to the course) + Number of OTs + prefix + start. The page is now the **OT list** (OT, user name, code count per course,
  Status, View); a count or View opens **one OT's codes** (`GET unique-participant-code/ot/{student}`,
  `?course=` presets the filter) with Freeze / Delete. Mapping = one row per OT per
  subject code. **Changed on Roll Numbers / UPC / Mapping only** (other screens deliberately
  untouched) — see Known gaps. Tests: `CoeParticipantCodeFlowTest`,
  `CoeCourseMappingFlowTest`.

- **2026-11-24: Roll Numbers / UPC bulk buttons match and always show.** UPC's "Delete All" /
  "Freeze All" are now **Delete Selected** / **Freeze Selected**; Roll Numbers' Delete / Freeze /
  Notify Selected moved from the page header into the tabs row before Download / Print, styled
  as on UPC. On both pages they are always visible (were shown only once a row was ticked);
  with nothing ticked they show "Nothing selected". Selection logic unchanged. Views only.

- **2026-11-23: Unique Participant Code: Generate keeps existing codes.** Tester bug: generating
  again gave OTs that already had a code a new one (it replaced the course's pending codes), and
  one frozen code blocked new OTs entirely. Now only OTs without a code get one, numbered after
  the course's highest; nobody's code changes. Also (tester): Batch filter + column, DT Name
  (login) replaced by Display Name, OT Name = full name, and no hand Edit of a code. Details:
  Roll numbers, UPC, mapping. Tests: `CoeParticipantCodeFlowTest`.

- **2026-11-22: Director Assessment (Evaluation & Marks, Training Section).** The old mock at
  `admin/coe/evaluation-marks` (menu "Evaluation & Marks", `coe_evaluation_marks`, now enforced)
  is real: TI quick-enters the Director's overall marks per OT, reviews the OT profile
  (faculty marks, notices & memos, photo, Previous / Next), adds remarks and **Sends to COE**
  (locks). Stored on the drive's "Director…" component in `coe_evaluation_marks`; feeds
  Compilation / Moderation / Merit part B. Details: `docs/coe-director-assessment.md`. Tests:
  `CoeDirectorAssessmentFlowTest`.
- **2026-11-20: OTs see their exam seat.** The freeze bell (`coe_seat_allocation`, already sent)
  now opens **My Exam Seat** (`GET admin/coe/my-exam-seat`, `VenueAllocationController::mySeats`,
  OT from the session like Laptop Declaration; frozen plans only): a card per exam with date,
  Today/Upcoming/Completed, paper, drive, room, building/floor, seat + block, laptop/scriber,
  and a hall map marking only their desk. Sidebar entry: since 2026-11-25 (`coe_my_exam_seat`). Tests:
  `CoeVenueAllocationFlowTest::test_an_ot_sees_their_seat_once_the_plan_is_frozen`.
- **2026-11-20: Invigilators are notified on freeze and see their duties.** Freezing a seating
  plan sends each invigilator (faculty via `employee_master_pk`, MTS via their own
  `employee_master.pk`) a `coe_invigilation` bell: role, paper, date, room. Their page **My
  Invigilation Duty** (`GET admin/coe/my-invigilation-duty`, `VenueAllocationController::myDuties`,
  auth only, own duties on frozen plans only) lists date, Today/Upcoming/Completed, role, drive,
  course, paper, room, OTs, with View Seating / Print. Sidebar entry: since 2026-11-25 (`coe_my_invigilation_duty`).
  Tests: `CoeVenueAllocationFlowTest::test_freeze_notifies_invigilators_and_lists_their_duty`.
- **2026-11-20: Freezing a seating plan locks its invigilators.** _(Since 2026-12-07 an empty role on a frozen plan can be filled; who is assigned stays locked.)_ Frozen rows lose Add / Edit
  Invigilators; the dialog refuses to open from one (422) and shows a drive's frozen rooms
  read-only (`frozen`, not sent on save); `storeInvigilators` refuses a frozen room. Assign
  invigilators before freezing. Tests: `CoeVenueAllocationFlowTest::test_a_frozen_plan_locks_its_invigilators`.
- **2026-11-20: An invigilator takes one room per exam date.** Was "one room per paper"; now a
  person (any role; faculty and MTS separately) in any room on a date is hidden from every other
  room that day, across papers and drives (`busy` in the `invigilators` JSON), and the save
  refuses it (`storeInvigilators`, `dayRoomsOutside()`, day = `COALESCE(dcm.exam_date,
sp.exam_date)`). Tests: `CoeVenueAllocationFlowTest::test_one_person_invigilates_one_room_a_day_across_papers`.
- **2026-11-20: Add / Edit Invigilators pickers show full names.** The open list is 340–440px
  wide (`.va-inv-dd`, one name per line) and slides left to stay inside the dialog; the chosen
  name wraps to two lines (full name in the tooltip). `invSelect2()` in `venue_allocation/index`.
- **2026-11-20: Venue Allocation Delete works.** The list's Delete buttons (`.va-act--del`) never
  opened the confirm: `CoeGrid.confirmDelete` was called without `trigger`, so it listened for
  `.coe-act--del`. Server rule unchanged: any room of a not-frozen plan can be removed.
- **2026-11-20: View Seating Plan lists every OT.** Details panel (drive, course, paper, date,
  room, status, counts) and a searchable Seat Details table; a row and its desk highlight
  together. `allocationDetail()` now carries `drive` and decodes HTML-encoded names. Tests:
  `CoeVenueAllocationFlowTest::test_view_lists_every_seated_ot_with_the_plan_details`.
- **2026-11-20: Seating plan Download: Excel, PDF, CSV.** Edit / View Seating Plan's Download
  menu calls `GET venue-allocation/{id}/export/{excel|pdf|csv}` (`seatsExport`, the shared
  `ExportsMasterGrid` export: branded, exam + room in the filter band, audit-logged). Tests:
  `CoeVenueAllocationFlowTest::test_seat_list_exports_as_excel_pdf_and_csv`.
- **2026-11-20: Seating plan Print is a branded sheet.** Print on Edit / View Seating Plan
  opens `GET venue-allocation/{id}/print` (`printSheet`, view `venue_allocation/print`): a
  standalone A4 landscape page with the masters' LBSNAA print header, exam details, the hall
  with each desk's roll number, seat list, invigilators (signature column) and signature
  lines; it prints itself. Tests: `CoeVenueAllocationFlowTest::test_print_renders_the_branded_seating_plan`.
- **2026-11-20: Edit Seating Plan asks for Verify & Save before leaving.** After a swap or
  Change Room (each saved at once), leaving by a link or the back arrow shows "Please Verify &
  Save" and stays; reload/close gets the browser prompt. Flag in `sessionStorage`
  (`coeSeatPlanEdit:unverified:{id}`, this tab only), cleared when Verify & Save passes.
  Client-side only: nothing stops another tab or a direct URL.
- **2026-11-20: Edit Seating Plan can change an OT's room.** Tick OTs → Change Room →
  another room of the paper, or a free exam room (joins the plan as a Manual room). Details:
  Venue and seat allocation → "Change Room". Tests: `CoeVenueAllocationFlowTest::test_change_room_*`.
- **2026-11-20: Venue Allocation list has an Examination Drive column** (with a filter),
  from the plan's component map (`—` for plans made before drives). Tests:
  `CoeVenueAllocationFlowTest::test_the_list_shows_the_examination_drive`.
- **2026-11-20: Venue Allocation shows the exam date, not the range.** Map Seating Plan and
  Edit Invigilators show the component's `exam_date` only (as Faculty Coordinates &
  Components does), not `exam_date – exam_end_date`. Tests:
  `CoeVenueAllocationFlowTest::test_drive_shows_the_component_exam_date_not_the_range`.
- **2026-11-20: Venue Allocation offers only CC-approved drives.** Map Seating Plan's drive
  list (and the course-first component list) skips drives pending / rejected at CC; the
  server refuses them too (`VenueAllocationController::mappableDrives`, `resolveValidated`).
  Tests: `CoeVenueAllocationFlowTest::test_a_drive_pending_at_cc_is_not_offered_or_accepted`.
- **2026-11-30: Merit & Ranking no longer waits for Marks Moderation.** A mark counts as
  soon as the faculty approves it (`ResultMarksService::isFinal()` = approved); a
  moderated mark, once saved, still replaces it. Merit page notices no longer mention
  moderation. Details: Results → "Merit & Ranking". Tests:
  `CoeResultManagementFlowTest` (merit), `CoeMarksheetFlowTest` (its stale "marksheet
  number on the page" check fixed to the 2026-11-19 Remarks line).

- **2026-11-30: OMR marks read from the OMR app's `sheets` + `exams`.** `OmrMarks` no
  longer reads `coe_exam_omr` (now unused, left in place). The OMR app's own tables sit in
  the Sargam DB (production: same DB; dev: copied once from `lbsna_omr`). Link:
  `sheets.exam_id = exams.id`, `exams.drive_component_map_id` = the component row id
  ("OMR Exam ID"). Scanning / exams / verifying are the OMR app's work; Sargam only reads.
  Seeder renamed `CoeOmrDummySeeder`. Details: Results → "OMR sheets". Tests:
  `CoeOmrMarksFlowTest`.
- **2026-11-23: Evaluation Through = OMR.** New option on Map Faculty / faculty setup. An
  OMR component's Result Entry marks are pre-filled from the OMR sheet score (source table
  changed 2026-11-30, see above; the component row's `examination_drive_component_maps.id`
  is shown on the setup row as "OMR Exam ID"; OT matched on roll number; `verified` sheets only). Saving
  components now updates rows in place, so a row id no longer changes on Save. Details:
  Results → "OMR sheets", Examination Drive → Save rules. Tests: `CoeOmrMarksFlowTest`.
- **2026-11-20: OMR sheets table `coe_exam_omr`.** Copy of the OMR app's `sheets` table
  (`lbsna_omr` database): same 32 columns, no extras, no foreign keys. **Unused since
  2026-11-30** (table and migration kept; nothing reads or writes it).
- **2026-11-19: Marksheet shows Remarks, not the number.** On the printed marksheet
  (`marksheet/show.blade.php`) the "Marksheet No." line is replaced by a blank
  "Remarks: \_\_\_\_" line, filled by hand. View only: nothing stored; the number is still
  generated and shown in the Generation / Verified lists.
- **2026-11-19: Unfreeze needs remarks.** COE must enter a reason (required, max 500) in
  the Unfreeze popup; the server refuses it without one. Saved on the paper
  (`question_papers.unfreeze_remarks`, latest only), in the Question Paper Logs detail
  (`V2 · reason`, cut to 100 chars) and `laravel.log`, and added to the "Question Paper
  Reopened" bell for faculty and Rajbhasha. Details: Question papers → "Flow". Tests:
  `AdminQuestionPaperTest::test_unfreeze_sends_a_published_paper_back_to_the_faculty`.

- **2026-11-18: Faculty edits the translated paper, then freezes.** As soon as Rajbhasha
  sends the translation back (Pending Verification), the faculty sees **Edit Translated
  Paper**, not only after a COE unfreeze. The edited translation stays with the faculty
  (no trip back to Rajbhasha) and they freeze it with the OTP. Edit Original Paper still
  sends it back to Rajbhasha. Details: Question papers → "Flow". Tests:
  `FacultyQuestionPaperUploadTest::test_faculty_edits_the_sent_back_translation_then_freezes_it`.
- **2026-11-18: Rajbhasha View Original Paper: OTP verification first.** Before the
  original question paper opens, Rajbhasha must verify a 5-digit OTP sent to their
  mobile; a verified OTP opens that paper once (10 min), so every view needs a new OTP.
  Applies to View Original Paper and the original's See Attachment on My Question Paper.
  Translated paper, faculty and admin views are unchanged. Details: Question papers →
  "Rajbhasha View Original Paper needs an OTP". Tests: `RajbhashaQuestionPaperTest`.

## Stack and commands

- Laravel 9, PHP 8.2 (XAMPP), MySQL. Spatie permission, Yajra DataTables,
  Maatwebsite Excel, DomPDF / mPDF.
- `QUEUE_CONNECTION=sync`, files on the private `local` disk (`storage/app`).
- Tests: `php artisan test --filter=Coe` (Feature `tests/Feature/Coe*FlowTest.php`,
  Unit `CoeMarksModerationTest`, `CoeSeatAllocatorTest`, plus `AdminQuestionPaperTest`,
  `FacultyQuestionPaperUploadTest`, `QuestionPaperLogTest`, `RajbhashaQuestionPaperTest`).
- **Tests run against the real database `.env` points at** (see the comment in
  `phpunit.xml`). Never use `RefreshDatabase` / `DatabaseMigrations`: they would drop
  the dev schema. Use `DatabaseTransactions` and skip when fixture data is missing.

## Where the code lives

| Kind                      | Path                                                                                                                                                                     |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Controllers               | `app/Http/Controllers/Admin/COE/` (+ `Concerns/`)                                                                                                                        |
| Services (business rules) | `app/Services/COE/`                                                                                                                                                      |
| Models                    | `app/Models/COE/` **and** `app/Models/` (`ExaminationDrive`, `ExaminationDriveFacultyMap`, `ExaminationDriveComponentMap`, `QuestionPaper`, `QuestionPaperLog`, masters) |
| Imports / Exports         | `app/Imports/COE/`, `app/Exports/COE/`                                                                                                                                   |
| DataTables                | `app/DataTables/Coe*`, `ExaminationDrive*DataTable`, `Concerns/CoeMasterCells`                                                                                           |
| Sanitizer                 | `app/Support/COE/PaperHtmlSanitizer.php`                                                                                                                                 |
| Views                     | `resources/views/admin/coe/<screen>/`, shared bits in `admin/coe/partials/`                                                                                              |
| JS / CSS                  | `public/js/coe-grid.js`, `coe-paper-viewer.js`, `coe-seat-map.js`, `public/css/coe-admin.css`                                                                            |
| Routes                    | `routes/web.php`, one block `prefix('admin/coe')->name('admin.coe.')` (starts at the `// COE -> Question Paper Management` comment)                                      |
| Migrations                | `database/migrations/*coe*`, `*question_paper*`, `*examination_drive*`                                                                                                   |
| OMR module                | `omr/` (namespace `Omr\`: controllers, models, services, views, routes, its migration; see `omr/README.md`)                                                              |

## End-to-end flow

```
Masters (type, term, component, building/floor/room, subject max marks,
         service passing marks, grade, scriber, signature)
  → Examination Drive (admin maps Subject → Faculty)
  → Faculty setup (components, marks, dates, sub-coordinators, OT codes)
  → Course Coordinator approves (cc_status = approved)
  → Question paper: faculty writes → Rajbhasha translates → faculty freezes with OTP → published
  → Roll numbers + Unique Participant Codes (per course + batch), then freeze
  → Laptop declaration (OT) / OT Laptop Status (admin), scriber mapping for PwBD OTs
  → Venue allocation / seat plan → freeze (published)
  → Result Entry (faculty, after the exam date) → Approve
  → Marks Moderation (Training section) → Result Compilation → Merit & Ranking
  → Marksheet: UDC signs → AAO signs → COE signs = published → Verified Marksheet
```

## Access control

- Everything sits behind `auth`. Screens are gated with `menu.permission:<key>`
  (`App\Http\Middleware\EnsureMenuPermission`, alias in `app/Http/Kernel.php`):
  Super Admin always passes; otherwise the user needs **any** listed permission
  (`hasMenuPermission()` in `app/helpers.php`). The permission name equals
  `menus.permission_name`; the sidebar is DB-driven (`MenuService::buildMenus()`),
  under the Setup › **COE** menu group.
- Menus and permissions are added by idempotent migrations (`Permission::firstOrCreate`,
  then clear caches). Follow that pattern for new screens.
- **Enforced on the route:** question paper screens (`coe_question_paper`,
  `coe_my_question_paper_faculty`, `coe_my_question_paper_rajbhasha`,
  `coe_question_paper_logs`, `coe_cc_question_paper`), `coe_roll_code_mapping`, `coe_result_compilation`,
  `coe_faculty_result_entry`, `coe_merit_ranking`, `coe_marks_moderation`,
  `coe_evaluation_marks` (Evaluation & Marks / Director Assessment),
  `coe_signature_master`, `coe_marksheet_generation`, `coe_verified_marksheet`,
  `coe_omr_evaluation` (OMR Evaluation, every `omr/` route), `coe_attendance_records`, `coe_reports`,
  `coe_medal_prize`, `coe_section_nominations` (Medal & Prize Management, design pages).
- **Not enforced (`auth` only):** all Master Data routes, Examination Drive (admin,
  faculty, CC, COE), Roll Numbers, UPC, Laptop & Scriber Seats, OT Laptop Status,
  Venue Allocation, My Invigilation Duty / My Exam Seat / My Marksheet (each shows only the user's own data), Scriber Master,
  the faculty Evaluation & Marks mock screen. The menu keys
  exist but no route checks them. Some controllers check access themselves (`coeIndex`
  needs role COE/Super Admin, CC approve/reject checks coordinator, Laptop Declaration
  checks the user is an OT).
- Roles granted by migrations: **Faculty** gets `coe_my_question_paper_faculty`,
  `coe_faculty_examination_drive`, `coe_cc_examination_drive`,
  `coe_faculty_result_entry`. **COE** gets `coe_coe_examination_drive`,
  `coe_roll_code_mapping`. All other keys are assigned through Roles & Permissions.
- **Course Coordinator is not a Spatie role:** `course_coordinator_master.Coordinator_name`
  holds the CC's `faculty_master.pk` per course (`CourseCoordinatorService`; main CC only).
- **Rajbhasha** = whoever holds `coe_my_question_paper_rajbhasha`.
- **Login ↔ faculty:** `faculty_master.employee_master_pk = user_credentials.user_id`.
  Faculty without this link can't be notified or recognised as mapped.
- Spatie roles used by name: `Faculty`, `COE`, `UDC`, `AAO` (screen grants only; marksheet
  signing follows Signature Master since 2026-12-04), `Rajbhasha` (holds `coe_my_question_paper_rajbhasha`). Only `COE` is
  created by a migration; the others were created through the Roles UI (they exist on
  the dev DB). Grants made through the UI (e.g. COE → `coe_question_paper`,
  `coe_marksheet_generation`; UDC/AAO → `coe_marksheet_generation`) live only in the DB.
- `coe_marks_moderation` has **no migration**; the menu row is made in the UI (dev: "Result
  Records and Marks Moderation", role COE holds it). The route admits `coe_marks_moderation` **or**
  the permission that menu row carries (`@menu`, 2026-11-29).

## Examination Drive (`ExaminationDriveController`)

- A drive = one course + service + exam type + term + `academic_session` (MySQL YEAR).
  Tables: `examination_drives`, `examination_drive_faculty_maps` (one faculty per
  subject per drive), `examination_drive_component_maps` (one row per
  drive+subject+component: `max_marks`, `passing_marks`, `weightage`, `source`,
  `exam_date`/`exam_end_date`, `exam_mode`, `exam_type`, JSON `sub_faculty_names`,
  `faculty_codes` {faculty: [roll nos]}, `faculty_unique_codes` {faculty: [UPCs]}).
- `status`: 0 Draft, 1 Active, 2 Closed. `cc_status`: null, `pending`, `approved`,
  `rejected`. `ExaminationDrive::progress()` gives the label shown everywhere.
- **Admin** (`index`, `store`, `update`, `show` = Map Faculty, `coordinates`): drive dates
  must sit inside the course dates (`course_master.start_year` holds the start date);
  faculty must be active **internal** (`faculty_type = 1`); `update` replaces all faculty
  maps (so map ids change) and is refused when Closed / CC-pending / CC-approved.
  `phase` is written from `academic_session`. **One Director Assessment drive per course**
  (2027-01-01, `assertOnlyDirectorDrive()`).
- **Faculty** (`facultyIndex`, `facultySetup`, `saveComponents`, `assignFaculty`): never
  sees Draft drives; a mapped faculty sees only their subjects. Save rules:
    - `passing_marks` is forced to the drive service's active **Service Passing Marks**.
    - Sum of a subject's component `max_marks` ≤ its active **Subject Max Marks**;
      total weightage ≤ 100. Missing master value = save fails.
    - Exam range must fall inside the drive dates.
    - **OT codes:** within one **component**, a roll number / UPC belongs to only one faculty
      (`sharedCodesCheck()` / `sharedCodesError`); another component of the subject may give the
      same OTs to a different faculty. Every drive since 2026-12-03 (was per subject; Director
      Assessment drives per component since 2026-12-02).
    - Course codes come from the batch equal to `academic_session`, else the latest batch.
    - When every mapped subject has components, the drive goes to the CC
      (`sendToCoordinator`, `cc_status=pending`). An admin save never sends it.
    - A component saved again is **updated in place** (keyed on component), so its
      `examination_drive_component_maps.id` stays the same; components left out are
      deleted; the same component twice in one save is refused. The id is what the OMR
      app stores as `exams.drive_component_map_id` (shown as "OMR Exam ID" on an OMR row).
    - Evaluation Through (`source`, `SOURCES`): `Faculty`, `Sargam`, `Sargam 2.0` (no
      faculty), `OMR` (`OmrMarks::SOURCE`; faculty optional, marks from OMR sheets).
    - Exam Mode (`EXAM_MODES`) and Exam Type are independent (2026-12-23); Exam Type = an active
      row of Component Exam Type Master (or the one the drive's components already have). Rules
      on the type go through `ComponentExamType` (MCQs: answer key; Mode + MCQs: invigilators).
- **CC** (`ccIndex`, `ccApprove`, `ccReject`): approve sets proposed start/end dates
  (inside course dates) as the drive dates; reject needs remarks, faculty can re-save.
  A mapped faculty is locked after approval; admins are not.
- **COE** (`coeIndex`): read-only overview, no approve/reject.

## Masters

All server-side masters share the view `admin.coe.examination_term.index`, driven by a
`$master` config array and `CoeGrid.simpleMasterServerSide()`. Row ids are `encrypt()`ed;
store with `pk` = edit. Delete is allowed only for **inactive** rows that nothing uses.

| Master                              | Table                                                        | Key rules                                                                                                                                                                   |
| ----------------------------------- | ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Examination Type / Term / Component | `examination_type_master`, `term_master`, `component_master` | name unique, max 100                                                                                                                                                        |
| Component Exam Type                 | `coe_component_exam_type_master`                             | name unique, max 100; a rename follows on `examination_drive_component_maps.exam_type`; MCQs can't be renamed / deleted (answer key, invigilators); 2026-12-23              |
| Building                            | shared `building_master`, `building_type='Classroom'` only   | name unique among Classroom buildings; inactive = **2**                                                                                                                     |
| Floor                               | shared `floor_master`                                        | name unique; inactive = 2                                                                                                                                                   |
| Room                                | shared `building_floor_room_mapping`                         | `room_name` = active `venue_master.venue_short_name`; `room_type` frozen to Classroom; laptop/scriber count ≤ capacity; `faulty_laptop_count` only if the DBA column exists |
| Subject Max Marks                   | `subject_max_marks_master`                                   | one active row per subject; caps component max totals                                                                                                                       |
| Service Passing Marks               | `service_passing_marks_master`                               | one per service; **labelled "Passing Percentage" but compared as raw marks**                                                                                                |
| Grade                               | `coe_grade_master`                                           | active ranges may not overlap; **not used by any result calculation yet**                                                                                                   |
| Scriber's Master                    | `coe_scriber_master`                                         | name picked from Active `employee_master` (phone / email pre-filled, editable); phone 10 digits, unique email, role 1 Primary / 2 Secondary; can't change role / delete while assigned                                                                      |
| Signature Master                    | `coe_signature_master`                                       | designation from `designation_master`, person from active `employee_master`; jpg/png ≤ 2 MB on `local` disk `coe/signatures`; served via `signature-master/{id}/file`       |

Exports: `Concerns/ExportsCoeMaster` → `ExportsMasterGrid::renderMasterExport`
(csv / excel / pdf / print, audit-logged). Client-side grids print with
`partials/print_brand.blade.php`.

## Question papers

Services: `QuestionPaperService` (faculty), `RajbhashaPaperService`, `AdminPaperService`,
`QuestionPaperStorage`, `QuestionPaperLogger`, `QuestionPaperNotifier`, `FreezeOtpService`.
Table `question_papers` (**one per drive + subject + component** since 2026-12-07, keyed on
`examination_drive_component_map_id`, unique; soft deletes; NULL = an older paper whose subject had
no component), `question_paper_logs` (append-only, no FK). Owed papers = every component row of each
subject in `examination_drive_faculty_maps` (`QuestionPaperService::paperComponents()`, Director
system row excluded); the subject's faculty writes them all.

- **Statuses** (strings, also used as CSS classes, so keep the hyphens):
  `pending-faculty` (virtual, no row yet) → `pending-rajbhasha` → `translated` →
  `sent-for-approval` → `published`. Virtual `pending-cc` = drive not CC-approved yet.
  Each screen maps these to its own badge labels.
- Flow: faculty writes in Summernote (no file upload any more) → `pending-rajbhasha`;
  edit allowed in `pending-rajbhasha` / `sent-for-approval` (bumps version, sends back to
  Rajbhasha). Faculty can't edit while it is `translated` (Rajbhasha's unsent draft).
  Rajbhasha translates in place (templates are bilingual) → `translated` →
  Send for Approval → `sent-for-approval` (faculty: "Pending Verification"). There the
  faculty either **edits the original** (next version → back to Rajbhasha, translation kept
  for Rajbhasha to correct), or **edits the translation itself** (Edit Translated Paper,
  `QuestionPaperService::translationEditable()`: stays `sent-for-approval`, no trip back
  to Rajbhasha, `translated_by` unchanged, logged as Faculty / Translation / Updated), or
  **Edit & Self-Translate** (2026-12-03: edits the original as the next version but keeps it,
  `saveOriginalSelf()` → `addNextVersion(..., false)`: stays `sent-for-approval`, translation
  kept, **no Rajbhasha bell**, logged "V<n> · self-translate"; the save goes on to Edit Translated
  Paper), or **Send to Rajbhasha** (2026-12-03: same version back to `pending-rajbhasha`, any
  number of times, also after a reopen; translation kept for Rajbhasha to correct; optional remarks
  (**max 100 characters**, 2026-12-09) → `comments`, shown on both lists and in the "Question Paper Sent for Re-translation" bell;
  `sendBackToRajbhasha()`, log "Sent back to Rajbhasha"), then **freezes with a 5-digit SMS OTP** → `published`. COE can **unfreeze** (back to
  `sent-for-approval`, same choices again; **remarks required**,
  `QuestionPaperListController::unfreeze` validates `remarks` required|max:500, the popup
  keeps itself open while the box is empty; stored in `unfreeze_remarks`, logged, and sent
  in the Reopened bell) or **delete** (route only, no button, any status).
- Faculty routes use the **`examination_drive_component_maps.id`** as `{paper}` (the faculty map
  id until 2026-12-07); Rajbhasha and admin routes use `question_papers.id`.
- A faculty owns a paper when its row is in `papersForFaculty()`. Look it up **once** per action
  with `QuestionPaperService::lookup()` (row + paper) and pass it as `$found`; don't call
  `findForFaculty()` / `paperFor()` again in the same action (each builds the whole list).
- **OTP** (`FreezeOtpService`): hashed in cache 10 min, 5 sends / 5 wrong tries per 10 min,
  sent via `GupshupSmsService` using `COE_FREEZE_OTP_DLT_TEMPLATE_ID` /
  `COE_FREEZE_OTP_MESSAGE`. If unset, local/testing/staging **write the OTP to
  `laravel.log`** (`COE freeze OTP …` / `COE view OTP …`); other environments refuse.
  Two purposes, each with its own cache/throttle keys so one can't stand in for the other:
  `PURPOSE_FREEZE` (default, keys `coe_freeze_otp:*`, unchanged) and `PURPOSE_VIEW`.
- **Rajbhasha View Original Paper needs an OTP, every time** (`RajbhashaPaperService`
  `sendViewOtp` / `verifyViewOtp` / `takeViewPass`):
    1. View Original Paper or the original's See Attachment opens the shared OTP modal
       (`partials/freeze_modal`, retitled "Verify OTP"), which sends
       `POST my-question-paper/{paper}/original-otp`. The number is the login's
       `user_credentials.mobile_no`, else `employee_master.mobile`.
    2. `POST …/original-otp/verify` with the right code puts a one-time pass for that
       paper in the session (`coe_qp_view_pass.{id}`, 10 min).
    3. `GET …/original` uses the pass up; without one → 403. So every view needs a new OTP,
       and an OTP opens only its own paper. A browser (non-JSON) GET is 404 and doesn't
       use the pass. Both POSTs are `throttle:10,1`; the code is checked by
       `FreezeQuestionPaperRequest`.
       The pass lives in the session only: logout (`session()->invalidate()`) or session
       expiry drops it, so after a new login the OTP is asked for again (tested in
       `test_a_new_login_needs_the_otp_again`). An OTP _code_ sent before is in the cache by
       user + paper and still works for its 10 min.
       View Translated Paper, and the faculty / admin original views, need no OTP.
- **Templates are Blade files** in `faculty_question_paper/templates/` (`standard`,
  `multi_section`, `case_study`, `omr`, shared `_head`, `_section`), registered in
  `FacultyQuestionPaperController::TEMPLATES`. COE sends templates as .docx; convert them
  by hand into Blade. The chosen template isn't stored, only the HTML.
- **Sets** (2026-12-16): made on Add Question Paper, always (2–8, no off switch); `paper_sets` NULL = a paper saved before, a single paper.
  Same questions: the stored file is Set A only and every view builds the other sets from it
  (`PaperSets::expand()`), so never read a paper with sets without passing `$qp->sets()` to the
  viewer. Different questions: all sets in the one stored file (`PaperSets::combine()` / `split()`).
  The old design-only `sets.blade.php` is gone (an earlier move into Add Question Paper was
  reverted in `ccf9a75a9`). The translation editors (Rajbhasha's Translate, the faculty's Edit
  Translated Paper) show the same cards locked (2026-12-17): Set A translated, B … previews; or,
  different questions, set by set (`set_html[]`).
- **Answer key** (2026-12-16): MCQs components only (Online / Offline Objective before 2026-12-23), required on upload,
  `question_papers.answer_key` (set letter => A–D per numbered question; Set A only for same
  questions). **Who sees it is the faculty's choice** (2026-12-18, `question_papers.answer_key_viewers`):
  ask `AnswerKeyAccess` (`onCoeList()` / `forRajbhasha()` / `forEvaluator()`) before passing
  `$qp->answerKey()` to a viewer, else pass null; the faculty's own views always get it. Since 2026-12-21 a gated paper
  (`isGated()`) reaches the ticked users, paper and key, only after Freeze + **CC approval** (`ccApproved()`, Question
  Paper Approval (CC), `CcPaperService`); COE's list asks `paperOnCoeList()` for the paper itself. A translation must keep every numbered question
  (`AnswerKey::checkTranslation()`, message without the key, also checked at freeze).
  The faculty adds / removes questions with **+ Question / − Question** (2026-12-17); the answers
  move with their questions. Doing that after a translation exists (Edit & Self-Translate) makes the
  translation no longer fit, so Freeze is refused until it is corrected.
- **Drafts** (2026-12-17): Save as Draft on the faculty's own editor pages and on Rajbhasha's
  Translate keeps the editor's whole state in `coe/question-paper-drafts/` (`QuestionPaperDrafts`)
  until Upload Paper; it is not a version and no list shows it.
- Storage: `local` disk `coe/question-papers/{drive}/…html`, not encrypted. HTML is
  cleaned by `PaperHtmlSanitizer` on write **and** on every read. Legacy `.docx` papers
  are view-only.
- Viewer: the View Question Paper page (2026-12-21, `paper_view/show`, `CoePaperViewer.page()`)
  shows the paper from the JSON, set by set;
  JSON only (`ShowsPaperInViewer`), no-store headers, name·ID·IP·time watermark;
  the editor reports "Paper Hidden" (window left / PrintScreen). These guards only deter.
- Logs: every view/edit/freeze/print is logged with role, module, IP; failures never
  block the action. The Logs screen is server-side (2026-12-09): never load the whole log;
  go through `QuestionPaperLogger::query()` and page it.

## Roll numbers, UPC, mapping

- Participants of a course: `CourseParticipants` (`student_master.course_master_pk` UNION
  active `student_master_course__map`; batch = `COALESCE(NULLIF(batch,0), course_year)`).
- **One roll number per OT per course** (same for every subject of it; another course gives
  another number; values unique academy-wide). Look a number up by OT + course
  (`RollNumberWriter::existingOn`, `CourseParticipants::rollNumbersOn`), never by OT alone.
  **UPC: one per OT per subject** of a course.
- **Roll numbers** (`RollNumberController`, `RollNumberAllocator`, `RollNumberWriter`):
  one allocation per course + batch (`coe_roll_number_allocations`, `coe_roll_numbers`; a number
  belongs to the allocation that issued it).
  Format `prefix-serial` (padding = digits typed in Start Number). Strategies:
  allocation rules / random with rules / sequential by service, name, OT code. Rules:
  avoid same service consecutively, alternate gender (theatre rule stored, not applied).
  Regenerate rewrites the whole run. Excel import matches on Participant ID. **Freeze works on
  exactly the roll numbers selected** (2026-11-24; was the whole run), notifies those OTs, **no
  unfreeze**. A run with any frozen number cannot be regenerated; it is marked frozen once every
  number is, and only then refuses Add Single Record / import.
- **Unique Participant Code** (`UniqueParticipantCodeController`, `coe_participant_codes`):
  anonymous code used instead of the roll number when a **subject** is evaluated (`UC-0324`, no
  separator, ordered by name). One per OT per course + batch + subject, the same unit as a
  roll-number run; unique within that course + batch + subject (another subject may reuse the
  code). Generate: Course (`CourseMaster::activeRunning`, exactly Examination Drive's list) →
  Batch (the batches the course has OTs in; a course without OTs offers its course year), Subject
  (all active `subject_master` rows, independent of the course), Number of OTs (read-only, that
  batch), prefix, start. **Batch = `student_master.batch`, the officer's service batch**: an
  in-service course's OTs spread over many batches, so each batch is generated separately, on
  both Roll Numbers and UPC. Freeze is per row; no unfreeze. **Generating again never
  changes a code already given**: only OTs without a code for the subject get one, numbered on
  from the course + batch + subject's highest code of that prefix. **Hand edit of a pending code**
  (2026-12-16, one OT's codes → Edit; refused when frozen, taken in the subject, or given to a
  faculty on a not-Closed drive). Two screens: the OT list (`index`: OT Name, User Name from `user_credentials`,
  one column per course with the OT's code count, Status = Frozen once all their codes are,
  View; filters Course, Status; a checkbox per OT, and Delete / Freeze Selected act on every code
  of the ticked OTs, frozen ones kept) and one OT's codes (`ot`, opened by a count with `?course=` or by
  View: Course, Subject, Unique Code, Status, Edit / Freeze / Delete, Delete / Freeze Selected). The
  Generate modal is the shared partial `unique_participant_code/_generate`.
- **Roll No ↔ Unique Code Mapping** (`RollCodeMapping`): read-only, confidential (undoes
  the anonymity), COE only. One row per OT per subject code (+ one "Unique code missing" row
  for an OT with a roll number and no code at all). Filters: Course, Subject, Mapping; the
  summary chips and the export (`?subject=`) follow Course and Subject.

## Laptop and scriber

- **Laptop Availability Form** (`LaptopDeclarationController`): the OT's own one-shot form
  (OT resolved from the session, `user_category='S'`). Fields: laptop required + reason,
  has disability, scriber required + remarks.
- **OT Laptop Status** (admin): add one answer for many OTs of a course, or Excel import
  (laptop + reason only). OTs must hold a roll number.
- **Scriber:** "OT with Disabilities: Yes" + "Scriber Required: Yes" (OT's form or OT Laptop Status) is
  enough; the profile's PwBD category (`student_master.ph`) is no longer required (2026-12-03).
  Note the PH seating category comes from `has_disability` on the laptop response, a
  different signal.
- Saving scriber details for a course **unassigns** scribers from disabled OTs not in
  the submitted table (`assignScribers`).
- Table `coe_laptop_responses` (`source` 1 OT / 2 Admin, `disability_type` 1 Handicapped
  / 2 Blind).

## Venue and seat allocation

- Chain: `coe_seat_plans` (course + batch + component map + `candidate_category`
  0 All / 1 General / 2 PH) → `coe_seat_plan_venues` (`seating_mode` 1 system / 2 manual,
  `filled_by`) → `coe_seat_plan_venue_ots` (manual rooms) → `coe_seat_allocations`.
  Desk maps: `coe_venue_seat_layouts` (laptop/scriber seats JSON, per venue).
- Exam rooms (`ExamRooms`): Room Master joined to `venue_master` by
  `TRIM(room_name) = TRIM(venue_short_name)` (explicit collation); Classroom buildings
  only. Renaming either side breaks the join.
- `SeatAllocator` is pure and deterministic: manual seats kept, manual rooms seat only
  their listed OTs, laptop OTs first, spread service/cadre/gender, honour seat gap.
  Seat labels: blocks A=4, B=13, C=6 per row (`B-A05`), or the room's own layout (Room Master upload,
  2026-12-24). **`SeatLayout::FIXED_BLOCKS` and `public/js/coe-seat-map.js` must match**; every hall
  drawing / label goes through `App\Services\COE\SeatLayout` (see `docs/coe-room-seat-layout.md`).
- Only drives that are not Closed **and** `cc_status = approved` (and whose course has roll
  numbers) can be seated; pending / rejected drives are neither listed nor accepted. **Re-exam
  drives are never seated** (2026-12-07: the course keeps its venue).
- **Change Room** (`VenueAllocationController::move`, `POST venue-allocation/{id}/move`, Edit
  Seating Plan only, not on a frozen plan): moves the ticked OTs of one room to a room from
  `moveRooms()` (the plan's other rooms with a free desk, then exam rooms no other plan holds
  on the paper's date; a new one is added as a Manual room). `freeDesk()` picks the first free
  desk: laptop desk if needed (else Room Master laptop count caps it), scriber desk for
  scriber OTs, seat gap first. The seat becomes `is_manual`; the OT's
  `coe_seat_plan_venue_ots` listing follows them. Other OTs are not re-seated.
- **Invigilators** (`coe_seat_plan_venue_invigilator_members`, one row per person, since 2026-12-18):
  several Chief / Assistant per room, one MTS, all employees of the role's group / designation
  (2026-12-23, `INVIGILATOR_ROLES`); read with `invigilatorsOf()`, never the old
  `coe_seat_plan_venue_invigilators` columns.
- Saving is **blocked if any OT is left without a seat**; freeze (publish) also needs
  zero unseated. Manual rows hide OTs/rooms already picked in other rows (client-side,
  re-checked on the server). **Unfreeze** (COE / Super Admin, 2026-12-07) reopens a frozen plan.

## Results

All rules in `ResultMarksService` (RMS) and `MarksModeration`.

- **Result Entry (Faculty)** (`FacultyResultEntryController`, `coe_evaluation_marks`):
  open for drives that are Active **and** CC-approved, components whose exam date has
  passed. One column per drive:subject:component. Values: number ≤ component
  `max_marks` (2 decimals), blank clears; `AB` = absent **only from Attendance Records**, which
  COE marks (`ExamAttendance`, `coe_exam_attendance`, 2026-12-18). Status 1 Draft / 2 Approved; Approve needs every cell of the
  OTs whose attendance is marked filled, **locks them permanently**; a Not marked OT takes no marks
  at all (2026-12-21).
  Only a component's evaluators (Faculty + Sub-coordinators) see it, each on their OT codes (the
  subject's owner gets nothing for that, 2026-12-21); COE staff (no faculty row) see everything.
  Excel import saves as draft only. `EvaluationMarksController` is an old mock (sample
  data, no table).
- **OMR sheets** — since 2026-12-01 scanning, exams and verifying happen in Sargam's own
  **OMR Evaluation** module (`omr/`, see New functionality and `omr/README.md`); it writes the
  same `exams` + `sheets` (+ `candidates`), created if missing by
  `omr/database/migrations/2026_12_01_000001_create_omr_tables.php`; `sheets.reviewed_by` =
  Sargam `user_credentials.pk`. The text below predates that and still holds for the reading side.
  (The OMR app's own tables `exams` + `sheets`, in the Sargam DB; no Sargam
  migration: on production the OMR app owns them in the same DB, on dev they were copied
  once from `lbsna_omr` with the `sheets.reviewed_by → users` FK left out, since Sargam
  `users.id` is int). Scanning, creating exams and verifying sheets are the **OMR app's
  work; Sargam only reads**. `sheets`: one row per scanned answer sheet (`exam_id`,
  `roll_number`, `ot_code`, `status`, `correct`/`wrong`/`blank`, `score`, `percentage`, …).
  **Link: `sheets.exam_id = exams.id`, and `exams.drive_component_map_id` =
  `examination_drive_component_maps.id`** of the paper (drive + subject + component).
  `sheets.exam_id` is the OMR app's exam id, never our component id; an exam with a NULL
  `drive_component_map_id` (mock tests) feeds nothing. `status`: pending → processing →
  processed / review / failed → verified (only `verified` has been checked by a person).
  `OmrMarks::scores()` (read-only; off while either table is missing) feeds Result Entry
  for components whose Evaluation Through is `OMR`: sheet
  `roll_number = coe_roll_numbers.roll_number` compared on letters and digits only (`rollKey()`, 2026-12-17) (`ot_code` alone is not unique across
  courses; roll numbers need not be frozen), `verified` only, latest sheet (highest `id`)
  wins, mark = `sheets.score` (2026-12-22), negative score → 0. The OMR sheet must carry the Sargam roll number, else the OT
  gets no score (no error). `ResultMarksService::entries()` gives it as `omr` only to a cell with **no
  saved mark** and only when ≤ max marks. The page opens without it: the faculty clicks **Fetch OMR
  Marks** (2026-12-30, `omrMarks()`), which fills the boxes and saves them as a draft; again = new / changed scores.
  A typed mark is replaced only when the faculty confirms. `CoeOmrDummySeeder` adds one exam linked to component 159
  (drive 415 "test1", Climate / Written on the dev DB) and 5 verified sheets
  (`t2-001`…`t2-005`); dev only, set that row's Evaluation Through to OMR to see them.
  Dev DB also has exam 12 → component 3587 (drive 2694 "OMR Test 1", Cinema and Arts /
  Written, `OMR-01`…`OMR-05`), added by hand. The Excel template does not include OMR scores.
- **Marks Moderation** (`MarksModerationController`, Training section): SOP COE/11
  `Mi = (UMi − Xj) × σG/σj + μG` per column, across evaluators; absents excluded;
  clamp 0..max. Only when every assigned mark in the component is approved.
  Write-once into `moderated_marks`.
- **Result Compilation**: approved **raw** marks (not moderated), one row per drive × subject
  (`compilation()` → `courseSheet()` of one drive; every component, held or not), "Passing
  Average" is a mean score, Notify for Pending sends bell notifications (`?drive=` narrows it).
  The participants list without `drive` still spans the whole course.
- **Merit & Ranking is DRIVE-WISE** (agreed 2026-11-27): each examination drive is ranked on
  its own marks (`merit()` builds one sheet per drive; rows carry `drive_id`). A course picked
  opens on its first drive (by name) with an exam over; Drive "All" exists only under Course
  All (every drive, each ranked within itself). Other drives of the course never hold a drive
  back. An OT is ranked on a drive only when **every** held mark of that drive is final
  (approved, or absent; **moderation is not required**, 2026-11-30 / 2026-12-04). A Director Assessment drive is a drive of its own
  (its Grand Total is its B; nothing adds it to a subject drive). The page's "Why not ranked" list (`merit()['blocked']`) names each drive ·
  subject — component still missing a final mark and why (no mark / not approved).
  Uses a moderated mark where one was saved, else the approved mark. Subject columns = the subjects the listed
  drives hold (`MERIT_SUBJECTS` only orders / names them),
  qualifying papers ICT/Hindi (not totalled), Director Assessment = exam type matching
  `/director/i`. Pass if **every component** (qualifying papers too) has at least 50% of its max marks
  (25% for RBCS, RBFoS, RBPS; absent = 0), `passingMarks()`; a Director Assessment drive has no
  Pass / Fail, every OT reads "-" (`NO_RESULT`, 2027-01-01). Ties share a rank (1, 2, 2, 4).

## Marksheets and signatures (`MarksheetService`)

- **One marksheet per OT per examination drive** (2026-11-27): `coe_marksheets.examination_drive_id`
    - unique (drive, OT), migration `2026_11_27_000001_make_coe_marksheets_per_drive` (deleted the
      unpublished course-wise rows; published ones stay as legacy, drive NULL). Generated **on GET**
      for every OT with a Pass/Fail ("-" on a Director Assessment drive) on that drive's merit (`meritSheets()` is per drive), number
      `MS/{COURSE}/{year}/{0001}` with the serial running on **per course** across its drives.
      A marksheet is addressed by its **sheet key**: the drive id, or `c<course pk>` for a legacy
      one (`marksheet-generation/view/{sheet}/{ot}`, `?sheet=` on Verify, `sheet` on publish).
      View & Verify Selected takes one drive at a time. Re-exam: opens once the main **drive's** merit
      shows Pass / Fail (never on a Director Assessment drive); `reexamMerit()` uses the main drive's ranking and columns.
- Signing in strict order **UDC (Prepared By) → AAO (Compared By) → COE (Controller of
  Examination)**. **Signer = the person assigned in Signature Master** (2026-12-04): the login
  whose `user_id` is an Active row's `employee_master_pk` signs as that row's designation
  (`signatoryOf()`: `UDC` / `AAO` / `COE` or the aliases `UPPER DIVISION CLERK`,
  `ASSISTANT ADMINISTRATIVE OFFICER`, `COE-Incharge`, `DEPUTY DIRECTOR`), highest of COE > AAO > UDC, with that row's
  image. Spatie roles play no part; Super Admin signs only when assigned. Several Active rows per
  designation are fine. JSON `signed` column holds each signature (row pk, by, at).
- The signer's own image must be on the disk (`signatureProblem($signature)`); earlier
  signatures already on the marksheet are not re-checked.
- COE's signature publishes the marksheet (status 2) and stores a `snapshot`; published
  sheets are read from the snapshot only.
- **Designation names:** Signature Master picks the designation from `designation_master`
  full names; `MarksheetService::SIGNATORY_ALIASES` maps them (`UPPER DIVISION CLERK` → UDC,
  `ASSISTANT ADMINISTRATIVE OFFICER` → AAO, `COE-Incharge` / `DEPUTY DIRECTOR` → COE). Another name signs nothing
  until it is added there.
- **Layout per course** (2026-12-08): `templateFor()` → `fc` / `phase1` / `phase2` / `dummy`, views
  under `marksheet/templates/`; FC / Phase-I / Phase-II fold the course's Director Assessment drive
  into the subject drive's marksheet (see New functionality). Dummy courses are drive-wise as above.
- Print: `marksheet/show.blade.php` prints A4 via `window.print()` with `@page { margin: 0 }`, so the browser adds no date / title / URL (the sheet pads 12mm itself). The sheet
  itself doesn't print the marksheet number; under the table the general layout has
  "Note: Qualifying marks is N% in each subject." next to Result (2026-12-30, was a blank Remarks line; not on a Director Assessment drive's own). The LBSNAA logo
  (`images/lbsnaa_logo.jpg`) sits centred behind the sheet as a 12% opacity watermark
  (`.ms-watermark`, also printed). View Marksheet's Download is a server PDF
  (`MarksheetDocument`, 2026-12-09) from the same templates, so a template change shows in both.

## Notifications

In-app bell only (`NotificationService::createMultiple`, routes in
`config/notifications.php`), no mail. Types: `exam_drive`, `coe_question_paper`,
`coe_roll_number`, `coe_seat_allocation`, `coe_result_entry`, `coe_invigilation` (opens My
Invigilation Duty), `coe_marks_given` (OT, on Approve or Director Send to COE; no config entry, opens the dashboard),
`coe_marksheet` (UDC verified → the assigned AAOs, AAO verified → the assigned COEs, i.e. the logins of their Active Signature Master rows; opens Marksheet Generation / its Re-exam tab; COE published → the OT, module `MyMarksheet`, opens My Marksheet). Failures are logged and
never block the action. `coe_roll_number` has no entry in `config/notifications.php`, so clicking it falls back to the
dashboard; `coe_seat_allocation` opens My Exam Seat.

## Conventions

- Statuses are small ints with model constants (question papers use strings).
- Frozen / approved / published records can't be undone in the UI (roll numbers, UPC,
  seat plans, approved and moderated marks). Only question papers and seating plans (COE, 2026-12-07) have Unfreeze.
- Course / subject names: some were HTML-encoded twice on import (`&amp;quot;`); the three
  roll/code pages show them through `CourseParticipants::plainName()`.
- Some features check for columns at runtime (`Schema::hasColumn`) and quietly switch off
  when the column is missing: `coe_evaluation_marks.remarks` (DBA DDL, now also the idempotent
  migration `2026_11_23_000001_add_remarks_to_coe_evaluation_marks_table`; Director Assessment
  can't save without it), `building_floor_room_mapping.faulty_laptop_count` (DBA DDL, no
  migration), `moderated_marks`, `coe_marksheets.signed`.
- Multi-row writes run in a transaction with `lockForUpdate` and re-check state;
  MySQL 1062 is turned into a "someone else saved" message.
- Active / Archived course scope: `CourseMaster::activeRunning()` /
  `archived()`; individual screens differ on NULL `end_date`.
- OT codes sort naturally with `compareOtCodes` (A2 < A10).
- Big grids post JSON to avoid `max_input_vars`.
- After an action on a listed row, reload with `CoeGrid.reload()` (filters kept), not `location.reload()`.

## Known gaps (don't "fix" unasked)

- **Roll number per course / UPC per subject are implemented on Roll Numbers, UPC and Mapping
  only** (scoped that way on 2026-11-24), plus results since 2026-11-26 (see below). Other
  screens still assume one of each per OT: Result Compilation's participants list and Merit
  show one code per OT (`participants()['code']`, the OT's first UPC); `ExaminationDriveController::courseUniqueCodes()`
  offers every subject's codes (duplicates when subjects share a code). These join
  `coe_roll_numbers` by student alone and so list an OT twice / pick an arbitrary number once
  an OT holds numbers on two courses: Venue Allocation `participantQuery()` and `mySeats()`,
  `LaptopDeclarationController::resolveTrainee()`, `OtLaptopStatusController::listQuery()`,
  `LaptopStatusImport`.
- Question papers per component: removing a component that already has a paper (faculty setup's
  save deletes left-out components; only an admin can still edit after CC approval) leaves that paper
  without its row: COE's and Rajbhasha's lists still show it, the faculty's list does not (so it
  can't be frozen there). Saving components does not stop it.
- Route-level permission missing on many COE screens (see Access control).
- Signature Master designations other than the aliases in `SIGNATORY_ALIASES` sign nothing (see Marksheets).
- Marksheet templates: Phase-II has no U.P.S.C. marks (not in Sargam) and takes FC / Phase-I only from
  marksheets published with a template; a course with two subject drives prints its Director's
  Assessment on both; the re-exam footnote of the FC sample is not printed.
- `CoeMarksheetFlowTest::test_every_listed_marksheet_is_a_ranked_ot_with_a_result_and_a_number` (calls
  `marksheet.show` with `course`, not `sheet`) and `CoeMeritMultiSubjectFlowTest::test_merit_and_marksheets_are_drive_wise`
  (176 vs 88 marksheets) fail on the dev DB, before and after 2026-12-08.
- Service Passing Marks shown as % but used as raw marks; Grade Master unused.
- `weightage` stored but unused in results.
- Compilation totals (raw) differ from merit/marksheet totals (moderated, where moderated).
- System seating doesn't enforce Room Master laptop count when a room has no seat layout.
- Same-date room clash check ignores start time.
- OMR template and some pages load assets from external URLs/CDNs.
- Rajbhasha's Translate Paper page has no OTP, though a first translation starts from
  (so shows) the faculty's original; only View Original Paper is OTP-gated.
