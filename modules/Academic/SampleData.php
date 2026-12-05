<?php

declare(strict_types=1);

namespace Modules\Academic;

/**
 * Example classes and subjects for each school level (setup wizard).
 * Names are plain English; schools rename them as they like.
 */
final class SampleData
{
    /**
     * @return array<string, array{classes: list<string>, subjects: list<array{0: string, 1: string, 2: int, 3: bool}>}>
     *                                                                                                                   level => classes, and subjects as [name, code, lessons a week, elective]
     */
    public static function levels(): array
    {
        $courses = ['Beginner', 'Intermediate', 'Advanced'];

        return [
            'kg' => ['classes' => ['KG 1', 'KG 2', 'KG 3'], 'subjects' => [
                ['Literacy', 'LIT', 6, false], ['Numeracy', 'NUM', 6, false], ['Play and art', 'PLAY', 4, false], ['Music and movement', 'MUS', 2, false],
            ]],
            'primary' => ['classes' => ['Grade 1', 'Grade 2', 'Grade 3', 'Grade 4', 'Grade 5', 'Grade 6'], 'subjects' => [
                ['Mathematics', 'MATH', 6, false], ['English', 'ENG', 6, false], ['Science', 'SCI', 4, false], ['Social studies', 'SST', 3, false],
                ['Art', 'ART', 2, false], ['Physical education', 'PE', 2, false],
            ]],
            'secondary' => ['classes' => ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], 'subjects' => [
                ['Mathematics', 'MATH', 5, false], ['English', 'ENG', 5, false], ['Physics', 'PHY', 3, false], ['Chemistry', 'CHE', 3, false],
                ['Biology', 'BIO', 3, false], ['History', 'HIS', 2, false], ['Geography', 'GEO', 2, false], ['ICT', 'ICT', 2, false],
                ['French', 'FR', 2, true], ['Arabic', 'AR', 2, true],
            ]],
            'tuition' => ['classes' => ['Group 1', 'Group 2'], 'subjects' => [['Mathematics', 'MATH', 3, false], ['English', 'ENG', 3, false], ['Science', 'SCI', 2, false]]],
            'language' => ['classes' => $courses, 'subjects' => [['Speaking', 'SPK', 3, false], ['Reading and writing', 'RW', 3, false], ['Grammar', 'GRM', 2, false]]],
            'computer' => ['classes' => $courses, 'subjects' => [['Computer basics', 'CB', 2, false], ['Office tools', 'OFF', 3, false], ['Programming', 'PRG', 3, false]]],
            'skills' => ['classes' => $courses, 'subjects' => [['Theory', 'THE', 2, false], ['Practice', 'PRA', 4, false]]],
        ];
    }
}
