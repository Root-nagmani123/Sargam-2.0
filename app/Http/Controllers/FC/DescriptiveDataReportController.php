<?php

namespace App\Http\Controllers\FC;

use App\DataTables\FC\FcDescriptiveDataReportDataTable;
use App\Exports\FC\FcDescriptiveDataExport;
use App\Http\Controllers\Controller;
use App\Models\FC\FcForm;
use App\Services\FC\FcDescriptiveDataChildLoader;
use App\Services\FC\FcDescriptiveDataFieldResolver;
use App\Services\FC\FcDescriptiveDataQuery;
use App\Support\FC\FcUploadUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Descriptive Data report — the Descriptive Roll fields as a filterable table, with Excel
 * and PDF export.
 *
 * Its own controller rather than more methods on FC\ReportController, which is already ~2,800
 * lines; nothing here is shared with the other reports except the course-options helper,
 * which is re-declared below as a 6-line query rather than making the two controllers
 * inherit from each other.
 */
class DescriptiveDataReportController extends Controller
{
    /** Hard ceiling on a single PDF export. Beyond this the file is unusable anyway. */
    private const PDF_MAX_ROWS = 2000;

    /** Rows per mPDF table block in the PDF export (even, so row striping stays aligned). */
    private const PDF_BLOCK_ROWS = 50;

    /**
     * Ceiling on the .xlsx export.
     *
     * Not arbitrary: a 28-column sheet costs ~25 MB of PHP memory per 1,000 rows, because
     * PhpSpreadsheet holds every cell as an object until the file is written (measured
     * 507 MB at 20,000 rows). At 10,000 rows that is ~250 MB, which fits a typical 512 MB
     * limit with room for the rest of the request. Past this the CSV export is offered
     * instead — it streams and has no row limit at all.
     */
    private const XLSX_MAX_ROWS = 10000;

    /**
     * Rows held in memory at once on the CSV path.
     *
     * The repeating sections (Educational Details, Languages Known, ...) are loaded per batch
     * rather than per row, so the cursor is drained in chunks this size — one extra query per
     * child table per chunk, against one per row.
     */
    private const CSV_CHUNK_ROWS = 500;

    /** Trainees read per batch when building the photo archive. */
    private const PHOTO_CHUNK_ROWS = 500;

    /**
     * Photos per downloadable part of the photo archive.
     *
     * At 100-500 KB a photo, a part is ~20-100 MB — a download short enough not to meet a
     * web-server / PHP-FPM / gateway timeout. A course at or under this is still one ZIP.
     */
    private const PHOTO_PART_SIZE = 200;

    /** Trainees read per batch when replaying the name ledger over earlier parts. */
    private const PHOTO_REPLAY_CHUNK_ROWS = 2000;

    /**
     * Ceiling on the photo archive, in bytes of source images.
     *
     * A passport photo is 100-500 KB, so a 600-trainee course lands around 150 MB. The cap is
     * a backstop against an unfiltered request across a course whose uploads are unusually
     * large, not an expected limit — it is checked as files are added, so the archive is
     * closed and served rather than failing outright.
     */
    private const PHOTO_MAX_BYTES = 2147483648;   // 2 GB

    public function index(Request $request)
    {
        $form = $this->resolveForm($request);
        $dataTable = new FcDescriptiveDataReportDataTable($form);

        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        return $dataTable->render('fc.report.descriptive-data-index', [
            'form' => $form,
            'forms' => $this->courseOptions(),
            'fields' => $dataTable->fields(),
            'fieldsJson' => $this->fieldsForJson($dataTable->fields()),
            'filterOptions' => $form ? $this->filterOptions($form, $dataTable->fields()) : [],
        ]);
    }

    /**
     * Column + filter metadata for one course, as JSON.
     *
     * Exists so changing the course can rebuild the table in place. The column SET differs
     * per course (26 columns on one form, 11 on another), so the browser cannot just refetch
     * rows — it has to know the new header before it asks for data.
     */
    public function columns(Request $request)
    {
        $form = $this->resolveForm($request);
        if (! $form) {
            return response()->json(['fields' => [], 'filterOptions' => (object) []]);
        }

        $fields = app(FcDescriptiveDataFieldResolver::class)->forForm($form);

        return response()->json([
            'fields' => $this->fieldsForJson($fields),
            'filterOptions' => (object) $this->filterOptions($form, $fields),
        ]);
    }

    /**
     * @param  array<string,array<string,mixed>>  $fields
     * @return list<array<string,mixed>>
     */
    private function fieldsForJson(array $fields): array
    {
        $out = [];
        foreach ($fields as $key => $field) {
            $out[] = [
                'key' => $key,
                'label' => $field['label'],
                // The section this column belongs to. The Columns menu groups by it — at ~100
                // columns a flat checkbox list is unusable.
                'group' => $field['group'] ?? 'Other',
                'type' => $field['type'],
                'filter' => $field['filter'] ?? null,
                // Expressions (concatenations, the assembled address, file paths) have no
                // single column to ORDER BY, so they are not sortable. Derived columns
                // (Service, Rank) declare their own sortability.
                'orderable' => $field['type'] === 'derived'
                    ? (bool) ($field['orderable'] ?? false)
                    : ! in_array($field['type'], ['concat', 'address', 'file', 'child'], true),
            ];
        }

        return $out;
    }

    /**
     * Serve one upload (photo / signature) from an opaque token.
     *
     * The token is the encrypted stored path — see FcUploadUrl. Nothing about the file is in
     * the URL, so there is no user id to read and no directory to walk, and a tampered token
     * fails to decrypt rather than resolving to a different file.
     *
     * Access is deliberately the same as before this route existed: the uploads were public
     * files under public/storage, readable by anyone with the URL. Making the link opaque was
     * the ask; requiring a login is a separate decision (add 'auth' to this route to do it).
     */
    public function file(Request $request)
    {
        // Audience-scoped: this route is deliberately unauthenticated for PHOTOGRAPHS AND
        // SIGNATURES only. Naming its audience stops it serving a token minted for the
        // step reports, whose uploads are Aadhaar cards, PAN cards and medical documents.
        $path = FcUploadUrl::decode(
            $request->query(FcUploadUrl::TOKEN_PARAM),
            FcUploadUrl::DEFAULT_PATH
        );
        abort_if($path === null, 404);

        // Resolve through the codebase's own resolver, which knows every place an upload can
        // actually live (public disk, storage/app/public, a real public/storage directory,
        // public/ itself, storage/app).
        //
        // Wrapped: the resolver goes through Flysystem, which THROWS PathTraversalDetected on
        // a path like ../../../.env rather than returning null. Uncaught that is a 500 with a
        // stack trace; a bad token deserves the same flat 404 as a missing file.
        try {
            $full = fc_resolve_storage_file_path($path);
        } catch (\Throwable $e) {
            abort(404);
        }

        abort_if($full === null || ! is_file($full), 404);

        // Defence in depth: even though the token is encrypted and unforgeable without
        // APP_KEY, never serve anything that resolves outside the upload roots.
        abort_unless($this->isUnderUploadRoot($full), 404);

        $mime = @mime_content_type($full) ?: 'application/octet-stream';

        $response = response()->file($full, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.basename($full).'"',
            // Never let a browser sniff a different type out of an uploaded file.
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // setPrivate() rather than a Cache-Control header: Symfony rebuilds that header when
        // it prepares a BinaryFileResponse and had been re-adding `public`, which is exactly
        // wrong for a passport photograph — it invites proxies to keep a copy.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('max-age', '0');

        return $response;
    }

    /** Is this resolved absolute path inside one of the directories uploads may live in? */
    private function isUnderUploadRoot(string $full): bool
    {
        $real = realpath($full);
        if ($real === false) {
            return false;
        }

        foreach ([
            storage_path('app/public'),
            public_path('storage'),
            public_path(),
            storage_path('app'),
        ] as $root) {
            $realRoot = realpath($root);
            if ($realRoot !== false && str_starts_with($real, $realRoot.DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    public function exportExcel(Request $request)
    {
        $form = $this->resolveForm($request);
        if (! $form) {
            return back()->with('error', 'Please select a course first.');
        }

        $all = app(FcDescriptiveDataFieldResolver::class)->forForm($form);
        $fields = $this->visibleFields($all, $request);

        // Checked BEFORE building anything: an OOM halfway through gives the admin a blank
        // 500 page, while this gives them a working alternative.
        $rowCount = $this->countRows($form, $all, $request);
        if ($rowCount > self::XLSX_MAX_ROWS) {
            return back()->with('error', sprintf(
                'This selection has %s records, over the %s-row Excel limit. Use the CSV export, which has no limit, or narrow the filters.',
                number_format($rowCount),
                number_format(self::XLSX_MAX_ROWS)
            ));
        }

        $filename = 'Descriptive_Data_'.$this->slug($form->form_name).'_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(
            new FcDescriptiveDataExport($form, $fields, $request, $this->showsUsername($request, $all), $this->showsOtCode($request, $all)),
            $filename
        );
    }

    /**
     * CSV export — the path for large result sets.
     *
     * Streams straight to the client from a DB cursor, so memory is flat regardless of row
     * count: no PhpSpreadsheet, no in-memory cell objects, no row cap. The trade-off is no
     * banner, styling or clickable links — a CSV cannot carry them. Opens in Excel.
     */
    public function exportCsv(Request $request)
    {
        @set_time_limit(0);

        $form = $this->resolveForm($request);
        if (! $form) {
            return back()->with('error', 'Please select a course first.');
        }

        $all = app(FcDescriptiveDataFieldResolver::class)->forForm($form);
        $selection = $this->selection($all, $request);
        $fields = $selection['fields'];
        $withUsername = $selection['username'];
        $withOtCode = $selection['ot_code'];

        $service = app(FcDescriptiveDataQuery::class);
        // SELECT only the columns actually written, but FILTER on the full set: a column the
        // admin filtered on and then hid must still constrain the rows. Filter predicates name
        // s1/s2/s3 columns directly, which are joined by scopedBase() regardless of what is
        // selected, so narrowing the SELECT cannot break them — it just drops the lookup joins
        // for columns nobody is going to read.
        $query = $service->build($form, $fields);
        $service->applyFilters($query, $all, $request);
        $query->orderBy('s1.first_name');

        $filename = 'Descriptive_Data_'.$this->slug($form->form_name).'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($query, $fields, $withUsername, $withOtCode) {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM: without it Excel reads the file as ANSI and the Devanagari values
            // (and any accented name) arrive as mojibake.
            fwrite($out, "\xEF\xBB\xBF");

            $headings = ['S.No.'];
            if ($withUsername) {
                $headings[] = 'Username';
            }
            if ($withOtCode) {
                $headings[] = 'OT Code';
            }
            foreach ($fields as $field) {
                $headings[] = $field['label'];
            }
            fputcsv($out, $headings);

            $serial = 0;

            // The repeating sections need a batch of rows to load efficiently, so the cursor
            // is drained in chunks. The chunk is the only thing held in memory, so this stays
            // a streaming export with no row cap.
            $loader = app(FcDescriptiveDataChildLoader::class);
            $childrenNeeded = $loader->needed($fields);

            $flushChunk = function (array $chunk) use (&$serial, $out, $fields, $withUsername, $withOtCode, $loader, $childrenNeeded) {
                if ($chunk === []) {
                    return;
                }
                if ($childrenNeeded) {
                    $loader->hydrate($chunk, $fields);
                }

                foreach ($chunk as $row) {
                    $serial++;
                    $line = [$serial];
                    if ($withUsername) {
                        $line[] = (string) ($row->login_username ?? '');
                    }
                    if ($withOtCode) {
                        $line[] = (string) ($row->ot_code ?? '');
                    }

                    foreach ($fields as $key => $field) {
                        $value = $row->{$key} ?? null;

                        if ($field['type'] === 'file') {
                            // DEFAULT_PATH named explicitly: photographs and signatures.
                            $line[] = FcUploadUrl::for($value, FcUploadUrl::DEFAULT_PATH);
                        } elseif ($field['type'] === 'date') {
                            $line[] = $this->formatDateValue($value);
                        } else {
                            $line[] = trim((string) $value);
                        }
                    }

                    fputcsv($out, $line);
                }

                // Push the chunk out rather than letting PHP buffer the whole response.
                flush();
            };

            $chunk = [];
            foreach ($query->cursor() as $row) {
                $chunk[] = $row;
                if (count($chunk) >= self::CSV_CHUNK_ROWS) {
                    $flushChunk($chunk);
                    $chunk = [];
                }
            }
            $flushChunk($chunk);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Accel-Buffering' => 'no',   // stop nginx buffering the whole file first
        ]);
    }

    /**
     * How the photo archive for the current filters splits into parts, as JSON.
     *
     * The page calls this before downloading. A course with up to PHOTO_PART_SIZE photos is one
     * download; a larger one is offered as several smaller ZIPs, so no single request runs long
     * enough to be cut off by a web-server, PHP-FPM or gateway timeout (the "stuck at 8 MB"
     * failure on production).
     *
     * Parts are RANGES of the unique trainee key (s1 user id), not page numbers: part 1 is
     * "key <= upto", the last part is "key > after", every other part is "after < key <= upto".
     * Together they cover every key exactly once, and they stay correct if a trainee is added
     * between two part downloads — the new trainee falls inside some range instead of shifting
     * an OFFSET and pushing someone else out of every part.
     */
    public function exportPhotoParts(Request $request)
    {
        $form = $this->resolveForm($request);
        if (! $form) {
            return response()->json(['message' => 'Please select a course first.'], 422);
        }

        $s1Col = fc_user_col('student_master_firsts');
        $keys = $this->photoQuery($form, $request)
            ->select(DB::raw("`s1`.`{$s1Col}` as `link_id`"))
            ->orderBy('s1.'.$s1Col)
            ->pluck('link_id')
            ->unique()
            ->values();

        $chunks = $keys->chunk(self::PHOTO_PART_SIZE)->values();
        $total = $chunks->count();

        $parts = $chunks->map(function ($chunk, int $i) use ($chunks, $total) {
            return [
                'part' => $i + 1,
                'count' => $chunk->count(),
                // Open-ended at both outer edges, so nothing below the first key or above the
                // last one can ever fall outside every part.
                'after' => $i === 0 ? null : (string) $chunks[$i - 1]->last(),
                'upto' => $i === $total - 1 ? null : (string) $chunk->last(),
            ];
        })->all();

        return response()->json([
            'total' => $keys->count(),
            'part_size' => self::PHOTO_PART_SIZE,
            'parts' => $parts,
        ]);
    }

    /**
     * Every trainee's photograph, as a ZIP named after the course — the whole course, or one
     * part of it when `after` / `upto` are given (see exportPhotoParts()).
     *
     * Each image is named <name>_<rank>_<exam year>, the same convention the joining-documents
     * archive uses for its folders. Signatures are deliberately not included — this is the
     * photo export.
     *
     * Streamed, not built then sent. The previous version wrote the whole archive to a temp
     * file first and only then started sending it, so the browser waited with nothing while
     * every photo was read, and the PHP worker stayed tied up for the full download at the
     * client's speed — long enough on a large course for production to cut it off part-way.
     * Now:
     *  - the entry list (names, paths, sizes) is worked out first from file metadata only —
     *    no image is opened — so every refusal (no course, nothing to export) still happens
     *    before any byte is sent, and the missing / truncated notices are flashed normally;
     *  - the exact archive size is computed up front (ZipStream SIMULATE_STRICT; possible
     *    because entries are STORED and their sizes are known), so the response carries a
     *    Content-Length. A transfer that is cut short is reported by the browser as FAILED,
     *    instead of leaving a short file that looks like a finished download;
     *  - each photo is then read once and written straight to the client. No temp file.
     *
     * Unchanged from before: the same filtered query, the same trainees, the same entry names
     * (the collision ledger is replayed over the earlier parts so a part never reuses a name
     * an earlier part already took), the same missing-file skip and size ceiling, the same
     * error messages and X-Photo-* headers. The database is only read, in chunks.
     */
    public function exportPhotos(Request $request)
    {
        @set_time_limit(0);

        $form = $this->resolveForm($request);
        if (! $form) {
            return $this->photoRefusal($request, 'Please select a course first.');
        }

        $after = $request->filled('after') ? (string) $request->query('after') : null;
        $upto = $request->filled('upto') ? (string) $request->query('upto') : null;
        $s1Col = fc_user_col('student_master_firsts');
        $keyCol = 's1.'.$s1Col;

        // Two trainees can share a name; without this the second would silently replace the
        // first in the archive. For a part, the ledger is first replayed over every trainee
        // BEFORE the part, in the same key order, so the names come out exactly as they would
        // in a single whole-course archive and two parts unpacked into one folder never
        // overwrite each other. The replay only stats files; it reads no image.
        $usedNames = [];
        if ($after !== null) {
            $this->photoQuery($form, $request, true)
                ->where($keyCol, '<=', $after)
                // Larger batches than the archive pass: the replay keeps no row, so a 2,000-row
                // batch of five short columns costs little memory and saves round trips.
                ->chunkById(self::PHOTO_REPLAY_CHUNK_ROWS, function ($rows) use (&$usedNames) {
                    foreach ($rows as $row) {
                        // Same "usable photo" test as the archive pass below, so exactly the
                        // same trainees take a name here as would in a whole-course archive.
                        if ($this->usablePhoto($row) !== null) {
                            $this->photoEntryName($row, $this->photoExtension($row), $usedNames);
                        }
                    }

                    return true;
                }, $keyCol, 'link_id');
        }

        $query = $this->photoQuery($form, $request, true);
        if ($after !== null) {
            $query->where($keyCol, '>', $after);
        }
        if ($upto !== null) {
            $query->where($keyCol, '<=', $upto);
        }

        /** @var list<array{name:string,path:string,size:int,mtime:int}> $entries */
        $entries = [];
        $bytes = 0;
        $missing = 0;
        $truncated = false;

        // chunkById, ordered by the UNIQUE s1.user_id — NOT chunk() ordered by first_name.
        // chunk() paginates with LIMIT/OFFSET, so a non-unique sort key (first_name is neither
        // unique nor indexed here — four trainees share a blank one) lets rows shift across a
        // chunk boundary and be skipped or duplicated. chunkById seeks on the unique key
        // instead, so it cannot skip, and it needs no filesort or growing OFFSET.
        $query->chunkById(self::PHOTO_CHUNK_ROWS, function ($rows) use (
            &$entries, &$bytes, &$missing, &$truncated, &$usedNames
        ) {
            foreach ($rows as $row) {
                if ($bytes >= self::PHOTO_MAX_BYTES) {
                    $truncated = true;

                    return false;   // stop chunking
                }

                $photo = $this->usablePhoto($row);
                if ($photo === null) {
                    $missing++;
                    continue;
                }

                $entries[] = [
                    'name' => $this->photoEntryName($row, $this->photoExtension($row), $usedNames),
                    'path' => $photo['path'],
                    'size' => $photo['size'],
                    'mtime' => $photo['mtime'],
                ];
                $bytes += $photo['size'];
            }

            return true;
        }, $keyCol, 'link_id');

        if ($entries === []) {
            return $this->photoRefusal(
                $request,
                $missing > 0
                    ? 'No photo files could be found on disk for the selected trainees.'
                    : 'No trainees with a photo match the current filters. Nothing to export.'
            );
        }

        $partNo = max(0, (int) $request->query('part', 0));
        $partOf = max(0, (int) $request->query('parts', 0));
        $partLabel = ($partNo > 0 && $partOf > 1) ? '_Part'.$partNo.'of'.$partOf : '';
        $filename = $this->slug($form->form_name).'_Photos'.$partLabel.'_'.now()->format('Ymd_His').'.zip';

        // Pass 1 — size only. STORED entries of known size let ZipStream compute the exact
        // archive length without opening a single file.
        $zip = $this->newPhotoZip(\ZipStream\OperationMode::SIMULATE_STRICT);
        foreach ($entries as $entry) {
            $this->addPhotoEntry($zip, $entry);
        }
        $length = $zip->finish();

        // Flashed as well as sent as headers: a browser download shows no headers at all, so an
        // admin would otherwise receive a short archive with nothing to indicate it. The flash
        // surfaces on their next page view. Set here, before streaming starts, so the session
        // middleware still saves it.
        $notices = [];
        if ($truncated) {
            $notices[] = sprintf(
                'the %s size limit was reached, so the archive is incomplete',
                round(self::PHOTO_MAX_BYTES / 1073741824, 1).' GB'
            );
        }
        if ($missing > 0) {
            $notices[] = $missing.' photo file(s) could not be found on disk and were skipped';
        }
        // The page's progress panel reads X-Photo-Missing / X-Photo-Truncated and shows the
        // notice itself, so a fetch() download is not flashed as well — the same message would
        // otherwise surface a second time on the admin's next page view.
        if ($notices !== [] && ! $request->ajax()) {
            // 'error', not 'warning': the shared <x-session_message /> component renders only
            // error / errors / success, and it is used across the whole application — adding a
            // key there to serve one export is a shared-component change for a local need.
            // An incomplete archive is worth the error styling anyway.
            session()->flash('error', sprintf(
                'Photo archive: %s photo(s) included — %s.',
                number_format(count($entries)),
                implode('; ', $notices)
            ));
        }

        $headers = [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) $length,
            'X-Accel-Buffering' => 'no',   // stop nginx buffering the whole archive first
            'X-Photo-Count' => (string) count($entries),
        ];
        if ($missing > 0) {
            $headers['X-Photo-Missing'] = (string) $missing;
        }
        if ($truncated) {
            $headers['X-Photo-Truncated'] = '1';
        }

        // Pass 2 — the real archive, written straight to the client one photo at a time.
        // flushOutput pushes each write through PHP's output buffer and the SAPI buffer, so the
        // client receives bytes as they are produced.
        return response()->streamDownload(function () use ($entries) {
            $zip = $this->newPhotoZip(\ZipStream\OperationMode::NORMAL);
            foreach ($entries as $entry) {
                $this->addPhotoEntry($zip, $entry);
            }
            $zip->finish();
        }, $filename, $headers);
    }

    /**
     * The photo export's base query: the report's own scope and filters, trainees with a photo
     * only. With $forArchive it also selects what an archive entry needs — five columns, not
     * the report's ~97; otherwise the caller picks its own columns.
     */
    /**
     * A refused photo export. The page downloads parts with fetch() (X-Requested-With set),
     * which needs the reason as JSON to show in its progress panel; a plain link or a direct
     * visit keeps the original redirect-back-with-flash.
     */
    private function photoRefusal(Request $request, string $message)
    {
        return $request->ajax()
            ? response()->json(['message' => $message], 422)
            : back()->with('error', $message);
    }

    private function photoQuery(FcForm $form, Request $request, bool $forArchive = false)
    {
        $service = app(FcDescriptiveDataQuery::class);
        $all = app(FcDescriptiveDataFieldResolver::class)->forForm($form);

        // scopedBase() + the report's own filters, so the archive holds exactly the trainees
        // the admin is looking at — the same contract as the Excel/CSV/PDF exports.
        $query = $service->scopedBase($form);
        $service->applyFilters($query, $all, $request);

        $query->whereNotNull('s1.photo_path')->where('s1.photo_path', '!=', '');

        if (! $forArchive) {
            return $query;
        }

        $s1Col = fc_user_col('student_master_firsts');
        $select = [
            DB::raw("`s1`.`{$s1Col}` as `link_id`"),
            DB::raw("NULLIF(TRIM(`s1`.`photo_path`), '') as `photo_path`"),
            DB::raw($this->photoNameSql().' as `display_name`'),
            DB::raw(fc_report_login_username_sql($form->trackerStorageTable(), $form->trackerStorageTable()).' as `login_username`'),
        ];

        // rank / exam year live on the roster, which is only joined when the tracker keys on
        // user_id (a legacy username-keyed course never gets the alias).
        $hasFrm = fc_user_col($form->trackerStorageTable()) === 'user_id'
            && fc_schema_has_table('fc_registration_master');
        $select[] = ($hasFrm && fc_schema_has_column('fc_registration_master', 'rank'))
            ? DB::raw("NULLIF(TRIM(`frm`.`rank`), '') as `reg_rank`")
            : DB::raw('NULL as `reg_rank`');
        $select[] = ($hasFrm && fc_schema_has_column('fc_registration_master', 'exam_year'))
            ? DB::raw("NULLIF(TRIM(`frm`.`exam_year`), '') as `exam_year`")
            : DB::raw('NULL as `exam_year`');

        return $query->select($select);
    }

    /**
     * The photo file behind a row, if it can go into the archive: resolvable, under an upload
     * root, and readable. Unreadable counts as missing — it must be refused before streaming
     * starts, not discovered half-way through the download.
     *
     * @return array{path:string,size:int,mtime:int}|null
     */
    private function usablePhoto(object $row): ?array
    {
        $full = $this->resolvePhotoPath((string) $row->photo_path);
        if ($full === null || ! is_readable($full)) {
            return null;
        }

        $size = @filesize($full);
        if ($size === false) {
            return null;
        }

        return ['path' => $full, 'size' => (int) $size, 'mtime' => (int) (@filemtime($full) ?: time())];
    }

    private function photoExtension(object $row): string
    {
        return strtolower((string) pathinfo((string) $row->photo_path, PATHINFO_EXTENSION));
    }

    /**
     * Photos are STORED, not deflated: a JPEG/PNG is already compressed, deflating it burns
     * CPU to save almost nothing — and STORED with a known size is what lets the archive
     * length be computed before streaming. No Zip64: a part is far below 4 GB (the 2 GB
     * PHOTO_MAX_BYTES ceiling still applies), and plain zip opens in every unzip tool.
     */
    private function newPhotoZip(\ZipStream\OperationMode $mode): \ZipStream\ZipStream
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
    private function addPhotoEntry(\ZipStream\ZipStream $zip, array $entry): void
    {
        $zip->addFileFromPath(
            fileName: $entry['name'],
            path: $entry['path'],
            compressionMethod: \ZipStream\CompressionMethod::STORE,
            lastModificationDateTime: (new \DateTimeImmutable())->setTimestamp($entry['mtime']),
            exactSize: $entry['size'],
        );
    }

    /** full_name when the course stores one, else the three name parts. */
    private function photoNameSql(): string
    {
        $parts = [];
        if (fc_schema_has_column('student_master_firsts', 'full_name')) {
            $parts[] = "NULLIF(TRIM(`s1`.`full_name`), '')";
        }
        $parts[] = "NULLIF(CONCAT_WS(' ', "
            ."NULLIF(TRIM(`s1`.`first_name`), ''), "
            ."NULLIF(TRIM(`s1`.`middle_name`), ''), "
            ."NULLIF(TRIM(`s1`.`last_name`), '')), '')";

        return 'COALESCE('.implode(', ', $parts).')';
    }

    /**
     * <name>_<rank>_<exam year>.<ext>, with the blank parts dropped rather than left as stray
     * underscores, and a numeric suffix when two trainees would collide.
     *
     * The name segment falls back to the trainee id when it reduces to nothing — a name
     * written only in Devanagari strips away entirely, and "7_2023.jpg" identifies nobody.
     * Collisions are tracked case-insensitively because Windows and macOS treat
     * "Ravi_Kumar.jpg" and "ravi_kumar.jpg" as the same file when the archive is unpacked.
     *
     * @param  array<string,int>  $usedNames  by reference — the collision ledger
     */
    private function photoEntryName(object $row, string $extension, array &$usedNames): string
    {
        $stem = fc_archive_entry_stem(
            $row->login_username ?? null,
            $row->reg_rank ?? null,
            $row->exam_year ?? null,
            (string) ($row->display_name ?? ''),
            $usedNames
        );

        return $stem.($extension !== '' ? '.'.$extension : '');
    }

    /**
     * Absolute path of a stored upload, or null.
     *
     * Goes through the codebase's own resolver, which knows every directory an upload can
     * live in, and is wrapped because it throws on a traversal-looking path rather than
     * returning null. A photo that cannot be resolved is counted and skipped, never fatal.
     */
    private function resolvePhotoPath(string $stored): ?string
    {
        if ($stored === '') {
            return null;
        }

        try {
            $full = fc_resolve_storage_file_path($stored);
        } catch (\Throwable $e) {
            return null;
        }

        if ($full === null || ! is_file($full) || ! $this->isUnderUploadRoot($full)) {
            return null;
        }

        return $full;
    }

    private function formatDateValue($value): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($value)->format('d-m-Y');
        } catch (\Throwable $e) {
            return $value;
        }
    }

    /**
     * Row count for the current filters. One COUNT, and only on the .xlsx path where the
     * answer decides whether the export can run at all.
     *
     * Counts off scopedBase(), not build(): the lookup joins are LEFT JOINs on uniquely-indexed
     * columns, so they cannot change the count — carrying all ~22 of them into a query whose
     * only output is a number is pure cost. Same reasoning, and the same verification, as
     * FcChildHydratingQueryDataTable::prepareCountQuery().
     *
     * @param  array<string,array<string,mixed>>  $fields  filtered on, not selected
     */
    private function countRows(FcForm $form, array $fields, Request $request): int
    {
        $service = app(FcDescriptiveDataQuery::class);
        $query = $service->scopedBase($form)->selectRaw('1');
        $service->applyFilters($query, $fields, $request);

        return (int) $query->count();
    }

    /**
     * PDF export, rendered by the same mPDF path as the Descriptive Roll so a server without
     * headless Chrome produces the identical document.
     */
    public function exportPdf(Request $request)
    {
        @set_time_limit(0);

        $form = $this->resolveForm($request);
        if (! $form) {
            return back()->with('error', 'Please select a course first.');
        }

        $allFields = app(FcDescriptiveDataFieldResolver::class)->forForm($form);
        $fields = $this->visibleFields($allFields, $request);
        $service = app(FcDescriptiveDataQuery::class);
        // Same as the CSV path: select the visible columns, filter on all of them.
        $query = $service->build($form, $fields);
        $service->applyFilters($query, $allFields, $request);

        // G3: cursor(), not get() — the rows are streamed into the row array one at a time
        // instead of materialising the whole result set first.
        $rows = [];
        $truncated = false;
        foreach ($query->orderBy('s1.first_name')->cursor() as $row) {
            if (count($rows) >= self::PDF_MAX_ROWS) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }

        app(FcDescriptiveDataChildLoader::class)->hydrate($rows, $fields);

        if ($rows === []) {
            return back()->with('error', 'No students match the current filters. Nothing to export.');
        }

        $view = [
            'form' => $form,
            'fields' => $fields,
            'showUsername' => $this->showsUsername($request, $allFields),
            'showOtCode' => $this->showsOtCode($request, $allFields),
            'truncated' => $truncated,
            'maxRows' => self::PDF_MAX_ROWS,
            'total' => count($rows),
            'printedAt' => now()->format('d/m/Y H:i'),
        ];
        $part = static fn (string $name, array $extra = []): string => view(
            'fc.report.descriptive-data-pdf',
            ['part' => $name] + $extra + $view
        )->render();

        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        // Landscape: ~25 columns will not fit portrait at a legible size.
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 8,
            'margin_right' => 8,
        ]);
        $mpdf->SetTitle('Descriptive Data - '.$form->form_name);

        // The rows go in as consecutive tables of PDF_BLOCK_ROWS, one WriteHTML() each, with
        // the header row repeated. As one table, a full course (~700 trainees x ~100 columns)
        // exhausted the 1 GB memory_limit: mPDF holds every cell of a table until the table
        // closes. Each block is also far below pcre.backtrack_limit; the raise below stays as
        // a guard for a block of unusually long cell text.
        $needed = 50000000;
        if ((int) ini_get('pcre.backtrack_limit') < $needed) {
            ini_set('pcre.backtrack_limit', (string) $needed);
        }

        $mpdf->WriteHTML($part('css'), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($part('head'), \Mpdf\HTMLParserMode::HTML_BODY);
        foreach (array_chunk($rows, self::PDF_BLOCK_ROWS) as $n => $block) {
            $mpdf->WriteHTML($part('rows', [
                'rows' => $block,
                'offset' => $n * self::PDF_BLOCK_ROWS,
            ]), \Mpdf\HTMLParserMode::HTML_BODY);
        }
        $mpdf->WriteHTML($part('foot'), \Mpdf\HTMLParserMode::HTML_BODY);
        unset($rows);

        $filename = 'Descriptive_Data_'.$this->slug($form->form_name).'_'.now()->format('Ymd_His').'.pdf';

        return response((string) $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Narrow the resolved columns to the ones still ticked in the report's Columns menu.
     *
     * The screen sends `cols` as a comma-separated list of column keys. Anything unknown is
     * dropped rather than trusted, and an absent/empty list means "everything" — so an export
     * link built before this existed, or hit directly, still returns the full report.
     *
     * @param  array<string,array<string,mixed>>  $fields
     * @return array<string,array<string,mixed>>
     */
    private function visibleFields(array $fields, Request $request): array
    {
        return $this->selection($fields, $request)['fields'];
    }

    private function showsUsername(Request $request, array $fields = []): bool
    {
        return $this->selection($fields, $request)['username'];
    }

    private function showsOtCode(Request $request, array $fields = []): bool
    {
        return $this->selection($fields, $request)['ot_code'];
    }

    /**
     * Resolve `cols` into the field subset AND whether Username survives, together — the two
     * answers have to agree. Deciding them separately meant an unrecognised `cols` value fell
     * back to every field but still dropped Username, which is a shape the screen can never
     * produce.
     *
     * @param  array<string,array<string,mixed>>  $fields
     * @return array{fields: array<string,array<string,mixed>>, username: bool, ot_code: bool}
     */
    private function selection(array $fields, Request $request): array
    {
        $requested = $this->requestedColumns($request);
        if ($requested === null) {
            return ['fields' => $fields, 'username' => true, 'ot_code' => true];
        }

        // array_intersect_key keeps the DEFINITION order, not the order the browser happened
        // to send, so the export columns always read in the report's own sequence.
        $visible = array_intersect_key($fields, array_flip($requested));
        $wantsUsername = in_array('login_username', $requested, true);
        $wantsOtCode = in_array('ot_code', $requested, true);

        // Nothing recognised at all (a hand-edited or stale link): fall back to the whole
        // report rather than emit a sheet of nothing but S.No.
        if ($visible === [] && ! $wantsUsername && ! $wantsOtCode) {
            return ['fields' => $fields, 'username' => true, 'ot_code' => true];
        }

        return ['fields' => $visible, 'username' => $wantsUsername, 'ot_code' => $wantsOtCode];
    }

    /**
     * @return list<string>|null  null when the caller did not specify any columns
     */
    private function requestedColumns(Request $request): ?array
    {
        $raw = trim((string) $request->input('cols', ''));
        if ($raw === '') {
            return null;
        }

        $keys = array_filter(array_map('trim', explode(',', $raw)), fn ($k) => $k !== '');

        return $keys === [] ? null : array_values($keys);
    }

    private function resolveForm(Request $request): ?FcForm
    {
        $id = (int) $request->input('form_id', 0);

        return $id > 0 ? FcForm::find($id) : null;
    }

    /**
     * Distinct values for the select filters, read in ONE grouped query per column rather
     * than a query per row (G5). Only the columns that actually carry a select filter are
     * touched, and lookup filters read their id/name pairs from the lookup table itself.
     *
     * @param  array<string,array<string,mixed>>  $fields
     * @return array<string,array<int|string,string>>
     */
    private function filterOptions(FcForm $form, array $fields): array
    {
        // Cached: these are ~8 scoped DISTINCT reads that would otherwise repeat on every
        // full page load while returning the same handful of values. The key runs through
        // FcDescriptiveDataFieldResolver::cacheKey(), so the form builder's invalidation
        // drops this alongside the column resolution instead of leaving it stale for the TTL.
        $key = FcDescriptiveDataFieldResolver::cacheKey(
            'filters',
            (int) $form->id,
            substr(md5(implode(',', array_keys($fields))), 0, 8)
        );

        try {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Cache store unavailable — build inline.
        }

        $options = $this->buildFilterOptions($form, $fields);

        try {
            Cache::put($key, $options, now()->addMinutes(30));
        } catch (\Throwable $e) {
            // Not worth failing the page over.
        }

        return $options;
    }

    /**
     * Dropdown values for the filterable columns, scoped to the selected course.
     *
     * One query per filterable column (~6-9 for a full form), each a DISTINCT over the
     * course's own trainees. That is a loop issuing queries (G5), but bounded by the number of
     * COLUMNS, not rows — it does not grow with the roster — and the whole result is cached.
     * The joins are built once and cloned, so the per-column cost is the DISTINCT alone.
     *
     * @param  array<string,array<string,mixed>>  $fields
     * @return array<string,list<array{value: string, label: string}>>
     */
    private function buildFilterOptions(FcForm $form, array $fields): array
    {
        $service = app(FcDescriptiveDataQuery::class);
        $base = $service->scopedBase($form);

        $options = [];

        foreach ($fields as $key => $field) {
            $filter = $field['filter'] ?? null;

            // Every filter type needs options EXCEPT date_range, which renders two date
            // inputs. Listing the types that do need them meant a newly added type (service)
            // was silently skipped and its dropdown rendered empty.
            if ($filter === null || $filter === 'date_range') {
                continue;
            }

            $options[$key] = $service->distinctFilterValues($base, $field);
        }

        return $options;
    }

    /**
     * Active courses for the picker. Explicit column list (G1); no pagination needed because
     * this is a short dropdown, not a listing screen.
     */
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

        return trim((string) $slug, '_') ?: 'course';
    }
}
