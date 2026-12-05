<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\School;
use Illuminate\Database\Seeder;
use RuntimeException;

/** A tiny stand-in for DemoSeeder in the live demo reset tests (the real one takes minutes). */
final class TinyDemoSeeder extends Seeder
{
    public static bool $fail = false;

    public function run(): void
    {
        if (self::$fail) {
            throw new RuntimeException('Seeding broke.');
        }

        School::factory()->create(['name' => 'Sunrise Demo School', 'code' => 'DEMO', 'is_demo' => true]);
    }
}
