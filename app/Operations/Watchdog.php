<?php

declare(strict_types=1);

namespace App\Operations;

use App\Billing\TellPlatform;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The watchdog (brief §9): every 15 minutes it asks each check what is wrong and tells the
 * platform owner (email + Telegram). The same problem is told again only after some hours.
 * A check that breaks is itself a problem, so the watchdog never goes quiet.
 */
final class Watchdog
{
    public function __construct(private readonly WatchdogChecks $checks) {}

    /**
     * @return array{problems: list<array{key: string, text: string}>, told: list<string>}
     */
    public function run(): array
    {
        $problems = [];

        foreach ($this->checks->all() as $key => $check) {
            try {
                foreach ($check->problems() as $problem) {
                    $problems[] = $problem;
                }
            } catch (Throwable $e) {
                report($e);
                $problems[] = ['key' => "check.$key", 'text' => "The \"$key\" check itself failed: ".class_basename($e).'.'];
            }
        }

        $hours = max(1, (int) config('schoolms.watchdog.repeat_hours'));
        $told = [];

        foreach ($problems as $problem) {
            if (Cache::add('watchdog.told.'.$problem['key'], true, now()->addHours($hours))) {
                $told[] = $problem['text'];
            }
        }

        if ($told !== []) {
            TellPlatform::send(
                'SchoolMS watchdog: '.count($told).' '.(count($told) === 1 ? 'problem' : 'problems'),
                implode("\n", array_map(fn (string $line): string => '• '.$line, $told)),
                ownerOnly: true,
            );
        }

        return ['problems' => $problems, 'told' => $told];
    }
}
