<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DateOnlyTest extends TestCase
{
    public function test_it_stores_and_reads_plain_days(): void
    {
        $cast = new DateOnly;
        $model = new class extends Model {};

        $this->assertSame('2026-12-23', $cast->set($model, 'd', '2026-12-23', []));
        $this->assertSame('2026-12-23', $cast->set($model, 'd', Carbon::parse('2026-12-23 22:15:00'), []));
        $this->assertNull($cast->set($model, 'd', null, []));
        $this->assertSame('2026-12-23 00:00:00', $cast->get($model, 'd', '2026-12-23', [])?->format('Y-m-d H:i:s'));
        // Old rows written as "YYYY-MM-DD 00:00:00" read back as the same day.
        $this->assertSame('2026-12-23', $cast->get($model, 'd', '2026-12-23 00:00:00', [])?->format('Y-m-d'));

        $this->expectException(InvalidArgumentException::class);
        $cast->set($model, 'd', '23/12/2026', []);
    }
}
