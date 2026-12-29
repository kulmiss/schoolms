<?php

declare(strict_types=1);

namespace App\Help;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The help centre (brief §3): short articles written as Markdown files in resources/help.
 *
 * Each file starts with a small header:
 *
 *     ---
 *     title: Take attendance
 *     summary: One line for the list.
 *     topic: teaching
 *     for: teacher
 *     order: 10
 *     video:
 *     ---
 *
 * "video" is the video slot: leave it empty, or put a YouTube video id (11 letters) and the
 * article shows the video. Raw HTML in the text is removed and only safe links are kept.
 */
final class HelpCentre
{
    public const TOPICS = [
        'start' => 'Getting started',
        'teaching' => 'Teaching',
        'money' => 'Money',
        'families' => 'Parents & students',
        'account' => 'Your account',
    ];

    public const AUDIENCES = ['everyone', 'owner', 'office', 'teacher', 'accountant', 'parent', 'student'];

    public function __construct(private readonly string $directory = '') {}

    /**
     * All articles, sorted by topic and order, without their text.
     *
     * @return list<array{slug: string, title: string, summary: string, topic: string, for: string, order: int, video: string|null}>
     */
    public function articles(): array
    {
        $list = [];

        foreach ($this->all() as $article) {
            unset($article['body']);
            $list[] = $article;
        }

        return $list;
    }

    /**
     * One article with its text as safe HTML, or null when there is no such article.
     *
     * @return array{slug: string, title: string, summary: string, topic: string, for: string, order: int, video: string|null, html: string}|null
     */
    public function find(string $slug): ?array
    {
        $article = $this->all()[$slug] ?? null;

        if ($article === null) {
            return null;
        }

        $html = Str::markdown($article['body'], [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
        unset($article['body']);

        return $article + ['html' => self::sizeImages($html)];
    }

    /**
     * Our own screenshots get their size (no layout shift), lazy loading after the first one and
     * sharper copies for sharp screens. Other images are left as they are.
     */
    public static function sizeImages(string $html): string
    {
        $first = true;

        return (string) preg_replace_callback('/<img src="(\/[a-z0-9\/-]+?)(-(\d+))?\.webp" alt="([^"]*)" \/>/', function (array $m) use (&$first): string {
            $file = public_path($m[1].$m[2].'.webp');

            if (! is_file($file) || ($size = getimagesize($file)) === false) {
                return $m[0];
            }

            [$width, $height] = $size;
            $phone = $height > $width;
            $sources = [];

            foreach ($phone ? [390, 780] : [560, 800, 1600] as $w) {
                if ($m[2] !== '' && is_file(public_path($m[1].'-'.$w.'.webp'))) {
                    $sources[] = $m[1].'-'.$w.'.webp '.$w.'w';
                }
            }

            // The first picture is usually on screen at once: load it straight away.
            $loading = $first ? '' : ' loading="lazy"';
            $first = false;

            return sprintf(
                '<img src="%s" alt="%s" width="%d" height="%d"%s%s decoding="async"%s />',
                e($m[1].$m[2].'.webp'),
                $m[4],
                $width,
                $height,
                $sources === [] ? '' : ' srcset="'.e(implode(', ', $sources)).'" sizes="'.($phone ? '256px' : '(min-width: 768px) 720px, 92vw').'"',
                $loading,
                $phone ? ' class="shot-phone"' : '',
            );
        }, $html);
    }

    /**
     * @return array<string, array{slug: string, title: string, summary: string, topic: string, for: string, order: int, video: string|null, body: string}>
     */
    private function all(): array
    {
        $directory = $this->directory !== '' ? $this->directory : resource_path('help');
        $load = function () use ($directory): array {
            $articles = [];

            foreach (glob($directory.'/*.md') ?: [] as $file) {
                $article = self::parse(basename($file, '.md'), (string) file_get_contents($file));
                $articles[$article['slug']] = $article;
            }

            uasort($articles, fn (array $a, array $b): int => [array_search($a['topic'], array_keys(self::TOPICS), true), $a['order'], $a['title']]
                <=> [array_search($b['topic'], array_keys(self::TOPICS), true), $b['order'], $b['title']]);

            return $articles;
        };

        if (! app()->environment('production')) {
            return $load();
        }

        // Cached in production, keyed by the files' names, sizes and times: an update with new or
        // changed articles is read again at once (no stale help after a deploy).
        $fingerprint = '';

        foreach (glob($directory.'/*.md') ?: [] as $file) {
            $fingerprint .= basename($file).':'.filesize($file).':'.filemtime($file).'|';
        }

        return Cache::remember('help.articles.'.md5($directory.'|'.$fingerprint), now()->addDay(), $load);
    }

    /**
     * @return array{slug: string, title: string, summary: string, topic: string, for: string, order: int, video: string|null, body: string}
     */
    public static function parse(string $slug, string $text): array
    {
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new \InvalidArgumentException("Help article file name [$slug] must be lowercase words joined by dashes.");
        }

        $text = str_replace("\r\n", "\n", $text);

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $text, $parts) !== 1) {
            throw new \InvalidArgumentException("Help article [$slug] has no header.");
        }

        $meta = [];

        foreach (explode("\n", $parts[1]) as $line) {
            if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $m) === 1) {
                $meta[$m[1]] = trim($m[2]);
            }
        }

        $title = $meta['title'] ?? '';
        $topic = $meta['topic'] ?? '';
        $for = $meta['for'] ?? 'everyone';
        $video = ($meta['video'] ?? '') === '' ? null : $meta['video'];

        if ($title === '' || ! array_key_exists($topic, self::TOPICS) || ! in_array($for, self::AUDIENCES, true)) {
            throw new \InvalidArgumentException("Help article [$slug] needs a title, a known topic and a known audience.");
        }

        if ($video !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $video) !== 1) {
            throw new \InvalidArgumentException("Help article [$slug]: video must be a YouTube video id (11 letters).");
        }

        return [
            'slug' => $slug,
            'title' => $title,
            'summary' => $meta['summary'] ?? '',
            'topic' => $topic,
            'for' => $for,
            'order' => (int) ($meta['order'] ?? 100),
            'video' => $video,
            'body' => trim($parts[2])."\n",
        ];
    }
}
