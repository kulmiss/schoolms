<?php

declare(strict_types=1);

namespace Modules\Quizzes\Tests;

use Illuminate\Validation\ValidationException;
use Modules\Quizzes\Marking;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Question rules and automatic marking (D141). */
final class MarkingTest extends TestCase
{
    public function test_clean_questions(): void
    {
        $this->assertSame(['kind' => 'choice', 'text' => '2 + 2?', 'choices' => ['3', '4', '5'], 'answer' => 1, 'points' => 2],
            Marking::clean(['kind' => 'choice', 'text' => ' 2 + 2? ', 'choices' => ['3', ' 4', '5'], 'correct' => '1', 'points' => '2']));
        $this->assertSame(['kind' => 'truefalse', 'text' => 'Fish swim.', 'choices' => null, 'answer' => false, 'points' => 1],
            Marking::clean(['kind' => 'truefalse', 'text' => 'Fish swim.', 'is_true' => '0']));
        $this->assertSame(['Nairobi', 'nairobi city'], Marking::clean(['kind' => 'short', 'text' => 'Capital?', 'accepted' => ['Nairobi', ' ', 'nairobi city']])['answer']);
        $this->assertSame(['value' => 3.5, 'range' => 0.05], Marking::clean(['kind' => 'number', 'text' => 'x?', 'value' => '3,5', 'range' => '0.05'])['answer']);
        $this->assertSame(['value' => -2.0, 'range' => 0.0], Marking::clean(['kind' => 'number', 'text' => 'x?', 'value' => '-2'])['answer']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function badQuestions(): array
    {
        return [
            'no kind' => [['kind' => 'essay', 'text' => 'x'], 'kind'],
            'no text' => [['kind' => 'truefalse', 'text' => '  ', 'is_true' => true], 'text'],
            'long text' => [['kind' => 'truefalse', 'text' => str_repeat('a', 1001), 'is_true' => true], 'text'],
            'points 0' => [['kind' => 'truefalse', 'text' => 'x', 'is_true' => true, 'points' => 0], 'points'],
            'points 101' => [['kind' => 'truefalse', 'text' => 'x', 'is_true' => true, 'points' => 101], 'points'],
            'true/false not chosen' => [['kind' => 'truefalse', 'text' => 'x', 'is_true' => ''], 'is_true'],
            'true/false missing' => [['kind' => 'truefalse', 'text' => 'x'], 'is_true'],
            'one choice' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['a'], 'correct' => 0], 'choices'],
            'seven choices' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['a', 'b', 'c', 'd', 'e', 'f', 'g'], 'correct' => 0], 'choices'],
            'empty choice' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['a', ' '], 'correct' => 0], 'choices'],
            'same choices' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['Yes', ' yes'], 'correct' => 0], 'choices'],
            'right answer outside' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['a', 'b'], 'correct' => 2], 'correct'],
            'right answer missing' => [['kind' => 'choice', 'text' => 'x', 'choices' => ['a', 'b']], 'correct'],
            'no accepted' => [['kind' => 'short', 'text' => 'x', 'accepted' => [' ']], 'accepted'],
            'six accepted' => [['kind' => 'short', 'text' => 'x', 'accepted' => ['a', 'b', 'c', 'd', 'e', 'f']], 'accepted'],
            'not a number' => [['kind' => 'number', 'text' => 'x', 'value' => 'ten'], 'value'],
            'negative range' => [['kind' => 'number', 'text' => 'x', 'value' => '1', 'range' => '-1'], 'range'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('badQuestions')]
    public function test_bad_questions_are_refused(array $input, string $field): void
    {
        try {
            Marking::clean($input);
            $this->fail('Should be refused.');
        } catch (ValidationException $e) {
            $this->assertSame([$field], array_keys($e->errors()));
        }
    }

    public function test_marking(): void
    {
        $this->assertTrue(Marking::isRight('choice', 1, 1));
        $this->assertFalse(Marking::isRight('choice', 1, 0));
        $this->assertFalse(Marking::isRight('choice', 1, '1'), 'Saved answers are numbers.');
        $this->assertTrue(Marking::isRight('truefalse', false, false));
        $this->assertFalse(Marking::isRight('truefalse', false, null));
        $this->assertTrue(Marking::isRight('short', ['Nairobi'], '  NAIROBI '));
        $this->assertTrue(Marking::isRight('short', ['New  York'], 'new york'));
        $this->assertFalse(Marking::isRight('short', ['Nairobi'], 'Nairobi city'));
        $this->assertFalse(Marking::isRight('short', ['Nairobi'], '   '));
        $this->assertTrue(Marking::isRight('number', ['value' => 3.5, 'range' => 0.0], '3,5'));
        $this->assertTrue(Marking::isRight('number', ['value' => 3.5, 'range' => 0.1], '3.6'));
        $this->assertFalse(Marking::isRight('number', ['value' => 3.5, 'range' => 0.1], '3.61'));
        $this->assertFalse(Marking::isRight('number', ['value' => 3.5, 'range' => 0.0], '3.5 cm'));
        $this->assertFalse(Marking::isRight('number', ['value' => 0.0, 'range' => 0.0], null));
    }
}
