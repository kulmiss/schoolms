<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * School builder that refuses every bulk change. New rows go only through Model::save(),
 * so model events (school tag, hash chain) always run.
 *
 * @template TModel of Model
 *
 * @extends SchoolBuilder<TModel>
 */
class AppendOnlyBuilder extends SchoolBuilder
{
    /**
     * @param  array<mixed>  $values
     */
    public function update(array $values): int
    {
        throw $this->violation();
    }

    public function delete(): mixed
    {
        throw $this->violation();
    }

    public function forceDelete(): mixed
    {
        throw $this->violation();
    }

    /**
     * @param  mixed  $column
     * @param  float|int  $amount
     * @param  array<mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw $this->violation();
    }

    /**
     * @param  mixed  $column
     * @param  float|int  $amount
     * @param  array<mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<mixed>  $columns
     * @param  array<mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<mixed>  $columns
     * @param  array<mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        throw $this->violation();
    }

    /**
     * @param  string|null  $column
     */
    public function touch($column = null): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insert(array $values): bool
    {
        throw $this->violation();
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insertOrIgnore(array $values): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function insertGetId(array $values, ?string $sequence = null): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<string>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<string>  $columns
     */
    public function insertUsing(array $columns, mixed $query): int
    {
        throw $this->violation();
    }

    /**
     * @param  array<string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, mixed $query): int
    {
        throw $this->violation();
    }

    public function truncate(): void
    {
        throw $this->violation();
    }

    private function violation(): AppendOnlyViolation
    {
        return new AppendOnlyViolation($this->getModel()->getTable());
    }
}
