<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClosureRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClosureRequest>
 */
class ClosureRequestFactory extends Factory
{
    protected $model = ClosureRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['reason' => 'We are merging with another school.', 'status' => ClosureRequest::OPEN];
    }
}
