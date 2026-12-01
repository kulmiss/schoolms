<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One school context per request / per queued job.
        $this->app->scoped(CurrentSchool::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Password reset emails link to the React app page.
        ResetPassword::createUrlUsing(
            fn (object $user, string $token): string => url('/reset-password?token='.urlencode($token)
                .'&email='.urlencode((string) data_get($user, 'email'))),
        );

        // Every queued job remembers the school it was dispatched for...
        Queue::createPayloadUsing(fn (): array => [
            'school_id' => $this->app->make(CurrentSchool::class)->id(),
        ]);

        // ...and runs inside that school again (or with no school at all).
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $context = $this->app->make(CurrentSchool::class);
            $context->forget();
            $schoolId = $event->job->payload()['school_id'] ?? null;

            if (is_int($schoolId)) {
                $school = School::query()->find($schoolId);

                if ($school instanceof School) {
                    $context->set($school);
                }
            }
        });
    }
}
