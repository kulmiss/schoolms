<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees (Phase 5 step 1). Money is whole minor units in BIGINT (no floats), in the school's one
 * currency. A fee plan is per year, class and fee type, split into instalments with due dates;
 * what each student owes is a charge. Charges are money records: never deleted, only cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 60);
            $table->string('code', 12);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('fee_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'academic_year_id', 'class_id', 'fee_type_id'], 'fee_structures_unique');
        });

        Schema::create('fee_instalments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('fee_structure_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedBigInteger('amount');
            $table->date('due_on');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('student_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            // The plan line it came from; null for a charge added by hand (or a removed line).
            $table->foreignId('fee_instalment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 120);
            $table->unsignedBigInteger('amount');
            // Kept up to date in the same transaction as payments and discounts (later steps).
            $table->unsignedBigInteger('paid')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->date('due_on');
            $table->date('original_due_on');
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'fee_instalment_id'], 'student_charges_instalment_unique');
            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'academic_year_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_charges');
        Schema::dropIfExists('fee_instalments');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_types');
    }
};
