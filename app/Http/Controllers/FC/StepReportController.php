<?php

namespace App\Http\Controllers\FC;

use App\DataTables\FC\FcStepReportDataTable;
use App\Exports\FC\FcStepReportExport;
use App\Http\Controllers\Controller;
use App\Models\FC\FcForm;
use App\Services\FC\FcBankDetailsReport;
use App\Services\FC\FcPreMedicalHistoryReport;
use App\Services\FC\FcRosterAuthService;
use App\Services\FC\FcSpecialAssistantReport;
use App\Services\FC\FcStepReport;
use App\Services\FC\FcTravelPlanReport;
use App\Services\FC\FcVisionStatementReport;
use App\Support\FC\FcUploadFile;
use App\Support\FC\FcUploadUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Screen + exports for the step-shaped FC reports (Vision Statement, Special Assistant).
 *
 * One controller for all of them: they differ only in which {@see FcStepReport} they read, and
 * that arrives as a route parameter rather than as another near-identical controller class.
 */
class StepReportController extends Controller
{
    /**
     * Ceiling on the .xlsx export.
     *
     * Lower than the Descriptive Data report's 10,000 on purpose: these steps carry free text of
     * up to 1,500 characters, so a row here costs far more PhpSpreadsheet memory than a row of
     * short fields.
     */
    private const XLSX_MAX_ROWS = 5000;

    /** Hard ceiling on a single PDF. Past this the document is unusable anyway. */
    private const PDF_MAX_ROWS = 1000;

    /** Trainees read per batch when building the document archive. */
    private const ARCHIVE_CHUNK_ROWS = 500;

    /**
     * Ceiling on the document archive, in bytes of source files.
     *
     * A supporting document is typically well under 5 MB (the upload rule caps it there), so a
     * 600-trainee course lands in the low hundreds of MB. This is a backstop against an
     * unfiltered request across a course whose uploads are unusually large, not an expected
     * limit — it is checked as files are added, so the archive is closed and served rather than
     * failing outright.
     */
    private const ARCHIVE_MAX_BYTES = 2147483648;   // 2 GB

    /** Target size of one part of the document archive (see exportDocumentParts()). */
    private const DOCS_PART_BYTES = 200 * 1048576;

    /** Route key → the service that defines the report. Keep in step with the loop in routes. */
    private const REPORTS = [
        'vision-statement' => FcVisionStatementReport::class,
        'special-assistant' => FcSpecialAssistantReport::class,
        'bank-report' => FcBankDetailsReport::class,
        'pre-medical-history' => FcPreMedicalHistoryReport::class,
        'travel-plan' => FcTravelPlanReport::class,
    ];

    private function report(string $key): FcStepReport
    {
        abort_unless(isset(self::REPORTS[$key]), 404);

        return app(self::REPORTS[$key]);
    }

    public function index(Request $request, string $report)
    {
        $service = $this->report($report);
        $form = $this->resolveForm($request);
        $dataTable = new FcStepReportDataTable($service, $form);

        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        return $dataTable->render('fc.report.step-report-index', [
            'report' => $service,
            'reportKey' => $service->key(),
            'form' => $form,
            'forms' => $this->courseOptions(),
            'columnsJson' => $this->columnsForJson($service),
            'statusLabels' => $service->statusLabels(),
            'mapsStep' => $form ? $service->formMapsStep($form) : true,
        ]);
    }

    /** @return list<array<string,mixed>> */
    private function columnsForJson(FcStepReport $service): array
    {
        $out = [];
        foreach ($service->columns() as $key => $column) {
            $out[] = [
                'key' => $key,
                'label' => $column['label'],
                'orderable' => (bool) ($column['orderable'] ?? false),
                'long' => (bool) ($column['long'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Audit record for one export attempt.
     *
     * These endpoints are the data-egress paths of the module: a spreadsheet of a cohort's bank
     * account numbers, a PDF of their medical declarations, a ZIP of their Aadhaar and PAN
     * cards. Without a record there is no way to answer "who took this, when, and how much"
     * after the fact. Refusals are logged too — an admin repeatedly bouncing off the row cap is
     * itself worth seeing.
     *
     * Deliberately records no trainee data and no file paths: the search term can be a person's
     * name, so only whether one was used is kept. The point is to identify the actor and the
     * scope, not to duplicate the payload into the log file.
     */
    private function logExport(
        Request $request,
        FcStepReport $service,
        ?FcForm $form,
        string $format,
        string $outcome,
        array $extra = []
    ): void {
        Log::info('FC step report export', array_merge([
            'actor_id' => auth()->id(),
            'actor' => auth()->user()->user_name ?? null,
            'ip' => $request->ip(),
            'report' => $service->key(),
            'format' => $format,
            'outcome' => $outcome,
            'form_id' => $form?->id,
            'course' => $form?->form_name,
            'status_filter' => (string) $request->input('f_status', '') ?: 'all',
            'searched' => trim((string) ($request->input('search_term') ?: $request->input('search.value') ?: '')) !== '',
            'columns' => count($service->visibleColumns($request)),
        ], $extra));
    }

    public function exportExcel(Request $request, string $report)
    {
        $service = $this->report($report);
        $form = $this->resolveForm($request);
        if (! $form) {
            return back()->with('error', 'Please select a course first.');
        }

        // Counted BEFORE anything is built: an OOM halfway through gives the admin a blank 500,
        // while this gives them a working alternative.
        $rowCount = $this->countRows($service, $form, $request);
        if ($rowCount > self::XLSX_MAX_ROWS) {
            $this->logExport($request, $service, $form, 'xlsx', 'refused_row_cap', ['rows' => $rowCount]);

            return back()->with('error', sprintf(
                'This selection has %s records, over the %s-row Excel limit. Narrow the filters and try again.',
                number_format($rowCount),
                number_format(self::XLSX_MAX_ROWS)
            ));
        }

        $filename = $this->slug($service->title()).'_'.$this->slug($form->form_name).'_'.now()->format('Ymd_His').'.xlsx';

        $this->logExport($request, $service, $form, 'xlsx', 'ok', ['rows' => $rowCount]);

        return Excel::download(
            new FcStepReportExport($service, $form, $service->visibleColumns($request), $request),
            $filename
        );
    }

    public function exportPdf(Request $request, string $report)
    {
        @set_time_limit(0);

        $service = $this->report($report);
        $form = $this->resolveForm($request);
        if (! $form) {
            return back()->with('error', 'Please select a course first.');
        }

        $columns = $service->visibleColumns($request);
        $query = $service->build($form, $columns);
        $service->applyFilters($query, $request);

        // cursor(), not get() — rows stream in one at a time instead of materialising the whole
        // result set, which matters when each row carries long free text.
        $rows = [];
        $truncated = false;
        // Tiebreaker on the UNIQUE s1 key: with a hard row cap, ties in first_name would make
        // WHICH trainee falls outside the cap vary between runs of the same export.
        $ordered = $query->orderBy('s1.first_name')->orderBy('s1.'.fc_user_col('student_master_firsts'));

        foreach ($ordered->cursor() as $row) {
            if (count($rows) >= self::PDF_MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }

        if ($rows === []) {
            $this->logExport($request, $service, $form, 'pdf', 'empty', ['rows' => 0]);

            return back()->with('error', 'No trainees match the current filters. Nothing to export.');
        }

        $tableLayout = $service->pdfLayout() === 'table';

        $html = view($tableLayout ? 'fc.report.step-report-pdf-table' : 'fc.report.step-report-pdf', [
            'report' => $service,
            'form' => $form,
            'columns' => $columns,
            'rows' => $rows,
            'truncated' => $truncated,
            'maxRows' => self::PDF_MAX_ROWS,
            'printedAt' => now()->format('d/m/Y H:i'),
        ])->render();

        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        // Portrait for the block layout: a few narrow identity columns plus blocks of prose,
        // which read better in a column than stretched across a landscape page. The table
        // layout is a grid of ~15 short columns, which only fits landscape.
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => $tableLayout ? 'A4-L' : 'A4',
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 10,
            'margin_right' => 10,
        ]);
        $mpdf->SetTitle($service->title().' - '.$form->form_name);

        // mPDF refuses any HTML longer than pcre.backtrack_limit (1 MB by default); a full
        // course of any of these reports is past that. Raise it for this request only, sized
        // to the document, as ExportsBrandedGrid does; splitting WriteHTML() instead would
        // break the table across calls.
        $needed = max(50000000, strlen($html) * 2);
        if ((int) ini_get('pcre.backtrack_limit') < $needed) {
            ini_set('pcre.backtrack_limit', (string) $needed);
        }

        $mpdf->WriteHTML($html);

        $filename = $this->slug($service->title()).'_'.$this->slug($form->form_name).'_'.now()->format('Ymd_His').'.pdf';

        $this->logExport($request, $service, $form, 'pdf', 'ok', [
            'rows' => count($rows),
            'truncated' => $truncated,
        ]);

        return response((string) $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Endpoint that serves ONE report's uploads. Must match the route registered in the
     * per-report loop.
     *
     * Per report, not one shared endpoint, so the route can carry that report's own `can:`
     * gate. A single /step-file could not: the permission differs per report and the route
     * sits outside the loop that knows it. The report key also becomes part of the token's
     * audience, so a Bank Details token cannot be redeemed at the Pre-Medical file route.
     */
    public static function filePathFor(string $reportKey): string
    {
        return '/admin/reports/'.$reportKey.'/file';
    }

    /**
     * Serve one upload from an opaque token — the authenticated counterpart of the
     * descriptive-data file route.
     *
     * A separate endpoint on purpose. The older route is deliberately unauthenticated so an
     * emailed workbook keeps resolving for a recipient who is not a Sargam user, and that was
     * accepted for PHOTOGRAPHS AND SIGNATURES. These reports' uploads are Aadhaar cards, PAN
     * cards, cancelled cheques and medical documents; inheriting that exemption would hand a
     * stranger identity documents from any forwarded export. Same opaque token, same path
     * safety — but behind the gate.
     *
     * Gated on the SAME per-report permission as the report's own screens. Opening a document
     * therefore requires exactly what reading the report requires — a capability token alone is
     * no longer sufficient.
     *
     * The cost is deliberate and was chosen over the alternative: a document link inside an
     * already-distributed workbook now resolves only for someone holding that report's
     * permission. Recipients who hold none get 403 where they previously got the file.
     *
     * The staged-user guard below is kept as defence in depth. It is redundant while the `can:`
     * gate stands — a trainee holds no permission — but it costs nothing and states the rule
     * that must never be relaxed: `auth` is not a staff check here, because Authenticate.php
     * STEP 2 hydrates an FC roster session into Auth. Staged ids are negative by construction
     * and real user_credentials ids positive, so no genuine staff account can collide with it.
     */
    public function file(Request $request, string $report)
    {
        // Staff only. A staged FC trainee satisfies `auth` but must never read another
        // trainee's identity or medical documents, token in hand or not.
        abort_if(
            FcRosterAuthService::isStagedUserId($request->user()?->pk),
            403,
            'Trainee accounts cannot open report documents.'
        );

        // Audience-scoped: a token minted for the open descriptive-data route is refused here,
        // and one minted here is refused there. Without it the `auth` above is only as strong
        // as the path segment in the URL, which a recipient can edit.
        $this->report($report);   // 404 on an unknown key before anything else

        $path = FcUploadUrl::decode(
            $request->query(FcUploadUrl::TOKEN_PARAM),
            self::filePathFor($report)
        );
        abort_if($path === null, 404);

        // Resolves across every directory an FC upload can live in, catches the traversal
        // exception Flysystem throws, and refuses anything outside an upload root.
        $full = FcUploadFile::resolve($path);
        abort_if($full === null, 404);

        $response = response()->file($full, [
            'Content-Type' => @mime_content_type($full) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.basename($full).'"',
            // Never let a browser sniff a different type out of an uploaded file.
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // setPrivate() rather than a Cache-Control header: Symfony rebuilds that header when it
        // prepares a BinaryFileResponse and re-adds `public`, which is exactly wrong for an
        // identity document — it invites proxies to keep a copy.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('max-age', '0');

        return $response;
    }

    /**
     * The plan for "Documents (ZIP)": the filtered trainees split into parts of about
     * DOCS_PART_BYTES of documents each, as JSON for the page's progress panel — the same
     * approach as the Document Checklist report's Export Docs.
     *
     * A whole course as ONE archive built in a temp file sends nothing until every file has
     * been added, which can outlast the gateway's wait. Each part is instead streamed as it is
     * produced (exportDocuments() with after/upto), so bytes start at once and no single
     * download is long. Ranges are on the s1 user key, open-ended at both outer edges, so a
     * trainee added after the plan still lands in the first or last part.
     */
    public function exportDocumentParts(Request $request, string $report)
    {
        $archive = $this->docsArchive($request, $report);
        if (isset($archive['error'])) {
            return response()->json(['message' => $archive['error']], 422);
        }

        $parts = [];
        $cur = ['students' => 0, 'files' => 0, 'bytes' => 0];
        $lastKey = null;
        $missing = 0;
        $usedFolders = [];
        $this->docsWalk($archive, null, null, $usedFolders, $missing,
            function (object $row, array $files) use (&$parts, &$cur, &$lastKey) {
                if ($files === []) {
                    return;
                }
                $cur['students']++;
                $cur['files'] += count($files);
                $cur['bytes'] += array_sum(array_column($files, 'size'));
                $lastKey = (string) $row->link_id;
                if ($cur['bytes'] >= self::DOCS_PART_BYTES) {
                    $parts[] = $cur + ['upto' => $lastKey];
                    $cur = ['students' => 0, 'files' => 0, 'bytes' => 0];
                }
            });
        if ($cur['files'] > 0) {
            $parts[] = $cur + ['upto' => $lastKey];
        }

        if ($parts === []) {
            $this->logExport($request, $archive['service'], $archive['form'], 'zip', 'empty', [
                'files' => 0,
                'missing_on_disk' => $missing,
            ]);

            return response()->json(['message' => $this->docsEmptyMessage($missing)], 422);
        }

        $total = count($parts);
        $out = [];
        foreach ($parts as $i => $part) {
            $out[] = [
                'part' => $i + 1,
                'students' => $part['students'],
                'files' => $part['files'],
                'bytes' => $part['bytes'],
                'after' => $i === 0 ? null : $parts[$i - 1]['upto'],
                'upto' => $i === $total - 1 ? null : $part['upto'],
            ];
        }

        return response()->json([
            'students' => array_sum(array_column($out, 'students')),
            'files' => array_sum(array_column($out, 'files')),
            'bytes' => array_sum(array_column($out, 'bytes')),
            'missing' => $missing,
            'parts' => $out,
        ]);
    }

    /**
     * Every uploaded document on the course, as a ZIP named after the course, with a folder
     * per trainee named <username>_<rank>_<exam year> — the whole course, or one part of it
     * when `after` / `upto` are given (see exportDocumentParts()).
     *
     * Optimised for the shape of the job rather than reusing the report query:
     *  - the SELECT is the folder-naming columns plus the upload paths, not the report's long
     *    free-text columns, which the archive never writes;
     *  - the roster is walked in chunks, so a 600-trainee course never holds every row;
     *  - the archive is STREAMED with an exact Content-Length, a file at a time, instead of
     *    being built in a temp file first — bytes start at once and no file is held in memory;
     *  - entries are STORED, not deflated. A PDF or JPEG is already compressed, so deflating it
     *    burns CPU across every file to save almost nothing.
     * A part replays the folder-name ledger over every trainee before it, so its folders are
     * named exactly as they would be in a single whole-course archive.
     */
    public function exportDocuments(Request $request, string $report)
    {
        @set_time_limit(0);

        $archive = $this->docsArchive($request, $report);
        if (isset($archive['error'])) {
            return $this->docsRefusal($request, $archive['error']);
        }
        $service = $archive['service'];
        $form = $archive['form'];

        $after = $request->filled('after') ? (string) $request->query('after') : null;
        $upto = $request->filled('upto') ? (string) $request->query('upto') : null;

        // Two trainees can share a folder name; without the ledger the second would silently
        // overwrite the first when the archive is unpacked. Replayed over the trainees before
        // this part (names only, no file is touched).
        $usedFolders = [];
        if ($after !== null) {
            $ignored = 0;
            $this->docsWalk($archive, null, $after, $usedFolders, $ignored, fn () => null, false);
        }

        $entries = [];
        $bytes = 0;
        $missing = 0;
        $truncated = false;
        $this->docsWalk($archive, $after, $upto, $usedFolders, $missing,
            function (object $row, array $files) use (&$entries, &$bytes, &$truncated) {
                if ($bytes >= self::ARCHIVE_MAX_BYTES) {
                    $truncated = true;

                    return false;   // stop walking
                }
                foreach ($files as $file) {
                    $entries[] = $file;
                    $bytes += $file['size'];
                }
            });

        if ($entries === []) {
            $this->logExport($request, $service, $form, 'zip', 'empty', [
                'files' => 0,
                'missing_on_disk' => $missing,
            ]);

            return $this->docsRefusal($request, $this->docsEmptyMessage($missing));
        }

        $partNo = max(0, (int) $request->query('part', 0));
        $partOf = max(0, (int) $request->query('parts', 0));
        $filename = $this->slug($form->form_name)
            .(($partNo > 0 && $partOf > 1) ? '_Part'.$partNo.'of'.$partOf : '')
            .'.zip';

        // A plain link (no script) cannot read headers, so it is told on the next page instead.
        // The page's progress panel reads the part plan, which carries the same counts.
        if (! $request->ajax()) {
            $notices = [];
            if ($truncated) {
                $notices[] = sprintf('the %s size limit was reached, so the archive is incomplete',
                    round(self::ARCHIVE_MAX_BYTES / 1073741824, 1).' GB');
            }
            if ($missing > 0) {
                $notices[] = $missing.' document(s) recorded in the database could not be found on disk and were skipped';
            }
            if ($notices !== []) {
                session()->flash('error', sprintf('Document archive: %s file(s) included — %s.',
                    number_format(count($entries)), implode('; ', $notices)));
            }
        }

        $this->logExport($request, $service, $form, 'zip', 'ok', [
            'files' => count($entries),
            'bytes' => $bytes,
            'missing_on_disk' => $missing,
            'truncated' => $truncated,
            'part' => $partNo > 0 ? $partNo.'/'.$partOf : null,
        ]);

        // Pass 1 — exact archive size, without opening a file.
        $zip = $this->docsZip(\ZipStream\OperationMode::SIMULATE_STRICT);
        foreach ($entries as $entry) {
            $this->docsZipAdd($zip, $entry);
        }
        $length = $zip->finish();

        $headers = [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) $length,
            'X-Accel-Buffering' => 'no',
            'X-Document-Count' => (string) count($entries),
        ];
        if ($missing > 0) {
            $headers['X-Document-Missing'] = (string) $missing;
        }
        if ($truncated) {
            $headers['X-Document-Truncated'] = '1';
        }

        // Pass 2 — the archive itself, written to the client one file at a time.
        return response()->streamDownload(function () use ($entries) {
            $zip = $this->docsZip(\ZipStream\OperationMode::NORMAL);
            foreach ($entries as $entry) {
                $this->docsZipAdd($zip, $entry);
            }
            $zip->finish();
        }, $filename, $headers);
    }

    /**
     * The archive query for the selected course and the filters on screen, so the archive holds
     * exactly the trainees the admin is looking at — the same contract as the Excel and PDF
     * exports.
     *
     * @return array{service: FcStepReport, form: FcForm, query: \Illuminate\Database\Query\Builder}|array{error: string}
     */
    private function docsArchive(Request $request, string $report): array
    {
        $service = $this->report($report);
        abort_unless($service->hasFileColumns(), 404);

        $form = $this->resolveForm($request);
        if (! $form) {
            return ['error' => 'Please select a course first.'];
        }

        $fileColumns = $service->fileColumns();
        $query = $service->documentArchiveQuery($form);
        $service->applyFilters($query, $request);

        // At least one upload, or the trainee contributes nothing but an empty folder. Asked
        // through columnSql() rather than a hardcoded alias: which table the upload lives on is
        // the report's business, not this controller's.
        $query->where(function ($q) use ($fileColumns, $service, $form) {
            foreach (array_keys($fileColumns) as $key) {
                $sql = $service->columnSql($form, $key);
                if ($sql !== null) {
                    $q->orWhereRaw("TRIM(COALESCE({$sql}, '')) <> ''");
                }
            }
        });

        return ['service' => $service, 'form' => $form, 'query' => $query];
    }

    /**
     * Walk the archive's trainees in s1-key order — all of them, or those in (after, upto] —
     * naming each one's folder and resolving its files, and hand each trainee to $onRow with
     * the entries it contributes. $onRow returning false stops the walk.
     *
     * $usedFolders (the folder-name collision ledger) and $missing are passed by reference so
     * a part can continue the ledger of the parts before it. With $withFiles false only the
     * folder names are worked out — no file is looked at.
     *
     * @param  array{service: FcStepReport, form: FcForm, query: \Illuminate\Database\Query\Builder}  $archive
     * @param  callable(object, list<array{name:string,path:string,size:int,mtime:int}>): (bool|null)  $onRow
     */
    private function docsWalk(array $archive, ?string $after, ?string $upto, array &$usedFolders, int &$missing, callable $onRow, bool $withFiles = true): void
    {
        $key = 's1.'.fc_user_col('student_master_firsts');
        $query = clone $archive['query'];
        if ($after !== null) {
            $query->where($key, '>', $after);
        }
        if ($upto !== null) {
            $query->where($key, '<=', $upto);
        }
        $fileKeys = array_keys($archive['service']->fileColumns());

        // chunkById on the UNIQUE s1 user key — NOT chunk() on a name. chunk() paginates with
        // LIMIT/OFFSET, so a non-unique sort key lets rows shift across a chunk boundary and be
        // skipped, silently dropping documents from any course past the first chunk.
        $query->chunkById(self::ARCHIVE_CHUNK_ROWS, function ($rows) use ($fileKeys, $withFiles, &$usedFolders, &$missing, $onRow) {
            foreach ($rows as $row) {
                $folder = $this->folderName($row, $usedFolders);

                // Keyed by entry name: two uploads with the same name in one folder keep the
                // last, as ZipArchive::addFile() did when it overwrote the earlier entry.
                $files = [];
                foreach ($withFiles ? $fileKeys : [] as $key) {
                    $full = FcUploadFile::resolve($row->{$key} ?? null);
                    // Unreadable counts as missing: it must be skipped before streaming starts,
                    // not discovered half-way through the download.
                    $size = $full !== null && is_readable($full) ? @filesize($full) : false;
                    if ($size === false) {
                        if (trim((string) ($row->{$key} ?? '')) !== '') {
                            $missing++;   // recorded in the database, absent on disk
                        }
                        continue;
                    }

                    $entry = $folder.'/'.FcUploadFile::safeName(pathinfo((string) $row->{$key}, PATHINFO_FILENAME))
                        .'.'.strtolower((string) pathinfo((string) $row->{$key}, PATHINFO_EXTENSION));

                    $files[$entry] = [
                        'name' => $entry,
                        'path' => $full,
                        'size' => (int) $size,
                        'mtime' => (int) (@filemtime($full) ?: time()),
                    ];
                }

                if ($onRow($row, array_values($files)) === false) {
                    return false;   // stop chunking
                }
            }

            return true;
        }, $key, 'link_id');
    }

    private function docsEmptyMessage(int $missing): string
    {
        return $missing > 0
            ? 'No document files could be found on disk for the selected trainees.'
            : 'No trainees with an uploaded document match the current filters. Nothing to export.';
    }

    /** JSON for the page's fetch() download; the original redirect-with-flash for a plain link. */
    private function docsRefusal(Request $request, string $message)
    {
        return $request->ajax()
            ? response()->json(['message' => $message], 422)
            : back()->with('error', $message);
    }

    /** STORED, no Zip64, no data descriptors — the same archive settings as the Export Docs ZIP. */
    private function docsZip(\ZipStream\OperationMode $mode): \ZipStream\ZipStream
    {
        return new \ZipStream\ZipStream(
            operationMode: $mode,
            defaultCompressionMethod: \ZipStream\CompressionMethod::STORE,
            enableZip64: false,
            defaultEnableZeroHeader: false,
            sendHttpHeaders: false,
            flushOutput: true,
        );
    }

    /** @param array{name:string,path:string,size:int,mtime:int} $entry */
    private function docsZipAdd(\ZipStream\ZipStream $zip, array $entry): void
    {
        $zip->addFileFromPath(
            fileName: $entry['name'],
            path: $entry['path'],
            compressionMethod: \ZipStream\CompressionMethod::STORE,
            lastModificationDateTime: (new \DateTimeImmutable())->setTimestamp($entry['mtime']),
            exactSize: $entry['size'],
        );
    }

    /**
     * <username>_<rank>_<exam year>, with blank parts dropped rather than left as stray
     * underscores, and a numeric suffix when two trainees would collide.
     *
     * Falls back to the display name and then the trainee id when the username reduces to
     * nothing — a folder called "_154_2023" identifies nobody. Collisions are tracked
     * case-insensitively because Windows and macOS treat "Ravi_Kumar" and "ravi_kumar" as the
     * same directory when the archive is unpacked.
     *
     * @param  array<string,int>  $usedFolders  by reference — the collision ledger
     */
    private function folderName(object $row, array &$usedFolders): string
    {
        return fc_archive_entry_stem(
            $row->login_username ?? null,
            $row->reg_rank ?? null,
            $row->exam_year ?? null,
            (string) ($row->display_name ?? ''),
            $usedFolders
        );
    }

    /**
     * Row count for the current filters, off scopedBase() rather than the report query — the
     * report's own SELECT cannot change how many rows there are, so building it here is pure
     * cost. The extra join a report declares is a LEFT JOIN on a uniquely-indexed column, so it
     * cannot change the count either.
     */
    private function countRows(FcStepReport $service, FcForm $form, Request $request): int
    {
        $query = $service->countBase($form);
        $service->applyFilters($query, $request);

        return (int) $query->count();
    }

    private function resolveForm(Request $request): ?FcForm
    {
        $id = (int) $request->input('form_id', 0);

        // Named columns, not SELECT * (G1): id + form_name for headings and filenames,
        // course_master_pk for the Pre-Medical course scope, consolidation_table because
        // trackerStorageTable() reads it.
        return $id > 0
            ? FcForm::select(['id', 'form_name', 'course_master_pk', 'consolidation_table'])->find($id)
            : null;
    }

    /** Active courses for the picker. Explicit column list; a short dropdown needs no paging. */
    private function courseOptions()
    {
        return DB::table('fc_forms')
            ->leftJoin('course_master as cm', 'fc_forms.course_master_pk', '=', 'cm.pk')
            ->where('fc_forms.is_active', 1)
            ->orderBy('fc_forms.form_name')
            ->get(['fc_forms.id', 'fc_forms.form_name', 'cm.course_name']);
    }

    private function slug(?string $value): string
    {
        $slug = preg_replace('/[^A-Za-z0-9]+/', '_', (string) $value);

        return trim((string) $slug, '_') ?: 'report';
    }
}
