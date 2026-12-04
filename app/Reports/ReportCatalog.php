<?php

declare(strict_types=1);

namespace App\Reports;

use App\Access\Access;
use App\Features\Features;
use App\Models\School;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The ready-made reports modules registered; a person sees those whose module is on and whose right they hold. */
final class ReportCatalog
{
    /** @var array<string, class-string<ReportDefinition>> */
    private array $reports = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<ReportDefinition>  $class
     */
    public function register(string $key, string $class): void
    {
        preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $key) === 1 || throw new InvalidArgumentException("Report key [$key] is not valid.");
        isset($this->reports[$key]) && throw new InvalidArgumentException("A report [$key] is already registered.");
        $this->reports[$key] = $class;
    }

    /**
     * @return array<string, ReportDefinition> key => report, in the order registered
     */
    public function for(School $school, User $viewer): array
    {
        $features = $this->container->make(Features::class);
        $access = $this->container->make(Access::class);
        $shown = [];

        foreach ($this->reports as $key => $class) {
            $report = $this->container->make($class);
            $report instanceof ReportDefinition && $report->key() === $key || throw new InvalidArgumentException("[$class] is not the report [$key].");

            if ($features->enabled($report->feature(), $school) && $access->can($viewer, $report->permission()) && $report->allows($viewer)) {
                $shown[$key] = $report;
            }
        }

        return $shown;
    }
}
