<?php

namespace App\Exports;

use App\Support\Concerns\BindsExportCellsAsText;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Reports -> Activity Participation (BRD v1.2 M-06, M-15): the table, or one OT's activities. */
class ActivityParticipationExport extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    public function __construct(private string $sheetTitle, private array $head, private array $rows)
    {
    }

    public function title(): string
    {
        // Sheet names: 31 characters, none of : \ / ? * [ ]
        return mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $this->sheetTitle), 0, 31);
    }

    public function headings(): array
    {
        return $this->head;
    }

    public function collection(): Collection
    {
        return collect($this->rows);
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow    = $sheet->getHighestRow();
        $lastColumn = $sheet->getHighestColumn();

        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004384']]],
        ];
    }
}
