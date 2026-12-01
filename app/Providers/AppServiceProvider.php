<?php

declare(strict_types=1);

namespace App\Providers;

use App\Access\Access;
use App\Access\Catalog;
use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Invitations\InvitationAccepted;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Search\SearchRegistry;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One school context per request / per queued job.
        $this->app->scoped(CurrentSchool::class);
        $this->app->scoped(Access::class);
        $this->app->scoped(Catalog::class);
        $this->app->scoped(SchoolSettings::class);
        $this->app->singleton(SearchRegistry::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Permissions from the catalog are answered by Access (roles in the current school).
        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User || ! $this->app->make(Catalog::class)->hasPermission($ability)) {
                return null;
            }

            return $this->app->make(Access::class)->can($user, $ability);
        });

        // Global search: people in the current school (needs members.view).
        $this->app->make(SearchRegistry::class)->register('people', function (User $user, string $query): array {
            if (! $this->app->make(Access::class)->can($user, 'members.view')) {
                return [];
            }

            $like = addcslashes(mb_strtolower($query), '%_\\');

            return array_values(Membership::query()
                ->with('user')
                ->whereHas('user', fn ($q) => $q->where('name', 'like', '%'.$like.'%')->orWhere('username', 'like', $like.'%'))
                ->limit(8)
                ->get()
                ->map(fn (Membership $m): array => [
                    'id' => $m->ulid,
                    'title' => (string) $m->user?->name,
                    'subtitle' => $m->user?->username,
                    'url' => '/members?focus='.$m->ulid,
                ])
                ->all());
        });

        // Every new school gets the 8 prebuilt roles.
        School::created(fn (School $school) => $this->app->make(RoleManager::class)->installDefaults($school));

        // An accepted invitation gives its role.
        Event::listen(InvitationAccepted::class, function (InvitationAccepted $event): void {
            $roles = $this->app->make(RoleManager::class);
            $key = $event->invitation->role_key;
            $role = $key === null ? null : $roles->roleByKey($key);

            if ($role !== null && $role->key !== DefaultRoles::OWNER) {
                $roles->give($event->membership, $role);
            }
        });

        // Email verification links use the public id, never the numeric id.
        VerifyEmail::createUrlUsing(fn (object $user): string => URL::temporarySignedRoute(
            'verification.verify',
            now()->addDays(3),
            ['id' => data_get($user, 'ulid'), 'hash' => sha1((string) data_get($user, 'email'))],
        ));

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
