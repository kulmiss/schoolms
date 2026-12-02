<?php

declare(strict_types=1);

namespace App\Pdf;

use LogicException;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * PDFs with mPDF (brief). It handles Amharic (Ge'ez), Arabic and other scripts by itself.
 * Licence GPL-2.0 (Q28): used on the server only; another renderer can replace it.
 */
final class MpdfRenderer implements PdfRenderer
{
    /**
     * Paper sizes; CR80 is the plastic card size (ID cards), in millimetres. A custom size must
     * be given tall-first: mPDF turns a wide-first size the wrong way round when asked for
     * portrait or landscape (checked in tests/Unit/Pdf/MpdfRendererTest).
     */
    private const PAPER = ['A4' => 'A4', 'Letter' => 'Letter', 'CR80' => [54.0, 85.6]];

    /** Till-roll width (80 mm receipts) and the long page used to measure one first, in millimetres. */
    private const ROLL_WIDTH = 80.0;

    private const ROLL_PROBE = 1000.0;

    /** Space kept free around a sheet of cards, in millimetres (most printers cannot print there). */
    private const SHEET_MARGIN = 8.0;

    public function render(array $pages, string $paper = 'A4', string $title = '', bool $landscape = false): string
    {
        if ($paper === 'R80') {
            return $this->roll($pages, $title);
        }

        $pdf = new Mpdf([
            'tempDir' => $this->tempDir(),
            'format' => self::PAPER[$paper],
            'orientation' => $landscape ? 'L' : 'P',
            // Cards are printed edge to edge: their layouts keep their own space.
            'margin_left' => $paper === 'CR80' ? 0 : 12,
            'margin_right' => $paper === 'CR80' ? 0 : 12,
            'margin_top' => $paper === 'CR80' ? 0 : 12,
            'margin_bottom' => $paper === 'CR80' ? 0 : 12,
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

    /**
     * Till-roll pages (80 mm receipts): each page is measured first, then printed exactly that long,
     * so the printer does not feed blank paper.
     *
     * @param  list<string>  $pages
     */
    private function roll(array $pages, string $title): string
    {
        $options = fn (float $height): array => ['tempDir' => $this->tempDir(), 'format' => [self::ROLL_WIDTH, $height], 'orientation' => 'P',
            'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4, 'margin_header' => 0, 'margin_footer' => 0,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'default_font' => 'dejavusans'];
        $heights = [];

        foreach ($pages as $html) {
            $probe = new Mpdf($options(self::ROLL_PROBE));
            $probe->WriteHTML($html);
            // Never shorter than the paper is wide: mPDF would turn the page sideways.
            $heights[] = max(self::ROLL_WIDTH + 1, ceil($probe->y + 6));
        }

        $pdf = new Mpdf($options($heights[0] ?? self::ROLL_WIDTH + 1));
        $pdf->SetTitle($title);
        $pdf->SetCreator('SchoolMS');

        foreach ($pages as $i => $html) {
            if ($i > 0) {
                $pdf->AddPageByArray(['sheet-size' => [self::ROLL_WIDTH, $heights[$i]], 'orientation' => 'P']);
            }

            $pdf->WriteHTML($html);
        }

        return $pdf->Output('', 'S');
    }

    public function sheets(string $pdf, string $paper = 'A4', bool $twoSided = false, string $title = ''): string
    {
        $sheet = new Mpdf(['tempDir' => $this->tempDir(), 'format' => self::PAPER[$paper],
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0]);
        $sheet->SetTitle($title);
        $sheet->SetCreator('SchoolMS');
        $count = $sheet->setSourceFile(StreamReader::createByString($pdf));

        if ($twoSided && $count % 2 !== 0) {
            throw new LogicException('Two-sided cards need a front and a back for every card.');
        }

        $size = $sheet->getTemplateSize($sheet->importPage(1));

        if (! is_array($size)) {
            throw new LogicException('The cards could not be read.');
        }

        [$w, $h] = [(float) $size['width'], (float) $size['height']];
        [$pageW, $pageH] = [$sheet->w, $sheet->h];
        $cols = max(1, (int) floor(($pageW - 2 * self::SHEET_MARGIN) / $w));
        $rows = max(1, (int) floor(($pageH - 2 * self::SHEET_MARGIN) / $h));
        $x0 = ($pageW - $cols * $w) / 2;
        $y0 = ($pageH - $rows * $h) / 2;
        $step = $twoSided ? 2 : 1;
        $cards = range(1, $count, $step);
        $sheet->SetDrawColor(190, 190, 190);
        $sheet->SetLineWidth(0.1);

        foreach (array_chunk($cards, $cols * $rows) as $index => $chunk) {
            foreach ($twoSided ? [0, 1] : [0] as $side) {
                if ($index > 0 || $side > 0) {
                    $sheet->AddPage();
                }

                foreach ($chunk as $i => $front) {
                    $col = $i % $cols;
                    // The back of a card is behind its front: mirrored left-right on the other side.
                    $x = $x0 + ($side === 1 ? $cols - 1 - $col : $col) * $w;
                    $y = $y0 + intdiv($i, $cols) * $h;
                    $sheet->useTemplate($sheet->importPage($front + $side), $x, $y, $w, $h);
                    $sheet->Rect($x, $y, $w, $h);
                }
            }
        }

        return $sheet->Output('', 'S');
    }

    private function tempDir(): string
    {
        $dir = storage_path('framework/mpdf');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }
}
