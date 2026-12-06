<?php

declare(strict_types=1);

namespace App\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Settings of the platform itself (not of a school). For now: our company details on invoices,
 * with an optional tax % (brief: "my company details, optional tax % set by me").
 */
final class PlatformSettings
{
    public const COMPANY_TEXT = ['name', 'address', 'email', 'phone', 'tax_id', 'tax_name'];

    /**
     * tax_rate is in hundredths of a percent (1500 = 15%; 0 = no tax line).
     *
     * @return array{name: string, address: string, email: string, phone: string, tax_id: string, tax_name: string, tax_rate: int}
     */
    public function company(): array
    {
        $saved = $this->get('company');
        $company = ['name' => 'SchoolMS', 'address' => '', 'email' => '', 'phone' => '', 'tax_id' => '', 'tax_name' => '', 'tax_rate' => 0];

        foreach (self::COMPANY_TEXT as $field) {
            if (isset($saved[$field]) && is_string($saved[$field])) {
                $company[$field] = $saved[$field];
            }
        }

        if (isset($saved['tax_rate']) && is_int($saved['tax_rate'])) {
            $company['tax_rate'] = $saved['tax_rate'];
        }

        return $company;
    }

    /**
     * @param  array{name: string, address: string, email: string, phone: string, tax_id: string, tax_name: string, tax_rate: int}  $company
     */
    public function setCompany(array $company): void
    {
        $this->put('company', $company);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $key): array
    {
        $value = DB::table('platform_settings')->where('key', $key)->value('value');
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function put(string $key, array $value): void
    {
        DB::table('platform_settings')->upsert(
            [['key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );
    }
}
