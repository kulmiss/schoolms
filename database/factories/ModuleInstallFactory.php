<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ModuleInstall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModuleInstall>
 */
class ModuleInstallFactory extends Factory
{
    protected $model = ModuleInstall::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'module_key' => 'm'.fake()->unique()->numerify('######'),
            'version' => '1.0.0',
        ];
    }
}
