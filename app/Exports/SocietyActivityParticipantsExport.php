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

/** E-21: the OTs who took part in an activity, organisers first. */
class SocietyActivityParticipantsExport extends DefaultValueBinder implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithTitle
{
    use BindsExportCellsAsText;

    private int $serial = 0;

    public function __construct(private object $activity)
    {
    }

    public function title(): string
    {
        return 'Participants';
    }

    public function headings(): array
    {
        return ['S No.', 'Officer Trainee', 'OT Code', 'House', 'Role in the activity', 'How added', 'Added on'];
    }

    public function collection(): Collection
    {
        return $this->activity->participants;
    }

    public function map($p): array
    {
        return [++$this->serial, $p->name, (string) $p->code, $p->house, $p->role, $p->sourceLabel, $p->addedAt ? $p->addedAt->format('d/m/Y h:i A') : ''];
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
