<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

/** Makes a PDF from a view. It never fetches anything from the internet. */
final class Pdf
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function make(string $view, array $data, string $paper = 'a4', string $direction = 'portrait'): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans'); // It has the rupee sign.
        $options->setFontDir(storage_path('framework/cache'));
        $options->setFontCache(storage_path('framework/cache'));
        $options->setTempDir(sys_get_temp_dir());
        $options->setIsFontSubsettingEnabled(true);

        $pdf = new Dompdf($options);
        $pdf->setPaper($paper, $direction);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function response(string $bytes, string $name): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $name).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
