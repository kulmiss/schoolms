<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Plans come from the migrations. Locally (and on the demo database) add the demo school.
     * In production this seeds nothing: real schools sign up themselves.
     */
    public function run(): void
    {
        if (DemoSeeder::allowed()) {
            $this->call(DemoSeeder::class);
        }
    }
}
