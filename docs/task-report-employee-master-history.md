# Task Report — Record Employee Master Changes (Change History)

**Date:** 02-12-2026
**Working folder:** `D:\xampp\htdocs\sargam`
**Branch:** `feature/master-listing-and-validation` (base commit `887231e12`)
**Status:** Development done locally. Migration run and 4/4 tests passing on the local database `sargam_23nov`. **Not committed or pushed.** Manual browser check still to do.

---

## 1. Requirement

Keep a record every time an employee's Employee Master details are updated. Each record shows what the details were after the change, which fields changed, who changed them and when.

This feature was already built in `D:\xampp\htdocs\sargam-employee-faculty-history`. It has now been copied into this project, following the step-by-step guide `employee-master-history-port.md` in that folder.

## 2. Summary

- A new database table, `employee_master_history`, stores one row per change.
- Two database triggers write the rows automatically.
- Changes are recorded only when an employee is edited through the **Member edit form**.
- The Member **View** page has a new **Change History** card. It shows the latest 50 changes, with the changed fields highlighted.

The work adds 3 new files and changes 3 existing ones.

## 3. What Is Recorded

| Source table | Fields tracked |
|---|---|
| `employee_master` | Employee ID, Designation, Department, Current Address, Status |
| `payroll_salary_master` (Member form Step 6) | Grade Pay, Employee Category, Basic Pay |

Each history row holds:
- a **snapshot** of all tracked fields as they were after the change, including the designation, department, grade pay and category names at that time;
- `changed_fields`: which fields changed in that edit;
- `changed_by`: the logged-in user (`user_credentials.pk`);
- `changed_at`: the date and time of the change;
- `change_source`: which table the change came from.

## 4. How It Works

1. **Database triggers.** `trg_employee_master_history` (on `employee_master`) and `trg_payroll_salary_master_history` (on `payroll_salary_master`) run after every UPDATE. A trigger writes a row only when a tracked field actually changed.
2. **Member edit form only.** The triggers record only while the connection flag `@sargam_history_source = 'member_form'` is set.
   - `MemberController::update()` sets the flag just before saving the employee and payroll data, and always clears it afterwards, even if the save fails.
   - Other ways of changing data are **not** recorded: ID-card approval, the status toggle on the member list, scripts and direct SQL.
3. **Who made the change.** `AppServiceProvider` stores the logged-in user's ID on the database connection (`@sargam_user_id`) and clears it on logout. Background jobs and command-line runs leave "Changed By" empty.
4. **Display.** `MemberController::show()` loads the latest 50 history rows for the employee, and the View page shows them in a table. If the table hasn't been created yet, the page shows "No changes recorded" instead of an error.

## 5. Files Changed

| File | Change |
|---|---|
| `database/migrations/2026_11_27_000001_create_employee_master_history_table.php` | **New.** Same as the source folder. Creates the history table and the two triggers. Skips the triggers if any required master table is missing. Rollback removes both. |
| `app/Models/EmployeeMasterHistory.php` | **New.** Same as the source folder. Read-only model with field labels, a "Changed By" name helper and an Active/Inactive status label. |
| `tests/Feature/EmployeeMasterHistoryTriggerTest.php` | **New.** Same as the source folder. 4 tests (see Section 6). |
| `app/Http/Controllers/Admin/MemberController.php` | Imports `EmployeeMasterHistory`. `update()` wraps the `employee_master` update and the Step 6 payroll save in the new `withMemberFormHistory()`. `show()` passes `history` to the view through the new `memberHistory()`. |
| `app/Providers/AppServiceProvider.php` | Imports `Authenticated`, `Logout` and `DB`. In `boot()`, sets `@sargam_user_id` on login and session restore, and clears it on logout. |
| `resources/views/admin/member/show.blade.php` | New **Change History** card, placed after the profile sections and before "Assigned Roles". |

### Differences from the source folder

- **Controller edited, not copied.** The source `MemberController.php` also contains unrelated role-sync work (Step 3 rendered ticks, the Users-screen cache bump, row locking). This project's controller differs there, so only the history changes were added by hand. Nothing else in the controller was changed.
- **Provider edited, not copied.** This project's `AppServiceProvider` has the `min_words` / `max_words` validation rules, which the source copy doesn't have. They were kept as they are.
- **"Initial" badge left out.** The source view had an "Initial" badge for `BASELINE` rows, but nothing ever creates such rows. It wasn't copied, so the dead code noted in the earlier report isn't carried over.
- **Faculty-form edits not ported.** The source folder's uncommitted changes to `basicInfo.blade.php`, `faculty/create.blade.php` and `FacultyController.php` are not part of this feature and were not copied.

### Checks made before porting

- `MemberController::update()` writes `employee_master` and then calls `saveStep6PayrollData()`, the same shape the guide expects.
- `payrollEmployeeKey()` uses `pk_old` when it is non-zero and `pk` otherwise. The triggers follow the same rule.
- `show()` returns `view('admin.member.show', ['member', 'sections'])`.
- `App\Models\User` maps to `user_credentials`, with primary key `pk`.
- No migration named `create_employee_master_history_table` existed here.
- The view's `mbrw-*` card classes are the same as in the source.

## 6. Testing / Verification

**Done:**
- PHP syntax check (`php -l`) passes on all 5 PHP files.
- `show.blade.php` compiles, and the compiled view passes `php -l`.

- **Migration run (02-12-2026)** on the local database `sargam_23nov` (`127.0.0.1`, `APP_ENV=local`):
  ```bash
  php artisan migrate --path=database/migrations/2026_11_27_000001_create_employee_master_history_table.php
  ```
  Result: `DONE` (256 ms). Both triggers are installed:
  - `trg_employee_master_history` on `employee_master` (AFTER UPDATE)
  - `trg_payroll_salary_master_history` on `payroll_salary_master` (AFTER UPDATE)
- **Tests run:** `php artisan test --filter=EmployeeMasterHistoryTriggerTest`. Result: **4 passed** (1.44 s). The history table still had 0 rows afterwards, so the test rows were rolled back as intended.

**Not done:**
- **Pint style check.** `vendor/bin/pint` is not installed in this project.
- **Other databases.** The migration has only been run on the local `sargam_23nov` database. Any other environment still needs it, and its database user needs the TRIGGER privilege.

**Automated tests** in `EmployeeMasterHistoryTriggerTest`. They run inside a transaction, so nothing they write is kept.
1. A Member-form change is recorded with the right changed fields and user.
2. Changes made outside the Member form are not recorded.
3. An update that changes no tracked field (or sets a field to its current value) writes nothing.
4. A payroll change made on the Member form is recorded against the right employee.

**Manual checks** (to be done):
- [ ] Edit an employee's designation and basic pay. The View page shows a new row with your name, and those cells are highlighted.
- [ ] Save the edit form without changing any tracked field. No new row appears.
- [ ] Toggle status from the member list. No new row appears (by design).
- [ ] View an employee with no changes. The page shows "No changes recorded".

## 7. Limits and Risks

- **Edits only.** New employees are not recorded when created; their history starts at the first edit. Nothing from before this change is recorded either, because the table starts empty.
- **Member form only.** By design, other screens and scripts that change employee data leave no history.
- **MySQL/MariaDB only.** On other databases the table is created but no triggers are installed.
- **Database permission.** Running the migration needs the TRIGGER privilege on the database user.
- **Rollback deletes history.** Rolling the migration back removes the table and all recorded history.
- **Changing tracked fields later.** Once this migration has run anywhere, don't edit it. Add a new migration that changes the table and recreates both triggers.
- **Same migration in two folders.** The migration has the same file name in both project folders. If both are merged into the same branch, keep only one copy.

## 8. Not Part of This Change

- `.gitignore` already had an uncommitted edit (it ignores `docs/task-report-faculty-code-option.md`). That edit was made before this task and was left as it was.
- This report (`docs/task-report-employee-master-history.md`) is not in `.gitignore`. Add it there if it should stay out of the repository, like the other task reports.
