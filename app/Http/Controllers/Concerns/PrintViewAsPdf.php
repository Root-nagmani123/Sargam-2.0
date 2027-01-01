<?php

namespace App\Http\Controllers\Concerns;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Support\LogSafe;
use Symfony\Component\HttpFoundation\Response;

/**
 * Print sheet or PDF from one view: the page's Print link opens the sheet, the same
 * link with ?format=pdf downloads it as a PDF, so the two cannot drift apart.
 *
 * The print views call window.print() on load and load their logos by URL; for the
 * PDF the call is dropped and the logos are read from public/ instead.
 */
trait PrintViewAsPdf
{
    protected function printOrPdf(Request $request, View $view, string $slug, string $orientation = 'landscape'): Response
    {
        if ($request->query('format') !== 'pdf') {
            return response($view->render());
        }

        Log::info('Club/ Society PDF export', LogSafe::context([
            'actor' => optional(auth()->user())->getKey(),
            'slug'  => $slug,
            'ip'    => $request->ip(),
        ]));

        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $html = preg_replace('/\sonload="window\.print\(\);?"/i', '', $view->render());
        $html = str_replace(rtrim(asset(''), '/') . '/', str_replace('\\', '/', public_path()) . '/', $html);
        if (! extension_loaded('gd')) {
            // DomPDF cannot read a PNG without GD; a PDF without the logos beats no PDF.
            $html = preg_replace('/<img\b[^>]*>/i', '', $html);
        }

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4', $orientation === 'portrait' ? 'portrait' : 'landscape')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled'         => false,
                'isRemoteEnabled'      => false,
                'chroot'               => public_path(),
            ]);

        return $pdf->download($slug . '_' . now()->format('YmdHis') . '.pdf');
    }
}
