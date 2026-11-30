# Sargam 2.0: COE (Controller of Examinations) module

LBSNAA training-management app. This file documents the **COE module**: how
examinations run, from setting up a drive to publishing marksheets. Use class and
method names to find code; line numbers drift.

## New functionality (latest first)

Each COE change gets a line here; the details live in its section below.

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
  "Remarks: ____" line, filled by hand. View only: nothing stored; the number is still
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

| Kind | Path |
|---|---|
| Controllers | `app/Http/Controllers/Admin/COE/` (+ `Concerns/`) |
| Services (business rules) | `app/Services/COE/` |
| Models | `app/Models/COE/` **and** `app/Models/` (`ExaminationDrive`, `ExaminationDriveFacultyMap`, `ExaminationDriveComponentMap`, `QuestionPaper`, `QuestionPaperLog`, masters) |
| Imports / Exports | `app/Imports/COE/`, `app/Exports/COE/` |
| DataTables | `app/DataTables/Coe*`, `ExaminationDrive*DataTable`, `Concerns/CoeMasterCells` |
| Sanitizer | `app/Support/COE/PaperHtmlSanitizer.php` |
| Views | `resources/views/admin/coe/<screen>/`, shared bits in `admin/coe/partials/` |
| JS / CSS | `public/js/coe-grid.js`, `coe-paper-viewer.js`, `coe-seat-map.js`, `public/css/coe-admin.css` |
| Routes | `routes/web.php`, one block `prefix('admin/coe')->name('admin.coe.')` (starts at the `// COE -> Question Paper Management` comment) |
| Migrations | `database/migrations/*coe*`, `*question_paper*`, `*examination_drive*` |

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
  `coe_question_paper_logs`), `coe_roll_code_mapping`, `coe_result_compilation`,
  `coe_faculty_result_entry`, `coe_merit_ranking`, `coe_marks_moderation`,
  `coe_signature_master`, `coe_marksheet_generation`, `coe_verified_marksheet`.
- **Not enforced (`auth` only):** all Master Data routes, Examination Drive (admin,
  faculty, CC, COE), Roll Numbers, UPC, Laptop & Scriber Seats, OT Laptop Status,
  Venue Allocation, Scriber Master, the Evaluation & Marks mock screens. The menu keys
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
- Spatie roles used by name: `Faculty`, `COE`, `UDC`, `AAO` (marksheet signing,
  notifications), `Rajbhasha` (holds `coe_my_question_paper_rajbhasha`). Only `COE` is
  created by a migration; the others were created through the Roles UI (they exist on
  the dev DB). Grants made through the UI (e.g. COE → `coe_question_paper`,
  `coe_marksheet_generation`; UDC/AAO → `coe_marksheet_generation`) live only in the DB.
- `coe_marks_moderation` has **no migration and no menu**: until someone creates the
  permission, only Super Admin can open Marks Moderation.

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
  `phase` is written from `academic_session`.
- **Faculty** (`facultyIndex`, `facultySetup`, `saveComponents`, `assignFaculty`): never
  sees Draft drives; a mapped faculty sees only their subjects. Save rules:
  - `passing_marks` is forced to the drive service's active **Service Passing Marks**.
  - Sum of a subject's component `max_marks` ≤ its active **Subject Max Marks**;
    total weightage ≤ 100. Missing master value = save fails.
  - Exam range must fall inside the drive dates.
  - **OT codes:** within one subject, a roll number / UPC belongs to only one faculty
    (`sharedCodesError`); the same faculty may hold it on several components.
  - Course codes come from the batch equal to `academic_session`, else the latest batch.
  - When every mapped subject has components, the drive goes to the CC
    (`sendToCoordinator`, `cc_status=pending`). An admin save never sends it.
  - A component saved again is **updated in place** (keyed on component), so its
    `examination_drive_component_maps.id` stays the same; components left out are
    deleted; the same component twice in one save is refused. The id is what the OMR
    app stores as `exams.drive_component_map_id` (shown as "OMR Exam ID" on an OMR row).
  - Evaluation Through (`source`, `SOURCES`): `Faculty`, `Sargam`, `Sargam 2.0` (no
    faculty), `OMR` (`OmrMarks::SOURCE`; faculty optional, marks from OMR sheets).
- **CC** (`ccIndex`, `ccApprove`, `ccReject`): approve sets proposed start/end dates
  (inside course dates) as the drive dates; reject needs remarks, faculty can re-save.
  A mapped faculty is locked after approval; admins are not.
- **COE** (`coeIndex`): read-only overview, no approve/reject.

## Masters

All server-side masters share the view `admin.coe.examination_term.index`, driven by a
`$master` config array and `CoeGrid.simpleMasterServerSide()`. Row ids are `encrypt()`ed;
store with `pk` = edit. Delete is allowed only for **inactive** rows that nothing uses.

| Master | Table | Key rules |
|---|---|---|
| Examination Type / Term / Component | `examination_type_master`, `term_master`, `component_master` | name unique, max 100 |
| Building | shared `building_master`, `building_type='Classroom'` only | name unique among Classroom buildings; inactive = **2** |
| Floor | shared `floor_master` | name unique; inactive = 2 |
| Room | shared `building_floor_room_mapping` | `room_name` = active `venue_master.venue_short_name`; `room_type` frozen to Classroom; laptop/scriber count ≤ capacity; `faulty_laptop_count` only if the DBA column exists |
| Subject Max Marks | `subject_max_marks_master` | one active row per subject; caps component max totals |
| Service Passing Marks | `service_passing_marks_master` | one per service; **labelled "Passing Percentage" but compared as raw marks** |
| Grade | `coe_grade_master` | active ranges may not overlap; **not used by any result calculation yet** |
| Scriber's Master | `coe_scriber_master` | phone 10 digits, unique email, role 1 Primary / 2 Secondary; can't change role / delete while assigned |
| Signature Master | `coe_signature_master` | designation from `designation_master`, person from active `employee_master`; jpg/png ≤ 2 MB on `local` disk `coe/signatures`; served via `signature-master/{id}/file` |

Exports: `Concerns/ExportsCoeMaster` → `ExportsMasterGrid::renderMasterExport`
(csv / excel / pdf / print, audit-logged). Client-side grids print with
`partials/print_brand.blade.php`.

## Question papers

Services: `QuestionPaperService` (faculty), `RajbhashaPaperService`, `AdminPaperService`,
`QuestionPaperStorage`, `QuestionPaperLogger`, `QuestionPaperNotifier`, `FreezeOtpService`.
Table `question_papers` (one per drive + subject, soft deletes), `question_paper_logs`
(append-only, no FK).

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
  to Rajbhasha, `translated_by` unchanged, logged as Faculty / Translation / Updated), then
  **freezes with a 5-digit SMS OTP** → `published`. COE can **unfreeze** (back to
  `sent-for-approval`, same choices again; **remarks required**,
  `QuestionPaperListController::unfreeze` validates `remarks` required|max:500, the popup
  keeps itself open while the box is empty; stored in `unfreeze_remarks`, logged, and sent
  in the Reopened bell) or **delete** (route only, no button, any status).
- Faculty routes use the **`examination_drive_faculty_maps.id`** as `{paper}`; Rajbhasha
  and admin routes use `question_papers.id`.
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
  `test_a_new_login_needs_the_otp_again`). An OTP *code* sent before is in the cache by
  user + paper and still works for its 10 min.
  View Translated Paper, and the faculty / admin original views, need no OTP.
- **Templates are Blade files** in `faculty_question_paper/templates/` (`standard`,
  `multi_section`, `case_study`, `omr`, shared `_head`, `_section`), registered in
  `FacultyQuestionPaperController::TEMPLATES`. COE sends templates as .docx; convert them
  by hand into Blade. The chosen template isn't stored, only the HTML.
- Paper sets page (`sets.blade.php`) is design-only with sample data; nothing is saved
  (an attempt to move sets into Add Question Paper was reverted in `ccf9a75a9`).
- Storage: `local` disk `coe/question-papers/{drive}/…html`, not encrypted. HTML is
  cleaned by `PaperHtmlSanitizer` on write **and** on every read. Legacy `.docx` papers
  are view-only.
- Viewer: JSON only (`ShowsPaperInViewer`), no-store headers, name·ID·IP·time watermark;
  the editor reports "Paper Hidden" (window left / PrintScreen). These guards only deter.
- Logs: every view/edit/freeze/print is logged with role, module, IP; failures never
  block the action.

## Roll numbers, UPC, mapping

- Participants of a course: `CourseParticipants` (`student_master.course_master_pk` UNION
  active `student_master_course__map`; batch = `COALESCE(NULLIF(batch,0), course_year)`).
- **One roll number and one UPC per OT across the whole system**; generation is refused
  if an OT already holds one on another course.
- **Roll numbers** (`RollNumberController`, `RollNumberAllocator`, `RollNumberWriter`):
  one allocation per course + batch (`coe_roll_number_allocations`, `coe_roll_numbers`).
  Format `prefix-serial` (padding = digits typed in Start Number). Strategies:
  allocation rules / random with rules / sequential by service, name, OT code. Rules:
  avoid same service consecutively, alternate gender (theatre rule stored, not applied).
  Regenerate rewrites the whole run. Excel import matches on Participant ID. Freeze locks
  the whole allocation, notifies OTs, **no unfreeze**.
- **Unique Participant Code** (`UniqueParticipantCodeController`, `coe_participant_codes`):
  anonymous code used instead of the roll number for evaluation (`UC-0324`, no
  separator, ordered by name). Freeze is per row; no unfreeze.
- **Roll No ↔ Unique Code Mapping** (`RollCodeMapping`): read-only, confidential (undoes
  the anonymity), COE only.

## Laptop and scriber

- **Laptop Availability Form** (`LaptopDeclarationController`): the OT's own one-shot form
  (OT resolved from the session, `user_category='S'`). Fields: laptop required + reason,
  has disability, scriber required + remarks.
- **OT Laptop Status** (admin): add one answer for many OTs of a course, or Excel import
  (laptop + reason only). OTs must hold a roll number.
- **Scriber only for PwBD OTs:** `LaptopDeclarationService::isPwbd(student_master.ph)`.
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
  Seat labels: blocks A=4, B=13, C=6 per row (`B-A05`). **`VenueAllocationController::SEAT_BLOCKS`
  and `public/js/coe-seat-map.js` must match.**
- Saving is **blocked if any OT is left without a seat**; freeze (publish) also needs
  zero unseated. Manual rows hide OTs/rooms already picked in other rows (client-side,
  re-checked on the server). No unpublish.

## Results

All rules in `ResultMarksService` (RMS) and `MarksModeration`.

- **Result Entry (Faculty)** (`FacultyResultEntryController`, `coe_evaluation_marks`):
  open for drives that are Active **and** CC-approved, components whose exam date has
  passed. One column per drive:subject:component. Values: number ≤ component
  `max_marks` (2 decimals), `AB` = absent, blank clears. Status 1 Draft / 2 Approved;
  Approve needs every cell on the filtered sheet filled and **locks permanently**.
  Faculty see OTs per their assigned codes; COE staff (no faculty row) see everything.
  Excel import saves as draft only. `EvaluationMarksController` is an old mock (sample
  data, no table).
- **OMR sheets** (the OMR app's own tables `exams` + `sheets`, in the Sargam DB; no Sargam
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
  `roll_number = coe_roll_numbers.roll_number` (`ot_code` alone is not unique across
  courses; roll numbers need not be frozen), `verified` only, latest sheet (highest `id`)
  wins, negative score → 0. The OMR sheet must carry the Sargam roll number, else the OT
  gets no score (no error). `ResultMarksService::entries()` gives it as `omr` only to a cell with **no
  saved mark** and only when ≤ max marks; the page pre-fills the Marks box (`data-omr`,
  Reset goes back to it) and it is stored like typed marks on Save as Draft / Approve.
  A saved mark always wins. `CoeOmrDummySeeder` adds one exam linked to component 159
  (drive 415 "test1", Climate / Written on the dev DB) and 5 verified sheets
  (`t2-001`…`t2-005`); dev only, set that row's Evaluation Through to OMR to see them.
  Dev DB also has exam 12 → component 3587 (drive 2694 "OMR Test 1", Cinema and Arts /
  Written, `OMR-01`…`OMR-05`), added by hand. The Excel template does not include OMR scores.
- **Marks Moderation** (`MarksModerationController`, Training section): SOP COE/11
  `Mi = (UMi − Xj) × σG/σj + μG` per column, across evaluators; absents excluded;
  clamp 0..max. Only when every assigned mark in the component is approved.
  Write-once into `moderated_marks`.
- **Result Compilation**: approved **raw** marks (not moderated), "Passing Average" is a
  mean score, Notify for Pending sends bell notifications.
- **Merit & Ranking**: an OT is ranked only when **every** held mark (every component
  of every Active drive of the course whose exam is over) is **approved**
  (`ResultMarksService::isFinal()`); **moderation is not waited for** (since 2026-11-30).
  Marks counted = `resultMarks()`: the moderated mark once Marks Moderation saved one,
  else the approved mark, absent = 0. So a later moderation can change totals and ranks
  of unpublished sheets (published marksheets keep their snapshot). Hard-coded `MERIT_SUBJECTS` columns,
  qualifying papers ICT/Hindi (not totalled), Director Assessment = exam type matching
  `/director/i`. Pass if Grand Total ≥ the student's service passing marks; fail if a
  qualifying paper is absent or below passing; undecided if the service has no passing
  marks. Ties share a rank (1, 2, 2, 4).

## Marksheets and signatures (`MarksheetService`)

- Generated **on GET** for every OT with a Pass/Fail result: `coe_marksheets`, number
  `MS/{COURSE}/{year}/{0001}`.
- Signing in strict order **UDC (Prepared By) → AAO (Compared By) → COE (Controller of
  Examination)**; signer = user's highest of the Spatie roles COE > AAO > UDC (Super Admin
  signs as COE). JSON `signed` column holds each signature.
- Agreed rule: UDC, AAO and COE must each have **exactly one Active** Signature Master row
  (designation name literally `UDC` / `AAO` / `COE`, image file present) or the marksheet
  can't be verified and published. Today the server enforces it on verify
  (`signatureProblem`); the Verify button still shows.
- COE's signature publishes the marksheet (status 2) and stores a `snapshot`; published
  sheets are read from the snapshot only.
- **Designation mismatch:** `MarksheetService::activeSignatures()` matches
  `coe_signature_master.designation_name` exactly against `UDC` / `AAO` / `COE`, but
  Signature Master now picks the designation from `designation_master` full names
  (e.g. `UPPER DIVISION CLERK`). Rows saved that way are never found, so verify fails
  with "Upload the UDC signature…". The two must be reconciled (mapping or codes).
- No server PDF: `marksheet/show.blade.php` prints A4 via `window.print()`. The sheet
  itself doesn't print the marksheet number; under the table it has a blank
  "Remarks: ____" line (handwritten) next to Result. The LBSNAA logo
  (`images/lbsnaa_logo.jpg`) sits centred behind the sheet as a 12% opacity watermark
  (`.ms-watermark`, also printed).

## Notifications

In-app bell only (`NotificationService::createMultiple`, routes in
`config/notifications.php`), no mail. Types: `exam_drive`, `coe_question_paper`,
`coe_roll_number`, `coe_seat_allocation`, `coe_result_entry`. Failures are logged and
never block the action. `coe_roll_number` and `coe_seat_allocation` have no entry in
`config/notifications.php`, so clicking them falls back to the dashboard.

## Conventions

- Statuses are small ints with model constants (question papers use strings).
- Frozen / approved / published records can't be undone in the UI (roll numbers, UPC,
  seat plans, approved and moderated marks). Only question papers have Unfreeze.
- Some features check for columns at runtime (`Schema::hasColumn`) and quietly switch off
  when the column is missing: `coe_evaluation_marks.remarks` and
  `building_floor_room_mapping.faulty_laptop_count` (DBA DDL, no migration),
  `moderated_marks`, `coe_marksheets.signed`.
- Multi-row writes run in a transaction with `lockForUpdate` and re-check state;
  MySQL 1062 is turned into a "someone else saved" message.
- Active / Archived course scope: `CourseMaster::activeRunning()` /
  `archived()`; individual screens differ on NULL `end_date`.
- OT codes sort naturally with `compareOtCodes` (A2 < A10).
- Big grids post JSON to avoid `max_input_vars`.

## Known gaps (don't "fix" unasked)

- Route-level permission missing on many COE screens (see Access control).
- Signature Master designation names vs `UDC`/`AAO`/`COE` (see Marksheets).
- Service Passing Marks shown as % but used as raw marks; Grade Master unused.
- `weightage` stored but unused in results.
- Compilation totals (raw) differ from merit/marksheet totals (moderated, where moderated).
- System seating doesn't enforce Room Master laptop count when a room has no seat layout.
- Same-date room clash check ignores start time.
- OMR template and some pages load assets from external URLs/CDNs.
- Rajbhasha's Translate Paper page has no OTP, though a first translation starts from
  (so shows) the faculty's original; only View Original Paper is OTP-gated.
