<?php

namespace App\Services\COE;

use App\Models\COE\SignatureMaster;
use App\Support\LogSafe;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * View Marksheet → Download (2026-12-09): the marksheet as a PDF file in its own LBSNAA layout
 * (FC / Phase-I / Phase-II / dummy), not the list format of the grid exports.
 *
 * mPDF renders the same Blade template the screen shows (marksheet/pdf wraps it with CSS mPDF can
 * lay out); images go in as local paths, so nothing is fetched over HTTP and no session is needed;
 * the LBSNAA logo is a 12% watermark. mPDF, not DomPDF, because the Phase-II / dummy headings are Hindi.
 */
class MarksheetDocument
{
    private const LOGO = 'images/lbsnaa_logo.jpg';

    /** The PDF of a main marksheet (MarksheetService row) with its signatures (signaturesFor()). */
    public function pdf(array $m, Collection $signatures): Response
    {
        $filename = 'Marksheet_'.(preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $m['roll']) ?: 'OT').'.pdf';

        // An export of personal data needs an audit record (as ExportsMasterGrid).
        Log::info('Marksheet download', LogSafe::context([
            'actor' => optional(auth()->user())->getKey(),
            'format' => 'pdf',
            'sheet' => (string) ($m['sheet_key'] ?? ''),
            'ot' => (string) ($m['code'] ?? ''),
            'ip' => request()->ip(),
        ]));

        $html = view('admin.coe.marksheet.pdf', [
            'm' => $m,
            'subjects' => $m['subjects'] ?? [],
            'signatories' => MarksheetService::SIGNATORIES,
            'signatures' => $signatures,
            'logoSrc' => public_path(self::LOGO),
            'sigSrc' => fn (SignatureMaster $sig) => $this->signaturePath($sig) ?? '',
        ])->render();
        // The handwritten Remarks line is a sized inline box on screen; mPDF sizes no inline box, so a rule of underscores.
        $html = preg_replace('#<span class="d-inline-block border-bottom border-dark"[^>]*>&nbsp;</span>#', str_repeat('_', 40), $html);
        // mPDF does not size an <img> from a descendant CSS rule: the emblem and signatures get theirs inline.
        $html = str_replace('alt="LBSNAA emblem"', 'alt="LBSNAA emblem" style="width: 18mm; height: auto;"', $html);
        $html = str_replace('alt="Signature of ', 'style="height: 12mm; width: auto; max-width: 40mm;" alt="Signature of ', $html);

        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tempDir,
            // Hindi headings (Phase-II, dummy): shape Devanagari with a font that has it.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'default_font' => 'dejavusans',
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 14,
            'margin_right' => 14,
        ]);
        $mpdf->SetTitle('Marksheet - '.$m['name']);
        $mpdf->SetAuthor('LBSNAA');
        $logo = public_path(self::LOGO);
        if (is_file($logo)) {
            $mpdf->SetWatermarkImage($logo, 0.12, [95, 95]);
            $mpdf->showWatermarkImage = true;
        }
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private, max-age=0',
        ]);
    }

    /** Local path of a signature image, or null when the file is gone. */
    private function signaturePath(?SignatureMaster $sig): ?string
    {
        if ($sig === null || (string) $sig->signature_path === '') {
            return null;
        }
        $disk = Storage::disk(SignatureMaster::DISK);

        return $disk->exists($sig->signature_path) ? $disk->path($sig->signature_path) : null;
    }
}
