<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Homework (Phase 6 step 7, D138–D140): one row per section. Students and parents see it (view
 * only); they are told when it is posted and on the day before it is due.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homework', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('title', 120);
            $table->text('details')->nullable();
            $table->date('set_on');
            $table->date('due_on');
            $table->foreignId('stored_file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'section_id', 'due_on']);
            $table->index(['school_id', 'due_on', 'reminded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homework');
    }
};
