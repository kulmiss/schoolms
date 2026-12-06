<?php

declare(strict_types=1);

namespace Modules\Diary\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Modules\Diary\DiaryBook;
use Modules\Diary\Models\DiaryEntry;
use Modules\Students\Models\Student;

/** Portal: the latest diary lines of the child's class, where the class shows its diary (D160). */
final class DiaryCard implements PortalCard
{
    public function __construct(private readonly DiaryBook $book) {}

    public function order(): int
    {
        return 18;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);
        $list = $student === null ? null : $this->book->forStudent($student);

        if ($student === null || $list === null) {
            return null;
        }

        return [
            'title' => 'diary.portal.title',
            'lines' => $list->isEmpty()
                ? [['label' => 'diary.portal.latest', 'value_key' => 'diary.portal.none', 'tone' => 'muted']]
                : array_values($list->take(3)->map(fn (DiaryEntry $e): array => ['label' => 'diary.portal.latest',
                    'value' => ($e->subject !== null ? $e->subject->name.': ' : '').mb_substr($e->taught, 0, 80)])->all()),
            'link' => '/portal/diary/'.$student->ulid,
        ];
    }
}
