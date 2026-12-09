<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MakeModuleTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/schoolms-make-module-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_it_writes_a_complete_starter_module(): void
    {
        $this->artisan('module:make', ['name' => 'LessonPlans', '--modules-path' => "$this->dir/modules", '--js-path' => "$this->dir/js"])
            ->assertSuccessful();

        $files = collect(File::allFiles($this->dir))->map(fn ($f): string => str_replace($this->dir.'/', '', $f->getPathname()))->sort()->values()->all();
        $this->assertCount(13, $files);
        $this->assertContains('modules/LessonPlans/Providers/LessonPlansServiceProvider.php', $files);
        $this->assertContains('js/routes/_authenticated/lesson-plans/index.tsx', $files);
        $this->assertContains('js/modules/lesson_plans/locales/en.json', $files);

        $module = json_decode(File::get("$this->dir/modules/LessonPlans/module.json"), true);
        $this->assertSame('lesson_plans', $module['key']);
        $this->assertSame('Lesson plans', $module['name']);
        $this->assertSame('/lesson-plans', $module['menu'][0]['path']);
        $this->assertSame('Lesson plans', json_decode(File::get("$this->dir/js/modules/lesson_plans/locales/en.json"), true)['lesson_plans']['menu']);
        $this->assertSame('See lesson plans', json_decode(File::get("$this->dir/modules/LessonPlans/Lang/en.json"), true)['permissions.lesson_plans_view']);

        foreach (File::allFiles($this->dir) as $file) {
            // Every placeholder is filled in ("{{name}}" in the texts is the screen's own placeholder).
            $this->assertDoesNotMatchRegularExpression('/\{\{(Name|key|path|table|title|lower)\}\}/', $file->getContents(), $file->getPathname());

            if ($file->getExtension() === 'php') {
                $lint = new Process([PHP_BINARY, '-l', $file->getPathname()]);
                $this->assertSame(0, $lint->run(), $lint->getOutput());
            }
        }
    }

    public function test_it_refuses_bad_names_and_existing_modules(): void
    {
        $options = ['--modules-path' => "$this->dir/modules", '--js-path' => "$this->dir/js"];

        $this->artisan('module:make', ['name' => 'lesson plans'] + $options)->assertFailed();
        $this->artisan('module:make', ['name' => 'X'] + $options)->assertFailed();
        // "Students" is installed already.
        $this->artisan('module:make', ['name' => 'Students'] + $options)->assertFailed();
        $this->assertDirectoryDoesNotExist($this->dir);
    }
}
