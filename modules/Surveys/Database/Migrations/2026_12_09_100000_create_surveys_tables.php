<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Surveys for parents (Phase 6 step 10, D149–D152).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('title', 120);
            $table->text('intro')->nullable();
            $table->boolean('anonymous');
            // The last day parents may answer (school time).
            $table->date('closes_on');
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'sent_at']);
        });

        Schema::create('survey_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            // school | class | section
            $table->string('kind', 10);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('label', 120);
            $table->timestamps();
        });

        Schema::create('survey_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            // one | many | rating | text
            $table->string('kind', 10);
            $table->string('text', 500);
            $table->json('choices')->nullable();
            $table->boolean('required');
            $table->timestamps();

            $table->index(['survey_id', 'position']);
        });

        Schema::create('survey_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Yes/no only, no time: for anonymous surveys a time could point to the answer (D150).
            $table->boolean('answered')->default(false);
            $table->timestamps();

            $table->unique(['survey_id', 'user_id']);
            $table->index(['school_id', 'user_id']);
        });

        Schema::create('survey_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            // Empty for anonymous surveys (D150).
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // question id => answer
            $table->json('answers');
            // Present for the shared tooling, but never filled by the app: for anonymous surveys a time could point to the parent (D150).
            $table->timestamps();

            $table->index(['survey_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('survey_recipients');
        Schema::dropIfExists('survey_questions');
        Schema::dropIfExists('survey_targets');
        Schema::dropIfExists('surveys');
    }
};
