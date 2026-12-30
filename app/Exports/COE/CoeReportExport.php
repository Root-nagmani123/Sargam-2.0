<?php

namespace App\Exports\COE;

use App\Support\Concerns\BindsExportCellsAsText;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** COE → Reports → Excel: title lines, bold heading rows, then the report's rows. Text is never a formula. */
class CoeReportExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    use BindsExportCellsAsText;

    /** @param list<list<mixed>> $head title and heading rows; $rows data rows */
    public function __construct(private array $head, private array $rows)
    {
    }

    public function array(): array
    {
        return array_merge($this->head, $this->rows);
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()->setWrapText(true)->setVertical('top');
        // The title lines are long: keep them out of column A's width.
        foreach ([1, 2] as $line) {
            $sheet->mergeCells('A'.$line.':'.$sheet->getHighestColumn().$line);
        }

        return array_fill_keys(range(1, count($this->head)), ['font' => ['bold' => true]]);
    }
}
