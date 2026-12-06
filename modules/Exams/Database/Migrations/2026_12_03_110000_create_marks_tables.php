<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks (Phase 4 step 2). A mark sheet is one subject of one exam for one section: it is
 * saved as a whole, with a version so an older copy (an offline phone) never overwrites a
 * newer one. Every applied save id is kept, so a phone sending the same save twice is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mark_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('exam_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_subject_id', 'section_id']);
        });

        Schema::create('marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mark_sheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // scored | absent (counts as 0) | excused (left out) — Q27.
            $table->string('state', 10)->default('scored');
            $table->decimal('score', 6, 2)->nullable();
            // Words-only scales: the grade the teacher picked.
            $table->string('word', 20)->nullable();
            $table->timestamps();

            $table->unique(['exam_subject_id', 'student_id']);
            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'mark_sheet_id']);
        });

        Schema::create('mark_sheet_saves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mark_sheet_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_uuid');
            $table->timestamps();

            $table->unique(['school_id', 'client_uuid'], 'mark_sheet_saves_client_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mark_sheet_saves');
        Schema::dropIfExists('marks');
        Schema::dropIfExists('mark_sheets');
    }
};
