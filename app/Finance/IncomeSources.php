<?php

declare(strict_types=1);

namespace App\Finance;

use App\Features\Features;
use App\Models\School;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The income sources modules registered; only those whose module is on for the school are asked. */
final class IncomeSources
{
    /** @var array<string, class-string<IncomeSource>> module key => source */
    private array $sources = [];

    // Features is looked up only when asked: modules register here while the app starts.
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * @param  class-string<IncomeSource>  $source
     */
    public function register(string $module, string $source): void
    {
        if (isset($this->sources[$module])) {
            throw new InvalidArgumentException("An income source for [$module] is already registered.");
        }

        $this->sources[$module] = $source;
    }

    /**
     * @return list<IncomeSource>
     */
    public function for(School $school): array
    {
        $features = $this->container->make(Features::class);
        $on = [];

        foreach ($this->sources as $module => $class) {
            if ($features->enabled($module, $school)) {
                $source = $this->container->make($class);
                $source instanceof IncomeSource || throw new InvalidArgumentException("[$class] is not an income source.");
                $on[] = $source;
            }
        }

        return $on;
    }
}
