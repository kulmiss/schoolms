<?php

declare(strict_types=1);

namespace App\Activity;

/**
 * Result of checking one school's activity chain.
 */
final readonly class ChainCheck
{
    /**
     * @param  string|null  $problem  gap | link | hash | head
     */
    public function __construct(
        public int $checked,
        public ?int $brokenAt = null,
        public ?string $problem = null,
    ) {}

    public function ok(): bool
    {
        return $this->problem === null;
    }

    /**
     * @return array{ok: bool, checked: int, broken_at: int|null, problem: string|null}
     */
    public function toArray(): array
    {
        return ['ok' => $this->ok(), 'checked' => $this->checked, 'broken_at' => $this->brokenAt, 'problem' => $this->problem];
    }
}
