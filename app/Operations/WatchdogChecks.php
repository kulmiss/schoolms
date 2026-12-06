<?php

declare(strict_types=1);

namespace App\Operations;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The watchdog's checks: the core ones and those modules register. */
final class WatchdogChecks
{
    /** @var array<string, class-string<WatchdogCheck>> */
    private array $checks = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<WatchdogCheck>  $class
     */
    public function register(string $key, string $class): void
    {
        isset($this->checks[$key]) && throw new InvalidArgumentException("A watchdog check [$key] is already registered.");
        $this->checks[$key] = $class;
    }

    /**
     * @return array<string, WatchdogCheck>
     */
    public function all(): array
    {
        $all = [];

        foreach ($this->checks as $key => $class) {
            $check = $this->container->make($class);
            $check instanceof WatchdogCheck || throw new InvalidArgumentException("[$class] is not a watchdog check.");
            $all[$key] = $check;
        }

        return $all;
    }
}
