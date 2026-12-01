<?php

declare(strict_types=1);

namespace App\RecycleBin;

use Carbon\CarbonImmutable;
use LogicException;

/**
 * The list of things that can be archived, restored and purged. Core types are added in
 * AppServiceProvider; modules add their own in their service provider.
 */
final class RecycleBin
{
    /** Archived rows are kept this many days, then purged (unless protected). */
    public const KEEP_DAYS = 30;

    /** @var array<string, RecycleType> */
    private array $types = [];

    public function register(RecycleType $type): void
    {
        if (isset($this->types[$type->key])) {
            throw new LogicException("Recycle type [{$type->key}] is already registered.");
        }

        $this->types[$type->key] = $type;
    }

    public function type(string $key): ?RecycleType
    {
        return $this->types[$key] ?? null;
    }

    /**
     * @return array<string, RecycleType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /** Rows archived at or before this moment are purged. */
    public static function purgeBefore(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(self::KEEP_DAYS);
    }
}
