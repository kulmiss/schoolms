<?php

declare(strict_types=1);

namespace App\Portal;

use App\Features\Features;
use App\Models\School;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The portal cards modules registered; only those whose module (or feature) is on for the school are asked. */
final class PortalCards
{
    /** @var array<string, array{feature: string, class: class-string<PortalCard>}> card key => source */
    private array $cards = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  string  $key  e.g. "fees.owed"
     * @param  string  $feature  module or feature that must be on
     * @param  class-string<PortalCard>  $card
     */
    public function register(string $key, string $feature, string $card): void
    {
        if (isset($this->cards[$key])) {
            throw new InvalidArgumentException("A portal card [$key] is already registered.");
        }

        $this->cards[$key] = ['feature' => $feature, 'class' => $card];
    }

    /**
     * @return array<string, PortalCard> key => card, in page order
     */
    public function for(School $school): array
    {
        $features = $this->container->make(Features::class);
        $on = [];

        foreach ($this->cards as $key => $source) {
            if ($features->enabled($source['feature'], $school)) {
                $card = $this->container->make($source['class']);
                $card instanceof PortalCard || throw new InvalidArgumentException("[{$source['class']}] is not a portal card.");
                $on[$key] = $card;
            }
        }

        uasort($on, fn (PortalCard $a, PortalCard $b): int => $a->order() <=> $b->order());

        return $on;
    }
}
