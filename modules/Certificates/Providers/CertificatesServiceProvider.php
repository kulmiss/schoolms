<?php

declare(strict_types=1);

namespace Modules\Certificates\Providers;

use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Certificates\Models\CertificateTemplate;

/** Loads the Certificates module: migrations, texts, routes and the paper layouts. */
final class CertificatesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'certificates';
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'certificates');

        $this->app->make(RecycleBin::class)->register(new RecycleType(key: 'certificate_template', model: CertificateTemplate::class,
            label: 'recycle.types.certificate_template', managePermission: 'certificates.manage'));
    }
}
