<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform billing (brief + D164): prices per plan and price region, country → region,
 * the school's paid period, invoices and receipts in USD, platform counters and settings.
 */
return new class extends Migration
{
    /** World Bank high income, FY26 + FY27 (July 2026). Everything not listed in A or B is C. */
    private const REGION_A = ['AS', 'AD', 'AG', 'AW', 'AU', 'AT', 'BS', 'BH', 'BB', 'BE', 'BM', 'VG', 'BN', 'BG', 'CA', 'KY', 'GG', 'JE', 'CL', 'CR', 'HR', 'CW', 'CY', 'CZ', 'DK', 'EE', 'FO', 'FI', 'FR', 'PF', 'DE', 'GI', 'GR', 'GL', 'GU', 'GY', 'HK', 'HU', 'IS', 'IE', 'IM', 'IL', 'IT', 'JP', 'KR', 'KW', 'LV', 'LI', 'LT', 'LU', 'MO', 'MT', 'MC', 'NR', 'NL', 'NC', 'NZ', 'MP', 'NO', 'OM', 'PW', 'PA', 'PL', 'PT', 'PR', 'QA', 'RO', 'RU', 'SM', 'SA', 'SC', 'SG', 'SX', 'SK', 'SI', 'ES', 'KN', 'MF', 'SE', 'CH', 'TW', 'TT', 'TC', 'AE', 'GB', 'US', 'UY', 'VI'];

    /** World Bank upper-middle income, FY26, plus the July 2026 moves up (JO, FM, PH, LK, VN). */
    private const REGION_B = ['AL', 'DZ', 'AR', 'AM', 'AZ', 'BY', 'BZ', 'BA', 'BW', 'BR', 'CV', 'CN', 'CO', 'CU', 'DM', 'DO', 'EC', 'SV', 'GQ', 'FJ', 'GA', 'GE', 'GD', 'GT', 'ID', 'IR', 'IQ', 'JM', 'KZ', 'XK', 'LY', 'MY', 'MV', 'MH', 'MU', 'MX', 'MD', 'MN', 'ME', 'MK', 'PY', 'PE', 'WS', 'RS', 'ZA', 'LC', 'VC', 'SR', 'TH', 'TO', 'TR', 'TM', 'TV', 'UA', 'JO', 'FM', 'PH', 'LK', 'VN'];

    public function up(): void
    {
        // Monthly list prices in US cents per region; null = not for sale there (Free).
        // pack_* = one extra 500-student pack per month (Pro only); null = no packs.
        Schema::table('plans', function (Blueprint $table): void {
            foreach (['a', 'b', 'c'] as $region) {
                $table->unsignedInteger("price_$region")->nullable();
            }

            foreach (['a', 'b', 'c'] as $region) {
                $table->unsignedInteger("pack_$region")->nullable();
            }
        });

        // docs/plan/names-and-pricing.md (approved 2026-12-01).
        DB::table('plans')->where('key', 'basic')->update(['price_a' => 9900, 'price_b' => 4900, 'price_c' => 2500]);
        DB::table('plans')->where('key', 'pro')->update([
            'price_a' => 24900, 'price_b' => 12900, 'price_c' => 6900,
            'pack_a' => 9900, 'pack_b' => 4900, 'pack_c' => 2500,
        ]);

        // Only countries that are NOT region C are stored; Super Admin can move any country.
        Schema::create('country_regions', function (Blueprint $table): void {
            $table->char('country', 2)->primary();
            $table->char('region', 1);
            $table->timestamps();
        });

        $now = now();
        $rows = [];

        foreach (self::REGION_A as $country) {
            $rows[] = ['country' => $country, 'region' => 'A', 'created_at' => $now, 'updated_at' => $now];
        }

        foreach (self::REGION_B as $country) {
            $rows[] = ['country' => $country, 'region' => 'B', 'created_at' => $now, 'updated_at' => $now];
        }

        DB::table('country_regions')->insert($rows);

        Schema::table('schools', function (Blueprint $table): void {
            // The paid period: monthly | term | yearly; null = no end (Free, or set by hand).
            $table->string('billing_period', 8)->nullable()->after('plan_id');
            $table->date('plan_ends_on')->nullable()->after('billing_period');
            $table->unsignedSmallInteger('plan_packs')->default(0)->after('plan_ends_on');
            // The last reminder sent for this end date (14, 7 or 1 days before).
            $table->unsignedTinyInteger('plan_reminded')->nullable()->after('plan_packs');
            // Set when the grace ended and the school became read-only (once per end date).
            $table->timestamp('billing_lapsed_at')->nullable()->after('plan_reminded');
            $table->index('plan_ends_on');
        });

        Schema::create('platform_counters', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 40)->unique();
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->string('key', 60)->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('platform_invoices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('number', 20)->unique();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('plan_name', 60);
            $table->char('region', 1);
            $table->string('period', 8);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('packs')->default(0);
            // [{label, quantity, unit, amount}] in US cents.
            $table->json('lines');
            $table->unsignedBigInteger('subtotal');
            // Tax in hundredths of a percent (1500 = 15%).
            $table->unsignedSmallInteger('tax_rate')->default(0);
            $table->string('tax_name', 30)->nullable();
            $table->unsignedBigInteger('tax');
            $table->unsignedBigInteger('total');
            $table->char('currency', 3)->default('USD');
            // Who we are and who pays, as on the day of the invoice (never changes later).
            $table->json('seller');
            $table->json('buyer');
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 8)->default('unpaid');
            $table->date('paid_on')->nullable();
            $table->string('paid_method', 10)->nullable();
            $table->string('paid_reference', 100)->nullable();
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'issued_on']);
            $table->index(['status', 'due_on']);
        });

        Schema::create('upgrade_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('period', 8);
            $table->unsignedSmallInteger('packs')->default(0);
            $table->string('message', 1000)->nullable();
            // open | done | declined
            $table->string('status', 8)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upgrade_requests');
        Schema::dropIfExists('platform_invoices');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('platform_counters');

        Schema::table('schools', function (Blueprint $table): void {
            $table->dropIndex(['plan_ends_on']);
            $table->dropColumn(['billing_period', 'plan_ends_on', 'plan_packs', 'plan_reminded', 'billing_lapsed_at']);
        });

        Schema::dropIfExists('country_regions');

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn(['price_a', 'price_b', 'price_c', 'pack_a', 'pack_b', 'pack_c']);
        });
    }
};
