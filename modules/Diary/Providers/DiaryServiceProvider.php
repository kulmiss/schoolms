<?php

declare(strict_types=1);

namespace Modules\Diary\Providers;

use App\Modules\ModuleServiceProvider;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Diary\Models\DiaryEntry;
use Modules\Diary\Portal\DiaryCard;

/** Loads the Class diary: the portal card and the recycle bin. */
final class DiaryServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'diary';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(PortalCards::class)->register('diary.child', 'diary', DiaryCard::class, ['parent', 'student']);
        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'diary', model: DiaryEntry::class, label: 'recycle.types.diary', managePermission: 'diary.manage'));
    }
}
