<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TenantModels;
use Tests\TestCase;

/**
 * Guards the rule "every row is tagged by school".
 */
final class SchemaGuardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Platform tables: they hold no school data, or ARE the school list.
     * Adding a table here needs a written reason in DECISIONS.md.
     */
    private const PLATFORM_TABLES = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations',
        'chain_heads', 'country_regions', 'feature_switches', 'login_events', 'platform_audit_log', 'platform_counters', 'platform_settings', 'whats_new_posts', 'password_reset_tokens', 'personal_access_tokens', 'plans', 'push_subscriptions', 'schools', 'sessions', 'users',
    ];

    public function test_every_table_is_school_owned_or_listed_as_platform(): void
    {
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, self::PLATFORM_TABLES, true)) {
                continue;
            }

            $this->assertTrue(Schema::hasColumn($table, 'school_id'), "Table [$table] has no school_id column.");
        }
    }

    public function test_every_school_owned_table_has_a_scoped_model(): void
    {
        $scopedTables = array_map(fn (string $model): string => (new $model)->getTable(), TenantModels::all());

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'school_id')) {
                $this->assertContains($table, $scopedTables, "Table [$table] has school_id but no model uses BelongsToSchool.");
            }
        }
    }
}
