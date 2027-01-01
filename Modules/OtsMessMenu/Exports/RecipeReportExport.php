<?php

namespace Modules\OtsMessMenu\Exports;

use App\Exports\BrandedGridExport;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Events\AfterSheet;

/** Fixed widths, because four auto-sized columns are too narrow for the academy name and course line. */
class RecipeReportExport extends BrandedGridExport implements WithColumnWidths
{
    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 18, 'C' => 60, 'D' => 18];
    }

    public function registerEvents(): array
    {
        $style = parent::registerEvents()[AfterSheet::class];

        return [
            AfterSheet::class => function (AfterSheet $event) use ($style) {
                $style($event);
                // Long course names wrap onto a second line
                $sheet = $event->sheet->getDelegate();
                $sheet->getStyle('A3')->getAlignment()->setWrapText(true);
                $sheet->getRowDimension(3)->setRowHeight(28);
            },
        ];
    }
}
