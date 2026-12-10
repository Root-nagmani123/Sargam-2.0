<?php

namespace App\Exports;

use App\Services\ClubSociety\NominationService;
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

/**
 * House Nominations of one House or of every House, every post, one row per nomination
 * in the order shown on screen. $sections: [house name, NominationBoard::forHouse()->posts].
 */
class HouseNominationExport extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithMapping, WithCustomValueBinder, WithTitle
{
    // Names are typed by users; bind as text so "=..." never becomes a formula.
    use BindsExportCellsAsText;

    public function __construct(private Collection $sections, private object $info)
    {
    }

    public function collection()
    {
        return $this->sections->flatMap(fn ($s) => $s->posts->flatMap(fn ($p) => $p->rows->values()
            ->map(fn ($r, $i) => (object) ['house' => $s->house, 'post' => $p, 'row' => $r, 'serial' => $i + 1])));
    }

    public function title(): string
    {
        return mb_substr($this->info->house, 0, 31);
    }

    public function headings(): array
    {
        return ['House', 'Post', 'S No.', 'Officer Trainee', 'OT Code', 'Gender', 'Also nominated for', 'Source', 'Submitted on', 'Status'];
    }

    public function map($item): array
    {
        return [$item->house, ...self::cells($item->post, $item->row, $item->serial)];
    }

    /** One nomination as the export shows it; shared with the PDF. */
    public static function cells(object $post, object $row, int $serial): array
    {
        $at = fn ($v) => $v ? NominationService::at($v)->format('d/m/Y, h:i A') : '';

        return [
            $post->title,
            $serial,
            $row->nominee->name ?? '',
            $row->nominee->code ?? '',
            ['F' => 'Female', 'M' => 'Male'][$row->nominee->gender ?? ''] ?? '—',
            $row->alsoFor ? implode(', ', $row->alsoFor) : '—',
            $row->source,
            $at($row->submitted),
            $row->status === 'SUBMITTED' ? 'Submitted' : trim('Withdrawn ' . $at($row->withdrawn)),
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
