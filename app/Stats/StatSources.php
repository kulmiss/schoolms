<?php

declare(strict_types=1);

namespace App\Stats;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** The stat sources modules registered. Registering also listens to the records each source watches. */
final class StatSources
{
    /** @var array<string, StatSource> */
    private array $sources = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<StatSource>  $class
     */
    public function register(string $class): void
    {
        $source = $this->container->make($class);
        $source instanceof StatSource || throw new InvalidArgumentException("[$class] is not a stat source.");
        $key = $source->key();
        preg_match('/^[a-z][a-z0-9_.]{0,29}$/', $key) === 1 || throw new InvalidArgumentException("Stat source key [$key] is not valid.");
        isset($this->sources[$key]) && throw new InvalidArgumentException("A stat source [$key] is already registered.");
        $this->sources[$key] = $source;

        foreach ($source->watches() as $model => $days) {
            $stale = function (Model $record) use ($key, $days): void {
                $this->container->make(Stats::class)->stale($key, (int) $record->getAttribute('school_id'), $days($record));
            };
            $model::saved($stale);
            $model::deleted($stale);
        }
    }

    public function get(string $key): StatSource
    {
        return $this->sources[$key] ?? throw new InvalidArgumentException("Unknown stat source [$key].");
    }

    /**
     * @return array<string, StatSource>
     */
    public function all(): array
    {
        return $this->sources;
    }

    public function has(string $key): bool
    {
        return isset($this->sources[$key]);
    }
}
