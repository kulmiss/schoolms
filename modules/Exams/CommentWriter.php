<?php

declare(strict_types=1);

namespace Modules\Exams;

/**
 * Smart comment suggestions (brief: rule-based, no paid AI). The class teacher can change
 * every word. Sentences use the first name, the strongest and weakest subject, the change
 * since the previous term, failed subjects and attendance.
 */
final class CommentWriter
{
    /** Points up or down since last term that count as a real change. */
    public const TREND_POINTS = 5.0;

    /** Below this attendance % the comment asks for better attendance. */
    public const LOW_ATTENDANCE = 90.0;

    /**
     * @param  array{first_name: string, average: float|null, previous: float|null, best: string|null, weakest: string|null,
     *               failed: int, attendance: float|null, words: bool, top_words: int, subjects: int}  $facts
     */
    public function suggest(array $facts): string
    {
        $name = $facts['first_name'];

        if ($facts['words']) {
            return $this->words($facts, $name);
        }

        $average = $facts['average'];

        if ($average === null) {
            return (string) __(':name has no results for this period yet.', ['name' => $name]);
        }

        $sentences = [match (true) {
            $average >= 80 => __(':name has done excellent work. Well done!', ['name' => $name]),
            $average >= 70 => __(':name has done very good work.', ['name' => $name]),
            $average >= 60 => __(':name has done good work and can reach higher.', ['name' => $name]),
            $average >= 50 => __(':name has made fair progress; more effort will bring better results.', ['name' => $name]),
            default => __(':name needs much more effort. Let us work together at school and at home.', ['name' => $name]),
        }];

        if ($facts['best'] !== null && $average >= 50) {
            $sentences[] = __('Strongest subject: :subject.', ['subject' => $facts['best']]);
        }

        if ($facts['weakest'] !== null && $facts['weakest'] !== $facts['best']) {
            $sentences[] = $facts['failed'] > 0
                ? __('Needs extra help in :subject.', ['subject' => $facts['weakest']])
                : __('Can improve most in :subject.', ['subject' => $facts['weakest']]);
        }

        if ($facts['previous'] !== null) {
            $change = $average - $facts['previous'];

            if ($change >= self::TREND_POINTS) {
                $sentences[] = __('A clear improvement since last term.');
            } elseif ($change <= -self::TREND_POINTS) {
                $sentences[] = __('Results went down since last term; please watch this closely.');
            }
        }

        if ($facts['attendance'] !== null && $facts['attendance'] < self::LOW_ATTENDANCE) {
            $sentences[] = __('Better attendance will help.');
        }

        return implode(' ', array_map('strval', $sentences));
    }

    /**
     * @param  array{top_words: int, subjects: int, attendance: float|null}  $facts
     */
    private function words(array $facts, string $name): string
    {
        if ($facts['subjects'] === 0) {
            return (string) __(':name has no results for this period yet.', ['name' => $name]);
        }

        $sentences = [$facts['subjects'] <= $facts['top_words'] * 2
            ? __(':name is doing very well and enjoys learning.', ['name' => $name])
            : __(':name is growing step by step. Keep encouraging at home.', ['name' => $name])];

        if ($facts['attendance'] !== null && $facts['attendance'] < self::LOW_ATTENDANCE) {
            $sentences[] = __('Better attendance will help.');
        }

        return implode(' ', array_map('strval', $sentences));
    }
}
