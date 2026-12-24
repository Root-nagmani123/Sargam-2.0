<?php

namespace App\Exports;

use App\Support\Concerns\BindsExportCellsAsText;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** E-20: the published activities of a course, as the Super Admin list shows them. */
class SocietyActivityListExport extends DefaultValueBinder implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    private int $serial = 0;

    public function __construct(private Collection $activities)
    {
    }

    public function title(): string
    {
        return 'Society Activities';
    }

    public function headings(): array
    {
        return ['S No.', 'Activity', 'Category', 'Society', 'Conducted by', 'Date', 'Time', 'Venue', 'Took part', 'Status', 'Hidden from Explore'];
    }

    public function collection(): Collection
    {
        return $this->activities;
    }

    public function map($a): array
    {
        return [
            ++$this->serial,
            $a->title,
            $a->categoryLabel,
            $a->body,
            $a->team->pluck('name')->implode(', '),
            $a->start ? $a->start->format('d/m/Y') : '',
            $a->start && $a->end ? $a->start->format('h:i A') . ' – ' . $a->end->format('h:i A') : '',
            $a->venue,
            $a->tookPart,
            $a->stateLabel,
            $a->hidden ? 'Yes' : '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . $sheet->getHighestRow())->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004384']]]];
    }
}
