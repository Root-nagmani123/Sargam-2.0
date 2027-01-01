<?php

namespace App\Imports;

use App\Models\{MDOEscotDutyMap, StudentMaster, StudentMasterCourseMap, ClassSessionMaster};
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeSheet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bulk import for MDO/Escort Exemption duty assignments.
 *
 * Shared values (course, duty type, faculty, remark) are chosen in the form and
 * passed to the constructor. Each Excel row provides: Name, OT Code, Date, Session.
 *  - OT Code  -> resolved to a student enrolled in the selected course.
 *  - Date     -> mdo_date.
 *  - Session  -> matched to class_session_master.shift_name to derive Time_from/Time_to.
 */
class MDOEscrotExemptionImport implements ToCollection, WithHeadingRow, WithEvents
{
    private int $importedCount = 0;
    private int $skippedCount = 0;
    private array $errors = [];

    /** @var array<int, array{record: \App\Models\MDOEscotDutyMap, student_id: int}> */
    private array $insertedRecords = [];

    /** OT code (upper-cased) => ['pk' => student_master_pk, 'name' => display_name], for the selected course. */
    private array $courseOtMap = [];

    /** shift_name (lower-cased) => ['from' => H:i:s, 'to' => H:i:s]. */
    private array $sessionMap = [];

    /** Set of "studentId|Y-m-d|from|to" for existing duties (fast in-memory conflict check). */
    private array $existingDutySet = [];

    public function __construct(
        private int $coursePk,
        private int $dutyTypePk,
        private ?int $facultyPk = null,
        private ?string $remark = null,
        private ?string $facultyPksCsv = null
    ) {}

    /**
     * A merged cell (e.g. one Date spanning the rows of every OT on duty that day)
     * holds its value only in the top-left cell; the other rows read as blank and
     * were rejected as "Date is missing". Copy the value into every cell of each
     * merged range before the rows are read.
     *
     * Merge ranges are only loaded when the reader is not in read-only mode, so
     * MDOEscrotExemptionController::bulkStore() turns read_only off for this import.
     */
    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $this->fillMergedCells($event->getSheet()->getDelegate());
            },
        ];
    }

    /**
     * Copy each merged range's top-left value into the other cells of the range,
     * but only into rows that hold data of their own.
     *
     * A merge's declared area is one attribute in the sheet XML and is not bounded
     * by the upload size (a Date column merged from C2 to the last row of the sheet
     * covers a million cells in a 6 KB file), and nothing stops a file declaring
     * thousands of ranges over the same cells. So:
     *  - each range visits only the rows inside it that hold a value in the file
     *    (found by binary search in the sorted data rows), and only the columns up
     *    to the last one holding a value;
     *  - each cell is written at most once. A range that reaches a cell another
     *    range has already copied into is left as it is;
     *  - one counter covers every cell visited, across all ranges, including the
     *    walk of a range that is then left as it is. Merges that do not overlap
     *    visit each (data row, column) cell at most once, so they never visit more
     *    than (data rows x last data column) cells. The counter allows twice that
     *    and, past it, the file is refused as a whole with a message to unmerge the
     *    cells, before any row is read or saved.
     * Total work is therefore at most 2 x (data rows x last data column) cell
     * visits, plus a binary search per merge range.
     *
     * Rows of a merge that hold nothing else stay blank, as they were before merged
     * cells were copied, so collection() still skips them as empty rows instead of
     * reporting "OT Code is required" for rows the user never filled.
     *
     * @throws \RuntimeException when the merged ranges overlap past the budget above.
     */
    private function fillMergedCells(Worksheet $sheet): void
    {
        $mergeRanges = $sheet->getMergeCells();
        if (empty($mergeRanges)) {
            return;
        }

        // Rows holding at least one non-blank value, read before anything is copied.
        $rowsWithData = [];
        $lastDataColumn = 0;
        $cells = $sheet->getCellCollection();
        foreach ($cells->getCoordinates() as $coordinate) {
            $cell = $cells->get($coordinate);
            $value = $cell ? $cell->getValue() : null;
            if ($value === null || trim((string) $value) === '') {
                continue;
            }
            [$column, $row] = Coordinate::indexesFromString($coordinate);
            $rowsWithData[$row] = true;
            $lastDataColumn = max($lastDataColumn, $column);
        }
        if (empty($rowsWithData)) {
            return;
        }
        $dataRows = array_keys($rowsWithData);
        sort($dataRows);
        $dataRowCount = count($dataRows);

        /** @var array<int, array<int, true>> row => [column => true] for cells already copied. */
        $covered = [];
        $visitBudget = 2 * $dataRowCount * $lastDataColumn;
        $visited = 0;

        foreach ($mergeRanges as $range) {
            [[$firstColumn, $firstRow], [$lastColumn, $lastRow]] = Coordinate::rangeBoundaries($range);
            $firstColumn = (int) $firstColumn;
            $firstRow = (int) $firstRow;
            $lastColumn = min((int) $lastColumn, $lastDataColumn);
            $lastRow = (int) $lastRow;
            if ($firstColumn > $lastColumn) {
                continue;
            }

            // First data row at or after $firstRow (binary search).
            $low = 0;
            $high = $dataRowCount;
            while ($low < $high) {
                $mid = intdiv($low + $high, 2);
                if ($dataRows[$mid] < $firstRow) {
                    $low = $mid + 1;
                } else {
                    $high = $mid;
                }
            }

            // Collect the range's cells in data rows; give up on the range at the
            // first cell another range has already copied into. Every cell looked
            // at counts against the budget, whether or not the range is then kept.
            $targets = [];
            for ($i = $low; $i < $dataRowCount && $dataRows[$i] <= $lastRow; $i++) {
                $row = $dataRows[$i];
                for ($column = $firstColumn; $column <= $lastColumn; $column++) {
                    if (++$visited > $visitBudget) {
                        throw new \RuntimeException(
                            'Merged cells in the sheet overlap each other. Unmerge the cells and upload the file again.'
                        );
                    }
                    if (isset($covered[$row][$column])) {
                        continue 3;
                    }
                    $targets[] = [$row, $column];
                }
            }

            $topLeft = Coordinate::stringFromColumnIndex($firstColumn) . $firstRow;
            $value = $sheet->getCell($topLeft)->getValue();

            foreach ($targets as [$row, $column]) {
                $covered[$row][$column] = true;
                if ($row === $firstRow && $column === $firstColumn) {
                    continue;
                }
                $sheet->getCell(Coordinate::stringFromColumnIndex($column) . $row)->setValue($value);
            }
        }
    }

    /**
     * Most merged ranges an upload may declare. With read-only mode off,
     * PhpSpreadsheet stores every <mergeCell> while it loads the file, before
     * any event of ours runs, and a 2.7 MB .xlsx can declare a million of them.
     * A filled template needs at most a few per data row, far below this.
     */
    public const MAX_MERGED_RANGES = 50000;

    /**
     * Refuse an .xlsx that declares more than MAX_MERGED_RANGES merged ranges,
     * before it is loaded. Call this before turning read-only mode off.
     *
     * The worksheets are found the way PhpSpreadsheet finds them (package and
     * workbook relationships) and streamed with XMLReader, so no cells are
     * built and the scan stops as soon as the limit is passed. A file that is
     * not a zip package (.xls, .csv) is left to the reader as before.
     *
     * @throws \RuntimeException
     */
    public static function assertMergedRangesWithinLimit(string $path): void
    {
        if (self::countMergedRanges($path, self::MAX_MERGED_RANGES) > self::MAX_MERGED_RANGES) {
            throw new \RuntimeException(
                'The sheet has too many merged cells (more than ' . number_format(self::MAX_MERGED_RANGES)
                . '). Unmerge the cells and upload the file again.'
            );
        }
    }

    /**
     * Count <mergeCell> elements across the workbook's worksheets, stopping once
     * the count passes $stopAfter. Returns 0 for a file that is not an .xlsx package.
     */
    public static function countMergedRanges(string $path, int $stopAfter): int
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return 0;
        }
        $parts = self::worksheetParts($zip);
        $zip->close();

        $count = 0;
        foreach ($parts as $part) {
            $reader = new \XMLReader;
            if (!@$reader->open('zip://' . $path . '#' . $part, null, LIBXML_NONET)) {
                continue;
            }
            while (@$reader->read()) {
                if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'mergeCell') {
                    if (++$count > $stopAfter) {
                        $reader->close();

                        return $count;
                    }
                }
            }
            $reader->close();
        }

        return $count;
    }

    /**
     * Zip paths of the worksheets, resolved from _rels/.rels (officeDocument)
     * and the workbook's own relationships (worksheet), as the Xlsx reader does.
     *
     * @return string[]
     */
    private static function worksheetParts(\ZipArchive $zip): array
    {
        $workbook = null;
        foreach (self::relationships($zip, '_rels/.rels', '') as [$type, $target]) {
            if (str_ends_with($type, '/officeDocument')) {
                $workbook = $target;
                break;
            }
        }
        if ($workbook === null) {
            return [];
        }

        $directory = dirname($workbook) === '.' ? '' : dirname($workbook) . '/';
        $relsPath = $directory . '_rels/' . basename($workbook) . '.rels';

        $parts = [];
        foreach (self::relationships($zip, $relsPath, $directory) as [$type, $target]) {
            if (str_ends_with($type, '/worksheet')) {
                $parts[] = $target;
            }
        }

        return $parts;
    }

    /**
     * Relationships of one .rels part as [type, zip path of the target].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private static function relationships(\ZipArchive $zip, string $relsPath, string $baseDirectory): array
    {
        $xml = $zip->getFromName($relsPath);
        if ($xml === false) {
            return [];
        }
        $document = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        if ($document === false) {
            return [];
        }

        $relationships = [];
        foreach ($document->children() as $relationship) {
            $type = (string) $relationship['Type'];
            $target = (string) $relationship['Target'];
            if ($target === '' || (string) $relationship['TargetMode'] === 'External') {
                continue;
            }
            $target = str_starts_with($target, '/') ? ltrim($target, '/') : $baseDirectory . $target;
            $relationships[] = [$type, self::normalizeZipPath($target)];
        }

        return $relationships;
    }

    /** Resolve "." and ".." segments of a zip path ("xl/../xl/sheet.xml" -> "xl/sheet.xml"). */
    private static function normalizeZipPath(string $path): string
    {
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    public function collection(Collection $rows)
    {
        $this->preloadCourseStudents();
        $this->preloadSessions();
        $this->preloadExistingDuties();

        foreach ($rows as $index => $row) {
            // +2 accounts for the heading row + 1-based indexing, matching the user's sheet.
            $rowNumber = $index + 2;

            try {
                $name    = $this->cleanString($row['name'] ?? null);
                $otCode  = $this->cleanString($row['ot_code'] ?? $row['otcode'] ?? null);
                $dateRaw = $row['date'] ?? null;
                $session = $this->cleanString($row['session'] ?? null);

                // Skip fully empty rows silently (trailing blanks in spreadsheets).
                if (empty($name) && empty($otCode) && empty($dateRaw) && empty($session)) {
                    continue;
                }

                if (empty($otCode)) {
                    $this->fail($rowNumber, 'OT Code is required.');
                    continue;
                }

                $entry = $this->courseOtMap[strtoupper($otCode)] ?? null;
                if (!$entry) {
                    $this->fail($rowNumber, "OT Code '{$otCode}' is not enrolled in the selected course.");
                    continue;
                }
                $studentId = $entry['pk'];

                // Name must be present and match the OT Code's enrolled student.
                if (empty($name)) {
                    $this->fail($rowNumber, "Name is required for OT Code '{$otCode}'.");
                    continue;
                }
                if (!$this->namesMatch($name, $entry['name'])) {
                    $this->fail($rowNumber, "Name '{$name}' does not match OT Code '{$otCode}' (expected '{$entry['name']}').");
                    continue;
                }

                $mdoDate = $this->parseDate($dateRaw);
                // Same 2000–2099 window as the Add / Edit forms (no year-0025 rows).
                if ($mdoDate && ((int) substr($mdoDate, 0, 4) < 2000 || (int) substr($mdoDate, 0, 4) > 2099)) {
                    $mdoDate = null;
                }
                if (!$mdoDate) {
                    $this->fail($rowNumber, 'Date is missing or invalid (use DD-MM-YYYY).');
                    continue;
                }

                $times = $this->resolveSession($session);
                if (!$times) {
                    $this->fail($rowNumber, "Session '{$session}' could not be matched to a class session.");
                    continue;
                }

                // Skip only if this student already has a duty for the SAME course + date + time slot
                // (mirrors single-add exclusion). Different event times on the same day are allowed.
                // Checked against an in-memory set (preloaded once) instead of a per-row query, so
                // large files import quickly and don't hang the request.
                $conflictKey = $studentId . '|' . $mdoDate . '|' . $times['from'] . '|' . $times['to'];
                if (isset($this->existingDutySet[$conflictKey])) {
                    $this->fail($rowNumber, "OT Code '{$otCode}' already has a duty assigned on {$mdoDate} from {$times['from']} to {$times['to']}.");
                    continue;
                }

                $record = MDOEscotDutyMap::create([
                    'course_master_pk'         => $this->coursePk,
                    'mdo_duty_type_master_pk'  => $this->dutyTypePk,
                    'mdo_date'                 => $mdoDate,
                    'Time_from'                => $times['from'],
                    'Time_to'                  => $times['to'],
                    'Remark'                   => $this->remark,
                    'selected_student_list'    => $studentId,
                    'faculty_master_pk'        => $this->facultyPk,
                    'faculty_master_pks'       => $this->facultyPksCsv,
                ]);

                // Track within this run too, so duplicate rows in the same file are skipped.
                $this->existingDutySet[$conflictKey] = true;

                $this->insertedRecords[] = ['record' => $record, 'student_id' => (int) $studentId];
                $this->importedCount++;
            } catch (\Throwable $e) {
                $this->fail($rowNumber, $e->getMessage());
                Log::error("MDO bulk import row {$rowNumber} failed: " . $e->getMessage());
            }
        }
    }

    private function preloadCourseStudents(): void
    {
        $studentIds = StudentMasterCourseMap::where('course_master_pk', $this->coursePk)
            ->where('active_inactive', 1)
            ->pluck('student_master_pk')
            ->all();

        if (empty($studentIds)) {
            return;
        }

        StudentMaster::whereIn('pk', $studentIds)
            ->whereNotNull('generated_OT_code')
            ->get(['pk', 'display_name', 'generated_OT_code'])
            ->each(function ($student) {
                $code = strtoupper(trim((string) $student->generated_OT_code));
                if ($code !== '') {
                    $this->courseOtMap[$code] = [
                        'pk'   => $student->pk,
                        'name' => (string) $student->display_name,
                    ];
                }
            });
    }

    /**
     * Load all existing duties for this course once into an in-memory set so the
     * per-row conflict check is an array lookup instead of a database query.
     */
    private function preloadExistingDuties(): void
    {
        MDOEscotDutyMap::where('course_master_pk', $this->coursePk)
            ->get(['selected_student_list', 'mdo_date', 'Time_from', 'Time_to'])
            ->each(function ($duty) {
                $date = $duty->mdo_date ? date('Y-m-d', strtotime((string) $duty->mdo_date)) : '';
                $key = $duty->selected_student_list . '|' . $date . '|' . $duty->Time_from . '|' . $duty->Time_to;
                $this->existingDutySet[$key] = true;
            });
    }

    private function preloadSessions(): void
    {
        ClassSessionMaster::where('active_inactive', 1)
            ->get(['shift_name', 'shift_time', 'start_time', 'end_time'])
            ->each(function ($session) {
                // Prefer the human-facing shift_time label (e.g. "09:00 to 10:25") so the
                // imported times match what the user sees when picking a session. The
                // start_time/end_time columns can drift out of sync with that label.
                $times = $this->parseRange($session->shift_time);

                if (!$times && $session->start_time && $session->end_time) {
                    $times = [
                        'from' => date('H:i:s', strtotime($session->start_time)),
                        'to'   => date('H:i:s', strtotime($session->end_time)),
                    ];
                }

                if (!$times) {
                    return;
                }

                foreach ([$session->shift_name, $session->shift_time] as $key) {
                    $key = strtolower(trim((string) $key));
                    if ($key !== '') {
                        $this->sessionMap[$key] = $times;
                    }
                }
            });
    }

    /**
     * Parse a "HH:MM to HH:MM" / "HH:MM - HH:MM" style range into Time_from/Time_to.
     */
    private function parseRange(?string $value): ?array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach ([' to ', ' - ', '-', ' to', 'to '] as $sep) {
            if (strpos($value, $sep) !== false) {
                $parts = array_map('trim', explode($sep, $value, 2));
                if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                    $from = strtotime($parts[0]);
                    $to   = strtotime($parts[1]);
                    if ($from !== false && $to !== false && $to > $from) {
                        return ['from' => date('H:i:s', $from), 'to' => date('H:i:s', $to)];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Resolve the "Session" cell to Time_from/Time_to.
     * Matches a class_session_master shift name/time, or a direct "HH:MM - HH:MM" range.
     */
    private function resolveSession(?string $session): ?array
    {
        if (empty($session)) {
            return null;
        }

        $session = trim($session);
        $key = strtolower($session);
        if (isset($this->sessionMap[$key])) {
            return $this->sessionMap[$key];
        }

        // Combined "Session 1 (06:00 to 14:00)" form produced by the template dropdown:
        // the time inside the parenthesis is authoritative, so parse it first. The
        // label (e.g. "Session 1") is just a friendly name and may not correspond to a
        // class_session_master row, so only fall back to a name lookup if no time is given.
        if (preg_match('/^(.*?)\s*\((.+)\)\s*$/', $session, $m)) {
            if ($range = $this->parseRange($m[2])) {
                return $range;
            }
            $namePart = strtolower(trim($m[1]));
            if ($namePart !== '' && isset($this->sessionMap[$namePart])) {
                return $this->sessionMap[$namePart];
            }
        }

        // Fallback: explicit time range like "10:00 to 11:00", "10:00-11:00", "10:00 AM - 11:00 AM".
        return $this->parseRange($session);
    }

    /**
     * Parse the Date cell into Y-m-d, or null when it cannot be read unambiguously.
     *
     * Day-first only (the template is DD-MM-YYYY). There is deliberately no
     * strtotime() fallback: it reads "05/12/26" month-first (12 May), "07-12-26"
     * as 2007-12-26, "11.12.26" as today at 11:12, and rolls "31-11-2026" over
     * to 1 Dec — each of those saved a duty on the wrong day without any error.
     * A date we cannot read is reported as a row error instead.
     */
    private function parseDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // A real Excel date cell arrives as a serial number.
        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d+(\.\d+)?$/', trim($value)))) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        // Strip ordinary and invisible spaces (NBSP, zero-width, BOM) and normalise
        // the en/em dash and minus sign that Word / WhatsApp substitute for "-".
        $value = preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', (string) $value);
        $value = preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $value);
        // A trailing time ("15-12-2026 00:00", "15/12/2026 10:00:00") is not part of the date.
        $value = preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?(\s*[ap]\.?m\.?)?$/i', '', $value);

        // DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY, and the same with a two-digit year
        // (read as 20YY). Spaces around the separator are tolerated.
        if (preg_match('/^(\d{1,2})\s*([-\/.])\s*(\d{1,2})\s*\2\s*(\d{2}|\d{4})$/', $value, $m)) {
            $day   = (int) $m[1];
            $month = (int) $m[3];
            $year  = strlen($m[4]) === 2 ? 2000 + (int) $m[4] : (int) $m[4];

            return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        // ISO YYYY-MM-DD.
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3])
                : null;
        }

        // Month written as a word: "15-Dec-2026", "15 Dec 26", "15 December 2026", "Dec 15, 2026".
        // Two-digit-year formats first: "Y" also accepts "26" and would give year 0026,
        // while "y" rejects a four-digit year as trailing data.
        $formats = ['j-M-y', 'j M y', 'j-F-y', 'j F y', 'j-M-Y', 'j M Y', 'j-F-Y', 'j F Y', 'M j, Y', 'F j, Y', 'M j Y', 'F j Y'];
        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $value);
            $problems = \DateTime::getLastErrors();
            if ($date && ($problems === false || ($problems['warning_count'] === 0 && $problems['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * Compare the sheet's Name against the OT code's student name.
     * Case-insensitive and whitespace-tolerant; both must be non-empty.
     */
    private function namesMatch(string $provided, string $expected): bool
    {
        $a = $this->normalizeName($provided);
        $b = $this->normalizeName($expected);

        return $a !== '' && $a === $b;
    }

    private function normalizeName(string $value): string
    {
        return preg_replace('/\s+/', ' ', strtolower(trim($value)));
    }

    private function cleanString($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function fail(int $rowNumber, string $message): void
    {
        $this->errors[] = "Row {$rowNumber}: {$message}";
        $this->skippedCount++;
    }

    public function getInsertedRecords(): array { return $this->insertedRecords; }
    public function getImportedCount(): int { return $this->importedCount; }
    public function getSkippedCount(): int { return $this->skippedCount; }
    public function getErrors(): array { return $this->errors; }
}
