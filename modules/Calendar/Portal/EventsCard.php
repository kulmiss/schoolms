<?php

declare(strict_types=1);

namespace Modules\Calendar\Portal;

use App\Models\School;
use App\Models\User;
use App\Portal\PortalCard;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Calendar\Models\Event;

/** Portal: school events for parents (or for students, on their own page) in the next two weeks. */
final class EventsCard implements PortalCard
{
    public const DAYS = 14;

    public function __construct(private readonly CurrentSchool $context) {}

    public function order(): int
    {
        return 90;
    }

    public function perChild(): bool
    {
        return false;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $school = School::query()->findOrFail($this->context->idOrFail());
        $today = CarbonImmutable::now($school->timezone)->toDateString();
        $until = CarbonImmutable::parse($today)->addDays(self::DAYS)->toDateString();
        $events = Event::query()->whereIn('audience', ['everyone', $audience === 'student' ? 'students' : 'parents'])
            ->whereRaw('date(ends_on) >= ?', [$today])->whereRaw('date(starts_on) <= ?', [$until])
            ->orderBy('starts_on')->orderBy('id')->limit(5)->get();

        if ($events->isEmpty()) {
            return null;
        }

        return [
            'title' => 'calendar.portal.title',
            'lines' => array_values($events->map(fn (Event $e): array => ['label' => 'calendar.portal.event',
                'value' => SchoolDates::day($school, $e->starts_on->toDateString()).' · '.$e->title])->all()),
        ];
    }
}
