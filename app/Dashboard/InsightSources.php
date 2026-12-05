<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Features\Features;
use App\Models\School;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The insight sources modules registered; only those whose module is on for the school are asked. */
final class InsightSources
{
    /** @var array<string, array{feature: string, class: class-string<InsightSource>}> */
    private array $sources = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<InsightSource>  $class
     */
    public function register(string $key, string $feature, string $class): void
    {
        isset($this->sources[$key]) && throw new InvalidArgumentException("An insight source [$key] is already registered.");
        $this->sources[$key] = ['feature' => $feature, 'class' => $class];
    }

    /**
     * @return list<InsightSource>
     */
    public function for(School $school): array
    {
        $features = $this->container->make(Features::class);
        $on = [];

        foreach ($this->sources as $source) {
            if ($features->enabled($source['feature'], $school)) {
                $made = $this->container->make($source['class']);
                $made instanceof InsightSource || throw new InvalidArgumentException("[{$source['class']}] is not an insight source.");
                $on[] = $made;
            }
        }

        return $on;
    }
}
