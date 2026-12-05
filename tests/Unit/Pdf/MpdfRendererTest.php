<?php

declare(strict_types=1);

namespace Tests\Unit\Pdf;

use App\Pdf\MpdfRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MpdfRendererTest extends TestCase
{
    /**
     * @return array<string, array{0: 'A4'|'Letter'|'CR80', 1: bool, 2: float, 3: float}>
     */
    public static function sizes(): array
    {
        // Points (1 mm = 2.8346 pt).
        return [
            'A4 upright' => ['A4', false, 595.28, 841.89],
            'A4 sideways' => ['A4', true, 841.89, 595.28],
            'Letter sideways' => ['Letter', true, 792.0, 612.0],
            'card upright' => ['CR80', false, 153.07, 242.65],
            'card sideways' => ['CR80', true, 242.65, 153.07],
        ];
    }

    /**
     * @param  'A4'|'Letter'|'CR80'  $paper
     */
    #[DataProvider('sizes')]
    public function test_every_page_has_the_asked_size_and_direction(string $paper, bool $landscape, float $width, float $height): void
    {
        $pdf = app(MpdfRenderer::class)->render(['<p>front</p>', '<p>back</p>'], $paper, 'Test', $landscape);
        preg_match_all('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $boxes, PREG_SET_ORDER);

        $this->assertNotEmpty($boxes);
        foreach ($boxes as $box) {
            $this->assertEqualsWithDelta($width, (float) $box[1], 0.1);
            $this->assertEqualsWithDelta($height, (float) $box[2], 0.1);
        }
        $this->assertSame(2, preg_match_all('#/Type /Page[^s]#', $pdf));
    }

    /**
     * @return array<string, array{0: bool, 1: int, 2: 'A4'|'Letter', 3: bool, 4: int}>
     */
    public static function sheetsOf(): array
    {
        return [
            // 10 sideways cards fit on A4 (2 × 5): 11 cards need 2 sheets of fronts + 2 of backs.
            'sideways on A4, two-sided' => [true, 11, 'A4', true, 4],
            'sideways on A4, fronts only' => [true, 10, 'A4', false, 1],
            // 9 upright cards fit (3 × 3).
            'upright on A4' => [false, 10, 'A4', false, 2],
            // Letter is shorter: 8 sideways cards (2 × 4).
            'sideways on Letter' => [true, 9, 'Letter', false, 2],
        ];
    }

    /**
     * @param  'A4'|'Letter'  $paper
     */
    #[DataProvider('sheetsOf')]
    public function test_cards_are_put_on_sheets_to_cut_out(bool $landscape, int $pages, string $paper, bool $twoSided, int $sheets): void
    {
        $renderer = app(MpdfRenderer::class);
        $cards = $renderer->render(array_map(fn (int $i): string => "<p>card $i</p>", range(1, $pages * ($twoSided ? 2 : 1))), 'CR80', '', $landscape);
        $pdf = $renderer->sheets($cards, $paper, $twoSided, 'Cards');

        $this->assertSame($sheets, preg_match_all('#/Type /Page[^s]#', $pdf));
        $this->assertSame(1, preg_match('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $box));
        $this->assertEqualsWithDelta($paper === 'A4' ? 595.28 : 612.0, (float) ($box[1] ?? 0), 0.1);
    }

    public function test_two_sided_cards_need_a_back_for_every_front(): void
    {
        $renderer = app(MpdfRenderer::class);
        $this->expectException(\LogicException::class);
        $renderer->sheets($renderer->render(['a', 'b', 'c'], 'CR80'), 'A4', true);
    }

    public function test_till_roll_pages_are_as_long_as_their_content(): void
    {
        $renderer = app(MpdfRenderer::class);
        $short = '<p>Receipt</p>';
        $long = str_repeat('<p>Line</p>', 60);
        $pdf = $renderer->render([$short, $long], 'R80', 'Receipts');
        preg_match_all('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $boxes, PREG_SET_ORDER);

        $this->assertSame(2, preg_match_all('#/Type /Page[^s]#', $pdf));
        $widths = array_unique(array_map(fn (array $b): string => (string) round((float) $b[1], 1), $boxes));
        $this->assertSame(['226.8'], array_values($widths));
        $heights = array_map(fn (array $b): float => (float) $b[2], $boxes);
        // The short receipt is not a long strip of blank paper; the long one is longer.
        $this->assertLessThan(300.0, min($heights));
        $this->assertGreaterThan(min($heights) * 2, max($heights));
    }
}
