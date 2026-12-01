<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * Query builder for school-owned models. It closes the paths where Laravel
 * skips global scopes or model events:
 * - forceDelete() on a query (Laravel runs it WITHOUT global scopes),
 * - insert*() (no "creating" event, so school_id is not checked),
 * - upsert() (could update a row of another school on a unique-key clash),
 * - insertUsing() (rows come from another query; cannot be checked).
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class SchoolBuilder extends Builder
{
    /**
     * Delete rows for real (also archived ones), but ONLY in the current school.
     */
    public function forceDelete(): mixed
    {
        return $this->withoutGlobalScope(SoftDeletingScope::class)->toBase()->delete();
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insert(array $values): bool
    {
        return $this->query->insert($this->guardRows($values));
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insertOrIgnore(array $values): int
    {
        return $this->query->insertOrIgnore($this->guardRows($values));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function insertGetId(array $values, ?string $sequence = null): int
    {
        $rows = $this->guardRows([$values]);

        return (int) $this->query->insertGetId($rows[0], $sequence);
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<string>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        if (! app(CurrentSchool::class)->isBypassed()) {
            if (! in_array('school_id', (array) $uniqueBy, true)) {
                throw new LogicException('upsert() on school data must include school_id in its unique columns.');
            }

            if ($update !== null && in_array('school_id', $update, true)) {
                throw new CrossSchoolWrite;
            }
        }

        $isList = $values !== [] && is_array($values[array_key_first($values)]);

        return parent::upsert($this->guardRows($isList ? $values : [$values]), $uniqueBy, $update);
    }

    /**
     * @param  array<string>  $columns
     */
    public function insertUsing(array $columns, mixed $query): int
    {
        $this->allowOnlyWhenBypassed('insertUsing');

        return $this->query->insertUsing($columns, $query);
    }

    /**
     * @param  array<string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, mixed $query): int
    {
        $this->allowOnlyWhenBypassed('insertOrIgnoreUsing');

        return $this->query->insertOrIgnoreUsing($columns, $query);
    }

    /**
     * Sets or checks school_id on every row.
     *
     * @param  array<mixed>  $values
     * @return list<array<string, mixed>>
     */
    private function guardRows(array $values): array
    {
        if ($values === []) {
            return [];
        }

        $rows = is_array($values[array_key_first($values)]) ? array_values($values) : [$values];
        $context = app(CurrentSchool::class);

        return array_map(static function (mixed $row) use ($context): array {
            if (! is_array($row)) {
                throw new LogicException('Each inserted row must be an array.');
            }

            /** @var array<string, mixed> $row */
            $given = $row['school_id'] ?? null;

            if ($context->isBypassed()) {
                if ($given === null) {
                    throw new MissingSchoolContext;
                }

                return $row;
            }

            $current = $context->idOrFail();

            if ($given === null) {
                $row['school_id'] = $current;
            } elseif ((int) $given !== $current) {
                throw new CrossSchoolWrite;
            }

            return $row;
        }, $rows);
    }

    private function allowOnlyWhenBypassed(string $method): void
    {
        if (! app(CurrentSchool::class)->isBypassed()) {
            throw new LogicException("$method() is not allowed on school data. Use normal inserts.");
        }
    }
}
