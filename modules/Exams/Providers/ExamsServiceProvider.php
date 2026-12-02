<?php

declare(strict_types=1);

namespace Modules\Exams\Providers;

use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Exams\Models\Exam;

/** Loads the Exams module: migrations, texts and routes (see docs/modules.md). */
final class ExamsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'exams';
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'exams');

        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'exam', model: Exam::class, label: 'recycle.types.exam', managePermission: 'exams.manage'));
    }
}
