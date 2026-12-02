<?php

declare(strict_types=1);

namespace App\Pdf;

/** Turns HTML pages into one PDF (report cards, certificates, ID cards). */
interface PdfRenderer
{
    /**
     * @param  list<string>  $pages  HTML of each page (each starts on a new sheet)
     * @param  'A4'|'Letter'|'CR80'  $paper
     * @param  bool  $landscape  sideways sheets (certificates)
     */
    public function render(array $pages, string $paper = 'A4', string $title = '', bool $landscape = false): string;
}
