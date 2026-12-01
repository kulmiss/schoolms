<?php

declare(strict_types=1);

namespace Modules\Students\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Students\Models\Student;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_no' => 'S-'.fake()->unique()->numerify('######'), 'first_name' => fake()->firstName(), 'last_name' => fake()->lastName(), 'gender' => fake()->randomElement(['female', 'male']), 'date_of_birth' => '2016-05-04', 'status' => 'active', 'admitted_on' => '2026-09-01'];
    }
}
