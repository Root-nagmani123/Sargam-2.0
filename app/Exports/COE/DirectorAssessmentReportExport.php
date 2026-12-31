<?php

namespace App\Exports\COE;

use App\Exports\MasterGridExport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * COE → Reports → Director's Assessment Marks as Excel: the Sargam master format, plus the
 * average row under the OTs (not counted in Total Records) and marks as two-decimal numbers.
 */
class DirectorAssessmentReportExport extends MasterGridExport
{
    /** @param list<float|string|null> $average the last row, one value per column */
    public function __construct(private Collection $ots, private array $cols, private array $average, string $title, string $filterLine)
    {
        parent::__construct($ots, $cols, $title, now()->format('d-m-Y h:i A'), $filterLine);
    }

    public function array(): array
    {
        return $this->ots->isEmpty() ? [] : [...parent::array(), $this->average];
    }

    public function registerEvents(): array
    {
        $base = parent::registerEvents()[AfterSheet::class];

        return [AfterSheet::class => function (AfterSheet $event) use ($base) {
            $base($event);
            if ($this->ots->isEmpty()) {
                return;
            }
            $sheet = $event->sheet->getDelegate();
            $last = Coordinate::stringFromColumnIndex(count($this->cols));
            $end = $sheet->getHighestDataRow();
            $first = $end - $this->ots->count();
            $sheet->getStyle("F{$first}:{$last}{$end}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("F{$first}:{$last}{$end}")->getAlignment()->setHorizontal('right');
            $sheet->getStyle("{$last}{$first}:{$last}{$end}")->getFont()->setBold(true);
            $sheet->getStyle("A{$end}:{$last}{$end}")->getFont()->setBold(true);
        }];
    }
}
