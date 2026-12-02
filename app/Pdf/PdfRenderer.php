<?php

declare(strict_types=1);

namespace App\Pdf;

/** Turns HTML pages into one PDF (report cards, certificates, ID cards). */
interface PdfRenderer
{
    /**
     * @param  list<string>  $pages  HTML of each page (each starts on a new sheet)
     * @param  'A4'|'Letter'|'CR80'|'R80'  $paper  R80 = an 80 mm till roll; each page is as long as its content
     * @param  bool  $landscape  sideways sheets (certificates)
     */
    public function render(array $pages, string $paper = 'A4', string $title = '', bool $landscape = false): string;

    /**
     * Puts the pages of a small-paper PDF (ID cards) on sheets to cut out, with thin cut lines.
     * With $twoSided the pages come as front, back, front, back…: each sheet of fronts is
     * followed by a sheet of the same cards' backs, mirrored left-right, so a two-sided print
     * (long-edge flip) lines up.
     *
     * @param  'A4'|'Letter'  $paper
     */
    public function sheets(string $pdf, string $paper = 'A4', bool $twoSided = false, string $title = ''): string;
}
