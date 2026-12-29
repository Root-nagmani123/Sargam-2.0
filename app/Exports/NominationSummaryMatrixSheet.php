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

/** H-04: one row per House, a column per post (with its seats), the totals, and All houses. */
class NominationSummaryMatrixSheet extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    public function __construct(private object $summary)
    {
    }

    public function title(): string
    {
        return 'Nomination Summary';
    }

    public function headings(): array
    {
        return array_merge(
            ['House'],
            $this->summary->posts->map(fn ($p) => "{$p->title} ({$p->seats} " . ($p->seats === 1 ? 'seat' : 'seats') . ')')->all(),
            ['Total nominations', 'OTs who nominated']
        );
    }

    public function collection(): Collection
    {
        $s = $this->summary;
        $row = fn (string $name, object $cell) => array_merge(
            [$name],
            $s->posts->map(fn ($p) => (int) ($cell->posts[$p->pk] ?? 0))->all(),
            [(int) $cell->total, (int) $cell->ots]
        );

        return $s->houses->map(fn ($h) => $row("{$h->name} House", $s->cells[$h->pk]))
            ->push($row('All houses', $s->all));
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow    = $sheet->getHighestRow();
        $lastColumn = $sheet->getHighestColumn();

        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // H-05: fewer nominations than seats, in red.
        foreach ($this->summary->houses->values() as $i => $h) {
            foreach ($this->summary->posts->values() as $j => $p) {
                if ((int) ($this->summary->cells[$h->pk]->posts[$p->pk] ?? 0) < $p->seats) {
                    $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($j + 2) . ($i + 2))->getFont()->getColor()->setARGB('FFC00000');
                }
            }
        }

        return [
            1        => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004384']]],
            $lastRow => ['font' => ['bold' => true]],
        ];
    }
}
