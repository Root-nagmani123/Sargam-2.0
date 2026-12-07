<?php

namespace App\Exports;

use App\Support\Concerns\BindsExportCellsAsText;
use Illuminate\Support\Carbon;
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

/**
 * BRD B-05: the current office bearers of a course, every body, with contact details.
 * Built from OfficeBearerChangeService::current(); photos are in the PDF version only.
 */
class OfficeBearerListExport extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithMapping, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    private int $serial = 0;

    public function __construct(private Collection $bodies, private object $course)
    {
    }

    public function collection()
    {
        return $this->bodies->flatMap(fn ($b) => collect($b->rows)->map(fn ($r) => (object) ['body' => $b->name, 'row' => $r]));
    }

    public function title(): string
    {
        return 'Office Bearers';
    }

    public function headings(): array
    {
        return ['S No.', 'Body', 'Responsibility', 'Office Bearer', 'OT Code', 'Type', 'Email', 'Mobile', 'Since'];
    }

    public function map($item): array
    {
        $r = $item->row;

        return [
            ++$this->serial,
            $item->body,
            $r->responsibility,
            $r->vacant ? 'Vacant' : $r->name,
            $r->vacant || $r->type !== 'OT' ? '' : (string) $r->code,
            $r->type === 'OT' ? 'OT' : 'Faculty / Staff',
            $r->vacant ? '' : (string) $r->email,
            $r->vacant ? '' : (string) $r->mobile,
            $r->since ? Carbon::parse($r->since)->format('d/m/Y') : '',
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
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004384']],
            ],
        ];
    }
}
