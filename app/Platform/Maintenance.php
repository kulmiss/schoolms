<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Maintenance mode (D171): for all schools or one school. While it is on, school users can
 * read but not change anything, and see Super Admin's message and end time. It turns itself
 * off at the end time. SchoolMS staff are not affected.
 */
final class Maintenance
{
    private const KEY = 'maintenance';

    /** @var array{message: string, until: string|null}|null|false false = not read yet (one read per request) */
    private array|null|false $all = false;

    /**
     * Maintenance for every school, or null when it is off (or past its end time).
     *
     * @return array{message: string, until: string|null}|null
     */
    public function forAll(): ?array
    {
        if ($this->all === false) {
            $value = DB::table('platform_settings')->where('key', self::KEY)->value('value');
            $decoded = is_string($value) ? json_decode($value, true) : null;
            $this->all = is_array($decoded) && is_string($decoded['message'] ?? null)
                ? ['message' => $decoded['message'], 'until' => is_string($decoded['until'] ?? null) ? $decoded['until'] : null]
                : null;
        }

        return $this->all !== null && self::running($this->all['until']) ? $this->all : null;
    }

    /**
     * What a school's users see now: the school's own maintenance first, else the one for all.
     *
     * @return array{message: string, until: string|null}|null
     */
    public function forSchool(School $school): ?array
    {
        if ($school->maintenance_at !== null) {
            $until = $school->maintenance_until?->toIso8601ZuluString();

            if (self::running($until)) {
                return ['message' => (string) $school->maintenance_message, 'until' => $until];
            }
        }

        return $this->forAll();
    }

    public function setAll(?string $message, ?CarbonImmutable $until): void
    {
        $this->all = false;

        if ($message === null) {
            DB::table('platform_settings')->where('key', self::KEY)->delete();

            return;
        }

        DB::table('platform_settings')->upsert(
            [['key' => self::KEY, 'value' => json_encode(['message' => $message, 'until' => $until?->toIso8601ZuluString()], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );
    }

    public function setSchool(School $school, ?string $message, ?CarbonImmutable $until): void
    {
        $school->forceFill($message === null
            ? ['maintenance_at' => null, 'maintenance_message' => null, 'maintenance_until' => null]
            : ['maintenance_at' => now(), 'maintenance_message' => $message, 'maintenance_until' => $until])->save();
    }

    private static function running(?string $until): bool
    {
        return $until === null || now()->lt(CarbonImmutable::parse($until));
    }
}
