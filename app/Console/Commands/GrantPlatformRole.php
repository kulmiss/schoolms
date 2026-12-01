<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Platform\PlatformAudit;
use App\Platform\PlatformRole;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes an existing account SchoolMS staff (or removes it with --revoke). Run on the server only.
 */
#[Signature('platform:grant {email : Email of an existing account} {role? : owner, support or billing} {--revoke : Remove platform access}')]
#[Description('Give (or remove) Super Admin access for an existing account.')]
final class GrantPlatformRole extends Command
{
    public function handle(PlatformAudit $audit): int
    {
        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();

        if ($user === null) {
            $this->error('No account with this email. The person must sign up or be invited first.');

            return self::FAILURE;
        }

        $old = $user->platform_role;

        if ($this->option('revoke')) {
            $new = null;
        } else {
            $role = PlatformRole::tryFrom((string) $this->argument('role'));

            if ($role === null) {
                $this->error('Role must be one of: '.implode(', ', array_column(PlatformRole::cases(), 'value')).'.');

                return self::FAILURE;
            }

            $new = $role->value;
        }

        DB::transaction(function () use ($user, $old, $new, $audit): void {
            $user->forceFill(['platform_role' => $new])->save();
            $audit->record('staff.role_changed', null, ['type' => 'user', 'id' => $user->ulid, 'label' => $user->name], [
                'platform_role' => ['old' => $old, 'new' => $new],
            ]);
        });

        $this->info($new === null ? "{$user->email} has no platform access now." : "{$user->email} is now platform {$new}.");

        if ($new !== null && ! $user->hasTwoFactor()) {
            $this->warn('They must turn on 2-step sign-in before Super Admin opens for them.');
        }

        return self::SUCCESS;
    }
}
