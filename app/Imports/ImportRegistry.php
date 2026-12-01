<?php

declare(strict_types=1);

namespace App\Imports;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Importers added by modules (students, parents, staff, ...). Modules register class names;
 * an importer is made only when an import needs it (never at start-up).
 */
final class ImportRegistry
{
    /** @var array<string, class-string<Importer>> */
    private array $classes = [];

    /** @var array<string, int> */
    private array $order = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<Importer>  $class
     * @param  int  $order  smaller first in lists
     */
    public function register(string $key, string $class, int $order = 100): void
    {
        $this->classes[$key] = $class;
        $this->order[$key] = $order;
    }

    public function get(string $key): ?Importer
    {
        return isset($this->classes[$key]) ? $this->make($this->classes[$key]) : null;
    }

    /**
     * @return list<Importer>
     */
    public function all(): array
    {
        $keys = array_keys($this->classes);
        usort($keys, fn (string $a, string $b): int => [$this->order[$a], $a] <=> [$this->order[$b], $b]);

        return array_map(fn (string $key): Importer => $this->make($this->classes[$key]), $keys);
    }

    /**
     * @param  class-string<Importer>  $class
     */
    private function make(string $class): Importer
    {
        $importer = $this->container->make($class);

        if (! $importer instanceof Importer) {
            throw new InvalidArgumentException("[$class] is not an importer.");
        }

        return $importer;
    }
}
