<?php

namespace App\Http\Controllers\Admin\COE\Concerns;

use App\Support\LogSafe;
use Illuminate\Support\Facades\Log;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/** What the live COE reports' downloads share: the audit record and the A4 landscape PDF. */
trait DownloadsCoeReport
{
    /** An export of personal data needs an audit record (as ExportsMasterGrid). */
    private function logReportDownload(string $report, string $format, array $page): void
    {
        Log::info('COE report download', LogSafe::context([
            'actor' => optional(auth()->user())->getKey(),
            'report' => $report,
            'format' => $format,
            'drive' => $page['driveId'],
            'service' => (string) ($page['service'] ?? ''),
            'rows' => count($page['report']['rows']),
            'ip' => request()->ip(),
        ]));
    }

    private function reportPdf(string $view, array $report, string $title, string $file): Response
    {
        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4-L', 'tempDir' => $tempDir, 'default_font' => 'dejavusans',
            'margin_top' => 10, 'margin_bottom' => 14, 'margin_left' => 10, 'margin_right' => 10, 'margin_footer' => 6,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->SetAuthor('LBSNAA');
        $mpdf->SetHTMLFooter('<div style="text-align: center; font-size: 7pt; color: #6b7280;">System-generated from Sargam 2.0 › COE › Reports. Signatures are fetched from the Signature Master. Page {PAGENO} of {nbpg}</div>');
        $mpdf->WriteHTML(view($view, ['report' => $report])->render());

        return response($mpdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'no-store, private, max-age=0',
        ]);
    }
}
