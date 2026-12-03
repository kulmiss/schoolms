<?php

declare(strict_types=1);

namespace Modules\Notices\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeRecipient;

/** Parent portal: new notices and the latest one. */
final class NoticesCard implements PortalCard
{
    public function order(): int
    {
        return 5;
    }

    public function perChild(): bool
    {
        return false;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $mine = NoticeRecipient::query()->where('user_id', $viewer->id);
        $latest = (clone $mine)->orderByDesc('notice_id')->first();

        if ($latest === null) {
            return null;
        }

        $unread = (clone $mine)->whereNull('read_at')->count();

        return [
            'title' => 'notices.portal.title',
            'lines' => [
                ['label' => 'notices.portal.unread', 'value' => (string) $unread, 'tone' => $unread > 0 ? 'bad' : 'good'],
                ['label' => 'notices.portal.latest', 'value' => (string) Notice::query()->whereKey($latest->notice_id)->value('title')],
            ],
            'link' => '/notices',
        ];
    }
}
