<?php

declare(strict_types=1);

namespace Modules\Homework\Console;

use App\Features\Features;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Homework\HomeworkBook;

/** Tells students and parents about homework due tomorrow, at each school's chosen hour (D140). */
final class SendHomeworkReminders extends Command
{
    protected $signature = 'homework:send-reminders';

    protected $description = 'Remind students and parents of homework due tomorrow';

    public function handle(Features $features, CurrentSchool $context, HomeworkBook $book): int
    {
        $told = 0;

        foreach (School::query()->where('status', School::STATUS_ACTIVE)->orderBy('id')->cursor() as $school) {
            if ($features->enabled('homework', $school)) {
                $told += $context->runAs($school, fn (): int => $book->remindDueTomorrow());
            }
        }

        $this->info("People told: $told");

        return self::SUCCESS;
    }
}
