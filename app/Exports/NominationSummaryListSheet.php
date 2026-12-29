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

/** H-06: the nominations behind a number, one row each. */
class NominationSummaryListSheet extends DefaultValueBinder implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    private int $serial = 0;

    public function __construct(private object $list)
    {
    }

    public function title(): string
    {
        // Sheet names: 31 characters, none of : \ / ? * [ ]
        return mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $this->list->title), 0, 31);
    }

    public function headings(): array
    {
        return ['S No.', 'Officer Trainee', 'OT Code', 'Gender', 'House', 'Post', 'Source', 'Also nominated for', 'Nominated on', 'Result', 'Note'];
    }

    public function collection(): Collection
    {
        return $this->list->items;
    }

    public function map($r): array
    {
        return [
            ++$this->serial,
            $r->name,
            (string) $r->code,
            $r->gender,
            $r->house,
            $r->post,
            $r->sourceLabel,
            $r->also ?: '—',
            $r->on ? $r->on->format('d/m/Y') : '',
            $r->result,
            (string) $r->note,
        ];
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
