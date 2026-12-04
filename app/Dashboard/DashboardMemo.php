<?php

declare(strict_types=1);

namespace App\Dashboard;

use Closure;

/**
 * Lets boxes of one dashboard share a heavy result (e.g. this year's fees by class) instead of working it out
 * twice. The dashboard empties it before and after each build, so nothing is kept between requests.
 */
final class DashboardMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public function remember(string $key, Closure $make): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $make();
        }

        return $this->values[$key];
    }

    public function flush(): void
    {
        $this->values = [];
    }
}
