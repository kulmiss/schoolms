<?php

declare(strict_types=1);

namespace Modules\Homework\Portal;

use App\Models\School;
use App\Models\User;
use App\Portal\PortalCard;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Homework\HomeworkBook;
use Modules\Homework\Models\Homework;
use Modules\Students\Models\Student;

/** Portal: homework due in the next 7 days (up to 5). */
final class HomeworkCard implements PortalCard
{
    public function __construct(
        private readonly HomeworkBook $book,
        private readonly CurrentSchool $context,
    ) {}

    public function order(): int
    {
        return 15;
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
        $today = CarbonImmutable::now($school->timezone)->toDateString();
        $until = CarbonImmutable::parse($today)->addDays(7)->toDateString();
        $soon = $this->book->forStudent($student)->filter(fn (Homework $h): bool => $h->due_on->toDateString() >= $today
            && $h->due_on->toDateString() <= $until)->take(5);

        return [
            'title' => 'homework.portal.title',
            'lines' => $soon->isEmpty()
                ? [['label' => 'homework.portal.due', 'value_key' => 'homework.portal.none', 'tone' => 'muted']]
                : array_values($soon->map(fn (Homework $h): array => ['label' => 'homework.portal.due',
                    'value' => SchoolDates::day($school, $h->due_on->toDateString()).' · '.($h->subject !== null ? $h->subject->name.': ' : '').$h->title])
                    ->all()),
            'link' => '/portal/homework/'.$student->ulid,
        ];
    }
}
