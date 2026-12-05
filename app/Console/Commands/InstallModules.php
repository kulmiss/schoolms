<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\School;
use App\Modules\ModuleInstaller;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run after every deploy: new modules give their default rights to existing schools.
 * Safe to run many times.
 */
#[Signature('modules:install')]
#[Description('Give new modules\' default rights to every school (once per module).')]
final class InstallModules extends Command
{
    public function handle(ModuleInstaller $installer): int
    {
        $count = 0;

        School::query()->withTrashed()->orderBy('id')->each(function (School $school) use ($installer, &$count): void {
            $new = $installer->install($school);
            $count += count($new);

            if ($new !== []) {
                $this->line("{$school->code}: ".implode(', ', $new));
            }
        });

        $this->info("Installed $count module(s).");

        return self::SUCCESS;
    }
}
