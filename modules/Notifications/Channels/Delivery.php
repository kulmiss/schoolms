<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

/** What happened to one delivery. */
final readonly class Delivery
{
    private function __construct(
        public string $status,
        public ?string $note = null,
    ) {}

    public static function sent(?string $note = null): self
    {
        return new self('sent', $note);
    }

    /** Could be tried again later (e.g. the provider was down). */
    public static function retry(string $note): self
    {
        return new self('retry', $note);
    }

    /** Will never work (e.g. a wrong number). */
    public static function failed(string $note): self
    {
        return new self('failed', $note);
    }

    /** Not sent on purpose (e.g. no credits, the person has no phone). */
    public static function skipped(string $note): self
    {
        return new self('skipped', $note);
    }
}
