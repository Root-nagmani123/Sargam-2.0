<?php

namespace App\Exports;

use App\Exports\Concerns\TextValueBinder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

/**
 * Peer Evaluation -> Evaluation Reports -> .xlsx
 *
 * Columns arrive already resolved by PeerEvaluationReportController::resolveExportColumns(),
 * the same array the CSV, the PDF and the print sheet use - so hiding a column in
 * the grid's Columns modal drops it from all four formats at once.
 *
 * Styled to match the print/PDF header: logo, navy institution band, report
 * title, generated stamp, record count, then a navy table header over zebra rows.
 */
class PeerEvaluationReportExport implements
    FromArray,
    WithHeadings,
    ShouldAutoSize,
    WithEvents,
    WithTitle,
    WithCustomStartCell,
    WithCustomValueBinder
{
    /** Rows the branded header occupies before the data table starts. */
    private const HEADER_ROWS = 5;

    /** Column keys rendered centred in the grid, kept centred here. */
    private const CENTRED = ['sno', 'evaluators', 'status', 'overall'];

    public function __construct(
        private Collection $rows,
        /** @var array<string, array{heading:string, class:string, value:callable}> */
        private array $columns,
        private string $exportDate,
        private string $filterText = '',
        /** Set for a single OT's report; null for the grid. */
        private ?string $reportTitle = null,
        /**
         * The OT's OWN reflection answers, printed as a block under the score
         * table. Not columns: the table's rows are the EVALUATORS who scored this
         * OT, while a reflection answer was written BY the OT, so it belongs to no
         * row in it. Empty for the grid export.
         *
         * @var array<int, array{label: string, answer: string|null}>
         */
        private array $reflections = []
    ) {
    }

    /** Remarks and reflections are typed by OTs: a leading = + - @ stays text, never a formula. */
    public function bindValue(\PhpOffice\PhpSpreadsheet\Cell\Cell $cell, $value): bool
    {
        return (new TextValueBinder)->bindValue($cell, $value);
    }

    public function title(): string
    {
        // Excel sheet names cap at 31 chars and reject : \ / ? * [ ]
        $name = $this->reportTitle ?: 'Evaluation Reports';

        return mb_substr(preg_replace('/[:\\/?*\[\]]/', '-', $name), 0, 31);
    }

    public function startCell(): string
    {
        return 'A' . (self::HEADER_ROWS + 1);
    }

    public function headings(): array
    {
        return array_values(array_map(fn ($col) => $col['heading'], $this->columns));
    }

    public function array(): array
    {
        $out = [];

        foreach ($this->rows as $index => $row) {
            $out[] = array_values(array_map(
                fn ($col) => $col['value']($row, $index),
                $this->columns
            ));
        }

        return $out;
    }

    private function lastColLetter(): string
    {
        return Coordinate::stringFromColumnIndex(max(1, count($this->columns)));
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = $this->lastColLetter();
                $dataHeaderRow = self::HEADER_ROWS + 1;
                $lastRow = $dataHeaderRow + $this->rows->count();

                // -- Branded header --
                $sheet->mergeCells("A1:{$last}1");
                $sheet->setCellValue('A1', 'LAL BAHADUR SHASTRI NATIONAL ACADEMY OF ADMINISTRATION');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '003366']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(30);

                $sheet->mergeCells("A2:{$last}2");
                $sheet->setCellValue('A2', mb_strtoupper($this->reportTitle ?: 'Evaluation Reports'));
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '003366']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                $sheet->getRowDimension(2)->setRowHeight(22);

                $sheet->mergeCells("A3:{$last}3");
                $meta = 'Generated: ' . $this->exportDate;
                if ($this->filterText !== '') {
                    $meta = $this->filterText . '  |  ' . $meta;
                }
                $sheet->setCellValue('A3', $meta);
                $sheet->getStyle('A3')->applyFromArray([
                    'font' => ['size' => 9, 'color' => ['rgb' => '555555']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                $sheet->mergeCells("A4:{$last}4");
                $sheet->setCellValue('A4', 'Total Records: ' . $this->rows->count());
                $sheet->getStyle('A4')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '003366']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF2F8']],
                ]);

                $sheet->getStyle("A1:{$last}4")->applyFromArray([
                    'borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '003366']]],
                ]);

                $sheet->getRowDimension(5)->setRowHeight(6);

                // -- Data table --
                $sheet->getStyle("A{$dataHeaderRow}:{$last}{$dataHeaderRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '003366']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension($dataHeaderRow)->setRowHeight(22);

                if ($this->rows->count() > 0) {
                    $sheet->getStyle("A{$dataHeaderRow}:{$last}{$lastRow}")->applyFromArray([
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]],
                    ]);

                    // Zebra striping, matching the print/PDF output.
                    for ($r = $dataHeaderRow + 1; $r <= $lastRow; $r++) {
                        if (($r - $dataHeaderRow) % 2 === 0) {
                            $sheet->getStyle("A{$r}:{$last}{$r}")->applyFromArray([
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4F7FB']],
                            ]);
                        }
                    }

                    $sheet->getStyle('A' . ($dataHeaderRow + 1) . ":{$last}{$lastRow}")
                        ->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                }

                // Centre the columns the grid centres.
                $index = 1;
                foreach ($this->columns as $key => $col) {
                    // Every crit_* column is a score, so centre those as well as
                    // the fixed list - the criteria set is dynamic.
                    if (in_array($key, self::CENTRED, true) || str_starts_with((string) $key, 'crit_')) {
                        $letter = Coordinate::stringFromColumnIndex($index);
                        $sheet->getStyle("{$letter}{$dataHeaderRow}:{$letter}{$lastRow}")
                            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }
                    // Reflection answers are paragraphs: a fixed width that wraps,
                    // not an auto-size that runs one line off the screen.
                    if (str_starts_with((string) $key, 'refl_')) {
                        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))
                            ->setAutoSize(false)->setWidth(50);
                    }
                    $index++;
                }

                // -- Reflection & Feedback, under the score table --
                //
                // A block, not extra columns: every row above is one EVALUATOR of
                // this OT, and these answers were written BY the OT, so there is no
                // row they belong to. Label in column A, the answer merged across
                // the rest so a paragraph has somewhere to go.
                if ($this->reflections !== []) {
                    $row = $lastRow + 2;                         // one blank spacer row
                    $answerFrom = count($this->columns) > 1 ? 'B' : 'A';

                    $sheet->mergeCells("A{$row}:{$last}{$row}");
                    $sheet->setCellValue("A{$row}", 'REFLECTION & FEEDBACK');
                    $sheet->getStyle("A{$row}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '003366']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getRowDimension($row)->setRowHeight(22);

                    foreach ($this->reflections as $reflection) {
                        $row++;
                        $sheet->setCellValue("A{$row}", $reflection['label']);
                        $sheet->getStyle("A{$row}")->applyFromArray([
                            'font' => ['bold' => true, 'color' => ['rgb' => '003366']],
                            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        ]);

                        if ($answerFrom !== 'A') {
                            $sheet->mergeCells("{$answerFrom}{$row}:{$last}{$row}");
                        }

                        // "Asked and left blank" is a different fact from "never
                        // asked", and the grid says so rather than leaving a hole.
                        $sheet->setCellValueExplicit(
                            "{$answerFrom}{$row}",
                            $reflection['answer'] ?? 'Not answered',
                            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                        );
                        $sheet->getStyle("{$answerFrom}{$row}")->applyFromArray([
                            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        ]);

                        if ($reflection['answer'] === null) {
                            $sheet->getStyle("{$answerFrom}{$row}")
                                ->getFont()->setItalic(true)->getColor()->setRGB('888888');
                        }

                        $sheet->getStyle("A{$row}:{$last}{$row}")->applyFromArray([
                            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]],
                        ]);
                    }
                }

                // -- Logo, floated over the header band --
                $logoPath = public_path('images/lbsnaa_logo.jpg');
                if (is_file($logoPath) && is_readable($logoPath)) {
                    $drawing = new Drawing();
                    $drawing->setName('LBSNAA');
                    $drawing->setDescription('LBSNAA');
                    $drawing->setPath($logoPath);
                    $drawing->setHeight(46);
                    $drawing->setCoordinates('A1');
                    $drawing->setOffsetX(6);
                    $drawing->setOffsetY(4);
                    $drawing->setWorksheet($sheet);
                }

                // Keep the branded header and the column titles on screen while scrolling.
                $sheet->freezePane('A' . ($dataHeaderRow + 1));
            },
        ];
    }
}
