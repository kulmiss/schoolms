<?php

declare(strict_types=1);

namespace Modules\Quizzes;

use Illuminate\Validation\ValidationException;

/** Question rules and automatic marking (D141): choice, true/false, short text, number. */
final class Marking
{
    public const KINDS = ['choice', 'truefalse', 'short', 'number'];

    public const MAX_CHOICES = 6;

    public const MAX_ACCEPTED = 5;

    /**
     * Checks a question typed by staff and returns it ready to store.
     *
     * @param  array<string, mixed>  $in  kind, text, points, and: choices + correct (choice), is_true (truefalse),
     *                                    accepted (short), value + range (number)
     * @return array{kind: string, text: string, choices: list<string>|null, answer: mixed, points: int}
     */
    public static function clean(array $in): array
    {
        $kind = is_string($in['kind'] ?? null) && in_array($in['kind'], self::KINDS, true) ? $in['kind']
            : self::fail('kind', __('Choose the kind of question.'));
        $text = is_string($in['text'] ?? null) ? trim($in['text']) : '';
        ($text !== '' && mb_strlen($text) <= 1000) || self::fail('text', __('Write the question (up to 1000 letters).'));
        $points = filter_var($in['points'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $points !== false || self::fail('points', __('Points must be from 1 to 100.'));

        [$choices, $answer] = match ($kind) {
            'choice' => self::choice($in),
            'truefalse' => [null, self::truth($in['is_true'] ?? null) ?? self::fail('is_true', __('Choose true or false.'))],
            'short' => [null, self::accepted($in['accepted'] ?? null)],
            default => [null, self::numberAnswer($in)],
        };

        return ['kind' => $kind, 'text' => $text, 'choices' => $choices, 'answer' => $answer, 'points' => $points];
    }

    /** Is the student's answer right? A missing or malformed answer is wrong. */
    public static function isRight(string $kind, mixed $answer, mixed $given): bool
    {
        return match ($kind) {
            'choice' => is_int($given) && $given === $answer,
            'truefalse' => is_bool($given) && $given === $answer,
            'short' => is_string($given) && is_array($answer) && self::normalText($given) !== ''
                && in_array(self::normalText($given), array_map(fn (mixed $a): string => self::normalText((string) $a), $answer), true),
            'number' => is_array($answer) && ($n = self::number($given)) !== null
                && abs($n - (float) $answer['value']) <= (float) $answer['range'] + 1e-9,
            default => false,
        };
    }

    /** Capital letters and extra spaces do not count (D141). */
    public static function normalText(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    /** "3.5", "3,5", " -2 " → a number; anything else → null. */
    public static function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $text = str_replace(',', '.', trim($value));

        return preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', $text) === 1 ? (float) $text : null;
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{0: list<string>, 1: int}
     */
    private static function choice(array $in): array
    {
        $raw = is_array($in['choices'] ?? null) ? array_values($in['choices']) : [];
        $choices = array_map(fn (mixed $c): string => is_string($c) ? trim($c) : '', $raw);

        if (count($choices) < 2 || count($choices) > self::MAX_CHOICES || in_array('', $choices, true)
            || array_filter($choices, fn (string $c): bool => mb_strlen($c) > 300) !== []) {
            self::fail('choices', __('Write 2 to 6 choices (up to 300 letters each).'));
        }

        if (count(array_unique(array_map(self::normalText(...), $choices))) !== count($choices)) {
            self::fail('choices', __('Two choices are the same.'));
        }

        $correct = filter_var($in['correct'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => count($choices) - 1]]);

        return [$choices, $correct !== false ? $correct : self::fail('correct', __('Choose the right answer.'))];
    }

    /**
     * @return list<string>
     */
    private static function accepted(mixed $raw): array
    {
        $list = is_array($raw) ? array_values(array_filter(array_map(fn (mixed $a): string => is_string($a) ? trim($a) : '', $raw),
            fn (string $a): bool => $a !== '')) : [];

        if ($list === [] || count($list) > self::MAX_ACCEPTED || array_filter($list, fn (string $a): bool => mb_strlen($a) > 100) !== []) {
            self::fail('accepted', __('Write 1 to 5 accepted answers (up to 100 letters each).'));
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{value: float, range: float}
     */
    private static function numberAnswer(array $in): array
    {
        $value = self::number($in['value'] ?? null) ?? self::fail('value', __('Write the right number.'));
        $range = ($in['range'] ?? null) === null || $in['range'] === '' ? 0.0 : self::number($in['range']);
        ($range !== null && $range >= 0) || self::fail('range', __('The range must be 0 or more.'));

        return ['value' => $value, 'range' => (float) $range];
    }

    private static function truth(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        // filter_var reads null and '' as false; here they mean "not chosen".
        return $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
