<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class diary (Phase 7 step 5, D160): what was taught in each lesson. Families see it when the school
 * turns it on for the class.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->date('on_date');
            // The period's name and time at the time of writing, if written from a lesson.
            $table->string('lesson', 60)->nullable();
            $table->text('taught');
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'section_id', 'on_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_entries');
    }
};
