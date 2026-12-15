<?php

namespace App\Support\ClubSociety;

use App\Exports\ClubSocietyGridExport;
use App\Support\ExportCell;
use App\Support\ExportCsvHeader;
use App\Support\PdfPageNumbers;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Download (CSV, Excel, PDF) and Print for the Club/ Society master grids.
 *
 * One keyed column list feeds all four formats, so they always agree. The grid
 * sends the keys of the columns it is showing as ?cols=a,b,c; a column the user
 * hid with "Columns" is left out of the file and the print sheet as well.
 */
class GridExport
{
    public const FORMATS = ['csv', 'excel', 'pdf', 'print'];

    /**
     * @param  array<string, array{heading: string, class?: string, value: callable}>  $defs  key => column
     */
    public static function respond(Request $request, string $format, string $title, string $fileBase, array $defs, Collection $rows)
    {
        $format = strtolower($format);
        abort_unless(in_array($format, self::FORMATS, true), 404);

        $columns    = self::columns($request, $defs);
        $headings   = array_values(array_map(fn ($c) => $c['heading'], $columns));
        $exportDate = now()->format('d/m/Y, h:i A');
        $file       = $fileBase . '_' . now()->format('YmdHis');

        if ($format === 'print') {
            return view('admin.master.partials.grid_export_print', compact('title', 'columns', 'rows', 'exportDate'));
        }

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('admin.master.partials.grid_export_pdf', compact('title', 'columns', 'rows', 'exportDate'))
                ->setPaper('a4', 'portrait')
                // Never true: it would make the whole view a PHP execution context (see PdfPageNumbers).
                ->setOptions(['defaultFont' => 'DejaVu Sans', 'isHtml5ParserEnabled' => true, 'isPhpEnabled' => false]);

            return PdfPageNumbers::stamp($pdf)->download($file . '.pdf');
        }

        if ($format === 'excel') {
            $data = $rows->values()->map(fn ($row, $i) => array_values(array_map(
                fn ($c) => ExportCell::raw($c, $row, $i),
                $columns
            )))->all();

            return Excel::download(new ClubSocietyGridExport($headings, $data), $file . '.xlsx');
        }

        $band = ExportCsvHeader::rows($title, null, $exportDate, $rows->count());

        return response()->streamDownload(function () use ($band, $headings, $rows, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel opens the UTF-8 file correctly
            foreach ($band as $line) {
                fputcsv($out, $line);
            }
            fputcsv($out, $headings);
            foreach ($rows->values() as $i => $row) {
                // text() neutralises a leading = + - @ so a name cannot run as a formula.
                fputcsv($out, array_values(array_map(fn ($c) => ExportCell::text($c, $row, $i), $columns)));
            }
            fclose($out);
        }, $file . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The columns the grid is showing, in grid order. No ?cols= (or only unknown
     * keys) means every column, so a hand-typed URL never yields an empty file.
     *
     * @return array<string, array{heading: string, class: string, value: callable}>
     */
    public static function columns(Request $request, array $defs): array
    {
        $defs = array_map(fn ($c) => $c + ['class' => ''], $defs);

        $wanted = array_filter(array_map('trim', explode(',', (string) $request->query('cols', ''))));
        $keys   = array_values(array_intersect(array_keys($defs), $wanted));

        return $keys === [] ? $defs : array_intersect_key($defs, array_flip($keys));
    }
}
