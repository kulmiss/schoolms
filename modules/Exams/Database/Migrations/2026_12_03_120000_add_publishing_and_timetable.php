<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 step 3: publishing (marks are locked after it), mark change requests approved by
 * the principal, and the exam timetable (day and time of each subject).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable()->after('status');
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('memberships')->nullOnDelete();
        });

        Schema::table('exam_subjects', function (Blueprint $table): void {
            $table->date('sits_on')->nullable()->after('max_marks');
            $table->string('starts_at', 5)->nullable()->after('sits_on');
            $table->string('ends_at', 5)->nullable()->after('starts_at');
        });

        Schema::create('mark_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('exam_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // The mark when asked (null state = none) and the mark wanted.
            $table->string('old_state', 10)->nullable();
            $table->decimal('old_score', 6, 2)->nullable();
            $table->string('old_word', 20)->nullable();
            $table->string('new_state', 10)->nullable();
            $table->decimal('new_score', 6, 2)->nullable();
            $table->string('new_word', 20)->nullable();
            $table->string('reason', 300);
            // pending | approved | refused
            $table->string('status', 10)->default('pending');
            // A change of 20 points of the maximum or more: the owner is told (fraud check).
            $table->boolean('is_big')->default(false);
            $table->foreignId('requested_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mark_change_requests');
        Schema::table('exam_subjects', function (Blueprint $table): void {
            $table->dropColumn(['sits_on', 'starts_at', 'ends_at']);
        });
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn('published_at');
        });
    }
};
