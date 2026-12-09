<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Features\Features;
use App\Models\School;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The dashboard boxes modules registered; only those whose module (or feature) is on for the school are asked. */
final class DashboardWidgets
{
    /** @var array<string, array{feature: string|null, class: class-string<DashboardWidget>}> */
    private array $widgets = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  string  $key  e.g. "attendance.today"
     * @param  string|null  $feature  the module that must be on; null for a core box (always on)
     * @param  class-string<DashboardWidget>  $class
     */
    public function register(string $key, ?string $feature, string $class): void
    {
        preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $key) === 1 || throw new InvalidArgumentException("Dashboard widget key [$key] is not valid.");
        isset($this->widgets[$key]) && throw new InvalidArgumentException("A dashboard widget [$key] is already registered.");
        $this->widgets[$key] = ['feature' => $feature, 'class' => $class];
    }

    /**
     * @return array<string, DashboardWidget> key => widget, in page order
     */
    public function for(School $school): array
    {
        $features = $this->container->make(Features::class);
        $on = [];

        foreach ($this->widgets as $key => $source) {
            if ($source['feature'] === null || $features->enabled($source['feature'], $school)) {
                $widget = $this->container->make($source['class']);
                $widget instanceof DashboardWidget || throw new InvalidArgumentException("[{$source['class']}] is not a dashboard widget.");
                $on[$key] = $widget;
            }
        }

        uasort($on, fn (DashboardWidget $a, DashboardWidget $b): int => $a->order() <=> $b->order());

        return $on;
    }
}
