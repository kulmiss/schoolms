<?php

declare(strict_types=1);

namespace Modules\IdCards\Providers;

use App\Modules\ModuleServiceProvider;

/** Loads the ID cards module: texts, routes and the card layouts. */
final class IdCardsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'idcards';
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'idcards');
    }
}
