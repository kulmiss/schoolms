<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exams setup (Phase 4 step 1): grading scales, exam types, exams with weights, the classes
 * and subjects of each exam, and term weights for the year result. Weights are stored in
 * hundredths of a percent (1500 = 15%), so they add up exactly to 10000.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // standard / words for the two built-in scales; null for the school's own.
            $table->string('key', 20)->nullable();
            $table->string('name', 60);
            // marks = bands by percent; words = the teacher picks a band (D82).
            $table->string('kind', 10);
            $table->timestamps();

            $table->unique(['school_id', 'key'], 'grading_scales_key_unique');
            $table->unique(['school_id', 'name'], 'grading_scales_name_unique');
        });

        Schema::create('grade_bands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grading_scale_id')->constrained()->cascadeOnDelete();
            $table->string('label', 20);
            $table->string('remark', 80)->nullable();
            // Lowest percent for this band (marks scales). Words scales: null.
            $table->decimal('min_percent', 5, 2)->nullable();
            $table->decimal('points', 5, 2)->nullable();
            $table->boolean('is_pass')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['school_id', 'grading_scale_id']);
        });

        Schema::create('grading_scale_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->unique()->constrained('classes')->cascadeOnDelete();
            $table->foreignId('grading_scale_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('exam_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 60);
            $table->string('code', 10);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'name'], 'exam_types_name_unique');
        });

        Schema::create('exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_type_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('weight_bp');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // draft → open (marks entry) → closed → published (step 3).
            $table->string('status', 12)->default('draft');
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'term_id', 'deleted_at'], 'exams_term_idx');
        });

        Schema::create('exam_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exam_id', 'class_id']);
            $table->index(['school_id', 'class_id']);
        });

        Schema::create('exam_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('max_marks')->default(100);
            $table->timestamps();

            $table->unique(['exam_id', 'class_id', 'subject_id'], 'exam_subjects_once_unique');
            $table->index(['school_id', 'class_id']);
        });

        Schema::create('exam_term_weights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('weight_bp');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_term_weights');
        Schema::dropIfExists('exam_subjects');
        Schema::dropIfExists('exam_classes');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('exam_types');
        Schema::dropIfExists('grading_scale_classes');
        Schema::dropIfExists('grade_bands');
        Schema::dropIfExists('grading_scales');
    }
};
