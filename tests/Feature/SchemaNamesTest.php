<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * MySQL and MariaDB refuse table, index and foreign key names longer than 64 letters;
 * SQLite does not. This catches them on every database.
 */
final class SchemaNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_name_fits_mysql_and_mariadb(): void
    {
        $tooLong = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $names = [$table];

            foreach (Schema::getIndexes($table) as $index) {
                $names[] = (string) $index['name'];
            }

            foreach (Schema::getForeignKeys($table) as $key) {
                // SQLite does not keep foreign key names: use the name Laravel gives on MySQL.
                $names[] = (string) ($key['name'] ?? '') ?: $table.'_'.implode('_', $key['columns']).'_foreign';
            }

            foreach ($names as $name) {
                if (strlen($name) > 64) {
                    $tooLong[] = $name;
                }
            }
        }

        $this->assertSame([], $tooLong);
    }
}
