<?php

declare(strict_types=1);

namespace Modules\Attendance;

use App\Activity\ActivityLog;
use Illuminate\Support\Collection;
use Modules\Attendance\Models\AttendanceStatus;

/**
 * The marks of the current school. The four built-in ones are made the first time they
 * are needed (safe when two people ask at once: the key is unique per school).
 */
final class Statuses
{
    /** key => [name, code, colour, sort] */
    public const BUILT_IN = [
        'present' => ['Present', 'P', 'green', 10],
        'absent' => ['Absent', 'A', 'red', 20],
        'late' => ['Late', 'L', 'amber', 30],
        'excused' => ['Excused', 'E', 'blue', 40],
    ];

    public function __construct(private readonly ActivityLog $activity) {}

    /**
     * Every status, active ones first by sort order.
     *
     * @return Collection<int, AttendanceStatus>
     */
    public function all(): Collection
    {
        $this->ensureBuiltIn();

        return AttendanceStatus::query()->orderByDesc('is_active')->orderBy('sort')->orderBy('id')->get();
    }

    /**
     * Every status by its id. Reports look marks up here instead of joining the statuses
     * table: the join lets the database start from the (tiny) statuses table and walk
     * every mark of a status, which takes seconds on a big school right after an import.
     *
     * @return Collection<int, AttendanceStatus>
     */
    public function byId(): Collection
    {
        return $this->all()->keyBy('id');
    }

    public function present(): AttendanceStatus
    {
        $this->ensureBuiltIn();

        return AttendanceStatus::query()->where('key', 'present')->sole();
    }

    private function ensureBuiltIn(): void
    {
        if (AttendanceStatus::query()->whereNotNull('key')->count() === count(self::BUILT_IN)) {
            return;
        }

        $this->activity->quietly(function (): void {
            foreach (self::BUILT_IN as $key => [$name, $code, $color, $sort]) {
                AttendanceStatus::query()->createOrFirst(['key' => $key], [
                    'name' => $name, 'code' => $code, 'color' => $color, 'counts_as' => $key, 'sort' => $sort,
                ]);
            }
        });
    }
}
