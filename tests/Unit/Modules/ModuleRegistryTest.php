<?php

declare(strict_types=1);

namespace Tests\Unit\Modules;

use App\Modules\ModuleRegistry;
use PHPUnit\Framework\TestCase;

final class ModuleRegistryTest extends TestCase
{
    /** @var list<string> */
    private array $dirs = [];

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            foreach (glob($dir.'/*/module.json') ?: [] as $file) {
                unlink($file);
                rmdir(dirname($file));
            }
            rmdir($dir);
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, array<string, mixed>|string>  $modules  folder => module.json content
     */
    private function folder(array $modules): string
    {
        $dir = sys_get_temp_dir().'/modules-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $this->dirs[] = $dir;

        foreach ($modules as $name => $json) {
            mkdir("$dir/$name");
            file_put_contents("$dir/$name/module.json", is_string($json) ? $json : json_encode($json));
        }

        return $dir;
    }

    /**
     * @return array<string, mixed>
     */
    private function module(string $key, array $extra = []): array
    {
        return ['key' => $key, 'name' => ucfirst($key), 'version' => '1.0.0', 'default_plans' => ['free']] + $extra;
    }

    public function test_reads_the_fixture_modules(): void
    {
        $registry = new ModuleRegistry([dirname(__DIR__, 2).'/Fixtures/modules']);

        $this->assertSame(['alpha', 'beta', 'gamma'], array_keys($registry->all()));
        $this->assertSame(['alpha'], $registry->get('beta')->dependsOn);
        $this->assertSame(['reports' => ['pro']], $registry->get('alpha')->features);
        $this->assertSame('alpha.view', $registry->get('alpha')->menu[0]['permission']);
        $this->assertSame('school', $registry->get('alpha')->menu[0]['group'], 'Menu items without a group go to "school".');
        $this->assertFalse($registry->get('alpha')->core);

        $gamma = $registry->get('gamma');
        $this->assertTrue($gamma->core);
        $this->assertSame(['principal' => ['gamma.view', 'gamma.manage'], 'teacher' => ['gamma.view']], $gamma->roleDefaults);
        $this->assertSame(['principal' => ['gamma.secret' => 'view']], $gamma->fieldDefaults);
        $this->assertSame('people', $gamma->menu[0]['group']);
    }

    public function test_an_empty_or_missing_folder_gives_no_modules(): void
    {
        $this->assertSame([], (new ModuleRegistry([$this->folder([]), '/does/not/exist']))->all());
    }

    public function test_duplicate_keys_are_rejected(): void
    {
        $this->expectExceptionMessage('used twice');
        new ModuleRegistry([$this->folder(['A' => $this->module('same'), 'B' => $this->module('same')])]);
    }

    public function test_unknown_dependencies_are_rejected(): void
    {
        $this->expectExceptionMessage('not installed');
        new ModuleRegistry([$this->folder(['A' => $this->module('aa', ['depends_on' => ['ghost']])])]);
    }

    public function test_dependency_loops_are_rejected(): void
    {
        $this->expectExceptionMessage('loop');
        new ModuleRegistry([$this->folder([
            'A' => $this->module('aa', ['depends_on' => ['bb']]),
            'B' => $this->module('bb', ['depends_on' => ['aa']]),
        ])]);
    }

    public function test_bad_keys_are_rejected(): void
    {
        $this->expectExceptionMessage('must be lowercase');
        new ModuleRegistry([$this->folder(['A' => $this->module('Bad-Key')])]);
    }

    public function test_feature_keys_cannot_contain_dots(): void
    {
        $this->expectExceptionMessage('valid key');
        new ModuleRegistry([$this->folder(['A' => $this->module('aa', ['features' => [['key' => 'x.y', 'default_plans' => []]]])])]);
    }

    public function test_default_plans_are_required(): void
    {
        $this->expectExceptionMessage('list of names');
        new ModuleRegistry([$this->folder(['A' => ['key' => 'aa', 'name' => 'A', 'version' => '1']])]);
    }

    public function test_broken_json_is_rejected(): void
    {
        $this->expectExceptionMessage('Invalid JSON');
        new ModuleRegistry([$this->folder(['A' => '{not json'])]);
    }

    public function test_modules_declare_their_own_school_settings(): void
    {
        $registry = new ModuleRegistry([$this->folder([
            'A' => $this->module('aa', ['settings' => ['aa.mode' => ['default' => 'daily', 'rules' => ['string', 'in:daily,period']]]]),
            'B' => $this->module('bb', ['settings' => ['bb.limit' => ['default' => null, 'rules' => ['nullable', 'integer']]]]),
        ])]);

        $this->assertSame([
            'aa.mode' => ['default' => 'daily', 'rules' => ['string', 'in:daily,period']],
            'bb.limit' => ['default' => null, 'rules' => ['nullable', 'integer']],
        ], $registry->settings());
    }

    public function test_a_setting_must_belong_to_its_module(): void
    {
        $this->expectExceptionMessage('must start with "aa."');
        new ModuleRegistry([$this->folder(['A' => $this->module('aa', ['settings' => ['students.mode' => ['default' => 1, 'rules' => ['integer']]]])])]);
    }

    public function test_a_setting_needs_a_default_and_rules(): void
    {
        $this->expectExceptionMessage('needs a default and a list of rules');
        new ModuleRegistry([$this->folder(['A' => $this->module('aa', ['settings' => ['aa.mode' => ['rules' => ['string']]]])])]);
    }

    public function test_a_menu_item_may_only_need_a_feature_of_its_own_module(): void
    {
        $menu = fn (string $feature): array => ['features' => [['key' => 'qr', 'default_plans' => []]], 'menu' => [
            ['key' => 'scan', 'label' => 'x', 'path' => '/scan', 'icon' => 'qr', 'feature' => $feature],
        ]];

        $this->assertSame('qr', (new ModuleRegistry([$this->folder(['A' => $this->module('aa', $menu('qr'))])]))->get('aa')->menu[0]['feature']);

        $this->expectExceptionMessage('needs feature [gps]');
        new ModuleRegistry([$this->folder(['A' => $this->module('aa', $menu('gps'))])]);
    }
}
