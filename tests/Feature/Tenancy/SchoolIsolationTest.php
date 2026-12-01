<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\School;
use App\Tenancy\AppendOnly;
use App\Tenancy\AppendOnlyViolation;
use App\Tenancy\CrossSchoolWrite;
use App\Tenancy\MissingSchoolContext;
use App\Tenancy\SchoolBuilder;
use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TenantModels;
use Tests\TestCase;

/**
 * Runs the same isolation checks on EVERY school-owned model, found automatically.
 * A new model is covered the moment it uses BelongsToSchool.
 */
final class SchoolIsolationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{class-string<Model>}>
     */
    public static function tenantModels(): iterable
    {
        foreach (TenantModels::all() as $model) {
            yield class_basename($model) => [$model];
        }
    }

    public function test_tenant_models_are_discovered(): void
    {
        $this->assertNotEmpty(TenantModels::all());
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_model_has_a_factory(string $model): void
    {
        $this->assertContains(HasFactory::class, class_uses_recursive($model), "$model needs a factory for isolation tests.");
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_model_uses_the_school_builder(string $model): void
    {
        $school = $this->makeSchool();

        $this->assertInstanceOf(SchoolBuilder::class, $this->inSchool($school, fn () => $model::query()));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_a_school_sees_only_its_own_rows(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $rowA = $this->inSchool($a, fn () => $model::factory()->create());
        $rowB = $this->inSchool($b, fn () => $model::factory()->create());

        $this->inSchool($a, function () use ($model, $rowA, $rowB): void {
            $ids = $model::query()->pluck('id')->all();
            $this->assertContains($rowA->getKey(), $ids);
            $this->assertNotContains($rowB->getKey(), $ids);
            $this->assertNull($model::query()->find($rowB->getKey()));
            $this->assertFalse($model::query()->whereKey($rowB->getKey())->exists());
        });
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_bulk_update_and_delete_never_touch_another_school(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $this->inSchool($a, fn () => $model::factory()->create());
        $rowB = $this->inSchool($b, fn () => $model::factory()->create());
        $before = $rowB->fresh()?->getAttributes();

        $this->inSchool($a, function () use ($model): void {
            // Append-only models must refuse bulk writes outright; others must stay inside the school.
            $this->expectRefusalIfAppendOnly($model, fn () => $model::query()->update(['updated_at' => now()->addYear()]));
            $this->expectRefusalIfAppendOnly($model, fn () => $model::query()->forceDelete());
        });

        $this->context()->bypass(function () use ($model, $rowB, $before): void {
            $after = $model::query()->withoutGlobalScopes()->find($rowB->getKey());
            $this->assertNotNull($after, 'Another school deleted this row.');
            $this->assertSame($before, $after->getAttributes(), 'Another school changed this row.');
        });
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_reading_without_a_school_fails(string $model): void
    {
        $this->expectException(MissingSchoolContext::class);

        $model::query()->get();
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_creating_without_a_school_fails(string $model): void
    {
        $school = $this->makeSchool();
        $attributes = $this->inSchool($school, fn () => $model::factory()->make()->getAttributes());
        unset($attributes['school_id']);

        $this->expectException(MissingSchoolContext::class);

        (new $model)->forceFill($attributes)->save();
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_creating_a_row_for_another_school_fails(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];

        $this->expectException(CrossSchoolWrite::class);

        $this->inSchool($a, fn () => $model::factory()->create(['school_id' => $b->id]));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_moving_a_row_to_another_school_fails(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $row = $this->inSchool($a, fn () => $model::factory()->create());

        $this->expectException($this->isAppendOnly($model) ? AppendOnlyViolation::class : CrossSchoolWrite::class);

        $this->inSchool($a, fn () => $row->forceFill(['school_id' => $b->id])->save());
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_raw_insert_is_tagged_with_the_current_school(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $row = $this->rawRow($model, $a);

        if ($this->isAppendOnly($model)) {
            $this->expectException(AppendOnlyViolation::class);
        }

        $this->inSchool($b, fn () => $model::query()->insert($row));

        $this->context()->bypass(function () use ($model, $row, $b): void {
            $query = $model::query()->withoutGlobalScopes();
            $saved = isset($row['ulid']) ? $query->where('ulid', $row['ulid'])->firstOrFail() : $query->latest('id')->firstOrFail();
            $this->assertSame($b->id, (int) $saved->getAttribute('school_id'));
        });
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_raw_insert_for_another_school_fails(string $model): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $row = ['school_id' => $b->id] + $this->rawRow($model, $a);

        $this->expectException($this->isAppendOnly($model) ? AppendOnlyViolation::class : CrossSchoolWrite::class);

        $this->inSchool($a, fn () => $model::query()->insert($row));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_upsert_must_be_keyed_by_school(string $model): void
    {
        $a = $this->makeSchool();
        $row = $this->rawRow($model, $a);

        $this->expectException(LogicException::class);

        $this->inSchool($a, fn () => $model::query()->upsert([$row], ['ulid']));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tenantModels')]
    public function test_insert_using_is_blocked(string $model): void
    {
        $a = $this->makeSchool();

        $this->expectException(LogicException::class);

        $this->inSchool($a, fn () => $model::query()->insertUsing(['school_id'], $model::query()->select('school_id')));
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function isAppendOnly(string $model): bool
    {
        return is_subclass_of($model, AppendOnly::class);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function expectRefusalIfAppendOnly(string $model, Closure $write): void
    {
        if (! $this->isAppendOnly($model)) {
            $write();

            return;
        }

        try {
            $write();
            $this->fail("$model is append-only but allowed a bulk write.");
        } catch (AppendOnlyViolation) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * A full row from the model factory, without school_id, ready for a raw insert.
     *
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    private function rawRow(string $model, School $helper): array
    {
        $made = $this->inSchool($helper, fn () => $model::factory()->make());
        $row = $made->getAttributes();
        unset($row['school_id']);
        if (in_array('ulid', $made->uniqueIds(), true)) {
            $row['ulid'] = (string) Str::ulid();
        }
        $row['created_at'] = $row['updated_at'] = now()->toDateTimeString();

        return $row;
    }
}
