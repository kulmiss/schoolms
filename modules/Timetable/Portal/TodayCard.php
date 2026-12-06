<?php

declare(strict_types=1);

namespace Modules\Timetable\Portal;

use App\Models\School;
use App\Models\User;
use App\Portal\PortalCard;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Students\Models\Student;
use Modules\Timetable\StudentWeek;

/** Student portal: today's lessons (up to 8), with a link to the whole week. */
final class TodayCard implements PortalCard
{
    private const MAX = 8;

    public function __construct(
        private readonly StudentWeek $week,
        private readonly CurrentSchool $context,
    ) {}

    public function order(): int
    {
        return 8;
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

        $school = School::query()->findOrFail($this->context->idOrFail());
        $today = CarbonImmutable::now($school->timezone)->dayOfWeek;
        $day = collect($this->week->days($school, $student))->firstWhere('weekday', $today);
        $lessons = is_array($day) ? array_slice($day['lessons'], 0, self::MAX) : [];

        return [
            'title' => 'timetable.portal.title',
            'lines' => $lessons === []
                ? [['label' => 'timetable.portal.today', 'value_key' => 'timetable.portal.none', 'tone' => 'muted']]
                : array_map(fn (array $l): array => ['label' => 'timetable.portal.lesson', 'value' => $l['starts_at'].' · '.$l['subject']], $lessons),
            'link' => '/portal/timetable/'.$student->ulid,
        ];
    }
}
