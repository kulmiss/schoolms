<?php

declare(strict_types=1);

namespace App\Notify;

use InvalidArgumentException;

/**
 * What a notification says: a short title, a body, and where it opens in the app.
 *
 * Made with plain text (new Message), or with text keys (Message::lang) so each person reads it in
 * their own language: the keys are turned into text for each person when it is written.
 */
final readonly class Message
{
    public const TITLE_MAX = 120;

    public const BODY_MAX = 1000;

    /**
     * @param  array<string, string|int>  $params  values for the text keys (Message::lang only)
     */
    public function __construct(
        public string $title,
        public string $body,
        public ?string $url = null,
        public array $params = [],
        public bool $translate = false,
    ) {
        if (trim($title) === '' || (! $translate && mb_strlen($title) > self::TITLE_MAX)) {
            throw new InvalidArgumentException('A notification title is 1 to 120 characters.');
        }

        if (trim($body) === '' || (! $translate && mb_strlen($body) > self::BODY_MAX)) {
            throw new InvalidArgumentException('A notification body is 1 to 1000 characters.');
        }

        if ($url !== null && ! str_starts_with($url, '/')) {
            throw new InvalidArgumentException('A notification opens a page of the app (a path starting with "/").');
        }
    }

    /**
     * A message from text keys, read by each person in their own language.
     *
     * @param  array<string, string|int>  $params
     */
    public static function lang(string $titleKey, string $bodyKey, array $params = [], ?string $url = null): self
    {
        return new self($titleKey, $bodyKey, $url, $params, true);
    }

    /**
     * The title and body in one language. Translated text is cut to the limits, so a long name never
     * stops a notification.
     *
     * @return array{title: string, body: string}
     */
    public function render(string $locale): array
    {
        if (! $this->translate) {
            return ['title' => $this->title, 'body' => $this->body];
        }

        return [
            'title' => self::cut($this->text($this->title, $locale), self::TITLE_MAX),
            'body' => self::cut($this->text($this->body, $locale), self::BODY_MAX),
        ];
    }

    private function text(string $key, string $locale): string
    {
        $text = __($key, $this->params, $locale);

        return is_string($text) ? $text : $key;
    }

    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max - 1).'…';
    }
}
