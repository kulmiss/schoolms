<?php

declare(strict_types=1);

namespace Modules\Attendance;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Attendance\Models\AttendanceCard;

/**
 * QR card codes: made the first time a card is printed, replaced when a card is lost.
 */
final class Cards
{
    /**
     * The codes of many holders at once (missing ones are made).
     *
     * @param  list<int>  $ids
     * @return Collection<int, string> holder id => code
     */
    public function codesFor(string $type, array $ids): Collection
    {
        $have = AttendanceCard::query()->where('holder_type', $type)->whereIn('holder_id', $ids)->pluck('code', 'holder_id');

        foreach (array_diff($ids, $have->keys()->all()) as $id) {
            $have[$id] = $this->make($type, $id);
        }

        return $have;
    }

    /** A new code: the old card stops working at once. */
    public function renew(string $type, int $id): string
    {
        $card = AttendanceCard::query()->where('holder_type', $type)->where('holder_id', $id)->first();

        if ($card === null) {
            return $this->make($type, $id);
        }

        $card->update(['code' => self::newCode()]);

        return $card->code;
    }

    /** The card of a scanned QR text in this school, or null (other school, old card, any other QR). */
    public function find(string $scanned): ?AttendanceCard
    {
        $scanned = trim($scanned);

        if (! str_starts_with($scanned, AttendanceCard::PREFIX)) {
            return null;
        }

        return AttendanceCard::query()->where('code', substr($scanned, strlen(AttendanceCard::PREFIX)))->first();
    }

    private function make(string $type, int $id): string
    {
        try {
            return AttendanceCard::query()->create(['holder_type' => $type, 'holder_id' => $id, 'code' => self::newCode()])->code;
        } catch (UniqueConstraintViolationException) {
            // Made at the same moment by another request.
            return (string) AttendanceCard::query()->where('holder_type', $type)->where('holder_id', $id)->value('code');
        }
    }

    private static function newCode(): string
    {
        return Str::random(32);
    }
}
