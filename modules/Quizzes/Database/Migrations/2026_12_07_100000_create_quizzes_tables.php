<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online quizzes (Phase 6 step 8, D121, D141–D144): a question bank per subject, quizzes for
 * sections (questions copied in, so later bank edits never change a quiz), and attempts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // choice | truefalse | short | number
            $table->string('kind', 10);
            $table->string('text', 1000);
            // choice: list of choice texts; others: null.
            $table->json('choices')->nullable();
            // choice: index; truefalse: bool; short: list of accepted texts; number: {value, range}.
            $table->json('answer');
            $table->unsignedTinyInteger('points');
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'subject_id']);
        });

        Schema::create('quizzes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('instructions')->nullable();
            $table->timestamp('opens_at');
            $table->timestamp('closes_at');
            // Time allowed for one attempt; null = until the quiz closes.
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->unsignedTinyInteger('attempts');
            $table->boolean('shuffle');
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'closes_at']);
        });

        Schema::create('quiz_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['quiz_id', 'section_id']);
            $table->index(['school_id', 'section_id']);
        });

        Schema::create('quiz_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10);
            $table->string('text', 1000);
            $table->json('choices')->nullable();
            $table->json('answer');
            $table->unsignedTinyInteger('points');
            $table->timestamps();

            $table->index(['quiz_id', 'position']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->timestamp('started_at');
            $table->timestamp('due_at');
            $table->timestamp('submitted_at')->nullable();
            // The order this student sees: [{item, choices: [original index, ...]}].
            $table->json('layout');
            // item id => the student's answer.
            $table->json('answers');
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total');
            $table->unsignedSmallInteger('tab_leaves')->default(0);
            $table->timestamps();

            $table->unique(['quiz_id', 'student_id', 'number']);
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_items');
        Schema::dropIfExists('quiz_sections');
        Schema::dropIfExists('quizzes');
        Schema::dropIfExists('quiz_questions');
    }
};
