<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Access\DefaultRoles;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A role can only be given by someone who has all its rights. The registrar and the
 * principal invite teachers, parents and students, so every module must give them at
 * least the default rights of those roles. Otherwise one new module silently stops
 * the office from inviting people.
 */
final class RoleDefaultsChainTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_has_every_right_of_the_roles_it_invites(): void
    {
        $school = $this->makeSchool();

        $this->inSchool($school, function (): void {
            $permissions = fn (string $key): array => Role::query()->where('key', $key)->sole()->permissions;

            foreach ([DefaultRoles::REGISTRAR, DefaultRoles::PRINCIPAL, DefaultRoles::VICE_PRINCIPAL] as $office) {
                foreach ([DefaultRoles::TEACHER, DefaultRoles::PARENT, DefaultRoles::STUDENT] as $invited) {
                    $this->assertSame([], array_values(array_diff($permissions($invited), $permissions($office))),
                        "The $office cannot give the $invited role: add these rights to \"$office\" in the module.json role_defaults.");
                }
            }
        });
    }
}
