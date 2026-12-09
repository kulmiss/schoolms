<?php

declare(strict_types=1);

namespace App\Search;

use App\Models\User;
use Closure;

/**
 * Global search (Ctrl+K). The core and each module add providers; each provider
 * checks its own permission and searches only the current school.
 */
final class SearchRegistry
{
    /** @var array<string, Closure(User, string): list<array{id: string, title: string, subtitle: string|null, url: string}>> */
    private array $providers = [];

    /**
     * @param  Closure(User, string): list<array{id: string, title: string, subtitle: string|null, url: string}>  $provider
     */
    public function register(string $group, Closure $provider): void
    {
        $this->providers[$group] = $provider;
    }

    /**
     * @return list<array{group: string, items: list<array{id: string, title: string, subtitle: string|null, url: string}>}>
     */
    public function search(User $user, string $query): array
    {
        $results = [];

        foreach ($this->providers as $group => $provider) {
            $items = array_slice($provider($user, $query), 0, 8);

            if ($items !== []) {
                $results[] = ['group' => $group, 'items' => $items];
            }
        }

        return $results;
    }
}
