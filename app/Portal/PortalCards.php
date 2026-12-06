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
    public const AUDIENCES = ['parent', 'student'];

    /** @var array<string, array{feature: string, class: class-string<PortalCard>, audiences: list<string>}> card key => source */
    private array $cards = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  string  $key  e.g. "fees.owed"
     * @param  string  $feature  module or feature that must be on
     * @param  class-string<PortalCard>  $card
     * @param  list<string>  $audiences  who sees it: parents, students (their own page)
     */
    public function register(string $key, string $feature, string $card, array $audiences = ['parent']): void
    {
        if (isset($this->cards[$key])) {
            throw new InvalidArgumentException("A portal card [$key] is already registered.");
        }

        if ($audiences === [] || array_diff($audiences, self::AUDIENCES) !== []) {
            throw new InvalidArgumentException("Portal card [$key] has an unknown audience.");
        }

        $this->cards[$key] = ['feature' => $feature, 'class' => $card, 'audiences' => $audiences];
    }

    /**
     * @return array<string, PortalCard> key => card, in page order
     */
    public function for(School $school, string $audience = 'parent'): array
    {
        $features = $this->container->make(Features::class);
        $on = [];

        foreach ($this->cards as $key => $source) {
            if (in_array($audience, $source['audiences'], true) && $features->enabled($source['feature'], $school)) {
                $card = $this->container->make($source['class']);
                $card instanceof PortalCard || throw new InvalidArgumentException("[{$source['class']}] is not a portal card.");
                $on[$key] = $card;
            }
        }

        uasort($on, fn (PortalCard $a, PortalCard $b): int => $a->order() <=> $b->order());

        return $on;
    }
}
