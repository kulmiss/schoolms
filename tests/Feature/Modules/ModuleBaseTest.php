<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\ActivityEntry;
use App\Models\ModuleInstall;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Modules\ModuleDefinition;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

final class ModuleBaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry([base_path('tests/Fixtures/modules')]));
    }

    private function role(School $school, string $key): Role
    {
        return $this->inSchool($school, fn () => Role::query()->where('key', $key)->firstOrFail());
    }

    public function test_a_core_module_is_always_on_and_cannot_be_switched_off(): void
    {
        $school = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'free')->value('id')]);
        $features = app(Features::class);

        $this->assertTrue($features->enabled('gamma', $school));
        $this->assertFalse($features->enabled('gamma.extra', $school), 'Features of a core module still follow their plans.');

        $this->expectException(InvalidArgumentException::class);
        $features->set(SwitchScope::Global, 0, 'gamma', false);
    }

    public function test_super_admin_cannot_switch_off_a_core_module_but_can_switch_its_features(): void
    {
        $owner = User::factory()->create(['platform_role' => 'owner', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $school = $this->makeSchool();

        $this->actingAs($owner)->fromApp()
            ->putJson('/api/v1/platform/features', ['scope' => 'global', 'key' => 'gamma', 'enabled' => false])->assertStatus(422);
        $this->putJson("/api/v1/platform/schools/{$school->ulid}/features", ['key' => 'gamma', 'enabled' => false])->assertStatus(422);
        $this->putJson('/api/v1/platform/features', ['scope' => 'global', 'key' => 'gamma.extra', 'enabled' => false])->assertOk();

        $item = collect($this->getJson('/api/v1/platform/features')->json('items'))->firstWhere('key', 'gamma');
        $this->assertTrue($item['core']);
    }

    public function test_new_schools_get_module_rights_on_their_prebuilt_roles_quietly(): void
    {
        $school = $this->makeSchool();

        $this->assertContains('gamma.manage', $this->role($school, DefaultRoles::PRINCIPAL)->permissions);
        $this->assertSame(['gamma.view'], array_values(array_intersect($this->role($school, DefaultRoles::TEACHER)->permissions, ['gamma.view', 'gamma.manage'])));
        $this->assertSame('view', $this->role($school, DefaultRoles::PRINCIPAL)->field_access['gamma.secret']);
        $this->assertSame(['alpha', 'beta', 'gamma'], $this->inSchool($school, fn () => ModuleInstall::query()->orderBy('module_key')->pluck('module_key')->all()));
        $this->assertSame(0, $this->inSchool($school, fn () => ActivityEntry::query()->where('action', 'module.installed')->count()));
    }

    public function test_installing_again_never_undoes_what_the_school_changed(): void
    {
        $school = $this->makeSchool();
        $principal = $this->role($school, DefaultRoles::PRINCIPAL);
        $this->inSchool($school, function () use ($principal): void {
            $principal->permissions = array_values(array_diff($principal->permissions, ['gamma.manage']));
            $principal->field_access = ['gamma.secret' => 'hidden'] + $principal->field_access;
            $principal->save();
        });

        $this->assertSame([], app(ModuleInstaller::class)->install($school));
        $this->artisan('modules:install')->expectsOutput('Installed 0 module(s).')->assertSuccessful();

        $fresh = $this->role($school, DefaultRoles::PRINCIPAL);
        $this->assertNotContains('gamma.manage', $fresh->permissions);
        $this->assertSame('hidden', $fresh->field_access['gamma.secret']);
    }

    public function test_a_newer_module_version_gives_only_its_new_defaults(): void
    {
        $school = $this->makeSchool();
        $principal = $this->role($school, DefaultRoles::PRINCIPAL);
        $this->inSchool($school, function () use ($principal): void {
            $principal->permissions = array_values(array_diff($principal->permissions, ['gamma.manage']));
            $principal->save();
        });

        // Version 1.1 adds a permission and a field.
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry([base_path('tests/Fixtures/modules-v2')]));
        $this->assertSame([], app(ModuleInstaller::class)->install($school));

        $fresh = $this->role($school, DefaultRoles::PRINCIPAL);
        $this->assertContains('gamma.export', $fresh->permissions);
        $this->assertNotContains('gamma.manage', $fresh->permissions, 'What the school removed stays removed.');
        $this->assertSame('view', $fresh->field_access['gamma.other']);
        $row = $this->inSchool($school, fn () => ModuleInstall::query()->where('module_key', 'gamma')->firstOrFail());
        $this->assertSame('1.1.0', $row->version);
        $this->assertContains('principal|gamma.export', $row->granted ?? []);

        // Removing the new right is respected on the next run too.
        $this->inSchool($school, function () use ($fresh): void {
            $fresh->permissions = array_values(array_diff($fresh->permissions, ['gamma.export']));
            $fresh->save();
        });
        app(ModuleInstaller::class)->install($school);
        $this->assertNotContains('gamma.export', $this->role($school, DefaultRoles::PRINCIPAL)->permissions);
    }

    public function test_an_existing_school_gets_a_new_module_once_and_it_is_logged(): void
    {
        $school = $this->makeSchool();
        $this->inSchool($school, fn () => ModuleInstall::query()->where('module_key', 'gamma')->firstOrFail()->delete());
        $this->inSchool($school, function (): void {
            $teacher = Role::query()->where('key', DefaultRoles::TEACHER)->firstOrFail();
            $teacher->permissions = array_values(array_diff($teacher->permissions, ['gamma.view']));
            $teacher->save();
        });

        $this->artisan('modules:install')->expectsOutput("{$school->code}: gamma")->assertSuccessful();

        $this->assertContains('gamma.view', $this->role($school, DefaultRoles::TEACHER)->permissions);
        $this->assertSame(1, $this->inSchool($school, fn () => ActivityEntry::query()->where('action', 'module.installed')->count()));
    }

    public function test_the_session_lists_on_modules_and_only_the_menu_items_you_may_open(): void
    {
        $school = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'free')->value('id')]);

        $teacher = $this->withRole($school, DefaultRoles::TEACHER);
        $me = $this->actingAs($teacher)->fromApp()->getJson('/api/v1/auth/session')->assertOk()->json('me');
        $this->assertContains('gamma', $me['modules']);
        $this->assertNotContains('beta', $me['modules'], 'Beta is not on the Free plan.');
        $this->assertSame(['gamma'], array_column($me['menu'], 'key'));
        $this->assertSame('people', $me['menu'][0]['group']);

        $principal = $this->withRole($school, DefaultRoles::PRINCIPAL);
        $menu = $this->switchTo($principal)->fromApp()->getJson('/api/v1/auth/session')->json('me.menu');
        // Alpha's menu needs "alpha.view", which no role has.
        $this->assertSame(['gamma', 'gamma-admin'], array_column($menu, 'key'));
        $this->assertSame('school', collect($menu)->firstWhere('key', 'gamma-admin')['group']);
    }

    public function test_module_files_with_wrong_defaults_are_refused(): void
    {
        $bad = [
            ['role_defaults' => ['owner' => ['x.view']]],
            ['role_defaults' => ['janitor' => ['x.view']]],
            ['role_defaults' => ['teacher' => ['students.view']]],
            ['field_defaults' => ['teacher' => ['x.secret' => 'write']]],
            ['core' => 'yes'],
        ];

        foreach ($bad as $i => $extra) {
            $dir = sys_get_temp_dir().'/schoolms-module-'.$i.'-'.uniqid();
            mkdir($dir);
            file_put_contents("$dir/module.json", json_encode($extra + [
                'key' => 'x', 'name' => 'X', 'version' => '1.0.0', 'default_plans' => ['pro'],
                'permissions' => [['key' => 'x.view', 'label' => 'x']],
                'fields' => [['key' => 'x.secret', 'label' => 'x']],
            ]));

            try {
                ModuleDefinition::fromFile("$dir/module.json");
                $this->fail("Case $i was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            } finally {
                unlink("$dir/module.json");
                rmdir($dir);
            }
        }
    }
}
