<?php

declare(strict_types=1);

namespace App\Pdf;

use Mpdf\Mpdf;

/**
 * PDFs with mPDF (brief). It handles Amharic (Ge'ez), Arabic and other scripts by itself.
 * Licence GPL-2.0 (Q28): used on the server only; another renderer can replace it.
 */
final class MpdfRenderer implements PdfRenderer
{
    /** Paper sizes in millimetres; CR80 is the plastic card size (ID cards). */
    private const PAPER = ['A4' => 'A4', 'Letter' => 'Letter', 'CR80' => [85.6, 54.0]];

    public function render(array $pages, string $paper = 'A4', string $title = '', bool $landscape = false): string
    {
        $dir = storage_path('framework/mpdf');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $pdf = new Mpdf([
            'tempDir' => $dir,
            'format' => self::PAPER[$paper],
            'orientation' => $landscape ? 'L' : 'P',
            'margin_left' => $paper === 'CR80' ? 3 : 12,
            'margin_right' => $paper === 'CR80' ? 3 : 12,
            'margin_top' => $paper === 'CR80' ? 3 : 12,
            'margin_bottom' => $paper === 'CR80' ? 3 : 12,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'default_font' => 'dejavusans',
        ]);
        $pdf->SetTitle($title);
        $pdf->SetCreator('SchoolMS');

        foreach ($pages as $i => $html) {
            if ($i > 0) {
                $pdf->AddPage();
            }

            $pdf->WriteHTML($html);
        }

        return $pdf->Output('', 'S');
    }
}
