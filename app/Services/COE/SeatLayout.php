<?php

namespace App\Services\COE;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * The desks of one examination room, as the seat map, the print sheet and the seat
 * labels draw them.
 *
 * A room either has its own layout, uploaded on Room Master as an Excel sheet and kept
 * in coe_venue_seat_layouts.layout_grid, or is drawn with the fixed hall: three blocks
 * of 4 | 13 | 6 desks a row (public/js/coe-seat-map.js draws the same one), as many
 * rows as the capacity needs, labelled block-row+desk ("B-A05").
 *
 * ── A room's own layout (the grid) ──
 * Stored as {"at": upload time, "rows": [...]}: "at" decides which seating plans use it
 * (a room added to a plan at or after the upload; plans made before keep the fixed hall,
 * see gridOf()). The rows: a list of strings, top line = the back of the hall (entrance side), bottom line = the
 * front row by the podium / speaker, as the screen draws it; "D" = a desk, "." = no desk.
 * Rows are lettered from the front: A, B, C … A column empty in every line is an aisle
 * and splits the blocks (Left / Centre / Right). Within a row the desks are numbered
 * across the whole row from the right, as the LBSNAA hall plans are (Vivekanand Hall:
 * A01 … A15, F01 … F29), and labelled row+number: "F29". Seat numbers (what seat
 * allocations store, 1..capacity) run the same way: front row first, right to left, so
 * seat 1 = A01.
 *
 * ── The Excel ──
 * First sheet, drawn as the hall is seen in the plan (entrance on top, speaker at the
 * bottom). A desk is "D" or its label ("A01"); "L" / "A01 L" = laptop desk, "S" /
 * "A01 S" = scriber desk; an empty cell = no desk. Words are notes and are skipped, except
 * that ENTRANCE and SPEAKER / PODIUM say at which end of the hall each is drawn (above or
 * below the desks; stored as "entrance" / "podium" = top | bottom, see marksOf()); anything else is refused with its cell. Labels typed in the sheet
 * are only for reading it: the labels used are worked out as above.
 */
final class SeatLayout
{
    /** The fixed hall's blocks; coe-seat-map.js uses the same. */
    public const FIXED_BLOCKS = ['A' => 4, 'B' => 13, 'C' => 6];

    private const FIXED_NAMES = ['A' => 'BLOCK A', 'B' => 'BLOCK B (CENTRE)', 'C' => 'BLOCK C'];

    /** Largest sheet read: a 60 × 60 hall is far past any room LBSNAA has. */
    public const MAX_ROWS = 60;

    public const MAX_COLS = 60;

    /** A desk cell: D, L, S, or a label (letters + digits) with an optional L / S mark. */
    private const DESK = '/^(?:(D|L|S)|([A-Z]{1,2}\d{1,3})(?:\s*-?\s*([LS]))?)$/';

    /** A note: a word of three letters or more (ENTRANCE, SPEAKER, a title line). */
    private const NOTE = '/^[A-Z][A-Z .,()\/&\'-]{2,}$|\s/';

    /**
     * Vivekanand Hall (101st FC plan, 2026): desks per row in the Left | Centre | Right
     * blocks, front row A first; 188 desks. The template draws it.
     */
    private const TEMPLATE_HALL = [
        'A' => [4, 7, 4], 'B' => [6, 7, 6], 'C' => [8, 7, 8], 'D' => [10, 7, 10],
        'E' => [10, 7, 10], 'F' => [11, 7, 11], 'G' => [9, 7, 9], 'H' => [8, 7, 8],
    ];

    /** Where the entrance and the podium are drawn when the sheet does not say. */
    private const DEFAULT_MARKS = ['entrance' => 'top', 'podium' => 'bottom'];

    /** The notes that place them: the cell starts with the word (a title may mention either). */
    private const MARK_WORDS = ['entrance' => '/^\W*(ENTRANCE|ENTRY)\b/', 'podium' => '/^\W*(SPEAKER|PODIUM|DAIS|STAGE)\b/'];

    /** @var array<int, array{rows: ?array, at: ?string}> venue_id => stored layout, for one request */
    private static array $grids = [];

    /**
     * The layout to draw: {rows: [front first letters], blocks: [{letter, label, cols,
     * seats: {row letter: [{number, label, row, col} | null, …]}}], custom, entrance, podium} — the shape
     * CoeSeatMap.layout() returns. A desk's `row` + `col` is what the map writes on it.
     *
     * entrance / podium = 'top' | 'bottom', the end of the drawing each is at: $marks (the
     * room's marksOf()) for a room's own layout, always top / bottom for the fixed hall.
     *
     * @param  list<string>|null  $grid
     */
    public static function build(int $capacity, ?array $grid = null, array $marks = []): array
    {
        return $grid
            ? self::fromGrid($grid) + self::cleanMarks($marks)
            : self::fixed($capacity) + self::DEFAULT_MARKS;
    }

    /**
     * Where a room's Excel draws the entrance and the podium. A layout uploaded before
     * 2026-12-28 has no marks stored: they are read from its Excel, once (cached by file,
     * whose name changes with every upload).
     *
     * @return array{entrance:string, podium:string}
     */
    public static function marksOf(int $venueId): array
    {
        if (isset(self::$marks[$venueId])) {
            return self::$marks[$venueId];
        }
        $row = DB::table('coe_venue_seat_layouts')->where('venue_id', $venueId)->first(['layout_grid', 'layout_file']);
        $stored = json_decode((string) $row?->layout_grid, true);
        $marks = is_array($stored) ? $stored : [];

        if ($marks && ! isset($marks['podium']) && $row->layout_file) {
            $key = 'coe:seat_layout_marks:' . $row->layout_file;
            $marks = Cache::get($key);
            if (! is_array($marks)) {
                $marks = [];
                try {
                    if (Storage::disk('local')->exists($row->layout_file)) {
                        $marks = self::readExcel(Storage::disk('local')->path($row->layout_file))['marks'];
                        Cache::put($key, $marks, now()->addDays(30));
                    }
                } catch (\Throwable $e) {
                    report($e);   // the hall is still drawn, with the default ends
                }
            }
        }

        return self::$marks[$venueId] = self::cleanMarks($marks);
    }

    /** @var array<int, array{entrance:string, podium:string}> venue_id => marks, for one request */
    private static array $marks = [];

    private static function cleanMarks(array $marks): array
    {
        $clean = self::DEFAULT_MARKS;
        foreach ($clean as $what => $default) {
            if (in_array($marks[$what] ?? null, ['top', 'bottom'], true)) {
                $clean[$what] = $marks[$what];
            }
        }

        return $clean;
    }

    /** Seat number => label of a layout. @return array<int, string> */
    public static function labels(array $layout): array
    {
        return array_map(fn ($d) => $d['label'], self::desks($layout));
    }

    /**
     * Seat number => {label, desk, block} of a layout: label as shown, desk = the part
     * written on the desk ("A05"), block = its block's name ("Block B (Centre)", "Left").
     *
     * @return array<int, array{label:string, desk:string, block:string}>
     */
    public static function desks(array $layout): array
    {
        $desks = [];
        foreach ($layout['blocks'] as $block) {
            $name = ucwords(strtolower($block['label']), ' (');
            foreach ($block['seats'] as $row) {
                foreach ($row as $seat) {
                    if ($seat) {
                        $desks[$seat['number']] = ['label' => $seat['label'],
                            'desk' => $seat['row'] . str_pad((string) $seat['col'], 2, '0', STR_PAD_LEFT), 'block' => $name];
                    }
                }
            }
        }
        ksort($desks);

        return $desks;
    }

    /** The label of one desk: from the room's grid when it has one, else the fixed hall. */
    public static function label(int $number, ?array $grid = null): string
    {
        return self::describe($number, $grid)['label'];
    }

    /** {label, desk, block} of one desk (see desks()). @return array{label:string, desk:string, block:string} */
    public static function describe(int $number, ?array $grid = null): array
    {
        if ($grid) {
            return self::desks(self::fromGrid($grid))[$number] ?? ['label' => (string) $number, 'desk' => (string) $number, 'block' => ''];
        }
        $label = self::fixedLabel($number);
        [$block, $desk] = array_pad(explode('-', $label, 2), 2, null);

        return $desk === null
            ? ['label' => $label, 'desk' => $label, 'block' => '']
            : ['label' => $label, 'desk' => $desk, 'block' => ucwords(strtolower(self::FIXED_NAMES[$block] ?? 'Block ' . $block), ' (')];
    }

    /**
     * The grid of a room (venue_id), or null when it is drawn with the fixed hall. Cached
     * per request. $since = when the room joined a seating plan: a layout uploaded after
     * that is not the plan's (the plan keeps the fixed hall it was made on). Without
     * $since (Laptop & Scriber Seats, a room joining a plan now) the current layout.
     */
    public static function gridOf(int $venueId, ?string $since = null): ?array
    {
        if (! array_key_exists($venueId, self::$grids)) {
            $stored = DB::table('coe_venue_seat_layouts')->where('venue_id', $venueId)->value('layout_grid');
            self::$grids[$venueId] = ['rows' => self::decode($stored), 'at' => self::uploadedAt($stored)];
        }
        ['rows' => $rows, 'at' => $at] = self::$grids[$venueId];

        if ($rows && $since !== null && $at !== null && strtotime($since) < strtotime($at)) {
            return null;
        }

        return $rows;
    }

    /** What layout_grid stores for $rows (and readExcel()'s marks) uploaded now. */
    public static function encode(array $rows, array $marks = []): string
    {
        return json_encode(['at' => now()->format('Y-m-d H:i:s'), 'rows' => array_values($rows)] + self::cleanMarks($marks));
    }

    /** When the stored layout was uploaded (null for none, or one stored without a time). */
    public static function uploadedAt($stored): ?string
    {
        $data = is_string($stored) ? json_decode($stored, true) : $stored;

        return is_array($data) && isset($data['at']) && is_string($data['at']) ? $data['at'] : null;
    }

    /** @var array<string, ?string> "plan:venue" => when the room joined the seating plan */
    private static array $joined = [];

    /**
     * The hall a seating plan's room is drawn and labelled with: the room's own layout when
     * the room joined the plan (coe_seat_plan_venues.created_date) at or after the upload;
     * a plan made before keeps the fixed hall it was made on (decided 2026-12-24: old plans
     * stay as they are, new ones follow the layout).
     */
    public static function forPlan(int $planPk, int $venueId): ?array
    {
        $key = $planPk . ':' . $venueId;
        if (! array_key_exists($key, self::$joined)) {
            $created = DB::table('coe_seat_plan_venues')->where('seat_plan_pk', $planPk)->where('venue_id', $venueId)->min('created_date');
            self::$joined[$key] = $created === null ? null : (string) $created;
        }

        return self::gridOf($venueId, self::$joined[$key] ?? now()->format('Y-m-d H:i:s'));
    }

    /** Forget the cached grids and plan dates (after a save). */
    public static function forget(): void
    {
        self::$grids = [];
        self::$joined = [];
        self::$marks = [];
    }

    /** layout_grid as stored (JSON {at, rows}, or a bare list) → a grid, or null. @return list<string>|null */
    public static function decode($stored): ?array
    {
        $grid = is_string($stored) ? json_decode($stored, true) : $stored;
        if (is_array($grid) && isset($grid['rows'])) {
            $grid = $grid['rows'];
        }
        if (! is_array($grid)) {
            return null;
        }
        $grid = array_values(array_filter($grid, 'is_string'));

        return $grid !== [] && str_contains(implode('', $grid), 'D') ? $grid : null;
    }

    /** Number of desks in a grid. */
    public static function deskCount(array $grid): int
    {
        return substr_count(implode('', $grid), 'D');
    }

    /**
     * Read an uploaded Excel: the grid (desks only), the seat numbers of its laptop and
     * scriber desks, and which end of the hall the entrance and the podium are at. Refuses (ValidationException on $field) a sheet that is empty, too big,
     * or holds a cell that is neither a desk nor a note.
     *
     * @return array{grid: list<string>, laptop: list<int>, scriber: list<int>, marks: array{entrance:string, podium:string}}
     */
    public static function readExcel(string $path, string $field = 'layout_file'): array
    {
        try {
            $sheet = IOFactory::load($path)->getSheet(0);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([$field => 'The seating layout file could not be read. Upload the Excel template filled in.']);
        }

        $lastRow = min($sheet->getHighestDataRow(), self::MAX_ROWS * 3);
        $lastCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), self::MAX_COLS * 3);

        $cells = [];
        $bad = [];
        $words = [];   // entrance | podium => sheet row
        for ($r = 1; $r <= $lastRow; $r++) {
            for ($c = 1; $c <= $lastCol; $c++) {
                $value = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue()));
                if ($value === '') {
                    continue;
                }
                foreach (self::MARK_WORDS as $what => $pattern) {
                    if (! isset($words[$what]) && preg_match($pattern, $value)) {
                        $words[$what] = $r;

                        continue 2;
                    }
                }
                if (preg_match(self::DESK, $value, $m)) {
                    $mark = ($m[1] ?? '') !== '' ? $m[1] : (($m[3] ?? '') !== '' ? $m[3] : 'D');
                    $cells[$r][$c] = $mark;
                } elseif (! preg_match(self::NOTE, $value)) {
                    $bad[] = Coordinate::stringFromColumnIndex($c) . $r;
                }
            }
        }

        if ($bad) {
            throw ValidationException::withMessages([$field => 'A cell must be a desk (D or its label like A01), L (laptop desk), S (scriber desk) or left empty; found something else in '
                . implode(', ', array_slice($bad, 0, 8)) . (count($bad) > 8 ? ' and ' . (count($bad) - 8) . ' more' : '') . '.']);
        }
        if ($cells === []) {
            throw ValidationException::withMessages([$field => 'The seating layout has no desks. Mark each desk with D (or its label) in the Excel.']);
        }

        // Trim to the desks' bounding box.
        $rows = array_keys($cells);
        $cols = array_merge(...array_map('array_keys', array_values($cells)));
        [$top, $bottom, $left, $right] = [min($rows), max($rows), min($cols), max($cols)];
        if ($bottom - $top + 1 > self::MAX_ROWS * 2 || $right - $left + 1 > self::MAX_COLS) {
            throw ValidationException::withMessages([$field => 'The seating layout can be at most ' . self::MAX_ROWS . ' rows of desks by ' . self::MAX_COLS . ' columns.']);
        }

        // Above the desks = top, below = bottom; beside them says nothing (the default end).
        $ends = array_map(fn ($r) => $r < $top ? 'top' : ($r > $bottom ? 'bottom' : null), $words);

        // Lines with a desk, top to bottom (blank spacer lines between rows are dropped).
        $grid = [];
        $marks = [];   // grid line => [column => L|S]
        for ($r = $top; $r <= $bottom; $r++) {
            if (empty($cells[$r])) {
                continue;
            }
            $line = '';
            for ($c = $left; $c <= $right; $c++) {
                $value = $cells[$r][$c] ?? null;
                $line .= $value === null ? '.' : 'D';
                if ($value === 'L' || $value === 'S') {
                    $marks[count($grid)][$c - $left] = $value;
                }
            }
            $grid[] = $line;
        }
        if (count($grid) > self::MAX_ROWS) {
            throw ValidationException::withMessages([$field => 'The seating layout can be at most ' . self::MAX_ROWS . ' rows of desks.']);
        }

        $laptop = [];
        $scriber = [];
        foreach (self::positions($grid) as $number => [$line, $col]) {
            $mark = $marks[$line][$col] ?? null;
            if ($mark === 'L') {
                $laptop[] = $number;
            } elseif ($mark === 'S') {
                $scriber[] = $number;
            }
        }

        return ['grid' => $grid, 'laptop' => $laptop, 'scriber' => $scriber, 'marks' => self::cleanMarks($ends)];
    }

    /**
     * The template Excel: Vivekanand Hall drawn as its plan is (entrance on top, speaker at
     * the bottom, each desk carrying its label), and a sheet of instructions.
     */
    public static function template(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Layout');

        $widths = array_map(fn ($w) => max(array_column(self::TEMPLATE_HALL, $w)), [0, 1, 2]);   // 11 | 7 | 11
        $first = 2;                                     // column B: a margin on the left
        $starts = [$first, $first + $widths[0] + 1, $first + $widths[0] + $widths[1] + 2];
        $last = $starts[2] + $widths[2] - 1;
        $lastCol = Coordinate::stringFromColumnIndex($last);

        $sheet->setCellValue('B1', 'VIVEKANAND HALL - SEATING PLAN FOR EXAMINATION (SAMPLE)');
        $sheet->mergeCells("B1:{$lastCol}1");
        $sheet->setCellValue('B2', 'ENTRANCE');
        $sheet->mergeCells("B2:{$lastCol}2");

        // Back row (H) on top; a blank spacer line between rows, as in the hall plan.
        $letters = array_reverse(array_keys(self::TEMPLATE_HALL));
        $r = 4;
        foreach ($letters as $letter) {
            [$left, $centre, $right] = self::TEMPLATE_HALL[$letter];
            $rowTotal = $left + $centre + $right;
            // Columns of this row's desks, left to right: Left block hugs its aisle, Right block too.
            $columns = array_merge(
                range($starts[1] - 1 - $left, $starts[1] - 2),
                range($starts[1] + intdiv($widths[1] - $centre, 2), $starts[1] + intdiv($widths[1] - $centre, 2) + $centre - 1),
                range($starts[2], $starts[2] + $right - 1)
            );
            foreach ($columns as $i => $col) {
                // Numbered across the whole row from the right: the leftmost desk is the highest.
                $cell = Coordinate::stringFromColumnIndex($col) . $r;
                $sheet->setCellValue($cell, $letter . str_pad((string) ($rowTotal - $i), 2, '0', STR_PAD_LEFT));
                $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
                $sheet->getStyle($cell)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            }
            $r += 2;
        }
        $speakerRow = $r;
        $centreFrom = Coordinate::stringFromColumnIndex($starts[1]);
        $centreTo = Coordinate::stringFromColumnIndex($starts[1] + $widths[1] - 1);
        $sheet->setCellValue("{$centreFrom}{$speakerRow}", 'SPEAKER');
        $sheet->mergeCells("{$centreFrom}{$speakerRow}:{$centreTo}{$speakerRow}");
        $sheet->getStyle("{$centreFrom}{$speakerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('A6A6A6');

        foreach (range(1, $last + 1) as $c) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(5.5);
        }
        $sheet->getStyle("A1:{$lastCol}{$speakerRow}")->getAlignment()->setHorizontal('center')->setVertical('center');
        $sheet->getStyle("A1:{$lastCol}{$speakerRow}")->getFont()->setSize(9);
        $sheet->getStyle('B1:B2')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("{$centreFrom}{$speakerRow}")->getFont()->setBold(true);
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);

        $help = $book->createSheet()->setTitle('Instructions');
        $lines = [
            'How to fill the seating layout (only the first sheet, "Layout", is read)',
            '',
            'The sample is Vivekanand Hall (188 desks). Draw your hall the same way, or change the sample:',
            '- The bottom row of desks is row A. Write ENTRANCE and SPEAKER above or below the desks, where they are in',
            '  the hall: the seating plan shows them at that end (left out: entrance on top, speaker at the bottom).',
            '- One cell = one desk: write its label (A01, F29 …) or just D. Leave a cell empty where there is no desk.',
            '- An empty column between desks is an aisle and splits the blocks (Left / Centre / Right).',
            '- Blank lines between rows are fine. Other words (a title) are notes and are skipped.',
            '- Laptop desk: write L, or the label with L (A01 L). Scriber desk: S, or the label with S (A01 S).',
            '',
            'Checked on upload:',
            '- The number of desks must equal the room\'s Total Capacity.',
            '- Laptop desks may not be more than the Laptop Count, scriber desks not more than the Scriber Count.',
            '- If the sheet marks no L or S, the laptop / scriber desks set on Laptop & Scriber Seats are kept.',
            '',
            'Labels: rows are lettered from the front (A, B, C …) and the desks of a row are numbered across the',
            'whole row from the right, as in the hall plan (A01 … A15). Labels typed in the sheet are not read;',
            'Sargam works them out this way, so a sheet drawn like the sample gets the same labels.',
            'At most ' . self::MAX_ROWS . ' rows of desks by ' . self::MAX_COLS . ' columns.',
        ];
        foreach ($lines as $i => $text) {
            $help->setCellValue('A' . ($i + 1), $text);
        }
        $help->getStyle('A1')->getFont()->setBold(true);
        $help->getColumnDimension('A')->setWidth(110);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    // ── Internals ───────────────────────────────────────────────────────────

    /** Seat number => [grid line, column]: front row first, right to left. @return array<int, array{int,int}> */
    private static function positions(array $grid): array
    {
        $positions = [];
        $n = 0;
        for ($line = count($grid) - 1; $line >= 0; $line--) {
            for ($col = strlen($grid[$line]) - 1; $col >= 0; $col--) {
                if ($grid[$line][$col] === 'D') {
                    $positions[++$n] = [$line, $col];
                }
            }
        }

        return $positions;
    }

    private static function fromGrid(array $grid): array
    {
        $width = max(array_map('strlen', $grid));
        $grid = array_map(fn ($line) => str_pad($line, $width, '.'), $grid);

        // Blocks: runs of columns between aisle columns (no desk in any line).
        $runs = [];
        $start = null;
        for ($c = 0; $c <= $width; $c++) {
            $used = $c < $width && array_filter($grid, fn ($line) => $line[$c] === 'D') !== [];
            if ($used && $start === null) {
                $start = $c;
            } elseif (! $used && $start !== null) {
                $runs[] = [$start, $c - 1];
                $start = null;
            }
        }
        $names = match (count($runs)) {
            1 => ['HALL'],
            2 => ['LEFT', 'RIGHT'],
            3 => ['LEFT', 'CENTRE', 'RIGHT'],
            default => array_map(fn ($i) => 'BLOCK ' . ($i + 1), array_keys($runs)),
        };

        $lineCount = count($grid);
        $rows = [];
        for ($r = 0; $r < $lineCount; $r++) {
            $rows[] = self::rowLetter($r);
        }

        $blocks = [];
        foreach ($runs as $b => [$from, $to]) {
            $blocks[] = ['letter' => (string) ($b + 1), 'label' => $names[$b], 'cols' => $to - $from + 1, 'seats' => []];
        }

        $n = 0;
        foreach ($rows as $r => $rowLetter) {
            $line = $grid[$lineCount - 1 - $r];   // front row = bottom line
            // Desk numbers across the row from the right; seat numbers run on from the rows in front.
            $inRow = [];
            $k = 0;
            for ($c = $width - 1; $c >= 0; $c--) {
                if ($line[$c] === 'D') {
                    $inRow[$c] = [++$n, ++$k];
                }
            }
            foreach ($runs as $b => [$from, $to]) {
                $seats = [];
                for ($c = $from; $c <= $to; $c++) {
                    if (! isset($inRow[$c])) {
                        $seats[] = null;

                        continue;
                    }
                    [$number, $desk] = $inRow[$c];
                    $seats[] = ['number' => $number, 'label' => $rowLetter . str_pad((string) $desk, 2, '0', STR_PAD_LEFT),
                        'row' => $rowLetter, 'col' => $desk];
                }
                $blocks[$b]['seats'][$rowLetter] = $seats;
            }
        }

        return ['rows' => $rows, 'blocks' => $blocks, 'custom' => true];
    }

    private static function fixed(int $capacity): array
    {
        $capacity = max(0, $capacity);
        $perRow = array_sum(self::FIXED_BLOCKS);
        $rowCount = (int) ceil($capacity / $perRow);
        $rows = [];
        for ($r = 0; $r < $rowCount; $r++) {
            $rows[] = self::rowLetter($r);
        }

        $blocks = [];
        foreach (self::FIXED_BLOCKS as $letter => $cols) {
            $blocks[$letter] = ['letter' => $letter, 'label' => self::FIXED_NAMES[$letter], 'cols' => $cols, 'seats' => []];
        }
        foreach ($rows as $r => $rowLetter) {
            $offset = $r * $perRow;
            foreach (self::FIXED_BLOCKS as $letter => $cols) {
                $seats = [];
                for ($c = 1; $c <= $cols; $c++) {
                    $number = $offset + $c;
                    $seats[] = $number <= $capacity
                        ? ['number' => $number, 'label' => $letter . '-' . $rowLetter . str_pad((string) $c, 2, '0', STR_PAD_LEFT), 'row' => $rowLetter, 'col' => $c]
                        : null;
                }
                $blocks[$letter]['seats'][$rowLetter] = $seats;
                $offset += $cols;
            }
        }

        return ['rows' => $rows, 'blocks' => array_values($blocks), 'custom' => false];
    }

    private static function fixedLabel(int $number): string
    {
        $perRow = array_sum(self::FIXED_BLOCKS);
        $index = $number - 1;
        if ($index < 0) {
            return (string) $number;
        }
        $within = $index % $perRow;
        $row = self::rowLetter(intdiv($index, $perRow));
        foreach (self::FIXED_BLOCKS as $block => $cols) {
            if ($within < $cols) {
                return $block . '-' . $row . str_pad((string) ($within + 1), 2, '0', STR_PAD_LEFT);
            }
            $within -= $cols;
        }

        return (string) $number;
    }

    /** 0 → A … 25 → Z, 26 → AA (a 600-seat hall needs 27 rows). */
    private static function rowLetter(int $i): string
    {
        $s = '';
        $i += 1;
        while ($i > 0) {
            $m = ($i - 1) % 26;
            $s = chr(65 + $m) . $s;
            $i = intdiv($i - 1, 26);
        }

        return $s;
    }
}
