<?php

declare(strict_types=1);

namespace Modules\Messages;

use App\Models\School;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;

/**
 * The school's office hours for messages (D131): days of the week (1 = Monday … 7 = Sunday) and a
 * from–to time in the school's own time zone. No days chosen = always open.
 */
final class OfficeHours
{
    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @return list<int>
     */
    public function days(): array
    {
        $days = array_filter((array) $this->settings->get('messages.hours_days'), fn (mixed $d): bool => is_int($d) && $d >= 1 && $d <= 7);
        sort($days);

        return array_values(array_unique($days));
    }

    public function from(): string
    {
        return self::time($this->settings->get('messages.hours_from'), '08:00');
    }

    public function to(): string
    {
        return self::time($this->settings->get('messages.hours_to'), '16:00');
    }

    public function isOpen(CarbonImmutable $at): bool
    {
        return $this->nextOpening($at)->equalTo($at);
    }

    /** The moment itself when the office is open, else the next time it opens. */
    public function nextOpening(CarbonImmutable $at): CarbonImmutable
    {
        $days = $this->days();
        $from = $this->from();
        $to = $this->to();

        // Nothing chosen, or a from–to that makes no sense: always open.
        if ($days === [] || $from >= $to) {
            return $at;
        }

        $zone = School::query()->findOrFail($this->context->idOrFail())->timezone;
        $local = $at->setTimezone($zone);
        $clock = $local->format('H:i');

        if (in_array($local->dayOfWeekIso, $days, true) && $clock >= $from && $clock < $to) {
            return $at;
        }

        for ($i = 0; $i <= 7; $i++) {
            $day = $local->startOfDay()->addDays($i);
            $opens = CarbonImmutable::parse($day->format('Y-m-d').' '.$from, $zone);

            if (in_array($day->dayOfWeekIso, $days, true) && $opens->greaterThan($local)) {
                return $opens->setTimezone($at->getTimezone());
            }
        }

        return $at;
    }

    private static function time(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : $fallback;
    }
}
