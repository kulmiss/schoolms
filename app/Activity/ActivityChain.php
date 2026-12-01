<?php

declare(strict_types=1);

namespace App\Activity;

use JsonException;

/**
 * How activity rows are hashed. Each row's hash covers its own fields and the hash of
 * the row before it, so changing or removing any row breaks every hash after it.
 */
final class ActivityChain
{
    /** prev_hash of the first row of every school. */
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Stable JSON: object keys sorted at every level, lists kept in order.
     *
     * @param  array<mixed>  $data
     *
     * @throws JsonException
     */
    public static function canonicalJson(array $data): string
    {
        // Round-trip first so dates, enums and objects become plain JSON values.
        $plain = json_decode(json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true, 512, JSON_THROW_ON_ERROR);

        return json_encode(
            self::sortKeys(is_array($plain) ? $plain : []),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * @param  array{school_id: int, seq: int, prev_hash: string, created_at: string, actor_user_id: int|null, action: string, subject_type: string|null, subject_id: string|null, subject_label: string|null, changes: string, ip: string|null}  $row
     *
     * @throws JsonException
     */
    public static function hash(array $row): string
    {
        $ordered = [
            $row['school_id'], $row['seq'], $row['prev_hash'], $row['created_at'], $row['actor_user_id'],
            $row['action'], $row['subject_type'], $row['subject_id'], $row['subject_label'], $row['changes'], $row['ip'],
        ];

        return hash('sha256', json_encode($ordered, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }

        return $value;
    }
}
