<?php

declare(strict_types=1);

namespace Modules\Finance\Providers;

use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Finance\Models\FinanceCategory;

final class FinanceServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'finance';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(RecycleBin::class)->register(new RecycleType(key: 'finance_category', model: FinanceCategory::class,
            label: 'recycle.types.finance_category', managePermission: 'finance.record'));
    }
}
