<?php

declare(strict_types=1);

namespace Modules\Behaviour\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Carbon\CarbonImmutable;
use Modules\Behaviour\BehaviourBook;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Students\Models\Student;

/** Portal: shared merits and incidents of the last 30 days (D147). */
final class BehaviourCard implements PortalCard
{
    public function __construct(private readonly BehaviourBook $book) {}

    public function order(): int
    {
        return 45;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);

        if ($student === null) {
            return null;
        }

        $since = CarbonImmutable::now()->subDays(30)->toDateString();
        $recent = $this->book->forFamily($student->id)->filter(fn (BehaviourRecord $r): bool => $r->happened_on->toDateString() >= $since);
        $merits = $recent->where('kind', 'merit')->count();
        $incidents = $recent->where('kind', 'incident')->count();

        return [
            'title' => 'behaviour.portal.title',
            'lines' => [
                ['label' => 'behaviour.portal.merits', 'value' => (string) $merits, 'tone' => $merits > 0 ? 'good' : 'muted'],
                ['label' => 'behaviour.portal.incidents', 'value' => (string) $incidents, 'tone' => $incidents > 0 ? 'bad' : 'muted'],
            ],
            'link' => '/portal/behaviour/'.$student->ulid,
            'note' => 'behaviour.portal.last30',
        ];
    }
}
