<?php

namespace Tests\Feature;

use App\Imports\MDOEscrotExemptionImport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Merged Date cells in the MDO/Escort bulk upload.
 *
 * The sheets go through Excel::import() with read_only off, exactly as
 * MDOEscrotExemptionController::bulkStore() does, so the BeforeSheet copy runs.
 * collection() is overridden to capture the rows it is handed, so no database is
 * touched.
 */
class MDOEscortBulkImportMergedCellsTest extends TestCase
{
    /** @var string[] */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function writeSheet(array $rows, array $merges): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([['Name', 'OT Code', 'Date', 'Session']], null, 'A1');
        foreach ($rows as $rowNumber => $values) {
            $sheet->fromArray([$values], null, 'A'.$rowNumber);
        }
        foreach ($merges as $range) {
            // HIDE: do not walk the range while building the fixture.
            $sheet->mergeCells($range, Worksheet::MERGE_CELL_CONTENT_HIDE);
        }

        $path = tempnam(sys_get_temp_dir(), 'mdo').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $this->files[] = $path;

        return $path;
    }

    /** Read the sheet the way bulkStore() does and return its non-header rows. */
    private function readRows(string $path): array
    {
        MDOEscrotExemptionImport::assertMergedRangesWithinLimit($path);

        $readOnly = config('excel.imports.read_only', true);
        config(['excel.imports.read_only' => false]);
        try {
            $import = new class(1, 1) extends MDOEscrotExemptionImport
            {
                public ?Collection $rows = null;

                public function collection(Collection $rows)
                {
                    $this->rows = $rows;
                }
            };
            Excel::import($import, $path);
        } finally {
            config(['excel.imports.read_only' => $readOnly]);
        }

        return $import->rows
            ->map(fn ($row) => [$row['name'], $row['ot_code'], $row['date'], $row['session']])
            ->filter(fn ($row) => array_filter($row, fn ($v) => $v !== null && $v !== '') !== [])
            ->values()
            ->all();
    }

    public function test_merged_date_reaches_every_row_it_covers(): void
    {
        $path = $this->writeSheet([
            2 => ['Asha', 'OT1', '15-12-2026', 'Morning'],
            3 => ['Bina', 'OT2', null, 'Morning'],
            4 => ['Charu', 'OT3', null, 'Evening'],
            5 => ['Devi', 'OT4', '16-12-2026', 'Morning'],
            6 => ['Esha', 'OT5', null, 'Morning'],
        ], ['C2:C4', 'C5:C6']);

        $this->assertSame(
            ['15-12-2026', '15-12-2026', '15-12-2026', '16-12-2026', '16-12-2026'],
            array_column($this->readRows($path), 2)
        );
    }

    public function test_merged_date_past_the_last_filled_row_adds_no_rows(): void
    {
        // OTs in rows 2-4, Date merged down to row 8: rows 5-8 stay blank.
        $path = $this->writeSheet([
            2 => ['Asha', 'OT1', '15-12-2026', 'Morning'],
            3 => ['Bina', 'OT2', null, 'Morning'],
            4 => ['Charu', 'OT3', null, 'Morning'],
        ], ['C2:C8']);

        $rows = $this->readRows($path);

        $this->assertCount(3, $rows);
        $this->assertSame(['OT1', 'OT2', 'OT3'], array_column($rows, 1));
        $this->assertSame(['15-12-2026', '15-12-2026', '15-12-2026'], array_column($rows, 2));
    }

    public function test_merged_date_does_not_fill_a_blank_gap_between_blocks(): void
    {
        $path = $this->writeSheet([
            2 => ['Asha', 'OT1', '15-12-2026', 'Morning'],
            3 => ['Bina', 'OT2', null, 'Morning'],
            6 => ['Devi', 'OT4', '16-12-2026', 'Morning'],
        ], ['C2:C5']);

        $this->assertSame(['OT1', 'OT2', 'OT4'], array_column($this->readRows($path), 1));
    }

    public function test_thousands_of_overlapping_merges_are_copied_once_and_quickly(): void
    {
        // 5,000 filled rows; the Date is typed once in C2 and merged C2:C5001,
        // followed by 2,000 crafted ranges C3:C5001, C4:C5001, ... over the same cells.
        $rows = [];
        for ($row = 2; $row <= 5001; $row++) {
            $rows[$row] = ['Name '.$row, 'OT'.$row, $row === 2 ? '15-12-2026' : null, 'Morning'];
        }
        $merges = [];
        for ($start = 2; $start <= 2001; $start++) {
            $merges[] = 'C'.$start.':C5001';
        }
        $path = $this->writeSheet($rows, $merges);

        $limit = ini_get('memory_limit');
        ini_set('memory_limit', '128M');
        try {
            $start = microtime(true);
            $read = $this->readRows($path);
            $elapsed = microtime(true) - $start;
        } finally {
            ini_set('memory_limit', $limit);
        }

        $this->assertCount(5000, $read);
        $this->assertSame(['15-12-2026'], array_values(array_unique(array_column($read, 2))));
        $this->assertLessThan(2, $elapsed, 'Overlapping merges were walked range by range.');
    }

    public function test_merges_overlapping_at_the_bottom_are_refused_quickly(): void
    {
        // 5,000 filled rows. A5000:D5001 is declared first, then 20,000 distinct
        // ranges that all end at row 5001, so each one would walk almost every
        // data row before reaching the covered bottom.
        $rows = [];
        for ($row = 2; $row <= 5001; $row++) {
            $rows[$row] = ['Name '.$row, 'OT'.$row, '15-12-2026', 'Morning'];
        }
        $merges = ['A5000:D5001'];
        $columnPairs = [];
        foreach (['A', 'B', 'C', 'D'] as $i => $first) {
            foreach (array_slice(['A', 'B', 'C', 'D'], $i) as $last) {
                $columnPairs[] = [$first, $last];
            }
        }
        for ($start = 2; count($merges) <= 20000 && $start <= 4999; $start++) {
            foreach ($columnPairs as [$first, $last]) {
                $merges[] = $first.$start.':'.$last.'5001';
            }
        }
        $merges = array_slice($merges, 0, 20001);
        $path = $this->writeSheet($rows, $merges);

        $limit = ini_get('memory_limit');
        ini_set('memory_limit', '128M');
        $error = null;
        try {
            $start = microtime(true);
            $this->readRows($path);
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        } finally {
            $elapsed = microtime(true) - $start;
            ini_set('memory_limit', $limit);
        }

        $this->assertSame(
            'Merged cells in the sheet overlap each other. Unmerge the cells and upload the file again.',
            $error
        );
        $this->assertLessThan(2, $elapsed, 'Overlapping merges were walked range by range.');
    }

    public function test_non_overlapping_merges_over_every_data_cell_are_not_refused(): void
    {
        // Every data cell sits inside a merge (two-row blocks in all four
        // columns), which is the most work non-overlapping merges can ask for.
        $rows = [];
        $merges = [];
        for ($row = 2; $row <= 1001; $row += 2) {
            $rows[$row] = ['Name '.$row, 'OT'.$row, '15-12-2026', 'Morning'];
            $rows[$row + 1] = ['Name '.$row, 'OT'.$row, null, 'Morning'];
            foreach (['A', 'B', 'C', 'D'] as $column) {
                $merges[] = $column.$row.':'.$column.($row + 1);
            }
        }
        $path = $this->writeSheet($rows, $merges);

        $read = $this->readRows($path);

        $this->assertCount(1000, $read);
        $this->assertSame(['15-12-2026'], array_values(array_unique(array_column($read, 2))));
    }

    public function test_merged_ranges_are_counted_across_the_workbook(): void
    {
        $path = $this->writeSheet([
            2 => ['Asha', 'OT1', '15-12-2026', 'Morning'],
            3 => ['Bina', 'OT2', null, 'Morning'],
        ], ['C2:C3', 'A5:B5', 'D7:D9']);

        $this->assertSame(3, MDOEscrotExemptionImport::countMergedRanges($path, 100));
        $this->assertSame(2, MDOEscrotExemptionImport::countMergedRanges($path, 1), 'Stops once past the limit.');

        $csv = tempnam(sys_get_temp_dir(), 'mdo').'.csv';
        file_put_contents($csv, "Name,OT Code,Date,Session\nAsha,OT1,15-12-2026,Morning\n");
        $this->files[] = $csv;
        $this->assertSame(0, MDOEscrotExemptionImport::countMergedRanges($csv, 100));
    }

    public function test_too_many_merged_ranges_are_refused_before_the_file_is_loaded(): void
    {
        $rows = [];
        for ($row = 2; $row <= 1001; $row++) {
            $rows[$row] = ['Name '.$row, 'OT'.$row, '15-12-2026', 'Morning'];
        }
        $merges = [];
        foreach (range(2, 1001) as $start) {
            foreach (range('A', 'Z') as $last) {
                foreach (['A', 'B', 'C', 'D'] as $first) {
                    if (strcmp($first, $last) <= 0) {
                        $merges[] = $first.$start.':'.$last.'1001';
                    }
                }
            }
            if (count($merges) > MDOEscrotExemptionImport::MAX_MERGED_RANGES) {
                break;
            }
        }
        $path = $this->writeSheet($rows, $merges);

        $limit = ini_get('memory_limit');
        ini_set('memory_limit', '128M');
        $error = null;
        try {
            $start = microtime(true);
            $this->readRows($path);
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        } finally {
            $elapsed = microtime(true) - $start;
            ini_set('memory_limit', $limit);
        }

        $this->assertSame(
            'The sheet has too many merged cells (more than 50,000). Unmerge the cells and upload the file again.',
            $error
        );
        $this->assertLessThan(2, $elapsed);
    }

    public function test_date_column_merged_to_the_end_of_the_sheet_stays_within_memory(): void
    {
        $path = $this->writeSheet([
            2 => ['Asha', 'OT1', '15-12-2026', 'Morning'],
        ], ['C2:C1048576']);

        $limit = ini_get('memory_limit');
        ini_set('memory_limit', '128M');
        try {
            $start = microtime(true);
            $rows = $this->readRows($path);
            $elapsed = microtime(true) - $start;
        } finally {
            ini_set('memory_limit', $limit);
        }

        $this->assertSame([['Asha', 'OT1', '15-12-2026', 'Morning']], $rows);
        $this->assertLessThan(10, $elapsed, 'The merge was expanded across its declared area.');
    }
}
