<?php

declare(strict_types=1);

namespace Modules\Behaviour\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Behaviour\Models\BehaviourCategory;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Students\Models\Student;

/**
 * @extends Factory<BehaviourRecord>
 */
class BehaviourRecordFactory extends Factory
{
    protected $model = BehaviourRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'category_id' => BehaviourCategory::factory(), 'kind' => 'merit', 'happened_on' => '2026-10-20',
            'shared' => true, 'tell_parents' => false];
    }
}
