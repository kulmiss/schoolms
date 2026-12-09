<?php

declare(strict_types=1);

namespace Modules\Imports\Providers;

use App\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Imports\Console\PurgeImportBatches;

final class ImportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'imports';
    }

    public function boot(): void
    {
        parent::boot();

        $this->commands([PurgeImportBatches::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('imports:purge')->hourly()->withoutOverlapping()->onOneServer();
        });
    }
}
