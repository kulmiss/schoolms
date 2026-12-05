<?php

declare(strict_types=1);

namespace App\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Countries → price regions A (high income), B (upper-middle) and C (the rest), from the World
 * Bank groups. Only A and B countries are stored; any other country, or none, is C.
 */
final class PriceRegions
{
    public const ALL = ['A', 'B', 'C'];

    public const DEFAULT = 'C';

    public function of(?string $country): string
    {
        if ($country === null || $country === '') {
            return self::DEFAULT;
        }

        $region = DB::table('country_regions')->where('country', strtoupper($country))->value('region');

        return is_string($region) ? $region : self::DEFAULT;
    }

    /**
     * @return array<string, string> country → region, for the countries that are not C
     */
    public function stored(): array
    {
        /** @var array<string, string> */
        return DB::table('country_regions')->orderBy('country')->pluck('region', 'country')->all();
    }

    public function set(string $country, string $region): void
    {
        $country = strtoupper($country);

        if ($region === self::DEFAULT) {
            DB::table('country_regions')->where('country', $country)->delete();

            return;
        }

        DB::table('country_regions')->upsert(
            [['country' => $country, 'region' => $region, 'created_at' => now(), 'updated_at' => now()]],
            ['country'],
            ['region', 'updated_at'],
        );
    }
}
