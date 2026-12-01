# OMR module (COE -> OMR Evaluation)

The OMR part of the LBSNAA OMR evaluation app by Atul
(github.com/atuldevdobriyal/lbsnaa-omr, commit `56a27a9`), running **inside Sargam**:
Sargam's login, Sargam's database, Sargam's layout and menu. Only the OMR part was taken;
the app's own login, `users`, Laravel 13 skeleton, `vendor`, `.env` and `composer.json` were not.

## What it does

Exam (linked to a Sargam OMR component) -> answer key (typed, CSV or a scanned key sheet) ->
print OMR sheets -> upload scans (JPG / PNG / PDF) -> each sheet is read during its upload ->
review doubtful sheets -> Verified. Sargam's `App\Services\COE\OmrMarks` then pre-fills the
verified scores in Result Entry (Faculty).

## Folder

| Path | What |
|---|---|
| `Services/` | `OmrEngine` (reads bubbles), `Scorer` (marks, rank), `KeyParser`, `SheetDesign` — **logic unchanged** |
| `Http/Controllers/` | Exam, Upload, Sheet, SheetDesign, Candidate, Export, Dashboard (+ `AssetController`, added) |
| `Models/` | `Exam`, `Sheet`, `Candidate`; `Master/` = read-only Sargam masters |
| `Jobs/ProcessOmrSheet.php` | reads one scan (sync by default: during the upload) |
| `resources/views/` | the pages (`omr::...`); `layout.blade.php` (added) puts them in Sargam's layout |
| `resources/omr/` | `template.json` (bubble positions), blank sheet, sample key |
| `public/` | `js/uploader.js`, `css/omr.css` (original), `css/omr-scoped.css` (generated), sheet images; served by the `asset` route |
| `routes/web.php` | `admin/coe/omr/...`, names `admin.coe.omr.*`, behind `auth` + `menu.permission:coe_omr_evaluation` (roles COE and Super Admin) |
| `config/omr.php` | upload / reading settings (`config('omr')`) |
| `database/migrations/` | `exams`, `sheets`, `candidates` (each only if missing) |
| `OmrServiceProvider.php` | loads all of the above (registered in `config/app.php`; `Omr\` autoloaded from `omr/` in `composer.json`) |
| `tools/scope-css.php` | regenerates `omr-scoped.css` from `omr.css` |

## Changed from Atul's code (only to run inside Sargam / Laravel 9)

- Namespaces `App\...` -> `Omr\...`; view names -> `omr::...`; route names -> `admin.coe.omr.*`.
- `casts()` methods -> `$casts` properties (Laravel 9); the job uses Laravel 9's queue traits.
- `Models/Master/MasterModel`: Sargam's own connection (the app opened a second one).
- `SheetController::update`: `reviewed_by` = Sargam user (`getKey()`, `user_credentials.pk`).
- `config/omr.php`: template path inside `omr/`; `master` DB setting removed; `queue_connection` (default `sync`) added.
- `asset()` in views -> the module's `asset` route; pages fill `omr_content` in `layout.blade.php`.
- `omr.css` is used through `omr-scoped.css` (every rule under `.omr-app`).

Bubble reading, scoring, key parsing and sheet design are line-for-line Atul's
(`diff` against the commit above shows only the namespace / `use` lines).

## Tables (Sargam database)

`exams`, `sheets` (already there, copied from the OMR app) and `candidates` (new). Nothing else:
no `users`, `sessions`, `cache` or `jobs`. Run only this module's migration:
`php artisan migrate --path=omr/database/migrations/2026_12_01_000001_create_omr_tables.php`.

## Updating from Atul's repo

Copy the changed file from his repo and repeat the same mechanical changes (namespace, view /
route names). Sargam's `pint.json` excludes `omr/`, so Sargam's formatter never rewrites it.

Tests: `php artisan test --filter=CoeOmrEvaluationFlowTest`.
