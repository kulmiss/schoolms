<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Support\DatabaseDump;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * A dump loads back exactly. On the SQLite suite this uses SQLite files; on the MySQL and
 * MariaDB suites it uses the real dump tools with a scratch database next to the test one.
 */
final class DatabaseDumpTest extends TestCase
{
    private string $file;

    /** @var list<callable(): void> */
    private array $cleanUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().'/dump-test-'.uniqid().'.dump';
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanUp) as $step) {
            $step();
        }
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_a_dump_loads_back_exactly_and_replaces_what_changed(): void
    {
        [$from, $to] = $this->twoDatabases();

        Schema::connection($from)->create('dump_probe', function ($table): void {
            $table->id();
            $table->string('name');
        });
        DB::connection($from)->table('dump_probe')->insert([['name' => 'Amina "the best" O\'Neil'], ['name' => 'Ünïcödé ✓']]);

        (new DatabaseDump)->dump($from, $this->file);
        $this->assertFileExists($this->file);
        $this->assertGreaterThan(0, filesize($this->file));

        // The target has other data in the same table: the load replaces it.
        Schema::connection($to)->dropIfExists('dump_probe');
        Schema::connection($to)->create('dump_probe', function ($table): void {
            $table->id();
            $table->string('name');
        });
        DB::connection($to)->table('dump_probe')->insert(['name' => 'old']);

        (new DatabaseDump)->load($to, $this->file);

        $this->assertSame(['Amina "the best" O\'Neil', 'Ünïcödé ✓'], DB::connection($to)->table('dump_probe')->orderBy('id')->pluck('name')->all());
    }

    public function test_an_empty_or_missing_file_is_never_loaded(): void
    {
        [, $to] = $this->twoDatabases();
        touch($this->file);

        $this->expectException(RuntimeException::class);
        (new DatabaseDump)->load($to, $this->file);
    }

    public function test_an_in_memory_database_cannot_be_dumped(): void
    {
        config(['database.connections.memory_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

        $this->expectException(RuntimeException::class);
        (new DatabaseDump)->dump('memory_probe', $this->file);
    }

    /**
     * Two empty scratch databases of the suite's own kind.
     *
     * @return array{string, string}
     */
    private function twoDatabases(): array
    {
        $base = (array) config('database.connections.'.config('database.default'));
        $names = [];

        foreach (['dump_from', 'dump_to'] as $name) {
            if (($base['driver'] ?? '') === 'sqlite') {
                $path = sys_get_temp_dir().'/'.$name.'-'.uniqid().'.sqlite';
                touch($path);
                config(["database.connections.$name" => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);
                $this->cleanUp[] = function () use ($name, $path): void {
                    DB::disconnect($name);
                    @unlink($path);
                };
            } else {
                $database = $base['database'].'_'.$name;
                DB::statement("DROP DATABASE IF EXISTS `$database`");
                DB::statement("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                config(["database.connections.$name" => ['database' => $database] + $base]);
                $this->cleanUp[] = function () use ($name, $database): void {
                    DB::disconnect($name);
                    DB::statement("DROP DATABASE IF EXISTS `$database`");
                };
            }

            $names[] = $name;
        }

        return [$names[0], $names[1]];
    }
}
