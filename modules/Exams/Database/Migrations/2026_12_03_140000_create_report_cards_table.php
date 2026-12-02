<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report cards (Phase 4 step 4): one per student for a term, or for the whole year
 * (period = the term's ulid, or "year"). Draft → approved (its content is frozen) → published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->cascadeOnDelete();
            // The term's ulid, or "year" (a unique key cannot use a null term).
            $table->string('period', 26);
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // draft | approved | published
            $table->string('status', 10)->default('draft');
            $table->text('teacher_comment')->nullable();
            $table->text('principal_comment')->nullable();
            // What the card shows, frozen when it is approved (never changes after).
            $table->json('snapshot')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            // Parents are told in Phase 6 (notifications); until then this marks "to tell".
            $table->timestamp('parents_told_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id', 'period'], 'report_cards_once_unique');
            $table->index(['school_id', 'section_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_cards');
    }
};
