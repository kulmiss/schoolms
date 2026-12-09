<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promotion at year end (Phase 4 step 5): a run from one year to the next, with a line per
 * student (the suggestion from the pass rules, D81, and what the office decided).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('from_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('to_year_id')->constrained('academic_years')->cascadeOnDelete();
            // draft (being reviewed) | done (saved: the new year's classes are made)
            $table->string('status', 10)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('done_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'from_year_id'], 'promotion_runs_from_unique');
        });

        Schema::create('promotion_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('promotion_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_section_id')->constrained('sections')->cascadeOnDelete();
            $table->decimal('average', 5, 2)->nullable();
            $table->unsignedSmallInteger('failed')->default(0);
            // Why the suggestion: e.g. "below the pass mark", "failed Mathematics (must pass)".
            $table->string('reason', 200)->nullable();
            // promote | repeat | finish (last class) — the pass rules' suggestion
            $table->string('suggestion', 10);
            // promote | repeat | finish | leave — what the office decided
            $table->string('decision', 10);
            $table->foreignId('to_section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->timestamps();

            $table->unique(['promotion_run_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_items');
        Schema::dropIfExists('promotion_runs');
    }
};
