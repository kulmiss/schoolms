<?php

declare(strict_types=1);

namespace Tests\Unit\Tenancy;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use App\Tenancy\MissingSchoolContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CurrentSchoolTest extends TestCase
{
    private function school(int $id): School
    {
        $school = new School;
        $school->id = $id;

        return $school;
    }

    public function test_starts_empty_and_fails_closed(): void
    {
        $context = new CurrentSchool;

        $this->assertFalse($context->has());
        $this->assertNull($context->id());
        $this->expectException(MissingSchoolContext::class);
        $context->idOrFail();
    }

    public function test_bypass_is_nested_and_always_restored(): void
    {
        $context = new CurrentSchool;

        $context->bypass(function () use ($context): void {
            $context->bypass(fn () => $this->assertTrue($context->isBypassed()));
            $this->assertTrue($context->isBypassed());
        });
        $this->assertFalse($context->isBypassed());

        try {
            $context->bypass(fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }
        $this->assertFalse($context->isBypassed());
    }

    public function test_run_as_switches_and_restores_even_after_an_error(): void
    {
        $context = new CurrentSchool;
        $context->set($this->school(1));

        $seen = $context->runAs($this->school(2), fn () => $context->id());
        $this->assertSame(2, $seen);
        $this->assertSame(1, $context->id());

        try {
            $context->runAs($this->school(3), fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }
        $this->assertSame(1, $context->id());
    }

    public function test_run_as_turns_off_bypass_inside_and_restores_it(): void
    {
        $context = new CurrentSchool;

        $context->bypass(function () use ($context): void {
            $context->runAs($this->school(5), fn () => $this->assertFalse($context->isBypassed()));
            $this->assertTrue($context->isBypassed());
        });
    }
}
