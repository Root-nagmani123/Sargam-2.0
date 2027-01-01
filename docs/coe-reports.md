# COE: Reports

Setup › COE › **Reports** (`admin/coe/reports`, permission `coe_reports`; menus by migration
`2026_12_21_000003_add_coe_reports_menus`). Only the reports below are live; the rest are design pages
with Figma sample data (`CoeReportController`), another developer's task. Styles of the live ones:
`public/css/coe-reports-live.css` (`.rep-live`); `coe-reports.css` is shared with the sample pages.

## Director's Assessment Marks (live, 2026-12-30)

Figma `3916:33874`. `GET admin/coe/reports/director-assessment?course=&drive=&service=`, PDF / Excel:
`…/export/{pdf|excel}`. No migration.

| Kind | Where |
|---|---|
| Rules | `App\Services\COE\DirectorAssessmentReport` |
| Controller | `DirectorAssessmentReportController` |
| Views | `reports/director_assessment` (screen, Print), `reports/director_assessment_pdf` (mPDF): keep in step |
| Excel | `App\Exports\COE\DirectorAssessmentReportExport` |
| Signatures | `App\Services\COE\ReportSignatures` (both live reports) |
| Tests | `CoeDirectorAssessmentReportTest` |

### Where each thing comes from

| On the report | Source |
|---|---|
| Examination list | CC-approved Director Assessment drives, Active or Closed, **not re-exams**; opens on the newest Active one with approved marks |
| Rows | OTs with **every** mark of the drive approved, the Director's own included (Result Compilation's Evaluated list); the others are counted in the "pending, not listed" chip |
| Marks | **Approved, before moderation** (decided), `ResultMarksService::courseSheets()`; so a total can differ from Merit & Ranking, which uses moderated marks |
| Columns | the drive's components (topic below), then the Training Section row as "Director's Overall"; names and maximums are the drive's, not fixed |
| Roll No. | `coe_roll_numbers` of the course |
| OT Code | `student_master.generated_OT_code`; **never the Unique Participant Code** (confidential beside a name) |
| Service | `service_master` short name, else name |
| Average | of the rows shown; AB counts 0, as in the total |
| Dated | the day it is opened; no reference number (removed by the designer) |
| Note under the table | Foundation Course and Phase-I only, where B is added to Total (A); Total (A)'s maximum only if the course has exactly one subject drive; gold medal (3 × B) on the Foundation Course only |

### Signatures (Signature Master, Active rows, newest first)

- **AAO (Training – Induction):** designation AAO **and** the employee's department is "Training (Induction)".
- **Course Coordinator:** the row of the course's own CC (matched on the employee), whatever its designation.
- **Controller of Examinations:** COE / COE-Incharge, else a Deputy Director who is not the course's CC.

No row: blank line (the CC is still named) and a notice above the sheet. "Digitally signed · date" of the Figma
is not printed: nobody signs this report in Sargam, the image is only placed on it.

Note: a Signature Master row also gives rights elsewhere. An Active AAO or Deputy Director row can sign marksheets
as AAO / COE and counts as that viewer of answer keys (`MarksheetService::signatoryOf()`).

## Re-examination Tabulation (live, 2026-12-30)

Figma `3916:34414`. `GET admin/coe/reports/reexam-tabulation?course=&drive=` (`drive` = the re-exam drive), PDF /
Excel: `…/export/{pdf|excel}`. No migration.

| Kind | Where |
|---|---|
| Rules | `App\Services\COE\ReexamTabulationReport` |
| Controller | `ReexamTabulationReportController` (downloads shared: `Concerns\DownloadsCoeReport`) |
| Views | `reports/reexam_tabulation` (screen, Print), `reports/reexam_tabulation_pdf` (mPDF): keep in step |
| Tests | `CoeReexamResultFlowTest::test_the_tabulation_report_*` |

| On the report | Source |
|---|---|
| Examination list | CC-approved re-exam drives, Active or Closed; opens on the newest Active one with approved marks |
| Rows | the re-exam's OTs whose result is in (`ReexamService::result()`); the others are in the "pending, not listed" chip |
| Subject columns | the **main** drive's subjects; only the re-sat ones are filled, with the re-exam's approved marks (no moderation). AB = absent in every component, "30.00 (AB)" = in some |
| Marks in main exam | the re-sat subjects' main marks **as Merit & Ranking counts them: moderated where saved, else approved** |
| Re-exam date | the component's slot (CC, else tentative), else `exam_date` |
| Revised Total (A) | main marks with the re-exam marks in place of the re-sat subjects; equals Merit's Re-exam filter. "(B)" when the main drive is a Director Assessment (re-exams made before 2027-01-01; there are none since): the main Director's mark stays in the subject and the total, as the note says. "—" if a main mark is not final |
| ICT / Hindi | a column only when re-sat, "(Qualifying)", never in the total |
| Result | the re-sat subjects only, as the re-exam marksheet |
| Appeared / Absent | Absent = AB in everything the OT re-sat; Figma has no Absent pill, it shows only when there is one |

Not as in the Figma, on purpose: the note's "below 40% … Service Passing Marks master" (the rule in the code is
50% of each component, 25% for the Royal Bhutan services, or absent), the "see Final Marks Tabulation" pointer (that
report is still sample data), the reference number and "Digitally signed".

Signatures: **UDC**; **AAO** other than the Training (Induction) one, the COE department's first; **COE** as above.
