<?php

declare(strict_types=1);

namespace Database\Factories\Concerns;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;

trait ForCurrentSchool
{
    /**
     * Use the current school when one is selected, otherwise make a new school.
     *
     * @return int|Factory<School>
     */
    protected function currentSchoolOrNew(): int|Factory
    {
        return app(CurrentSchool::class)->id() ?? School::factory();
    }
}
