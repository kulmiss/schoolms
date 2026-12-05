<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Behaviour (Phase 6 step 9, D145–D148): incidents and merits as records, no points.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('behaviour_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // incident | merit
            $table->string('kind', 10);
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['school_id', 'kind', 'position']);
        });

        Schema::create('behaviour_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('behaviour_categories')->restrictOnDelete();
            $table->string('kind', 10);
            $table->date('happened_on');
            $table->text('details')->nullable();
            // Never shown to parents or students (D147).
            $table->text('staff_note')->nullable();
            $table->boolean('shared');
            $table->boolean('tell_parents');
            $table->timestamp('told_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'student_id', 'happened_on']);
            $table->index(['school_id', 'happened_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('behaviour_records');
        Schema::dropIfExists('behaviour_categories');
    }
};
