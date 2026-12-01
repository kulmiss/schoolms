<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Closure;

trait InteractsWithSchools
{
    protected function context(): CurrentSchool
    {
        return app(CurrentSchool::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeSchool(array $attributes = []): School
    {
        return School::factory()->create($attributes);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inSchool(School $school, Closure $callback): mixed
    {
        return $this->context()->runAs($school, $callback);
    }

    protected function memberOf(School $school, ?User $user = null, string $status = Membership::STATUS_ACTIVE): User
    {
        $user ??= User::factory()->create();

        $this->inSchool($school, fn () => Membership::factory()->create([
            'user_id' => $user->id,
            'status' => $status,
        ]));

        return $user;
    }
}
