<?php

namespace App\Services\COE;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks read from scanned OMR answer sheets: the OMR app's own `sheets` and `exams`
 * tables, which sit in the Sargam database. Scanning, exams and verification are the
 * OMR app's work; Sargam only reads them.
 *
 * A component whose Evaluation Through is OMR takes its marks from the sheets of the OMR
 * exam linked to it: sheets.exam_id = exams.id, and exams.drive_component_map_id = that
 * component's examination_drive_component_maps.id. A sheet belongs to the OT whose roll
 * number (coe_roll_numbers) equals the sheet's roll_number, letters and digits only (a sheet
 * can bubble only those: Sargam's "MC--001" is read as "MC001"). Only sheets a person has
 * checked (status `verified`) count; when an OT has several, the latest wins. The mark is
 * the one the OMR exam shows (Marks /max: percentage of the exam's max marks), else the
 * raw score when the exam has no max marks. A negative mark counts as 0.
 *
 * Read-only: nothing here writes to `sheets` or `exams`.
 */
class OmrMarks
{
    /** The Evaluation Through value of an OMR-evaluated component. */
    public const SOURCE = 'OMR';

    /** The OMR app's scanned sheets (exam_id, roll_number, status, score). */
    public const SHEETS = 'sheets';

    /** The OMR app's exams (drive_component_map_id links one to a Sargam component). */
    public const EXAMS = 'exams';

    /** Only sheets a person has checked carry final marks. */
    public const FINAL_STATUS = 'verified';

    /** Off (no OMR marks) while the OMR app's tables are not in the database. */
    public static function enabled(): bool
    {
        static $enabled;

        return $enabled ??= Schema::hasTable(self::SHEETS) && Schema::hasTable(self::EXAMS);
    }

    /**
     * OMR scores for the OMR columns of a marks sheet.
     *
     * @param  list<array<string, mixed>>  $columns  ResultMarksService columns (with map_id and source)
     * @param  array<int, array<string, mixed>>  $rows  participants keyed by student pk (with roll)
     * @return array<string, array<int, float>> column key => student pk => score
     */
    public function scores(array $columns, array $rows): array
    {
        $keyOfMap = [];
        foreach ($columns as $col) {
            if (($col['source'] ?? null) === self::SOURCE && isset($col['map_id'])) {
                $keyOfMap[(int) $col['map_id']] = $col['key'];
            }
        }

        // Letters and digits only: the sheet cannot bubble "-" or "/". Two OTs whose numbers
        // differ only by those are ambiguous and get no OMR mark.
        $studentOfRoll = [];
        foreach ($rows as $pk => $row) {
            $roll = self::rollKey($row['roll'] ?? '');
            if ($roll !== '') {
                $studentOfRoll[$roll] = array_key_exists($roll, $studentOfRoll) ? null : (int) $pk;
            }
        }

        if ($keyOfMap === [] || $studentOfRoll === [] || ! self::enabled()) {
            return [];
        }

        $out = [];
        DB::table(self::SHEETS.' as s')
            ->join(self::EXAMS.' as e', 'e.id', '=', 's.exam_id')
            ->whereIn('e.drive_component_map_id', array_keys($keyOfMap))
            ->where('s.status', self::FINAL_STATUS)
            ->whereNotNull('s.roll_number')
            ->orderByDesc('s.id')
            ->get(['e.drive_component_map_id as map_id', 'e.max_marks', 's.roll_number', 's.score', 's.percentage'])
            ->each(function ($sheet) use (&$out, $keyOfMap, $studentOfRoll) {
                $key = $keyOfMap[(int) $sheet->map_id] ?? null;
                $student = $studentOfRoll[self::rollKey($sheet->roll_number)] ?? null;
                // Latest sheet first: an OT's older sheets are skipped.
                if ($key === null || $student === null || isset($out[$key][$student])) {
                    return;
                }
                // As the OMR exam's own Marks column (Exam::scaledMarks()).
                $mark = (float) $sheet->max_marks > 0 && $sheet->percentage !== null
                    ? (float) $sheet->percentage / 100 * (float) $sheet->max_marks
                    : (float) $sheet->score;
                $out[$key][$student] = max(0.0, round($mark, 2));
            });

        return $out;
    }

    /** A roll number as a sheet can carry it: letters and digits, upper case. */
    public static function rollKey(mixed $roll): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $roll));
    }
}
