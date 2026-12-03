<?php

declare(strict_types=1);

namespace App\Notify;

use InvalidArgumentException;

/** What a notification says: a short title, a body, and where it opens in the app. */
final readonly class Message
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $url = null,
    ) {
        if (trim($title) === '' || mb_strlen($title) > 120) {
            throw new InvalidArgumentException('A notification title is 1 to 120 characters.');
        }

        if (trim($body) === '' || mb_strlen($body) > 1000) {
            throw new InvalidArgumentException('A notification body is 1 to 1000 characters.');
        }

        if ($url !== null && ! str_starts_with($url, '/')) {
            throw new InvalidArgumentException('A notification opens a page of the app (a path starting with "/").');
        }
    }
}
