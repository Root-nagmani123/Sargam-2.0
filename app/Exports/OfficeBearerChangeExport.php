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
 * Change History of a course's office bearers (BRD B-22, B-23), one row per entry,
 * in the order shown on screen. Built from OfficeBearerChangeService::history().
 */
class OfficeBearerChangeExport extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithMapping, WithCustomValueBinder, WithTitle
{
    // Names and remarks are typed by users; bind as text so "=..." never becomes a formula.
    use BindsExportCellsAsText;

    private int $serial = 0;

    public function __construct(private Collection $history, private object $course)
    {
    }

    public function collection()
    {
        return $this->history;
    }

    public function title(): string
    {
        return 'Change History';
    }

    public function headings(): array
    {
        return ['S No.', 'Date and time', 'Change', 'Body', 'Responsibility', 'Old', 'New', 'Effective from', 'Reason', 'Remarks', 'Justification', 'Changed by', 'Order status'];
    }

    public function map($h): array
    {
        $person = fn ($p) => $p ? ($p->vacant ? 'Vacant' : trim($p->name . ($p->code ? " ({$p->code})" : ''))) : '';
        $resp = $h->oldResp && $h->newResp && $h->oldResp !== $h->newResp ? "{$h->oldResp} → {$h->newResp}" : ($h->oldResp ?? $h->newResp ?? '');

        return [
            ++$this->serial,
            Carbon::parse($h->changedAt)->format('d/m/Y, h:i A'),
            $h->typeLabel,
            $h->type === 'PUBLISH' ? 'All bodies' : $h->body,
            $h->type === 'PUBLISH' ? '' : $resp,
            $h->type === 'PUBLISH' ? '' : $person($h->old),
            $h->type === 'PUBLISH' ? '' : $person($h->new),
            Carbon::parse($h->effective)->format('d/m/Y'),
            $h->reason ?? '',
            $h->remarks ?? '',
            $h->justification ?? '',
            $h->changedBy,
            $h->status,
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
