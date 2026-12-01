<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\School;
use Closure;

/**
 * Holds the school ("tenant") for the current request or job.
 *
 * Fail-closed: tenant models throw when queried without a school, unless the
 * code runs inside bypass() on purpose (platform admin, migrations, jobs that
 * loop over schools).
 */
final class CurrentSchool
{
    private ?int $id = null;

    private ?School $school = null;

    private int $bypassDepth = 0;

    public function set(School $school): void
    {
        $this->id = $school->getKey();
        $this->school = $school;
    }

    public function forget(): void
    {
        $this->id = null;
        $this->school = null;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }

    public function get(): ?School
    {
        return $this->school;
    }

    /**
     * @throws MissingSchoolContext
     */
    public function idOrFail(): int
    {
        return $this->id ?? throw new MissingSchoolContext;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run code with the school scope switched off. Use only for platform-level code.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function bypass(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    /**
     * Run code as another school, then restore the previous school.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(School $school, Closure $callback): mixed
    {
        $previousId = $this->id;
        $previousSchool = $this->school;
        $previousDepth = $this->bypassDepth;
        $this->bypassDepth = 0;
        $this->set($school);

        try {
            return $callback();
        } finally {
            $this->id = $previousId;
            $this->school = $previousSchool;
            $this->bypassDepth = $previousDepth;
        }
    }
}
