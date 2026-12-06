<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Pdf\PdfRenderer;
use App\Schools\SchoolDates;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Exams\Models\ReportCard;

/** Report cards as one PDF in the school's template and paper (staff screen and parent portal). */
final class ReportCardPdf
{
    public function __construct(
        private readonly ReportCards $cards,
        private readonly PdfRenderer $pdf,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @param  Collection<int, ReportCard>  $cards
     */
    public function response(Collection $cards, string $name): Response
    {
        $school = $this->context->get() ?? abort(403);
        $template = (string) $this->settings->get('exams.report_template');
        $paper = (string) $this->settings->get('exams.paper');
        $dates = fn (string $iso): string => SchoolDates::day($school, $iso);
        $pages = array_values($cards->map(fn (ReportCard $card): string => view('exams::report-cards.card',
            ['c' => $this->cards->content($card), 'template' => $template, 'dates' => $dates])->render())->all());

        return response($this->pdf->render($pages, $paper === 'Letter' ? 'Letter' : 'A4', (string) __('Report cards')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug(str_replace('/', ' ', $name)).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
