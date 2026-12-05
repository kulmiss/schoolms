<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Access\Access;
use App\Features\Features;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * The "Getting started" checklist (brief §3): a few first steps for each person, done or not.
 * The core and the modules register steps; a step shows only when its module is on and the
 * person has its right (in any branch). "Done" is worked out from real data, so ticking is never needed.
 */
final class OnboardingSteps
{
    /** Who a step is for: anyone with the right, or only staff / only the owner. */
    public const ANYONE = 'anyone';

    public const STAFF = 'staff';

    public const OWNER = 'owner';

    /** @var array<string, array{feature: string|null, permission: string|null, who: string, link: string, order: int, done: Closure(User, Membership, School): bool}> */
    private array $steps = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  string  $key  e.g. "attendance.take"; the app shows the text "onboarding.steps.<key>"
     * @param  string|null  $feature  the module that must be on; null for a core step
     * @param  Closure(User, Membership, School): bool  $done  runs inside the school
     */
    public function register(string $key, ?string $feature, ?string $permission, string $who, string $link, int $order, Closure $done): void
    {
        preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $key) === 1 || throw new InvalidArgumentException("Onboarding step key [$key] is not valid.");
        isset($this->steps[$key]) && throw new InvalidArgumentException("An onboarding step [$key] is already registered.");
        in_array($who, [self::ANYONE, self::STAFF, self::OWNER], true) || throw new InvalidArgumentException("Unknown audience [$who].");
        str_starts_with($link, '/') || throw new InvalidArgumentException('An onboarding link starts with "/".');
        $this->steps[$key] = ['feature' => $feature, 'permission' => $permission, 'who' => $who, 'link' => $link, 'order' => $order, 'done' => $done];
    }

    /**
     * The person's steps in order, inside the current school.
     *
     * @return list<array{key: string, link: string, done: bool}>
     */
    public function for(User $user, Membership $membership, School $school): array
    {
        $features = $this->container->make(Features::class);
        $access = $this->container->make(Access::class);
        $isOwner = $school->owner_id === $user->id;
        $isStaff = $isOwner || $access->isStaff($user);
        $steps = $this->steps;
        uasort($steps, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $list = [];

        foreach ($steps as $key => $step) {
            $fits = match ($step['who']) {
                self::OWNER => $isOwner,
                self::STAFF => $isStaff,
                default => true,
            };

            if (! $fits
                || ($step['feature'] !== null && ! $features->enabled($step['feature'], $school))
                || ($step['permission'] !== null && $access->branchesFor($user, $step['permission']) === [])) {
                continue;
            }

            $list[] = ['key' => $key, 'link' => $step['link'], 'done' => ($step['done'])($user, $membership, $school)];
        }

        return $list;
    }
}
