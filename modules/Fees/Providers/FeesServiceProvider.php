<?php

declare(strict_types=1);

namespace Modules\Fees\Providers;

use App\Modules\ModuleServiceProvider;
use App\Money\MoneyInUse;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Fees\Charges;
use Modules\Fees\FeesMoneyInUse;
use Modules\Fees\Models\FeeType;
use Modules\Students\Models\Enrollment;

/** Loads the Fees module: migrations, texts, routes, and its plug-ins into the core. */
final class FeesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'fees';
    }

    public function register(): void
    {
        parent::register();
        // Once fees exist, the school's currency is fixed (core plug-in point).
        $this->app->bind(MoneyInUse::class, FeesMoneyInUse::class);
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'fees');

        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'fee_type', model: FeeType::class, label: 'recycle.types.fee_type', managePermission: 'fees.manage'));

        // A student placed in a class gets the fees of its plan (only instalments not yet due, D94).
        Enrollment::created(function (Enrollment $enrollment): void {
            app(Charges::class)->forEnrollment($enrollment);
        });
    }
}
