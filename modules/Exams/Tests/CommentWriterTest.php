<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use Modules\Exams\CommentWriter;
use Tests\TestCase;

final class CommentWriterTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $facts
     */
    private function say(array $facts): string
    {
        return (new CommentWriter)->suggest($facts + ['first_name' => 'Joy', 'average' => null, 'previous' => null, 'best' => null,
            'weakest' => null, 'failed' => 0, 'attendance' => null, 'words' => false, 'top_words' => 0, 'subjects' => 0]);
    }

    public function test_the_level_the_change_since_last_term_and_attendance(): void
    {
        $this->assertSame('Joy has done excellent work. Well done! Strongest subject: Art. Can improve most in Maths. A clear improvement since last term.',
            $this->say(['average' => 85.0, 'previous' => 80.0, 'best' => 'Art', 'weakest' => 'Maths']));
        // 4.99 points is not a real change; 5 is.
        $this->assertSame('Joy has done very good work.', $this->say(['average' => 74.99, 'previous' => 70.0]));
        $this->assertSame('Joy has made fair progress; more effort will bring better results. Results went down since last term; please watch this closely.',
            $this->say(['average' => 55.0, 'previous' => 60.0]));
        // Below 50: no "strongest subject"; low attendance is named.
        $this->assertSame('Joy needs much more effort. Let us work together at school and at home. Needs extra help in Maths. Better attendance will help.',
            $this->say(['average' => 40.0, 'best' => 'Art', 'weakest' => 'Maths', 'failed' => 2, 'attendance' => 89.9]));
        $this->assertSame('Joy has no results for this period yet.', $this->say([]));
    }

    public function test_words_only_classes(): void
    {
        $this->assertSame('Joy is doing very well and enjoys learning.', $this->say(['words' => true, 'top_words' => 2, 'subjects' => 4]));
        $this->assertSame('Joy is growing step by step. Keep encouraging at home. Better attendance will help.',
            $this->say(['words' => true, 'top_words' => 1, 'subjects' => 4, 'attendance' => 80.0]));
        $this->assertSame('Joy has no results for this period yet.', $this->say(['words' => true]));
    }
}
