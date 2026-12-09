<?php

declare(strict_types=1);

namespace App\Search;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Finds people whose name is split over several columns (first, middle, last name).
 * "Amina Yusuf", "yusuf amina" and "Amina Yu" all find Amina Yusuf: every typed word
 * must start one of the name columns. Code columns (a student number, a phone) are
 * matched against the whole text instead.
 */
final class NameSearch
{
    /** Words after this many are ignored (keeps the query small). */
    private const MAX_WORDS = 5;

    /**
     * @param  list<string>  $nameColumns
     * @param  list<string>  $codeColumns
     */
    public static function apply(Builder $query, string $search, array $nameColumns, array $codeColumns = []): void
    {
        $words = self::words($search);

        if ($words === []) {
            return;
        }

        $query->where(function (Builder $outer) use ($words, $search, $nameColumns, $codeColumns): void {
            $outer->where(function (Builder $all) use ($words, $nameColumns): void {
                foreach ($words as $word) {
                    $like = self::escape($word).'%';
                    $all->where(function (Builder $any) use ($like, $nameColumns): void {
                        foreach ($nameColumns as $column) {
                            $any->orWhere($column, 'like', $like);
                        }
                    });
                }
            });

            foreach ($codeColumns as $column) {
                $outer->orWhere($column, 'like', self::escape(trim($search)).'%');
            }
        });
    }

    /**
     * @return list<string>
     */
    public static function words(string $search): array
    {
        $words = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY);

        return array_slice($words === false ? [] : $words, 0, self::MAX_WORDS);
    }

    /** "%" and "_" typed by a person are letters, not wildcards. */
    public static function escape(string $text): string
    {
        return addcslashes($text, '%_\\');
    }
}
