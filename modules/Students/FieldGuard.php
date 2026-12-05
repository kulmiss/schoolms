<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Access\Access;
use App\Access\FieldAccess;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Contact details and ID numbers of students and guardians follow field permissions:
 * hidden (not sent), view (sent, read-only) or edit.
 */
final class FieldGuard
{
    public function __construct(private readonly Access $access) {}

    public function level(User $user, string $field): FieldAccess
    {
        return $this->access->field($user, $field);
    }

    /**
     * Refuses changes to protected fields the person may not edit.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, list<string>>  $groups  field permission => input keys
     *
     * @throws AuthorizationException
     */
    public function assertCanWrite(User $user, array $input, array $groups): void
    {
        foreach ($groups as $field => $keys) {
            if ($this->level($user, $field) === FieldAccess::Edit) {
                continue;
            }

            foreach ($keys as $key) {
                if (array_key_exists($key, $input)) {
                    throw new AuthorizationException(__('You may not change these details.'));
                }
            }
        }
    }
}
